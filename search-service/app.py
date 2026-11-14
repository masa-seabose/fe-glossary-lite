"""Internal CPU embedding search. No generative model or external AI API."""
import hashlib
import json
import logging
import os
from pathlib import Path
from threading import Lock

import numpy as np
from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field, field_validator

MODEL_NAME = "cl-nagoya/ruri-v3-30m"
MODEL_PATH = os.environ.get("EMBEDDING_MODEL_PATH", str(Path(__file__).resolve().parent / "models/ruri-v3-30m"))
app = FastAPI(title="FE glossary semantic search")


class Document(BaseModel):
    id: str = Field(min_length=1, max_length=255)
    text: str = Field(min_length=1, max_length=8000)


class SearchInput(BaseModel):
    query: str = Field(min_length=1, max_length=500)
    documents: list[Document] = Field(max_length=10000)

    @field_validator("query")
    @classmethod
    def nonblank(cls, value: str) -> str:
        if not value.strip():
            raise ValueError("query must not be blank")
        return value.strip()


class SearchEngine:
    def __init__(self):
        self.model = None
        self.digest = None
        self.vectors = None
        self.lock = Lock()

    def search(self, query, documents):
        with self.lock:
            if self.model is None:
                # Never download models during a student request.
                import torch
                torch.set_num_threads(min(4, os.cpu_count() or 1))
                from sentence_transformers import SentenceTransformer
                self.model = SentenceTransformer(MODEL_PATH, device="cpu", local_files_only=True, tokenizer_kwargs={"fix_mistral_regex": True})
                self.model.max_seq_length = 512
            contents = [(doc.id, doc.text) for doc in documents]
            digest = hashlib.sha256(json.dumps(contents, ensure_ascii=False).encode()).hexdigest()
            if digest != self.digest:
                vectors = self.model.encode(
                    ["検索文書: " + doc.text for doc in documents],
                    normalize_embeddings=True, convert_to_numpy=True,
                )
                self.vectors = vectors
                self.digest = digest
            query_vector = self.model.encode(
                ["検索クエリ: " + query], normalize_embeddings=True, convert_to_numpy=True,
            )[0]
            scores = self.vectors @ query_vector
            return [{"id": documents[int(i)].id, "score": float(scores[i])}
                    for i in np.argsort(-scores)[:10]]


engine = SearchEngine()


@app.post('/search/triple')
def triple_search(request: SearchInput):
    from hybrid import retrieve
    if len({doc.id for doc in request.documents}) != len(request.documents):
        raise HTTPException(status_code=422, detail='Duplicate document IDs')
    if not request.documents:
        return {'results': [], 'engines': {}, 'warnings': [], 'strategy': 'triple', 'degraded': False}
    return retrieve(request.query, request.documents, engine)


@app.get("/health")
def health():
    return {"status": "ok", "model": MODEL_NAME, "model_loaded": engine.model is not None}


@app.post("/search")
def search(request: SearchInput):
    if not request.documents:
        return {"results": []}
    try:
        return {"results": engine.search(request.query, request.documents)}
    except Exception:
        logging.exception("Embedding search failed")
        raise HTTPException(status_code=503, detail="Embedding search unavailable; check local model setup")
