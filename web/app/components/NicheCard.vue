<script setup lang="ts">
import { Compass, Sparkles, Cpu, Users, Lightbulb, ChevronDown } from 'lucide-vue-next'
const props = defineProps<{ video: any }>()
const emit = defineEmits<{ changed: [] }>()
const { api } = useApi()
const toast = useToast()
const busy = ref(false)
const n = computed(() => props.video.niche)
const pending = computed(() => props.video.niche_status === 'pending')

async function start(mode: 'ai' | 'local') {
  busy.value = true
  try {
    await api(`/videos/${props.video.id}/niche`, { method: 'POST', body: { mode } })
    emit('changed')
  } catch (e: any) { toast.error('Tidak bisa memulai analisis', e.message) } finally { busy.value = false }
}
const CHIP = 'inline-flex items-center h-6 px-2 rounded-full text-[11px] font-medium bg-surface-muted border border-line whitespace-nowrap'
// Ringkas secara default; detail (audiens, alasan, semua pola judul) dibuka bila perlu.
const open = ref(false)
const COLLAPSED_TAGS = 8
const tags = computed(() => [...(n.value?.keywords ?? []).map((k: string) => ({ k, mono: false })), ...(n.value?.hashtags ?? []).map((k: string) => ({ k, mono: true }))])
const shownTags = computed(() => (open.value ? tags.value : tags.value.slice(0, COLLAPSED_TAGS)))
const formulas = computed(() => (open.value ? n.value?.title_formulas ?? [] : (n.value?.title_formulas ?? []).slice(0, 2)))
const hasMore = computed(() => !!(n.value?.audience || n.value?.why || tags.value.length > COLLAPSED_TAGS || (n.value?.title_formulas?.length ?? 0) > 2))
</script>

<template>
  <section class="card p-4 flex flex-col gap-3" aria-labelledby="niche-title">
    <header class="flex flex-wrap items-center gap-x-3 gap-y-2">
      <h2 id="niche-title" class="font-semibold text-sm flex items-center gap-1.5 shrink-0"><Compass class="size-4 text-accent" />Niche</h2>
      <p v-if="n" class="min-w-0 flex-1 flex items-baseline gap-2">
        <span class="font-semibold truncate">{{ n.niche }}</span>
        <span v-if="n.sub_niche" class="hint text-[13px] truncate hidden sm:inline" :title="n.sub_niche">{{ n.sub_niche }}</span>
      </p>
      <p v-else-if="!pending" class="hint text-[13px] min-w-0 flex-1">Cari niche video ini untuk referensi judul, kata kunci, dan hashtag di setiap clip.</p>
      <span v-else class="flex-1" />
      <div class="flex items-center gap-1 shrink-0 w-full sm:w-auto sm:ml-auto -ml-2 sm:ml-0">
        <span v-if="n" class="hint text-[11px] mr-1 hidden md:inline" :title="n.generated_at ? new Date(n.generated_at).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : undefined">{{ n.source === 'ai' ? 'AI' : 'Tanpa AI' }}</span>
        <button class="btn btn-sm" :class="n ? 'btn-ghost' : 'btn-primary'" :disabled="busy || pending" @click="start('ai')"><Sparkles />{{ n ? 'Ulang AI' : 'Cari dengan AI' }}</button>
        <button class="btn btn-ghost btn-sm" :disabled="busy || pending" @click="start('local')"><Cpu />Tanpa AI</button>
        <button v-if="n && hasMore" class="btn btn-ghost btn-sm" :aria-expanded="open" aria-controls="niche-body" @click="open = !open">
          {{ open ? 'Ringkas' : 'Detail' }}<ChevronDown class="transition-transform" :class="open ? 'rotate-180' : ''" />
        </button>
      </div>
    </header>

    <p v-if="pending" class="hint text-[13px] flex items-center gap-2" role="status">
      <span class="size-3.5 rounded-full border-2 border-accent border-t-transparent animate-spin" />Membaca judul, transkrip, dan clip untuk mencari niche…
    </p>
    <p v-if="video.niche_status === 'failed'" class="hint hint-error text-[13px]" role="alert">{{ video.niche_error }}</p>

    <div v-if="n" id="niche-body" class="flex flex-col gap-3">
      <p v-if="n.sub_niche" class="hint text-[13px] sm:hidden -mt-1">{{ n.sub_niche }}</p>
      <div v-if="tags.length" class="flex gap-1 -mx-4 px-4 sm:mx-0 sm:px-0" :class="open ? 'flex-wrap' : 'overflow-x-auto no-scrollbar sm:flex-wrap'" aria-label="Kata kunci dan hashtag">
        <span v-for="t in shownTags" :key="t.k" :class="[CHIP, t.mono ? 'mono' : '']">{{ t.k }}</span>
        <button v-if="!open && tags.length > COLLAPSED_TAGS" :class="CHIP" class="text-muted hover:text-fg" @click="open = true">+{{ tags.length - COLLAPSED_TAGS }}</button>
      </div>

      <div v-if="open && (n.audience || n.why)" class="grid sm:grid-cols-2 gap-x-6 gap-y-2">
        <p v-if="n.audience" class="text-[13px] leading-5 flex gap-2"><Users class="size-4 shrink-0 mt-0.5 text-muted" />{{ n.audience }}</p>
        <p v-if="n.why" class="text-[13px] leading-5 flex gap-2"><Lightbulb class="size-4 shrink-0 mt-0.5 text-muted" />{{ n.why }}</p>
      </div>

      <div v-if="formulas.length" class="flex flex-col gap-1">
        <span class="eyebrow">Contoh judul</span>
        <ul class="grid lg:grid-cols-2 gap-1">
          <li v-for="f in formulas" :key="f.pattern" class="rounded-md bg-surface-muted px-2.5 py-1.5 min-w-0" :title="f.pattern">
            <span class="text-[13px] block truncate">{{ f.example }}</span>
            <span v-if="open" class="mono text-[11px] text-muted block truncate">{{ f.pattern }}</span>
          </li>
        </ul>
      </div>
    </div>
  </section>
</template>
