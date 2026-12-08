<script setup lang="ts">
import SearchLab from './SearchLab.vue'
import SearchSettingsPanel from './SearchSettingsPanel.vue'
import { computed, nextTick, onMounted, onUnmounted, reactive, ref } from 'vue'
const props = defineProps<{apiBase: string}>()

type Review = 'draft' | 'in_review' | 'approved'
type Publication = 'draft' | 'published'
interface Option { slug: string; name: string; category: string }
interface Classification { number: number | null; name: string }
interface Syllabus { major: Classification; middle: Classification; minor: Classification; item: string; group: string; source: string; editorial_status?: string }
interface Term extends Option { reading: string; english: string; aliases: string[]; keywords: string[]; description: string; status: Publication; review_status: Review; updated_at: string; reviewed_at: string | null; related_terms_count?: number; related_terms?: Option[]; syllabus: Syllabus | null }
interface Form { slug: string; name: string; reading: string; english: string; aliases: string; keywords: string; category: string; description: string; status: Publication; review_status: Review; related: string[]; syllabus: Syllabus }
interface Session { user: {name: string; email: string} | null; csrf_token: string }
const user = ref<Session['user']>(null)
const csrf = ref('')
const booting = ref(true)
const saving = ref(false)
const authenticating = ref(false)
const loading = ref(false)
const error = ref('')
const notice = ref('')
const login = reactive({email: '', password: ''})
const terms = ref<Term[]>([])
const options = ref<Option[]>([])
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const filters = reactive({q: '', status: '', review_status: ''})
const selected = ref<string | null>(null)
const editing = ref(false)
const version = ref('')
const reviewedAt = ref<string | null>(null)
const relatedQuery = ref('')
const showPassword = ref(false)
const showSearchLab = ref(false)
const showSearchSettings = ref(false)
const password = reactive({current_password: '', password: '', password_confirmation: ''})
const reviewLabels = {draft: '未校閲', in_review: '校閲中', approved: '校閲済み'}
function newForm(): Form {
  return {slug: '', name: '', reading: '', english: '', aliases: '', keywords: '', category: '', description: '', status: 'draft', review_status: 'draft', related: [], syllabus: {major: {number: null, name: ''}, middle: {number: null, name: ''}, minor: {number: null, name: ''}, item: '', group: '', source: ''}}
}
const form = reactive<Form>(newForm())
const snapshot = ref(JSON.stringify(form))
const dirty = computed(() => editing.value && JSON.stringify(form) !== snapshot.value)
const relatedOptions = computed(() => options.value.filter(term => term.slug !== form.slug && (!relatedQuery.value || `${term.name} ${term.category}`.toLowerCase().includes(relatedQuery.value.toLowerCase()))))

