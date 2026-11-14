export interface IndexTerm {
  slug: string
  name: string
  reading: string
  category: string
}

export const indexGroups = ['すべて', 'あ', 'か', 'さ', 'た', 'な', 'は', 'ま', 'や', 'ら', 'わ', '英数字'] as const
export type IndexGroup = typeof indexGroups[number]

export function indexGroup(term: IndexTerm): IndexGroup {
  if (/^[a-z0-9]/i.test(term.name.trim().normalize('NFKC'))) return '英数字'
  const reading = term.reading.trim().normalize('NFKC')
    .replace(/[ァ-ヶ]/g, char => String.fromCharCode(char.charCodeAt(0) - 0x60))
    .normalize('NFD').replace(/[\u3099\u309a]/g, '')
  const groups: [IndexGroup, RegExp][] = [
    ['あ', /^[ぁ-お]/], ['か', /^[か-こ]/], ['さ', /^[さ-そ]/], ['た', /^[た-と]/],
    ['な', /^[な-の]/], ['は', /^[は-ほ]/], ['ま', /^[ま-も]/], ['や', /^[ゃ-よ]/],
    ['ら', /^[ら-ろ]/], ['わ', /^[ゎ-ん]/],
  ]
  return groups.find(([, pattern]) => pattern.test(reading))?.[0] ?? '英数字'
}

export function filterIndexTerms<T extends IndexTerm>(terms: T[], group: IndexGroup, category: string): T[] {
  const collator = new Intl.Collator('ja', {numeric: true, sensitivity: 'base'})
  return terms.filter(term => (!category || term.category === category) && (group === 'すべて' || indexGroup(term) === group))
    .sort((a, b) => collator.compare(group === '英数字' ? a.name : a.reading, group === '英数字' ? b.name : b.reading) || collator.compare(a.name, b.name))
}
