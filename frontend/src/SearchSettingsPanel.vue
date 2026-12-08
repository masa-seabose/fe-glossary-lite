<script setup lang="ts">
import { onMounted, ref } from 'vue'
const props = defineProps<{apiBase: string; csrfToken: string}>()
const emit = defineEmits<{sessionExpired: []}>()
interface Settings {strategy: 'baseline' | 'triple'; saved: boolean; updated_at: string | null}
const selected = ref<'baseline' | 'triple'>('baseline')
const current = ref<Settings | null>(null)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const notice = ref('')
const names = {baseline: '従来方式', triple: '3方式統合'}
async function request(method = 'GET') {
  const response = await fetch(`${props.apiBase}/search-settings`, {method, credentials: 'same-origin', signal: AbortSignal.timeout(10000), headers: {Accept: 'application/json', ...(method === 'PUT' ? {'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrfToken} : {})}, body: method === 'PUT' ? JSON.stringify({strategy: selected.value}) : undefined})
  const payload = await response.json()
  if (response.status === 401) emit('sessionExpired')
  if (!response.ok) throw new Error(response.status === 419 ? 'ログイン情報の有効期限が切れました。再読み込みしてください。' : payload.message || '設定を保存できませんでした。')
  current.value = payload.data
  selected.value = payload.data.strategy
}
async function load() {
  loading.value = true; error.value = ''
  try { await request() } catch (e) { error.value = e instanceof Error ? e.message : '設定を取得できませんでした。' }
  finally { loading.value = false }
}
async function save() {
  if (saving.value) return
  saving.value = true; error.value = ''; notice.value = ''
  try { await request('PUT'); notice.value = '保存しました。次の検索から、すべての利用者に反映されます。' }
  catch (e) { error.value = e instanceof Error ? e.message : '設定を保存できませんでした。' }
  finally { saving.value = false }
}
onMounted(load)
</script>

<template>
  <section class="admin-box search-settings">
    <h2>検索設定</h2>
    <p class="admin-help">用語帳全体で使用する検索方式を選びます。保存後にサーバーを再起動する必要はありません。完全一致した用語だけを表示する動作と、公開済み用語だけを対象にする条件は共通です。</p>
    <p v-if="loading" role="status">設定を読み込んでいます…</p>
    <p v-if="error" class="admin-error" role="alert">{{ error }} <button v-if="!current" @click="load">再読み込み</button></p>
    <p v-if="notice" class="admin-notice" role="status">{{ notice }}</p>
    <form v-if="current && !loading" @submit.prevent="save">
      <fieldset :disabled="saving"><legend>使用する検索方式</legend>
        <label class="strategy-option"><input v-model="selected" type="radio" name="strategy" value="baseline"><span><strong>{{ names.baseline }}</strong><small>用語の一致と、文章全体の意味の近さで探します。</small></span></label>
        <label class="strategy-option"><input v-model="selected" type="radio" name="strategy" value="triple"><span><strong>{{ names.triple }}</strong><small>意味・単語の一致・フレーズの近さを組み合わせ、順位を統合します。</small></span></label>
      </fieldset>
      <p class="admin-help">現在：{{ names[current.strategy] }}<br>3方式統合にはSoftMatcha 2サービスの起動が必要です。設定の保存だけではサービスを導入・起動しません。停止時は利用可能な方式へ切り替え、検索画面に通知します。</p>
      <button class="admin-primary" :disabled="saving || (selected === current.strategy && current.saved)">{{ saving ? '保存中…' : '検索設定を保存' }}</button>
    </form>
  </section>
</template>

<style>
.search-settings{margin-bottom:24px}.admin-app .strategy-option{display:flex;flex-direction:row;align-items:flex-start;gap:12px;padding:14px;border:1px solid #dae4d2;border-radius:8px;margin:10px 0}.admin-app .strategy-option input{width:18px;height:18px;margin-top:3px;accent-color:#27584b;flex-shrink:0}.strategy-option small{display:block;margin-top:5px}.strategy-option strong{font-size:13px}
</style>