async function request<T>(path: string, method = 'GET', body?: unknown): Promise<T> {
  const response = await fetch(`${props.apiBase}${path}`, {method, credentials: 'same-origin', signal: AbortSignal.timeout(20000), headers: {Accept: 'application/json', ...(body === undefined ? {} : {'Content-Type': 'application/json'}), ...(method === 'GET' ? {} : {'X-CSRF-TOKEN': csrf.value})}, body: body === undefined ? undefined : JSON.stringify(body)})
  const data = await response.json().catch(() => ({}))
  if (!response.ok) {
    if (response.status === 401) user.value = null
    if (response.status === 419) throw new Error('ログイン情報の有効期限が切れました。画面を再読み込みしてください。')
    if (response.status === 429) throw new Error('ログインの試行が多すぎます。しばらく待ってからお試しください。')
    const validation = data.errors ? Object.values(data.errors).flat().join('\n') : ''
    throw new Error(validation || data.message || '処理に失敗しました。時間をおいて再度お試しください。')
  }
  return data as T
}
function applySession(session: Session) { user.value = session.user; csrf.value = session.csrf_token }
async function bootstrap() {
  error.value = ''; booting.value = true
  try { applySession(await request<Session>('/session')); if (user.value) await reload() }
  catch (e) { error.value = message(e) }
  finally { booting.value = false }
}
function message(e: unknown) { return e instanceof Error ? e.message : '通信できませんでした。' }
async function loginAdmin() {
  if (authenticating.value) return
  authenticating.value = true; error.value = ''; notice.value = ''
  try { applySession(await request<Session>('/login', 'POST', login)); login.password = ''; await reload() }
  catch (e) { error.value = message(e); try { applySession(await request<Session>('/session')) } catch {} }
  finally { authenticating.value = false }
}
function allowLeave() { return !dirty.value || window.confirm('保存していない変更があります。破棄して移動しますか？') }
async function logout() {
  if (saving.value || !allowLeave()) return
  error.value = ''
  try { applySession(await request<Session>('/logout', 'POST')); editing.value = false; selected.value = null; terms.value = []; options.value = []; showPassword.value = false; Object.assign(password, {current_password: '', password: '', password_confirmation: ''}); notice.value = '' }
  catch (e) { error.value = message(e) }
}
async function loadList(target = 1) {
  loading.value = true
  try {
    const params = new URLSearchParams({page: String(target), ...filters})
    const result = await request<{data: Term[]; current_page: number; last_page: number; total: number}>(`/terms?${params}`)
    terms.value = result.data; page.value = result.current_page; lastPage.value = result.last_page; total.value = result.total
  } finally { loading.value = false }
}
async function reload() {
  const result = await request<{data: Option[]}>('/term-options'); options.value = result.data
  await loadList()
}
async function filterList(target = 1) { error.value = ''; try { await loadList(target) } catch (e) { error.value = message(e) } }
function fill(term: Term) {
  const defaults = newForm()
  Object.assign(form, defaults, {slug: term.slug, name: term.name, reading: term.reading, english: term.english, aliases: term.aliases.join('\n'), keywords: term.keywords.join('\n'), category: term.category, description: term.description, status: term.status, review_status: term.review_status, related: term.related_terms?.map(t => t.slug) ?? [], syllabus: {...defaults.syllabus, ...term.syllabus, major: {...defaults.syllabus.major, ...term.syllabus?.major}, middle: {...defaults.syllabus.middle, ...term.syllabus?.middle}, minor: {...defaults.syllabus.minor, ...term.syllabus?.minor}}})
  selected.value = term.slug; version.value = term.updated_at; reviewedAt.value = term.reviewed_at; editing.value = true; relatedQuery.value = ''; snapshot.value = JSON.stringify(form)
}
async function selectTerm(slug: string) {
  if (saving.value || !allowLeave()) return
  error.value = ''; notice.value = ''
  try { fill((await request<{data: Term}>(`/terms/${encodeURIComponent(slug)}`)).data); await nextTick(); document.getElementById('admin-term-editor')?.scrollIntoView({behavior: 'smooth', block: 'start'}) }
  catch (e) { error.value = message(e) }
}
function createTerm() {
  if (saving.value || !allowLeave()) return
  Object.assign(form, newForm()); selected.value = null; version.value = ''; reviewedAt.value = null; relatedQuery.value = ''; editing.value = true; error.value = ''; notice.value = ''; snapshot.value = JSON.stringify(form)
  void nextTick(() => document.getElementById('admin-term-editor')?.scrollIntoView({behavior: 'smooth', block: 'start'}))
}
function split(value: string) { return [...new Set(value.split(/[\n,、]/).map(item => item.trim()).filter(Boolean))] }
function changedText() {
  if (form.review_status === 'approved' || form.status === 'published') { form.review_status = 'draft'; form.status = 'draft' }
}
function changedReview() { if (form.review_status !== 'approved') form.status = 'draft' }
async function save() {
  if (saving.value) return
  saving.value = true; error.value = ''; notice.value = ''
  try {
    const payload = {...form, aliases: split(form.aliases), keywords: split(form.keywords), expected_updated_at: version.value || null}
    const result = await request<{data: Term}>(selected.value ? `/terms/${encodeURIComponent(selected.value)}` : '/terms', selected.value ? 'PUT' : 'POST', payload)
    fill(result.data); notice.value = '保存しました。'; await reload()
  } catch (e) { error.value = message(e) }
  finally { saving.value = false }
}
async function changePassword() {
  if (saving.value) return
  saving.value = true; error.value = ''; notice.value = ''
  try { applySession(await request<Session>('/password', 'PUT', password)); Object.assign(password, {current_password: '', password: '', password_confirmation: ''}); showPassword.value = false; notice.value = 'パスワードを変更しました。' }
  catch (e) { error.value = message(e) }
  finally { saving.value = false }
}
function beforeUnload(event: BeforeUnloadEvent) { if (dirty.value) event.preventDefault() }
onMounted(() => { void bootstrap(); window.addEventListener('beforeunload', beforeUnload) })
onUnmounted(() => window.removeEventListener('beforeunload', beforeUnload))
</script>

