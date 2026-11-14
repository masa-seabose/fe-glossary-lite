import test from 'node:test'
import assert from 'node:assert/strict'
import { indexGroup, filterIndexTerms } from '../src/index-utils.ts'

const term = (name, reading, category = 'プロセッサ') => ({slug: name, name, reading, category})
test('濁音・半濁音・半角カナと英数字を索引へ分類する', () => {
  for (const [name, reading, expected] of [
    ['割込み', 'わりこみ', 'わ'], ['レジスタ', 'れじすた', 'ら'], ['デコーダ', 'でこーだ', 'た'],
    ['並列処理', 'へいれつしょり', 'は'], ['部品', 'ﾌﾞﾋﾝ', 'は'], ['プログラム', 'プログラム', 'は'],
    ['ＣＰＵ', 'しーぴーゆー', '英数字'], ['RISC', 'りすく', '英数字'], ['命令', 'めいれい', 'ま'],
  ]) assert.equal(indexGroup(term(name, reading)), expected)
})
test('五十音と分野を同時に絞り、読み順に並べる。元データは変更しない', () => {
  const terms = [term('レジスタ', 'れじすた'), term('論理', 'ろんり', '別分野'), term('リスト', 'りすと'), term('演算', 'えんざん')]
  assert.deepEqual(filterIndexTerms(terms, 'ら', 'プロセッサ').map(t => t.name), ['リスト', 'レジスタ'])
  assert.equal(terms[0].name, 'レジスタ')
  assert.equal(filterIndexTerms(terms, 'か', '').length, 0)
})
test('英数字は用語名順に並べる', () => {
  assert.deepEqual(filterIndexTerms([term('RISC', 'りすく'), term('CPU', 'しーぴーゆー'), term('GPU', 'じーぴーゆー')], '英数字', '').map(t => t.name), ['CPU', 'GPU', 'RISC'])
})
