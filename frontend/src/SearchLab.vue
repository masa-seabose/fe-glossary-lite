<script setup lang="ts">
import { ref } from 'vue'
const props = defineProps<{apiBase: string; csrfToken: string; categories: string[]}>()
const emit = defineEmits<{select: [slug: string]; sessionExpired: []}>()
interface Hit {slug: string; name: string; description: string; match: string; sources: string[]; source_scores: Record<string, number>}
interface Result {mode: string; warning: string | null; data: Hit[]; engines: Record<string, {status: string; count?: number}>}
const query = ref('')
const category = ref('')
const busy = ref(false)
const error = ref('')
const comparison = ref<{baseline: Result; triple: Result; scope: string} | null>(null)
const sources: Record<string, string> = {ruri: 'Ruri', bm25: 'BM25', softmatcha2: 'SoftMatcha 2', exact: '完全一致', keyword: 'キーワード', semantic: '意味検索'}
async function compare() {
  if (busy.value || !query.value.trim()) return
  busy.value = true; error.value = ''; comparison.value = null
  try {
    const response = await fetch(`${props.apiBase}/search-comparison`, {method: 'POST', credentials: 'same-origin', signal: AbortSignal.timeout(60000), headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrfToken}, body: JSON.stringify({query: query.value.trim(), category: category.value || null})})
    const data = await response.json()
    if (response.status === 401) emit('sessionExpired')
    if (!response.ok) throw new Error(data.message || '比較できませんでした。サービスの起動状態を確認してください。')
    comparison.value = data
  } catch (e) { error.value = e instanceof Error ? e.message : '比較できませんでした。' }
  finally { busy.value = false }
}
</script>

<template>
  <section class="admin-box search-lab">
    <h2>検索方式の比較</h2>
    <p class="admin-help">従来のキーワード＋Ruriと、Ruri＋BM25＋SoftMatcha 2を比較します。非公開の原稿も対象です。用語名が完全一致した場合は、両方式ともその用語だけを表示します。</p>
    <form class="lab-form" @submit.prevent="compare"><label>質問・フレーズ<textarea v-model="query" rows="2" maxlength="500" placeholder="例：次に実行する命令のアドレス" required></textarea></label><label>分野<select v-model="category"><option value="">すべて</option><option v-for="field in categories" :key="field" :value="field">{{ field }}</option></select></label><button class="admin-primary" :disabled="busy">{{ busy ? '比較中…' : '比較する' }}</button></form>
    <p v-if="busy" role="status">初回はモデル・索引の準備に時間がかかることがあります。</p><p v-if="error" class="admin-error" role="alert">{{ error }}</p>
    <div v-if="comparison" class="lab-results"><section v-for="key in (['baseline', 'triple'] as const)" :key="key"><h3>{{ key === 'baseline' ? '従来方式' : '3方式の統合' }} <small>{{ comparison[key].data.length }}件</small></h3><p v-if="comparison[key].data[0]?.match === 'exact'" class="admin-help">完全一致のため、近似検索を省略しました。</p><div class="lab-engines"><span v-for="(info, source) in comparison[key].engines" :key="source" :class="{unavailable: info.status !== 'ok'}">{{ sources[source] ?? source }}：{{ info.status === 'ok' ? '稼働' : '利用不可' }}{{ info.count === undefined ? '' : ` (${info.count}件)` }}</span></div><p v-if="comparison[key].warning" class="admin-error">{{ comparison[key].warning }}</p><ol><li v-for="hit in comparison[key].data" :key="hit.slug"><button @click="emit('select', hit.slug)">{{ hit.name }}</button><p>{{ hit.description }}</p><div class="lab-sources"><span v-for="source in hit.sources" :key="source">{{ sources[source] ?? source }}{{ hit.source_scores[source] === undefined ? '' : ` ${hit.source_scores[source].toFixed(3)}` }}</span></div></li></ol><p v-if="!comparison[key].data.length" class="admin-help">該当する候補はありません。</p></section></div>
    <p v-if="comparison" class="admin-help">スコアは方式ごとに尺度が異なります。統合にはスコアの単純加算ではなく順位を使います。表示順が正しいか原稿と照合してください。</p>
  </section>
</template>

<style>
.search-lab{margin-bottom:24px}.admin-app .lab-form{display:grid;grid-template-columns:2fr 1fr auto;gap:14px;align-items:end}.lab-form label{margin-bottom:0}.lab-form>button{height:42px;margin-bottom:14px}.lab-results{display:grid;grid-template-columns:1fr 1fr;gap:22px;margin-top:25px}.lab-results>section{border:1px solid #dce5d5;border-radius:8px;padding:18px;min-width:0}.lab-results h3{margin:0 0 12px;font-size:15px}.lab-results ol{padding-left:22px}.lab-results li{padding:12px 0;border-bottom:1px solid #e6ecdf}.lab-results li>button{font-weight:600;color:#27584b}.lab-results li>p{font-size:12px;line-height:1.8}.lab-engines,.lab-sources{display:flex;gap:5px;flex-wrap:wrap}.lab-engines span,.lab-sources span{font-size:10px;padding:3px 7px;background:#edf4e7;border-radius:4px;color:#426535}.lab-engines span.unavailable{background:#fff0e8;color:#a45136}@media(max-width:850px){.admin-app .lab-form,.lab-results{grid-template-columns:1fr}.lab-form>button{margin:0}}
</style>
