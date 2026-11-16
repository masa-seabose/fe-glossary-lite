import unittest
from unittest.mock import patch

import numpy as np
from fastapi.testclient import TestClient

from app import app, SearchEngine, Document


class FakeEncoder:
    def __init__(self):
        self.calls = []

    def encode(self, texts, **kwargs):
        self.calls.append(texts)
        return np.array([[1., 0.] if '市販' in text else [0., 1.] for text in texts])


class SearchTest(unittest.TestCase):
    def test_ranking_prefixes_and_document_cache_invalidation(self):
        engine = SearchEngine()
        engine.model = FakeEncoder()
        docs = [Document(id='pattern', text='設計'), Document(id='cots', text='市販製品')]
        self.assertEqual(engine.search('市販のソフト', docs)[0]['id'], 'cots')
        self.assertTrue(engine.model.calls[0][0].startswith('検索文書: '))
        self.assertTrue(engine.model.calls[1][0].startswith('検索クエリ: '))
        engine.search('市販のソフト', docs)
        self.assertEqual(len(engine.model.calls), 3)
        docs[0].text = '変更された解説'
        engine.search('市販のソフト', docs)
        self.assertEqual(len(engine.model.calls), 5)
        self.assertEqual(engine.model.calls[3], ['検索文書: 変更された解説'])


    def test_category_switch_reuses_vectors_and_filters_before_top_ten(self):
        engine = SearchEngine()
        engine.model = FakeEncoder()
        docs = [Document(id=str(i), text='市販製品') for i in range(12)]
        engine.search('市販', docs, ['11'])
        self.assertEqual(engine.search('市販', docs, ['0'])[0]['id'], '0')
        self.assertEqual(engine.search('市販', docs, ['11'])[0]['id'], '11')
        self.assertEqual(len(engine.model.calls), 4)  # one corpus encoding + three questions
        self.assertEqual(engine.search('市販', docs, []), [])
        self.assertEqual(len(engine.model.calls), 4)

    def test_validation_empty_documents_and_unavailable_model(self):
        client = TestClient(app)
        self.assertEqual(client.post('/search', json={'query': ' ', 'documents': []}).status_code, 422)
        self.assertEqual(client.post('/search', json={'query': '用語', 'documents': []}).json(), {'results': []})
        with patch('app.engine.search', side_effect=RuntimeError('unavailable')):
            response = client.post('/search', json={'query': '用語', 'documents': [{'id': 'a', 'text': '説明'}]})
            self.assertEqual(response.status_code, 503)


if __name__ == '__main__':
    unittest.main()
