"""Bound insertion-cost rank for corpora with fewer than 51 vocabulary items."""
from pathlib import Path
p = Path('/opt/softmatcha2/rust/src/search/z_core.rs')
s = p.read_text()
a = 'let mut actual_inst_rank: usize = inst_rank;'
b = 'for i in 1..inst_rank {'
assert s.count(a) == 1 and s.count(b) == 1, 'Pinned source changed'
s = s.replace(a, "if inst_tmp.is_empty() { return (Vec::new(), Vec::new(), Vec::new(), goal_alpha); }\n\t\tlet mut actual_inst_rank: usize = inst_rank.min(inst_tmp.len() - 1);")
s = s.replace(b, 'for i in 1..=actual_inst_rank {')
p.write_text(s)
