"""Evaluate local Ruri + BM25 selection; SoftMatcha 2 is not exercised here."""
import json
import sys
from pathlib import Path
from app import Document, engine
from hybrid import bm25, fuse, select_candidates, retrieve

root = Path(__file__).resolve().parent.parent
terms = json.loads((root / 'data/terms.json').read_text(encoding='utf-8'))
documents = [Document(id=t['id'], text=' '.join([t['name'], t['english'], ' '.join(t['aliases']), t['description'], ' '.join(t['keywords'])])) for t in terms]
cases = [(r['query'], r['expected']) for r in json.loads((root / 'data/semantic-evaluation.json').read_text(encoding='utf-8'))]
cases += [('画像処理を行うCPUは？', 'gpu'), ('画像処理に適したプロセッサは？', 'gpu'), ('次に実行する命令のアドレス', 'program-counter')]
report = []
for query, expected in cases:
    ruri = engine.search(query, documents)
    rankings = {'ruri': [h for h in ruri if h['score'] >= .82], 'bm25': bm25(query, documents, engine.model.tokenizer)}
    before = fuse(rankings)
    after = select_candidates(before, rankings)
    row = dict(query=query, expected=expected, before_count=len(before), after_count=len(after),
               retained=any(h['id'] == expected for h in after) if expected else not after,
               results=after, ruri=ruri)
    if '--triple' in sys.argv:
        triple = retrieve(query, documents, engine)
        row['triple'] = triple
        row['triple_retained'] = any(h['id'] == expected for h in triple['results']) if expected else not triple['results']
    report.append(row)
    print(json.dumps({k: row[k] for k in ('query', 'expected', 'before_count', 'after_count', 'retained', *(['triple_retained'] if '--triple' in sys.argv else []))}, ensure_ascii=False), flush=True)
destination = root / '.local/selection-evaluation.json'
destination.parent.mkdir(exist_ok=True)
destination.write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding='utf-8')
