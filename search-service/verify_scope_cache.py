"""Real-service regression: one shared corpus, category masks, tiny vocabularies."""
import json
import time
from pathlib import Path
import httpx

root = Path(__file__).resolve().parent.parent
terms = json.loads((root / 'data/terms.json').read_text(encoding='utf-8'))
documents = [dict(id=t['id'], text=' '.join([t['name'], t['english'], ' '.join(t['aliases']), t['description'], ' '.join(t['keywords'])])) for t in terms]
client = httpx.Client(timeout=180)

def post(path, payload):
    response = client.post(path, json=payload)
    response.raise_for_status()
    return response.json()

# Native regression for the exact corpus that previously panicked.
small = [dict(id='cpu', text='CPU 中央処理装置。命令を解釈し、演算や制御を行う。'), dict(id='memory', text='記憶装置。プログラムやデータを保持する。')]
for corpus in (small, small[:1]):
    result = post('http://127.0.0.1:8002/search', dict(query='CPU', documents=corpus))
    assert any(h['id'] == 'cpu' for h in result['results']), result
    print('small corpus passed:', len(corpus), flush=True)

post('http://127.0.0.1:8002/search', dict(query='命令のアドレスを保持する', documents=documents))
digest = client.get('http://127.0.0.1:8002/health').json()['corpus_digest']
report = []
for mask in (['gpu', 'cpu'], ['cots'], ['gpu'], None, []):
    start = time.perf_counter()
    result = post('http://127.0.0.1:8001/search/triple', dict(query='画像処理に適した装置', documents=documents, allowed_ids=mask))
    current = client.get('http://127.0.0.1:8002/health').json()['corpus_digest']
    assert current == digest, 'Category switch replaced the corpus index'
    assert not result['degraded'], result
    assert mask is None or all(hit['id'] in mask for hit in result['results']), result
    report.append(dict(scope=mask, seconds=round(time.perf_counter()-start, 3), ids=[h['id'] for h in result['results']], engines=result['engines']))
    print(json.dumps(report[-1], ensure_ascii=False), flush=True)
(root / '.local/scope-cache-evaluation.json').write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding='utf-8')
