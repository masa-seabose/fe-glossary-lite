import unittest
from threading import Lock
from types import SimpleNamespace
from unittest.mock import patch

import httpx
from hybrid import bm25, fuse, retrieve, select_candidates


class Tokenizer:
    def tokenize(self, text):
        return text.split()


class Document:
    def __init__(self, id, text):
        self.id, self.text = id, text
    def model_dump(self):
        return {'id': self.id, 'text': self.text}


class HybridTest(unittest.TestCase):

    def test_selection_rejects_lexical_only_and_distant_semantic_hits(self):
        rankings = {'ruri': [{'id': 'gpu', 'score': .93}, {'id': 'cpu', 'score': .86}],
                    'bm25': [{'id': 'cpu', 'score': 10}, {'id': 'gpu', 'score': 8}, {'id': 'other', 'score': 6}]}
        self.assertEqual([h['id'] for h in select_candidates(fuse(rankings), rankings)], ['gpu'])

    def test_selection_keeps_all_close_alternatives_without_count_limit(self):
        rankings = {'ruri': [{'id': str(i), 'score': .92 - i * .001} for i in range(15)]}
        self.assertEqual(len(select_candidates(fuse(rankings), rankings)), 15)

    def test_selection_allows_strong_phrase_with_lexical_support(self):
        rankings = {'softmatcha2': [{'id': 'a', 'score': .9}, {'id': 'b', 'score': .7}, {'id': 'c', 'score': .95}],
                    'bm25': [{'id': 'a', 'score': 2}, {'id': 'b', 'score': 3}]}
        self.assertEqual([h['id'] for h in select_candidates(fuse(rankings), rankings)], ['a'])
        self.assertEqual(select_candidates(fuse({'bm25': rankings['bm25']}), {'bm25': rankings['bm25']}), [])

    def test_selection_does_not_force_a_result_below_minimum(self):
        rankings = {'ruri': [{'id': 'a', 'score': .8}]}
        self.assertEqual(select_candidates(fuse(rankings), rankings), [])

    def test_thresholds_can_be_tuned_and_invalid_values_are_rejected(self):
        rankings = {'ruri': [{'id': 'a', 'score': .9}, {'id': 'b', 'score': .86}]}
        with patch.dict('os.environ', {'SEARCH_RURI_SCORE_MARGIN': '0.05'}):
            self.assertEqual(len(select_candidates(fuse(rankings), rankings)), 2)
        with patch.dict('os.environ', {'SEARCH_RURI_MIN_SCORE': 'nan'}):
            with self.assertRaises(ValueError):
                select_candidates(fuse(rankings), rankings)


    def test_category_scope_is_sent_separately_from_shared_corpus(self):
        docs = [Document('a', 'risc'), Document('b', 'cisc')]
        engine = SimpleNamespace(lock=Lock(), search=lambda *args: [{'id': 'a', 'score': .9}], model=SimpleNamespace(tokenizer=Tokenizer()))
        response = httpx.Response(200, json={'results': [{'id': 'a', 'score': .9}, {'id': 'b', 'score': 1.}]}, request=httpx.Request('POST', 'http://test'))
        with patch('hybrid.httpx.post', return_value=response) as post:
            result = retrieve('risc', docs, engine, ['a'])
        self.assertEqual([h['id'] for h in result['results']], ['a'])
        self.assertEqual(len(post.call_args.kwargs['json']['documents']), 2)
        self.assertEqual(post.call_args.kwargs['json']['allowed_ids'], ['a'])

    def test_bm25_tokenizes_under_the_shared_ruri_lock(self):
        engine = SimpleNamespace(lock=Lock(), search=lambda *args: [{'id': 'a', 'score': .9}])

        def tokenize(text):
            self.assertTrue(engine.lock.locked())
            return text.split()

        engine.model = SimpleNamespace(tokenizer=SimpleNamespace(tokenize=tokenize))
        response = httpx.Response(200, json={'results': []}, request=httpx.Request('POST', 'http://test'))
        with patch('hybrid.httpx.post', return_value=response):
            result = retrieve('risc', [Document('a', 'risc processor')], engine)

        self.assertFalse(result['degraded'])
        self.assertEqual(result['engines']['bm25'], {'status': 'ok', 'count': 1})

    def test_bm25_ranks_matching_documents_and_ignores_stop_words(self):
        documents = [Document('a', 'risc processor'), Document('b', 'cisc processor'), Document('c', 'other')]
        self.assertEqual(bm25('risc', documents, Tokenizer())[0]['id'], 'a')
        self.assertEqual(bm25('明日の天気', documents, Tokenizer()), [])
        self.assertEqual(bm25('について ください', documents, Tokenizer()), [])

    def test_rank_fusion_does_not_add_incompatible_scores(self):
        hits = fuse({'ruri': [{'id': 'a', 'score': .9}, {'id': 'b', 'score': .8}],
            'bm25': [{'id': 'b', 'score': 1000}], 'softmatcha2': [{'id': 'b', 'score': .95}]})
        self.assertEqual(hits[0]['id'], 'b')
        self.assertEqual(set(hits[0]['sources']), {'ruri', 'bm25', 'softmatcha2'})
        self.assertLess(hits[0]['score'], .1)

    def test_unavailable_softmatcha_is_reported_and_does_not_claim_three_engines(self):
        engine = SimpleNamespace(lock=Lock(), search=lambda *args: [{'id': 'a', 'score': .9}], model=SimpleNamespace(tokenizer=Tokenizer()))
        with patch('hybrid.httpx.post', side_effect=httpx.ConnectError('offline')):
            response = retrieve('risc', [Document('a', 'risc')], engine)
        self.assertTrue(response['degraded'])
        self.assertEqual(response['engines']['softmatcha2']['status'], 'unavailable')
        self.assertEqual(response['results'][0]['id'], 'a')
        self.assertNotIn('softmatcha2', response['results'][0]['sources'])

    def test_out_of_scope_ids_from_sidecar_are_filtered(self):
        engine = SimpleNamespace(lock=Lock(), search=lambda *args: [], model=SimpleNamespace(tokenizer=Tokenizer()))
        response = httpx.Response(200, json={'results': [{'id': 'hidden', 'score': 1.}]}, request=httpx.Request('POST', 'http://test'))
        with patch('hybrid.httpx.post', return_value=response):
            result = retrieve('missing', [Document('a', 'risc')], engine)
        self.assertFalse(result['degraded'])
        self.assertEqual(result['results'], [])


if __name__ == '__main__':
    unittest.main()
