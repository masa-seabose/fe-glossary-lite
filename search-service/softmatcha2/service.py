"""Adapter around the pinned upstream SoftMatcha 2 Rust search engine.

Uses Ruri's static input-embedding table for token-level phrase matching.
This is a different operation from Ruri's contextual sentence embeddings.
"""
import bisect
import gc
import hashlib
import json
import logging
import os
from pathlib import Path
from threading import Lock

import numpy as np
from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field, field_validator

REVISION = 'b37e104741465a31425db5f07202d8065af7d571'
MODEL_PATH = os.environ.get('MODEL_PATH', '/models/ruri-v3-30m')
INDEX_ROOT = Path(os.environ.get('INDEX_ROOT', '/indexes'))
app = FastAPI(title='SoftMatcha 2 experimental phrase retrieval')


class Document(BaseModel):
    id: str = Field(min_length=1, max_length=255)
    text: str = Field(min_length=1, max_length=8000)


class SearchInput(BaseModel):
    query: str = Field(min_length=1, max_length=500)
    documents: list[Document] = Field(max_length=10000)
    allowed_ids: list[str] | None = Field(default=None, max_length=10000)

    @field_validator('query')
    @classmethod
    def nonblank(cls, value):
        if not value.strip():
            raise ValueError('Empty query')
        return value.strip()


def normalize(text):
    import unicodedata
    return ' '.join(unicodedata.normalize('NFKC', text).lower().split())


