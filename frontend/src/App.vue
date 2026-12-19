<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import './glossary-pop.css'
import TermNotation from './TermNotation.vue'
import { filterIndexTerms, indexGroups, type IndexGroup } from './index-utils'

interface Term {
  slug: string; name: string; reading: string; english: string; category: string;
  description: string; status: string; aliases?: string[]; related_terms?: Term[];
  abbreviation_readings?: Record<string, string> | null;
  match?: 'exact' | 'keyword' | 'semantic'; related_terms_summary?: {slug: string; name: string}[];
}
interface Exchange {
  id: number; query: string; category: string; loading: boolean; error: string;
  warning: string; results: Term[]; details: { id: number; term: Term }[]; detailLoading: boolean; detailError: string;
}
const query = ref('')
const category = ref('')
const categories = ref<string[]>([])
const categoryError = ref('')
const categoryLoading = ref(false)
const menuOpen = ref(false)
const menuHost = ref<HTMLElement | null>(null)
const transcript = ref<HTMLElement | null>(null)
const conversation = ref<HTMLElement | null>(null)
const hasMoreBelow = ref(false)
let resultResizeObserver: ResizeObserver | undefined
const input = ref<HTMLTextAreaElement | null>(null)
const exchanges = ref<Exchange[]>([])
const busy = ref(false)
const indexOpen = ref(false)
const indexLoading = ref(false)
const indexLoaded = ref(false)
const indexError = ref('')
const indexTerms = ref<Term[]>([])
const indexCategory = ref('')
const indexLetter = ref<IndexGroup>('すべて')
const indexPanel = ref<HTMLElement | null>(null)
const indexToggle = ref<HTMLButtonElement | null>(null)
const indexCategoryChoices = computed(() => [...new Set(indexTerms.value.map(term => term.category))].sort((a, b) => a.localeCompare(b, 'ja')))
const indexedTerms = computed(() => filterIndexTerms(indexTerms.value, indexLetter.value, indexCategory.value))
let sequence = 0
let detailSequence = 0

async function api<T>(path: string, options?: RequestInit): Promise<T> {
  try {
    const response = await fetch(`/api${path}`, { ...options, headers: { Accept: 'application/json', ...options?.headers }, signal: AbortSignal.timeout(path === '/search' ? 55000 : 25000) })
    if (!response.ok) throw new Error(response.status === 422 ? '入力内容を確認してください。質問は500文字以内です。' : 'データを取得できませんでした。時間をおいて再度お試しください。')
    return await response.json() as T
  } catch (error) {
    if (error instanceof Error && ['TimeoutError', 'AbortError', 'TypeError'].includes(error.name)) throw new Error('通信できませんでした。接続を確認して再度お試しください。')
    throw error
  }
}
function updateScrollHint() {
  const area = transcript.value
  hasMoreBelow.value = !!area && area.scrollHeight - area.scrollTop - area.clientHeight > 2
}

function scrollToResult(target: HTMLElement, offset = 0) {
  const area = transcript.value
  if (!area) return
  const top = area.scrollTop + target.getBoundingClientRect().top - area.getBoundingClientRect().top - offset
  area.scrollTo({ top, behavior: 'instant' })
  updateScrollHint()
}

async function scrollToQuestion(exchange: Exchange) {
  await nextTick()
  const article = document.getElementById(`exchange-${exchange.id}`)
  if (article) scrollToResult(article)
}

