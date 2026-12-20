<script setup lang="ts">
import { Compass, Sparkles, Cpu, Users, Lightbulb } from 'lucide-vue-next'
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
const CHIP = 'inline-flex items-center h-7 px-2.5 rounded-full text-xs font-medium bg-surface-muted border border-line'
</script>

<template>
  <section class="card p-4 lg:p-5 flex flex-col gap-4" aria-labelledby="niche-title">
    <header class="flex flex-col sm:flex-row sm:items-start gap-3">
      <div class="flex-1 min-w-0">
        <h2 id="niche-title" class="font-semibold flex items-center gap-2"><Compass class="size-4 text-accent" />Niche & referensi judul</h2>
        <p v-if="!n && !pending" class="hint text-[13px] mt-1">Temukan niche yang paling menjanjikan untuk video ini. Hasilnya dipakai sebagai referensi judul, kata kunci, dan hashtag di setiap clip.</p>
        <p v-else-if="n" class="hint text-xs mt-1">{{ n.source === 'ai' ? 'Dianalisis AI' : 'Dianalisis tanpa AI' }}<template v-if="n.generated_at"> · {{ new Date(n.generated_at).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) }}</template></p>
      </div>
      <div class="grid grid-cols-2 sm:flex gap-2 shrink-0">
        <button class="btn btn-sm" :class="n ? '' : 'btn-primary'" :disabled="busy || pending" @click="start('ai')"><Sparkles />{{ n ? 'Ulang dengan AI' : 'Cari dengan AI' }}</button>
        <button class="btn btn-ghost btn-sm" :disabled="busy || pending" @click="start('local')"><Cpu />Tanpa AI</button>
      </div>
    </header>

    <p v-if="pending" class="hint text-[13px] flex items-center gap-2" role="status">
      <span class="size-3.5 rounded-full border-2 border-accent border-t-transparent animate-spin" />Membaca judul, transkrip, dan clip untuk mencari niche…
    </p>
    <p v-if="video.niche_status === 'failed'" class="hint hint-error text-[13px]" role="alert">{{ video.niche_error }}</p>

    <div v-if="n" class="grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-4 lg:gap-6">
      <div class="flex flex-col gap-3">
        <div>
          <p class="text-[22px] leading-7 font-semibold">{{ n.niche }}</p>
          <p v-if="n.sub_niche" class="text-muted text-sm">{{ n.sub_niche }}</p>
        </div>
        <p v-if="n.audience" class="text-[13px] leading-5 flex gap-2"><Users class="size-4 shrink-0 mt-0.5 text-muted" />{{ n.audience }}</p>
        <p v-if="n.why" class="text-[13px] leading-5 flex gap-2"><Lightbulb class="size-4 shrink-0 mt-0.5 text-muted" />{{ n.why }}</p>
        <div v-if="n.keywords?.length" class="flex flex-col gap-1.5">
          <span class="eyebrow">Kata kunci</span>
          <div class="flex flex-wrap gap-1.5"><span v-for="k in n.keywords" :key="k" :class="CHIP">{{ k }}</span></div>
        </div>
        <div v-if="n.hashtags?.length" class="flex flex-col gap-1.5">
          <span class="eyebrow">Hashtag</span>
          <div class="flex flex-wrap gap-1.5"><span v-for="k in n.hashtags" :key="k" :class="CHIP" class="mono">{{ k }}</span></div>
        </div>
      </div>
      <div v-if="n.title_formulas?.length" class="flex flex-col gap-1.5">
        <span class="eyebrow">Pola judul yang lazim di niche ini</span>
        <ul class="flex flex-col gap-1.5">
          <li v-for="f in n.title_formulas" :key="f.pattern" class="rounded-md bg-surface-muted px-3 py-2">
            <span class="mono text-[11px] text-muted block">{{ f.pattern }}</span>
            <span class="text-[13px]">{{ f.example }}</span>
          </li>
        </ul>
        <p class="hint text-xs">Referensi judul per clip muncul di editor dan saat publish.</p>
      </div>
    </div>
  </section>
</template>
