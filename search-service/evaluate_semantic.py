"""Small diagnostic set, not a representative accuracy benchmark."""
import json
import time
from pathlib import Path

from app import Document, engine

root = Path(__file__).resolve().parent.parent
terms = json.loads((root / 'data/terms.json').read_text(encoding='utf-8'))
documents = [Document(id=t['id'], text=' '.join([t['name'], t['english'], ' '.join(t['aliases']), t['description'], ' '.join(t['keywords'])])) for t in terms]
cases = [
    ('次に実行する命令の場所を覚えておくものは？', 'program-counter'),
    ('計算で使う値をプロセッサ内部に一時的に保持する高速な記憶場所', 'register'),
    ('既製品のソフトを買って独自開発を減らしたい', 'cots'),
    ('よくある設計上の問題に対する定番の解決方法', 'design-pattern'),
    ('画像を大量に並列計算する装置', 'gpu'),
    ('一つの命令でたくさんのデータを同時に処理する方式', 'simd'),
    ('処理の一部を並列化しても全体の速度向上には限界があるという法則', 'amdahls-law'),
    ('装置の読み書きが終わったことを知らせて処理を中断する仕組み', 'io-interrupt'),
    ('明日の東京の天気を教えて', None),
    ('おすすめのケーキの作り方', None),
]
report = []
for query, expected in cases:
    started = time.perf_counter()
    hits = engine.search(query, documents)
    elapsed = time.perf_counter() - started
    report.append({'query': query, 'expected': expected, 'seconds': round(elapsed, 3), 'top3': hits[:3]})
    print(json.dumps(report[-1], ensure_ascii=False), flush=True)
(root / 'data/semantic-evaluation.json').write_text(json.dumps(report, ensure_ascii=False, indent=2)+'\n', encoding='utf-8')