<template>
  <div class="admin-app">
    <header class="admin-header"><h1>用語集 管理画面</h1><div><a href="/" @click="!allowLeave() && $event.preventDefault()">用語帳へ</a><template v-if="user"><span>{{ user.name }}</span><button @click="showSearchSettings = !showSearchSettings">検索設定</button><button @click="showSearchLab = !showSearchLab">検索比較</button><button :disabled="saving" @click="showPassword = !showPassword">パスワード変更</button><button :disabled="saving" @click="logout">ログアウト</button></template></div></header>
    <main class="admin-main">
      <p v-if="booting" role="status">ログイン状態を確認しています…</p>
      <p v-if="error" class="admin-error" role="alert">{{ error }}</p>
      <p v-if="notice" class="admin-notice" role="status">{{ notice }}</p>
      <form v-if="!booting && !user" class="admin-login admin-box" @submit.prevent="loginAdmin"><h2>管理者ログイン</h2><label>メールアドレス<input v-model="login.email" type="email" autocomplete="username" required maxlength="255"></label><label>パスワード<input v-model="login.password" type="password" autocomplete="current-password" required maxlength="255"></label><button class="admin-primary" :disabled="authenticating || !csrf">{{ authenticating ? 'ログイン中…' : 'ログイン' }}</button><button v-if="!csrf" type="button" @click="bootstrap">再接続</button></form>
      <template v-if="!booting && user">
        <form v-if="showPassword" class="admin-box admin-password" @submit.prevent="changePassword"><h2>パスワード変更</h2><label>現在のパスワード<input v-model="password.current_password" type="password" autocomplete="current-password" required></label><label>新しいパスワード（英字・数字を含む12文字以上）<input v-model="password.password" type="password" autocomplete="new-password" minlength="12" required></label><label>新しいパスワードの確認<input v-model="password.password_confirmation" type="password" autocomplete="new-password" minlength="12" required></label><button class="admin-primary" :disabled="saving">変更する</button></form>
        <SearchSettingsPanel v-if="showSearchSettings" :api-base="apiBase" :csrf-token="csrf" @session-expired="bootstrap" />
        <SearchLab v-if="showSearchLab" :api-base="apiBase" :csrf-token="csrf" :categories="[...new Set(options.map(term => term.category))]" @select="selectTerm" @session-expired="bootstrap" />
        <div class="admin-workspace">
          <aside class="admin-box admin-list"><div class="admin-list-heading"><h2>用語一覧 <small>{{ total }}件</small></h2><button :disabled="saving" @click="createTerm">新規登録</button></div><form class="admin-filters" @submit.prevent="filterList()"><label>用語名・読み・英語名<input v-model="filters.q" maxlength="100" placeholder="用語を探す"></label><div class="admin-two"><label>校閲<select v-model="filters.review_status"><option value="">すべて</option><option value="draft">未校閲</option><option value="in_review">校閲中</option><option value="approved">校閲済み</option></select></label><label>公開<select v-model="filters.status"><option value="">すべて</option><option value="draft">非公開</option><option value="published">公開</option></select></label></div><button :disabled="loading">絞り込む</button></form><p v-if="loading" role="status">読み込み中…</p><div class="admin-table-wrap" role="region" aria-label="用語一覧表" tabindex="0"><table class="admin-terms-table"><caption class="sr-only">用語名・分野・関連用語数・校閲状態・公開状態</caption><thead><tr><th scope="col">用語名</th><th scope="col">分野</th><th scope="col">関連用語数</th><th scope="col">校閲状態</th><th scope="col">公開状態</th></tr></thead><tbody><tr v-for="term in terms" :key="term.slug" :class="{selected: selected === term.slug}"><th scope="row"><button :disabled="saving" @click="selectTerm(term.slug)">{{ term.name }}</button></th><td>{{ term.category }}</td><td class="admin-count">{{ term.related_terms_count ?? 0 }}件</td><td><span class="admin-status" :class="'review-' + term.review_status">{{ reviewLabels[term.review_status] }}</span></td><td><span class="admin-status" :class="term.status === 'published' ? 'is-published' : 'is-private'">{{ term.status === 'published' ? '公開' : '非公開' }}</span></td></tr><tr v-if="!loading && !terms.length"><td colspan="5" class="admin-no-terms">該当する用語はありません。</td></tr></tbody></table></div><div class="admin-pagination"><button :disabled="page <= 1 || loading" @click="filterList(page - 1)">前へ</button><span>{{ page }} / {{ lastPage }}</span><button :disabled="page >= lastPage || loading" @click="filterList(page + 1)">次へ</button></div></aside>
          <section id="admin-term-editor" class="admin-box admin-editor"><p v-if="!editing" class="admin-placeholder">一覧から用語を選ぶか、「新規登録」を押してください。</p><form v-else @submit.prevent="save"><div class="admin-editor-heading"><h2>{{ selected ? '用語の編集' : '用語の新規登録' }}</h2><span v-if="dirty" class="admin-unsaved">未保存</span><button class="admin-primary" :disabled="saving">{{ saving ? '保存中…' : '保存する' }}</button></div>
            <fieldset :disabled="saving"><legend>基本情報</legend><div class="admin-two"><label>用語名 *<input v-model="form.name" maxlength="255" required @input="changedText"></label><label>読み *<input v-model="form.reading" maxlength="255" required @input="changedText"></label></div><label>識別子 *<input v-model="form.slug" :readonly="!!selected" pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="120" placeholder="例：program-counter" required><small>半角英小文字・数字・ハイフン。登録後は変更できません。</small></label><label>英語・正式名称<input v-model="form.english" maxlength="255" @input="changedText"></label><label>解説 *<textarea v-model="form.description" rows="7" maxlength="10000" required @input="changedText"></textarea></label><div class="admin-two"><label>別名・略語（1行に1つ）<textarea v-model="form.aliases" rows="4" @input="changedText"></textarea></label><label>検索用キーワード（1行に1つ）<textarea v-model="form.keywords" rows="4" @input="changedText"></textarea></label></div></fieldset>
            <fieldset :disabled="saving"><legend>分類</legend><label>表示・検索用の分野 *<input v-model="form.category" list="admin-categories" maxlength="255" required @input="changedText"><datalist id="admin-categories"><option v-for="field in [...new Set(options.map(term => term.category))]" :key="field" :value="field"></option></datalist></label><div v-for="level in (['major', 'middle', 'minor'] as const)" :key="level" class="admin-classification"><label>{{ {major: '大分類', middle: '中分類', minor: '小分類'}[level] }}番号<input v-model.number="form.syllabus[level].number" type="number" min="0" max="999" @input="changedText"></label><label>名称<input v-model="form.syllabus[level].name" maxlength="255" @input="changedText"></label></div><div class="admin-two"><label>項目<input v-model="form.syllabus.item" maxlength="255" @input="changedText"></label><label>グループ<input v-model="form.syllabus.group" maxlength="255" @input="changedText"></label></div><label>出典・原稿メモ<input v-model="form.syllabus.source" maxlength="1000" @input="changedText"></label></fieldset>
            <fieldset :disabled="saving"><legend>関連用語（{{ form.related.length }}件）</legend><p class="admin-help">この用語から参照する用語を選びます。逆方向の関連付けは、相手側の用語で設定します。</p><input v-model="relatedQuery" aria-label="関連用語の候補を絞り込む" placeholder="用語名や分野で絞り込み"><div class="admin-related"><label v-for="term in relatedOptions" :key="term.slug"><input v-model="form.related" type="checkbox" :value="term.slug" @change="changedText"><span>{{ term.name }}<small>{{ term.category }}</small></span></label><p v-if="!relatedOptions.length">候補はありません。</p></div></fieldset>
            <fieldset :disabled="saving"><legend>校閲・公開</legend><p class="admin-help">解説などの内容を変更すると未校閲・非公開に戻ります。内容を確認し、校閲済みにしてから公開してください。</p><div class="admin-two"><label>校閲状態<select v-model="form.review_status" @change="changedReview"><option value="draft">未校閲</option><option value="in_review">校閲中</option><option value="approved">校閲済み</option></select></label><label>公開状態<select v-model="form.status"><option value="draft">非公開</option><option value="published" :disabled="form.review_status !== 'approved'">公開</option></select></label></div><p v-if="reviewedAt" class="admin-help">前回の校閲日時：{{ new Date(reviewedAt).toLocaleString('ja-JP') }}</p></fieldset><button class="admin-primary" :disabled="saving">{{ saving ? '保存中…' : '保存する' }}</button>
          </form></section>
        </div>
      </template>
    </main>
  </div>
</template>

<style src="./admin.css"></style>
