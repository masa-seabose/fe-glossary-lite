"""Diagnostic comparison on the sample corpus, including unpublished drafts.

This bypasses Laravel's exact-match shortcut intentionally to inspect retrievers.
The baseline here is Ruri alone; the admin screen compares the full old search.
"""
import json
import time
from pathlib import Path

import httpx
from app import Document, engine
from hybrid import retrieve

root = Path(__file__).resolve().parent.parent
terms = json.loads((root / 'data/terms.json').read_text(encoding='utf-8'))
documents = [Document(id=t['id'], text=' '.join([t['name'], t['english'], ' '.join(t['aliases']), t['description'], ' '.join(t['keywords'])])) for t in terms]
cases = [(row['query'], row['expected']) for row in json.loads((root / 'data/semantic-evaluation.json').read_text(encoding='utf-8'))]
cases += [('次に取り出す命令のアドレス', 'program-counter'), ('次に実行する命令のアドレス', 'program-counter'), ('複数の命令列で複数のデータ列', 'mimd')]

if __name__ == '__main__':
    # Warm all actual adapters before timing. Longer first build timeout is not
    # used in the normal user-facing search path.
    response = httpx.post('http://127.0.0.1:8002/search', json={'query': '命令のアドレスを保持する', 'documents': [doc.model_dump() for doc in documents]}, timeout=120)
    response.raise_for_status()
    report = []
    for query, expected in cases:
        started = time.perf_counter()
        baseline = [hit for hit in engine.search(query, documents) if hit['score'] >= .82]
        triple = retrieve(query, documents, engine)
        result = {'query': query, 'expected': expected, 'ruri': baseline[:3], 'triple': triple['results'][:3], 'engines': triple['engines'], 'degraded': triple['degraded'], 'seconds': round(time.perf_counter() - started, 3)}
        report.append(result)
        print(json.dumps(result, ensure_ascii=False), flush=True)
    destination = root / 'data/triple-evaluation.json'
    destination.write_text(json.dumps(report, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    if any(row['degraded'] for row in report):
        raise SystemExit('Some engines were unavailable. Do not treat this as a three-engine benchmark.')
