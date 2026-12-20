<script setup lang="ts">
/** Preview caption live di editor (HTML di atas <video>), meniru template render worker. */
const props = defineProps<{ words: any[]; timeMs: number; template: string; styleOpts: Record<string, any>; activeColor?: string }>()

const maxWords: Record<string, number> = { bold_pop: 3, clean: 6, karaoke: 5, highlight: 3, minimal: 7 }

const chunks = computed(() => {
  const out: any[][] = []
  let cur: any[] = []
  const max = maxWords[props.template] ?? 3
  props.words.forEach((w, i) => {
    cur.push(w)
    const next = props.words[i + 1]
    if (!next || cur.length >= max || /[.?!]$/.test(w.w) || next.s - w.e > 600) { out.push(cur); cur = [] }
  })
  return out
})

const current = computed(() => {
  const t = props.timeMs
  const chunk = chunks.value.find(c => t >= c[0].s && t <= c[c.length - 1].e + 80)
  if (!chunk) return null
  let active = -1
  chunk.forEach((w, i) => { if (t >= w.s) active = i })
  return { chunk, active }
})

const font = computed(() => ({
  bold_pop: "800 1em 'Plus Jakarta Sans'", clean: "600 .72em 'Plus Jakarta Sans'", karaoke: "800 .87em Montserrat",
  highlight: "400 .9em 'Archivo Black'", minimal: "500 .6em Inter",
} as Record<string, string>)[props.template])

const top = computed(() => ({ top: '24%', middle: '50%', bottom: '70%' } as Record<string, string>)[props.styleOpts?.position || 'bottom'])
const accent = computed(() => props.activeColor || '#C8F542')
</script>

<template>
  <div class="absolute inset-x-[7%] -translate-y-1/2 text-center pointer-events-none select-none"
    :style="{ top, fontSize: 'calc(var(--stage-w) * 0.078)', lineHeight: 1.22 }">
    <div v-if="current" class="inline" :class="template === 'clean' ? 'inline-block rounded-[.4em] px-[.45em] py-[.2em] bg-ink-900/70' : ''"
      :style="{ font }">
      <template v-for="(w, i) in current.chunk" :key="w.i">
        <span :class="['cap-word', template]"
          :data-active="i === current.active || undefined"
          :data-spoken="i <= current.active || undefined"
          :style="{ '--active': accent }">{{ styleOpts?.uppercase ? w.w.toUpperCase() : w.w }}</span>{{ ' ' }}
      </template>
    </div>
  </div>
</template>

<style scoped>
.cap-word { color: #fff; display: inline-block; }
.bold_pop, .karaoke, .highlight { -webkit-text-stroke: .1em #000; paint-order: stroke fill; }
.bold_pop[data-active] { color: var(--active); transform: scale(1.08); }
.clean[data-active] { color: var(--active); }
.karaoke { color: #9aa3b2; -webkit-text-stroke-width: .08em; }
.karaoke[data-spoken] { color: #fff; }
.highlight[data-active] { background: var(--active); color: #0b0e14; -webkit-text-stroke: 0; border-radius: .16em; padding: 0 .14em; }
.minimal { text-shadow: 0 .04em .06em rgb(0 0 0 / .55); }
</style>
