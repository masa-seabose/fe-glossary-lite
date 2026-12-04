"""Experimental BM25 + Ruri + upstream SoftMatcha 2 rank fusion."""
import math
import os
import re
import unicodedata
from collections import Counter

import httpx

STOP_WORDS = {'は', 'が', 'の', 'を', 'に', 'と', 'で', 'も', 'へ', 'や', 'から', 'まで', 'です', 'ます', 'する', 'した', 'して', 'て', 'いる', 'ある', 'こと', 'もの', 'について', '教えて', 'ください', 'か', '？', '?'}


def normalize(text):
    return unicodedata.normalize('NFKC', text).lower().strip()


def lexical_tokens(text, tokenizer):
    tokens = tokenizer.tokenize(normalize(text))
    return [token for raw in tokens if (token := raw.lstrip('▁').strip())
            and token not in STOP_WORDS and re.search(r'[\wぁ-んァ-ヶ一-龠]', token)]


def bm25(query, documents, tokenizer):
    tokenized = [lexical_tokens(doc.text, tokenizer) for doc in documents]
    query_tokens = set(lexical_tokens(query, tokenizer))
    n = len(documents)
    if not n or not query_tokens:
        return []
    lengths = [len(tokens) for tokens in tokenized]
    average = sum(lengths) / n or 1
    frequencies = Counter(token for tokens in tokenized for token in set(tokens))
    hits = []
    for doc, tokens, length in zip(documents, tokenized, lengths):
        counts = Counter(tokens)
        score = 0.0
        for token in query_tokens:
            tf = counts[token]
            if tf:
                idf = math.log(1 + (n - frequencies[token] + .5) / (frequencies[token] + .5))
                score += idf * tf * 2.5 / (tf + 1.5 * (.25 + .75 * length / average))
        if score > 0:
            hits.append({'id': doc.id, 'score': score})
    return sorted(hits, key=lambda hit: (-hit['score'], hit['id']))[:10]


def fuse(rankings, k=60):
    combined = {}
    for engine, hits in rankings.items():
        seen = set()
        for rank, hit in enumerate(hits, 1):
            if hit['id'] in seen:
                continue
            seen.add(hit['id'])
            item = combined.setdefault(hit['id'], {'id': hit['id'], 'score': 0., 'source_scores': {}, 'sources': []})
            item['score'] += 1 / (k + rank)
            item['source_scores'][engine] = float(hit['score'])
            item['sources'].append(engine)
    return sorted(combined.values(), key=lambda hit: (-hit['score'], hit['id']))



def select_candidates(hits, rankings):
    """Filter by relevance before display, without a fixed result count.

    RRF scores are ranks, not confidence. Use the underlying engine scores.
    Thresholds are tuning values, not probabilities of a correct answer.
    """
    minimum = float(os.environ.get('SEARCH_RURI_MIN_SCORE', '0.82'))
    margin = float(os.environ.get('SEARCH_RURI_SCORE_MARGIN', '0.025'))
    phrase_minimum = float(os.environ.get('SEARCH_SOFTMATCHA_MIN_SCORE', '0.85'))
    if not all(math.isfinite(x) and 0 <= x <= 1 for x in (minimum, margin, phrase_minimum)):
        raise ValueError('Invalid search relevance thresholds')
    best = max((hit['score'] for hit in rankings.get('ruri', [])), default=0.)
    cutoff = max(minimum, best - margin)
    selected = []
    for hit in hits:
        scores = hit['source_scores']
        semantic = scores.get('ruri', -1) >= cutoff
        phrase = scores.get('softmatcha2', -1) >= phrase_minimum and scores.get('bm25', 0) > 0
        if semantic or phrase:
            selected.append({**hit, 'selection_reasons':
                (['semantic_near_best'] if semantic else []) + (['strong_phrase_and_keyword'] if phrase else [])})
    return selected


def retrieve(query, documents, ruri_engine, allowed_ids=None):
    rankings, engines, warnings = {}, {}, []
    allowed = {doc.id for doc in documents} if allowed_ids is None else set(allowed_ids) & {doc.id for doc in documents}
    scoped_documents = [doc for doc in documents if doc.id in allowed]
    if not scoped_documents:
        return {'results': [], 'engines': {}, 'warnings': [], 'strategy': 'triple', 'degraded': False}
    try:
        rankings['ruri'] = [hit for hit in ruri_engine.search(query, documents, list(allowed)) if hit['score'] >= .82]
        engines['ruri'] = {'status': 'ok', 'count': len(rankings['ruri'])}
        # Encoding and BM25 tokenization mutate the same tokenizer state.
        with ruri_engine.lock:
            tokenizer = ruri_engine.model.tokenizer
            rankings['bm25'] = bm25(query, scoped_documents, tokenizer)
        engines['bm25'] = {'status': 'ok', 'count': len(rankings['bm25'])}
    except Exception:
        # BM25's tokenizer uses the local Ruri vocabulary; report that dependency explicitly.
        engines['ruri'] = {'status': 'unavailable'}
        engines['bm25'] = {'status': 'unavailable'}
        warnings.append('Ruri/BM25を利用できません。')
    try:
        url = os.environ.get('SOFTMATCHA_URL', 'http://127.0.0.1:8002')
        response = httpx.post(url.rstrip('/') + '/search', json={'query': query,
            'documents': [doc.model_dump() for doc in documents], 'allowed_ids': list(allowed)}, timeout=15)
        response.raise_for_status()
        payload = response.json()
        hits = payload['results']
        if not isinstance(hits, list) or any(not isinstance(hit.get('id'), str) or not isinstance(hit.get('score'), (float, int)) or not math.isfinite(hit['score']) for hit in hits):
            raise ValueError('Malformed SoftMatcha 2 response')
        rankings['softmatcha2'] = [hit for hit in hits if hit['id'] in allowed]
        engines['softmatcha2'] = {'status': 'ok', 'count': len(rankings['softmatcha2']), 'windows': payload.get('windows')}
    except Exception:
        engines['softmatcha2'] = {'status': 'unavailable'}
        warnings.append('SoftMatcha 2を利用できないため、利用可能な検索方式だけで表示しています。')
    return {'results': select_candidates(fuse(rankings), rankings), 'engines': engines, 'warnings': warnings,
            'strategy': 'triple', 'degraded': any(info['status'] != 'ok' for info in engines.values())}
