import unittest
from types import SimpleNamespace
from unittest.mock import patch

import httpx
from hybrid import bm25, fuse, retrieve


class Tokenizer:
    def tokenize(self, text):
        return text.split()


class Document:
    def __init__(self, id, text):
        self.id, self.text = id, text
    def model_dump(self):
        return {'id': self.id, 'text': self.text}


class HybridTest(unittest.TestCase):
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
        engine = SimpleNamespace(search=lambda *args: [{'id': 'a', 'score': .9}], model=SimpleNamespace(tokenizer=Tokenizer()))
        with patch('hybrid.httpx.post', side_effect=httpx.ConnectError('offline')):
            response = retrieve('risc', [Document('a', 'risc')], engine)
        self.assertTrue(response['degraded'])
        self.assertEqual(response['engines']['softmatcha2']['status'], 'unavailable')
        self.assertEqual(response['results'][0]['id'], 'a')
        self.assertNotIn('softmatcha2', response['results'][0]['sources'])

    def test_out_of_scope_ids_from_sidecar_are_filtered(self):
        engine = SimpleNamespace(search=lambda *args: [], model=SimpleNamespace(tokenizer=Tokenizer()))
        response = httpx.Response(200, json={'results': [{'id': 'hidden', 'score': 1.}]}, request=httpx.Request('POST', 'http://test'))
        with patch('hybrid.httpx.post', return_value=response):
            result = retrieve('missing', [Document('a', 'risc')], engine)
        self.assertFalse(result['degraded'])
        self.assertEqual(result['results'], [])


if __name__ == '__main__':
    unittest.main()