class PhraseEngine:
    def __init__(self):
        self.lock = Lock()
        self.embedding = None
        self.tokenizer = None
        self.digest = None
        self.searcher = None
        self.starts = []
        self.ends = []
        self.documents = []

    def load_model(self):
        if self.embedding is not None:
            return
        import torch
        from transformers import AutoModel
        from softmatcha.embeddings.transformers import EmbeddingTransformers
        from softmatcha.tokenizers.transformers import TokenizerTransformers
        import softmatcha.functional as F
        torch.set_num_threads(2)

        class LocalTokenizer(TokenizerTransformers):
            # Upstream indexer requires raw symbols and byte offsets. Its generic
            # Transformers adapter does not implement raw token offsets.
            def tokenize_raw(self, line):
                return self.tokenize(line)

            def get_span_start_positions(self, line, tokens):
                offsets = self._tokenizer(line, add_special_tokens=False, return_offsets_mapping=True)['offset_mapping']
                if len(offsets) != len(tokens):
                    raise ValueError('Tokenizer offsets differ from token count')
                return np.asarray([len(line[:start].encode('utf-8')) for start, _ in offsets], dtype=np.uint32)

        self.tokenizer = LocalTokenizer.build(LocalTokenizer.Config(MODEL_PATH))
        model = AutoModel.from_pretrained(MODEL_PATH, local_files_only=True)
        table = model.get_input_embeddings().weight.detach().cpu().float().numpy().copy()
        self.embedding = EmbeddingTransformers(F.normalize(table, axis=-1))
        del model, table
        gc.collect()

    def prepare(self, documents):
        from softmatcha.index import tokenize, build_index
        from softmatcha.search import Searcher
        contents = [(doc.id, normalize(doc.text)) for doc in documents]
        digest = hashlib.sha256(json.dumps([REVISION, contents], ensure_ascii=False).encode()).hexdigest()
        if digest == self.digest:
            return
        self.searcher = None
        gc.collect()
        directory = INDEX_ROOT / digest
        directory.mkdir(parents=True, exist_ok=True)
        corpus = directory / 'corpus.txt'
        corpus.write_text('\n'.join(text for _, text in contents) + '\n', encoding='utf-8')
        starts, ends, position = [], [], 0
        for _, text in contents:
            size = len(self.tokenizer.tokenize(text))
            starts.append(position)
            position += size
            ends.append(position)
        if not (directory / 'complete.json').exists():
            # Call upstream indexing and suffix-array construction, not a substitute matcher.
            tokenize(str(directory), str(corpus), self.tokenizer, num_workers=2, buffer_size=64, max_vocab=131072)
            build_index(str(directory), self.embedding, write_thread=2, chunk_size=100000,
                        pair_cons=32, trio_cons=32, rough_div=128, num_shards=3)
            (directory / 'complete.json').write_text(json.dumps({'revision': REVISION, 'documents': len(contents)}))
        self.searcher = Searcher(str(directory), self.tokenizer, self.embedding)
        self.starts, self.ends, self.documents = starts, ends, documents
        self.digest = digest

    def search(self, request):
        from softmatcha.struct import Pattern
        from softmatcha_rs import get_match_range_rs
        with self.lock:
            allowed = {doc.id for doc in request.documents} if request.allowed_ids is None else set(request.allowed_ids) & {doc.id for doc in request.documents}
            if not allowed:
                return {'results': [], 'windows': 0}
            self.load_model()
            self.prepare(request.documents)
            query_tokens = list(self.tokenizer(normalize(request.query)))
            if not query_tokens:
                return {'results': [], 'windows': 0}
            # The upstream engine supports at most 12 tokens per pattern.
            # Sample up to three overlapping/distributed windows for longer inputs.
            width = min(12, len(query_tokens))
            positions = sorted(set(int(i) for i in np.linspace(0, len(query_tokens) - width, min(3, len(query_tokens) - width + 1))))
            found = {}
            for start in positions:
                tokens = query_tokens[start:start + width]
                if any(int(token) >= len(self.embedding.embeddings) for token in tokens):
                    continue
                embeddings = self.searcher.normalize(self.embedding(tokens))
                pattern = Pattern.build(tokens, embeddings, [0.0] * len(tokens))
                candidates, scores, _, _ = self.searcher.search(pattern, 20, float(os.environ.get('SOFTMATCHA_MIN_SIMILARITY', '0.65')), 1.5)
                for candidate, score in zip(candidates, scores):
                    candidate = [int(t) for t in candidate if int(t) < 1_000_000_000]
                    if not candidate:
                        continue
                    left, right = get_match_range_rs(np.asarray(candidate, dtype=np.uint64), self.searcher.rough,
                        self.searcher.idx_fname, self.searcher.rough_div, self.searcher.num_tokens, self.searcher.idx_length)
                    # Translate corpus occurrences into term IDs. Reject matches crossing records.
                    sample = np.linspace(int(left), int(right) - 1, min(1024, int(right - left)), dtype=np.int64) if right > left else []
                    for sa_index in sample:
                        offset = int(sa_index) * int(self.searcher.sa_size)
                        token_position = int.from_bytes(self.searcher.sa[offset:offset + int(self.searcher.sa_size)].tobytes(), 'little')
                        document_index = bisect.bisect_right(self.starts, token_position) - 1
                        if document_index < 0 or token_position + len(candidate) > self.ends[document_index]:
                            continue
                        term_id = self.documents[document_index].id
                        if term_id not in allowed:
                            continue
                        value = float(score)
                        if value > found.get(term_id, {}).get('score', -1):
                            found[term_id] = {'id': term_id, 'score': value,
                                'phrase': self.tokenizer._tokenizer.decode(candidate, skip_special_tokens=True)}
            return {'results': sorted(found.values(), key=lambda hit: (-hit['score'], hit['id']))[:10],
                    'windows': len(positions), 'revision': REVISION,
                    'embedding': 'ruri-v3-30m-static-input-embeddings'}


engine = PhraseEngine()


@app.get('/health')
def health():
    return {'status': 'ok', 'engine': 'softmatcha2', 'revision': REVISION, 'model_loaded': engine.embedding is not None, 'corpus_digest': engine.digest}


@app.post('/search')
def search(request: SearchInput):
    if len({doc.id for doc in request.documents}) != len(request.documents):
        raise HTTPException(status_code=422, detail='Duplicate document IDs')
    if not request.documents:
        return {'results': [], 'windows': 0}
    try:
        return engine.search(request)
    except Exception:
        logging.exception('SoftMatcha 2 search failed')
        raise HTTPException(status_code=503, detail='SoftMatcha 2 is unavailable')