function scrollToMoreResults() {
  const area = transcript.value
  if (area) area.scrollBy({ top: area.clientHeight * 0.55 })
}
async function search(text = query.value, field = category.value) {
  if (busy.value || !text.trim()) return
  busy.value = true
  query.value = ''
  menuOpen.value = false
  exchanges.value.push({id: ++sequence, query: text.trim(), category: field, loading: true, error: '', warning: '', results: [], details: [], detailLoading: false, detailError: ''})
  const exchange = exchanges.value[exchanges.value.length - 1]!
  void scrollToQuestion(exchange)
  try {
    const response = await api<{data: Term[]; warning: string | null}>('/search', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({query: exchange.query, category: field || null})})
    exchange.results = response.data.map(term => ({...term, related_terms_summary: term.related_terms?.map(related => ({slug: related.slug, name: related.name}))}))
    exchange.warning = response.warning ?? ''
  } catch (e) { exchange.error = e instanceof Error ? e.message : '検索できませんでした。' }
  finally {
    exchange.loading = false; busy.value = false
    await scrollToQuestion(exchange)
    input.value?.focus({ preventScroll: true })
  }
}
async function showDetail(exchange: Exchange, slug: string) {
  if (exchange.detailLoading) return
  exchange.detailLoading = true; exchange.detailError = ''
  try {
    const term = (await api<{data: Term}>(`/terms/${encodeURIComponent(slug)}`)).data
    const detailId = ++detailSequence
    exchange.details.push({id: detailId, term})
    await nextTick()
    const detail = document.getElementById(`detail-${exchange.id}-${detailId}`)
    const questionHeight = document.getElementById(`exchange-${exchange.id}`)?.querySelector('.question-header')?.getBoundingClientRect().height ?? 0
    if (detail) scrollToResult(detail, questionHeight + 8)
  }
  catch (e) { exchange.detailError = e instanceof Error ? e.message : '用語を取得できませんでした。' }
  finally { exchange.detailLoading = false }
}
async function loadIndex() {
  if (indexLoading.value) return
  indexLoading.value = true; indexError.value = ''
  try { indexTerms.value = (await api<{data: Term[]}>('/terms')).data; indexLoaded.value = true }
  catch (e) { indexError.value = e instanceof Error ? e.message : '索引を取得できませんでした。' }
  finally { indexLoading.value = false }
}
async function toggleIndex() {
  if (indexOpen.value) { closeIndex(); return }
  indexOpen.value = true
  menuOpen.value = false
  if (!indexLoaded.value) void loadIndex()
  await nextTick()
  indexPanel.value?.querySelector<HTMLButtonElement>('button')?.focus()
}
function closeIndex() { indexOpen.value = false; indexToggle.value?.focus() }
function indexKeyboard(event: KeyboardEvent) {
  if (event.key !== 'Tab' || !window.matchMedia('(max-width: 700px)').matches) return
  const controls = Array.from(indexPanel.value?.querySelectorAll<HTMLElement>('button:not(:disabled),select:not(:disabled),[tabindex="0"]') ?? [])
  const first = controls[0], last = controls[controls.length - 1]
  if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus() }
  else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus() }
}
async function openIndexedTerm(item: Term) {
  if (busy.value) return
  busy.value = true
  indexOpen.value = false
  exchanges.value.push({id: ++sequence, query: item.name, category: item.category, loading: true, error: '', warning: '', results: [], details: [], detailLoading: false, detailError: ''})
  const exchange = exchanges.value[exchanges.value.length - 1]!
  void scrollToQuestion(exchange)
  try {
    const term = (await api<{data: Term}>(`/terms/${encodeURIComponent(item.slug)}`)).data
    exchange.results = [{...term, related_terms_summary: term.related_terms?.map(related => ({slug: related.slug, name: related.name}))}]
  } catch (e) { exchange.error = e instanceof Error ? e.message : '用語を取得できませんでした。' }
  finally { exchange.loading = false; busy.value = false; await scrollToQuestion(exchange); input.value?.focus({ preventScroll: true }) }
}
async function loadCategories() {
  categoryLoading.value = true; categoryError.value = ''
  try { categories.value = (await api<{data: string[]}>('/categories')).data }
  catch { categoryError.value = '分野を取得できませんでした。' }
  finally { categoryLoading.value = false }
}
function selectCategory(value: string) {
  category.value = value; menuOpen.value = false; input.value?.focus({ preventScroll: true })
}
function closeOutside(event: PointerEvent) {
  if (!menuHost.value?.contains(event.target as Node)) menuOpen.value = false
}
function keydown(event: KeyboardEvent) {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && event.keyCode !== 229) {
    event.preventDefault(); void search()
  }
}
function reset() {
  if (busy.value) return
  exchanges.value = []; query.value = ''; menuOpen.value = false; input.value?.focus({ preventScroll: true })
}
const adminPath = ref<string | null>(null)
async function loadNavigation() {
  adminPath.value = null
  try {
    const response = await fetch('/api/navigation', { headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(5000) })
    if (!response.ok) return
    const { admin_path } = await response.json()
    if (typeof admin_path === 'string' && /^\/manage-[a-f0-9]{32}$/.test(admin_path)) adminPath.value = admin_path
  } catch {
    // The public glossary remains available if the session cannot be checked.
  }
}

onMounted(() => {
  resultResizeObserver = new ResizeObserver(updateScrollHint)
  if (transcript.value) resultResizeObserver.observe(transcript.value)
  if (conversation.value) resultResizeObserver.observe(conversation.value)
  void loadCategories()
  void loadNavigation()
  window.addEventListener('pageshow', refreshRestoredNavigation)
  document.addEventListener('pointerdown', closeOutside)
})
function refreshRestoredNavigation(event: PageTransitionEvent) {
  if (event.persisted) void loadNavigation()
}
onUnmounted(() => {
  resultResizeObserver?.disconnect()
  window.removeEventListener('pageshow', refreshRestoredNavigation)
  document.removeEventListener('pointerdown', closeOutside)
})
</script>

