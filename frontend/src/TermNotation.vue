<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ term: {
  name: string
  reading?: string
  english?: string
  aliases?: string[]
  abbreviation_readings?: Record<string, string> | null
} }>()
const abbreviations = computed(() => Object.entries(props.term.abbreviation_readings ?? {}))
const normalize = (value: string) => value.normalize('NFKC').trim().toLowerCase()
const aliases = computed(() => {
  const seen = new Set([normalize(props.term.name), ...abbreviations.value.map(([code]) => normalize(code))])
  return (props.term.aliases ?? []).filter(alias => {
    const key = normalize(alias)
    if (!key || seen.has(key)) return false
    seen.add(key)
    return true
  })
})
</script>

<template>
  <dl class="term-notation" aria-label="用語の読み・表記">
    <div v-if="term.reading" class="notation-item">
      <dt>読み</dt><dd>{{ term.reading }}</dd>
    </div>
    <div v-if="term.english" class="notation-item">
      <dt>英語</dt><dd lang="en">{{ term.english }}</dd>
    </div>
    <div v-if="abbreviations.length" class="notation-item">
      <dt>略称</dt>
      <dd class="abbreviation-list"><span v-for="[code, reading] in abbreviations" :key="code" class="abbreviation-item"><strong>{{ code }}</strong><span v-if="reading">（{{ reading }}）</span></span></dd>
    </div>
    <div v-if="aliases.length" class="notation-item">
      <dt>別名</dt><dd>{{ aliases.join('、') }}</dd>
    </div>
  </dl>
</template>

<style scoped>
.term-notation {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 3px 18px;
  margin: 8px 0 12px;
  font-size: 12px;
  line-height: 1.7;
}
.notation-item {
  display: inline-flex;
  align-items: baseline;
  gap: 6px;
  min-width: 0;
  max-width: 100%;
}
.term-notation dt {
  flex-shrink: 0;
  color: #59667a;
  font-size: 10px;
  font-weight: 700;
}
.term-notation dd { margin: 0; min-width: 0; overflow-wrap: anywhere; color: #34445e; }
.abbreviation-list { display: flex; flex-wrap: wrap; gap: 2px 10px; }
.abbreviation-item { max-width: 100%; }
.abbreviation-item strong { color: #24334b; }
@media (max-width: 600px) {
  .term-notation { gap: 3px 12px; }
}
</style>