<template>
  <div class="chat-app" :class="{'index-open': indexOpen}" @keydown.esc="indexOpen ? closeIndex() : menuOpen = false">
    <header class="app-header">
      <div class="brand"><picture class="wenet-logo"><source media="(max-width: 700px)" srcset="/wenet-symbol.svg"><img src="/wenet-logo.svg" alt="株式会社ウイネット"></picture><span>FE用語集</span></div>
      <div class="header-actions"><a v-if="adminPath" class="admin-link" :href="adminPath">管理</a><button ref="indexToggle" class="index-toggle" :aria-expanded="indexOpen" aria-controls="term-index" @click="toggleIndex">索引</button><button class="new-search" :disabled="busy || !exchanges.length" @click="reset">新しい検索</button></div>
    </header>

    <aside v-if="indexOpen" id="term-index" ref="indexPanel" class="index-panel" aria-labelledby="index-title" @keydown="indexKeyboard">
      <div class="index-heading"><h2 id="index-title">用語索引</h2><button class="icon-button" aria-label="索引を閉じる" @click="closeIndex">×</button></div>
      <label class="index-category-label" for="index-category">分野</label>
      <select id="index-category" v-model="indexCategory" class="index-category"><option value="">すべての分野</option><option v-for="field in indexCategoryChoices" :key="field" :value="field">{{ field }}</option></select>
      <div class="index-letters" role="group" aria-label="五十音・英数字"><button v-for="letter in indexGroups" :key="letter" :aria-pressed="indexLetter === letter" @click="indexLetter = letter">{{ letter }}</button></div>
      <p v-if="indexLoading" class="index-status" role="status">索引を読み込んでいます…</p>
      <div v-else-if="indexError" class="notice error" role="alert"><p>{{ indexError }}</p><button @click="loadIndex">再読み込み</button></div>
      <template v-else><p class="index-count" role="status">{{ indexedTerms.length }}件</p><nav class="index-terms" aria-label="索引の用語一覧"><button v-for="term in indexedTerms" :key="term.slug" :disabled="busy" @click="openIndexedTerm(term)"><span>{{ term.name }}</span><span aria-hidden="true">↗</span></button><p v-if="!indexedTerms.length" class="index-status">該当する用語はありません。</p></nav></template>
    </aside>

    <main ref="transcript" class="transcript" @scroll.passive="updateScrollHint" aria-label="検索履歴" :aria-busy="busy">
      <div ref="conversation" class="conversation">
        <div v-if="!exchanges.length" class="empty-state"><svg class="notebook-art" viewBox="0 0 164 144" fill="none" aria-hidden="true"><path d="M130 13v18M121 22h18" stroke="#2955ce" stroke-width="3" stroke-linecap="round"/><circle cx="20" cy="110" r="6" fill="#ff927e" stroke="#24334b" stroke-width="2"/><rect x="42" y="26" width="91" height="108" rx="8" transform="rotate(9 42 26)" fill="#8fd3bf" stroke="#24334b" stroke-width="2.5"/><rect x="28" y="19" width="91" height="108" rx="8" transform="rotate(-7 28 19)" fill="#ffd667" stroke="#24334b" stroke-width="2.5"/><path d="M44 19L56 124" stroke="#24334b" stroke-width="2"/><path d="M33 37l13-2M35 55l13-2M37 73l13-2M39 91l13-2M41 109l13-2" stroke="#24334b" stroke-width="3" stroke-linecap="round"/><rect x="57" y="38" width="47" height="39" rx="4" transform="rotate(-7 57 38)" fill="#fffdf7" stroke="#24334b" stroke-width="2"/><text x="68" y="64" transform="rotate(-7 68 64)" fill="#24334b" font-size="22" font-family="sans-serif" font-weight="800">FE</text><path d="M65 92l37-5M67 102l25-3" stroke="#24334b" stroke-width="2.5" stroke-linecap="round"/><path d="M127 91l7 12 14 3-10 10 1 14-12-7-13 5 3-14-8-11 14-1z" fill="#ff927e" stroke="#24334b" stroke-width="2" stroke-linejoin="round"/></svg><h1>調べたい用語は何ですか？</h1></div>
        <article v-for="exchange in exchanges" :id="`exchange-${exchange.id}`" :key="exchange.id" class="exchange">
          <div class="question-header"><div class="question"><span class="sr-only">あなたの検索：</span><p>{{ exchange.query }}</p><span v-if="exchange.category" class="question-category">{{ exchange.category }}</span></div></div>
          <section class="answer" aria-label="用語集の検索結果">
            <span class="answer-avatar" aria-hidden="true">FE</span>
            <div class="answer-body">
              <p v-if="exchange.loading" class="loading" role="status">用語を探しています<span class="loading-dots">…</span></p>
              <template v-else>
                <div v-if="exchange.error" class="notice error" role="alert"><p>{{ exchange.error }}</p><button :disabled="busy" @click="search(exchange.query, exchange.category)">もう一度検索</button></div>
                <template v-else>
                  <p v-if="exchange.warning" class="notice" role="status">{{ exchange.warning }}</p>
                  <p v-if="!exchange.results.length">該当する用語が見つかりませんでした。別の表現や用語名でお試しください。</p>
                  <template v-else>
                    <p class="result-caption">該当する用語 <span>{{ exchange.results.length }}件</span></p>
                    <div v-for="term in exchange.results" :key="term.slug" class="term-result">
                      <p class="term-category"><span class="category-tag">{{ term.category }}</span></p>
                      <div class="term-title"><h2>{{ term.name }}</h2><TermNotation :term="term" /></div>
                      <p class="term-description">{{ term.description }}</p>
                      <section v-if="term.related_terms_summary?.length" class="result-related" aria-label="関連用語">
                        <h3>関連用語</h3>
                        <div class="related"><button v-for="related in term.related_terms_summary" :key="related.slug" :disabled="exchange.detailLoading" @click="showDetail(exchange, related.slug)">{{ related.name }}</button></div>
                      </section>
                      <div class="term-actions"><span v-if="term.status === 'draft'" class="draft">校閲前</span></div>
                    </div>
                  </template>
                </template>
                <p v-if="exchange.detailLoading" class="muted" role="status">用語の詳細を取得しています…</p>
                <p v-if="exchange.detailError" class="notice error" role="alert">{{ exchange.detailError }}</p>
                <section v-for="(detail, detailIndex) in exchange.details" :id="`detail-${exchange.id}-${detail.id}`" :key="detail.id" class="term-detail" aria-label="用語詳細">
                  <p class="term-category"><span class="category-tag">{{ detail.term.category }}</span></p>
                  <div class="detail-heading"><div class="detail-title"><h3>{{ detail.term.name }}</h3><TermNotation :term="detail.term" /></div><button class="icon-button" aria-label="用語詳細を閉じる" @click="exchange.details.splice(detailIndex, 1)">×</button></div>
                  <p>{{ detail.term.description }}</p>
                  <h4>関連用語</h4>
                  <div class="related"><button v-for="term in detail.term.related_terms" :key="term.slug" :disabled="exchange.detailLoading" @click="showDetail(exchange, term.slug)">{{ term.name }} →</button><span v-if="!detail.term.related_terms?.length" class="muted">登録されていません。</span></div>
                </section>
              </template>
            </div>
          </section>
        </article>
      </div>
    </main>

    <footer class="composer-dock">
      <button v-if="exchanges.length && hasMoreBelow" type="button" class="more-results" @click="scrollToMoreResults">
        <span aria-hidden="true">↓</span> 下に続きがあります
      </button>
      <p class="composer-note">登録済みの解説を表示します。解説は校閲前の原稿です。</p>
      <form class="composer" @submit.prevent="search()">
        <label for="query" class="sr-only">用語名・質問文</label>
        <textarea id="query" ref="input" v-model="query" rows="2" maxlength="500" placeholder="用語名や質問文を入力" @keydown="keydown"></textarea>
        <div class="composer-tools">
          <div class="field-tools">
            <div ref="menuHost" class="menu-host">
              <button type="button" class="icon-button plus-button" :class="{opened: menuOpen}" :aria-expanded="menuOpen" aria-controls="category-menu" aria-label="分野を指定" @click="menuOpen = !menuOpen">＋</button>
              <div v-if="menuOpen" id="category-menu" class="category-menu">
                <p class="menu-title">検索する分野</p>
                <p v-if="categoryLoading" class="muted" role="status">読み込み中…</p>
                <div v-if="categoryError" class="menu-error" role="alert"><p>{{ categoryError }}</p><button type="button" @click="loadCategories">再読み込み</button></div>
                <div role="group" aria-label="検索する分野">
                  <button type="button" :aria-pressed="category === ''" @click="selectCategory('')"><span>すべての分野</span><span v-if="!category" aria-hidden="true">✓</span></button>
                  <button v-for="item in categories" :key="item" type="button" :aria-pressed="category === item" @click="selectCategory(item)"><span>{{ item }}</span><span v-if="category === item" aria-hidden="true">✓</span></button>
                </div>
              </div>
            </div>
            <button v-if="category" type="button" class="selected-category" aria-label="選択した分野を解除" @click="category = ''">{{ category }} <span aria-hidden="true">×</span></button>
          </div>
          <div class="send-tools"><span class="input-hint">{{ busy ? '検索中…' : 'Enterで検索' }}</span><button class="send-button" :disabled="busy || !query.trim()" aria-label="検索する">↑</button></div>
        </div>
      </form>

      <p class="site-copyright"><small>© 2026 株式会社ウイネット</small></p>
    </footer>
  </div>
</template>
