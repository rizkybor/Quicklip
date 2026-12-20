<script setup lang="ts">
import { Download, Crosshair, ImagePlus, AlertTriangle } from 'lucide-vue-next'
// Pembuat thumbnail clip: frame pilihan + teks dengan 5 gaya + efek foto. Dirender worker (JPEG).
const props = defineProps<{
  clip: any
  nowMs: number            // posisi playhead di clip hasil (ms)
  title?: string | null    // judul di draf editor
  beforeGenerate: () => Promise<boolean>  // simpan draf dulu (crop/format ikut dipakai)
}>()
const emit = defineEmits<{ seek: [ms: number]; update: [cover: any]; synced: [introMs: number] }>()
/** Lama thumbnail di awal video (draf editor; diterapkan saat Simpan). 0 = tidak dipasang. */
const intro = defineModel<number>('intro', { default: 0 })
const INTRO_OPTIONS = [{ ms: 40, l: '1 frame' }, { ms: 500, l: '0,5 dtk' }, { ms: 1000, l: '1 dtk' }, { ms: 2000, l: '2 dtk' }]
const canIntro = computed(() => !!props.clip.cover?.url && (props.clip.cover?.settings?.format ?? 'clip') === 'clip' && !busy.value)
const lastIntro = ref(1000)
function toggleIntro() {
  if (intro.value > 0) { lastIntro.value = intro.value; intro.value = 0 } else intro.value = lastIntro.value
}
const { api } = useApi()
const toast = useToast()

const s = props.clip.cover?.settings || {}
const form = reactive({
  at_ms: s.at_ms ?? Math.min(1500, Math.max(0, props.clip.duration_ms - 40)),
  text: (s.text ?? props.title ?? props.clip.hook ?? '') as string,
  style: s.style ?? 'volt',
  effect: s.effect ?? props.clip.crop?.filter ?? 'normal', // default mengikuti filter video
  position: s.position ?? 'bottom',
  format: s.format ?? 'clip',
})
const busy = computed(() => props.clip.cover?.status === 'processing')
const sending = ref(false)

const suggestions = computed(() => [...new Set([props.title, props.clip.hook, ...(props.clip.title_options || []).map((o: any) => o.title)]
  .filter((t): t is string => !!t && t.trim().length > 0).map(t => t.slice(0, 80)))].slice(0, 4))

/** Ukuran sesuai saran YouTube: sisi terpanjang 3840 px. */
const clipSize = computed(() => {
  const w = props.clip.output?.width ?? 1080, h = props.clip.output?.height ?? 1920, k = 3840 / Math.max(w, h)
  return `${Math.floor(w * k / 2) * 2}×${Math.floor(h * k / 2) * 2}`
})
const SHAPE: Record<string, string> = { landscape: 'w-full aspect-video', square: 'w-48 aspect-square' }

function useNow() { form.at_ms = Math.round(props.nowMs) }
function onFrame(e: Event) { form.at_ms = +(e.target as HTMLInputElement).value; emit('seek', form.at_ms) }

async function generate() {
  if (sending.value || busy.value) return
  sending.value = true
  try {
    if (!(await props.beforeGenerate())) return
    const res = await api<any>(`/clips/${props.clip.id}/cover`, { method: 'POST', body: { ...form, text: form.text.trim() } })
    emit('update', res.data.cover)
    poll()
  } catch (e: any) {
    toast.error('Thumbnail gagal dibuat', e.message)
  } finally { sending.value = false }
}

let polling = false
async function poll() {
  if (polling) return
  polling = true
  try {
    for (let i = 0; i < 60 && props.clip.cover?.status === 'processing'; i++) {
      await new Promise(r => setTimeout(r, 1500))
      const fresh = (await api<any>(`/clips/${props.clip.id}`)).data
      const cover = fresh.cover
      emit('update', cover)
      if (cover.status !== 'processing') emit('synced', fresh.cover_intro_ms) // server bisa melepasnya (rasio berubah)
      if (cover.status === 'done') toast.success('Thumbnail siap', 'Unduh lalu pasang saat upload.')
      if (cover.status === 'failed') toast.error('Thumbnail gagal dibuat', cover.error)
    }
  } catch { /* status tetap terlihat; bisa klik ulang */ } finally { polling = false }
}
onMounted(() => { if (busy.value) poll() })
</script>

<template>
  <div class="flex flex-col gap-3">
    <!-- hasil -->
    <div v-if="clip.cover?.url || busy" class="relative self-center rounded-md overflow-hidden border border-line bg-ink-950"
      :class="SHAPE[clip.cover?.settings?.format] ?? 'w-40'" :style="SHAPE[clip.cover?.settings?.format] ? undefined : { aspectRatio: `${clip.output?.width ?? 9} / ${clip.output?.height ?? 16}` }">
      <img v-if="clip.cover?.url" :src="clip.cover.url" alt="Thumbnail clip" class="size-full object-cover" :class="busy ? 'opacity-40' : ''">
      <div v-if="busy" class="absolute inset-0 grid place-items-center text-xs text-white" role="status">
        <span class="flex items-center gap-2"><span class="size-3.5 rounded-full border-2 border-accent border-t-transparent animate-spin" />Membuat…</span>
      </div>
    </div>
    <a v-if="clip.cover?.download_url && !busy" :href="clip.cover.download_url" class="btn btn-sm self-center" download>
      <Download class="size-4" />Unduh thumbnail (JPG)</a>

    <!-- pasang / batalkan di awal video -->
    <div v-if="clip.cover?.url" class="rounded-md border p-2.5 flex flex-col gap-2" :class="intro > 0 ? 'border-accent bg-accent-soft' : 'border-line'">
      <div class="flex items-center justify-between gap-2">
        <span class="text-[13px] font-semibold leading-5">Tampilkan di awal video</span>
        <button type="button" role="switch" :aria-checked="intro > 0" :disabled="!canIntro && intro === 0"
          class="relative h-6 w-11 shrink-0 rounded-full transition-colors disabled:opacity-40" :class="intro > 0 ? 'bg-accent' : 'bg-ink-600'"
          :aria-label="intro > 0 ? 'Batalkan thumbnail di awal video' : 'Pasang thumbnail di awal video'" @click="toggleIntro">
          <span class="absolute top-0.5 size-5 rounded-full bg-white shadow transition-all" :class="intro > 0 ? 'left-[22px]' : 'left-0.5'" />
        </button>
      </div>
      <div v-if="intro > 0" class="grid grid-cols-4 gap-1">
        <button v-for="o in INTRO_OPTIONS" :key="o.ms" type="button" class="h-7 rounded-md border text-[11px] font-semibold"
          :class="intro === o.ms ? 'border-accent bg-accent text-accent-fg' : 'border-line-strong hover:border-muted'" @click="intro = o.ms">{{ o.l }}</button>
      </div>
      <p class="hint text-xs">
        <template v-if="!canIntro && intro === 0">Buat thumbnail dengan ukuran "Sesuai clip" untuk memasangnya di video.</template>
        <template v-else-if="intro > 0">Thumbnail menutupi video di awal; durasi & suara clip tetap. Klik Simpan untuk menerapkan.</template>
        <template v-else>Pasang thumbnail sebagai frame pembuka video, bisa dibatalkan kapan saja.</template>
      </p>
    </div>
    <p v-if="clip.cover?.status === 'failed'" class="hint hint-error text-xs flex gap-1.5"><AlertTriangle class="size-3.5 shrink-0 mt-0.5" />{{ clip.cover.error }}</p>

    <!-- frame -->
    <div class="field">
      <span class="label flex justify-between">Frame <span class="mono text-muted">{{ timecode(form.at_ms) }}</span></span>
      <input type="range" min="0" :max="Math.max(0, clip.duration_ms - 40)" step="40" :value="form.at_ms" class="accent-[var(--accent)]"
        aria-label="Waktu frame thumbnail" @input="onFrame">
      <button type="button" class="btn btn-ghost btn-sm self-start" @click="useNow"><Crosshair class="size-4" />Pakai posisi video sekarang ({{ timecode(nowMs) }})</button>
    </div>

    <!-- teks -->
    <label class="field"><span class="label flex justify-between">Teks <span class="mono text-muted">{{ form.text.length }}/80</span></span>
      <input v-model="form.text" class="input" maxlength="80" placeholder="Kosongkan untuk thumbnail tanpa teks">
    </label>
    <div v-if="suggestions.length" class="flex flex-wrap gap-1.5">
      <button v-for="t in suggestions" :key="t" type="button" class="max-w-full truncate text-left text-xs rounded-full border px-2.5 py-1 hover:border-line-strong"
        :class="form.text === t ? 'border-accent bg-accent-soft' : 'border-line'" :title="t" @click="form.text = t">{{ t }}</button>
    </div>

    <!-- gaya -->
    <div class="field">
      <span class="label">Gaya teks</span>
      <div class="grid grid-cols-5 gap-1.5" role="radiogroup" aria-label="Gaya teks thumbnail">
        <button v-for="st in clip.cover_styles" :key="st.id" type="button" role="radio" :aria-checked="form.style === st.id"
          class="rounded-md border p-1 flex flex-col items-center gap-1 text-[10px] font-semibold"
          :class="form.style === st.id ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'" @click="form.style = st.id">
          <span class="cover-swatch" :data-style="st.id" aria-hidden="true">
            <template v-if="st.id === 'volt'"><i class="sw-volt">GOL</i><i class="sw-volt">TELAT</i></template>
            <template v-else-if="st.id === 'impact'"><i class="sw-impact">GOL</i><i class="sw-impact">TELAT</i></template>
            <template v-else-if="st.id === 'news'"><span class="sw-news"><i>Gol telat</i></span></template>
            <template v-else-if="st.id === 'duo'"><i class="sw-impact">GOL</i><i class="sw-impact sw-accent">TELAT</i></template>
            <template v-else><span class="sw-rule" /><i class="sw-min">Gol telat</i></template>
          </span>
          <span class="truncate max-w-full">{{ st.label }}</span>
        </button>
      </div>
    </div>

    <!-- efek -->
    <div class="field">
      <span class="label">Efek foto</span>
      <div class="grid grid-cols-2 gap-1.5" role="radiogroup" aria-label="Efek foto thumbnail">
        <button v-for="ef in clip.cover_effects" :key="ef.id" type="button" role="radio" :aria-checked="form.effect === ef.id"
          class="rounded-md border p-1 flex items-center gap-1.5 text-[11px] font-semibold"
          :class="form.effect === ef.id ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'" @click="form.effect = ef.id">
          <span class="size-7 shrink-0 rounded-[4px] overflow-hidden bg-ink-800" aria-hidden="true">
            <img v-if="clip.thumbnail_url" :src="clip.thumbnail_url" alt="" class="size-full object-cover" :style="{ filter: colorFilterCss(ef.id) || undefined }">
          </span>{{ ef.label }}
        </button>
      </div>
    </div>

    <div class="field">
      <span class="label">Posisi teks</span>
      <div class="grid grid-cols-3 gap-1.5">
        <button v-for="p in [{ k: 'top', l: 'Atas' }, { k: 'middle', l: 'Tengah' }, { k: 'bottom', l: 'Bawah' }]" :key="p.k" type="button"
          class="h-8 rounded-md border text-[13px] font-semibold disabled:opacity-50" :disabled="!form.text.trim()"
          :class="form.position === p.k ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'" @click="form.position = p.k">{{ p.l }}</button>
      </div>
    </div>
    <div class="field">
      <span class="label">Ukuran</span>
      <select v-model="form.format" class="input">
        <option value="clip">Sesuai clip / Shorts ({{ clipSize }})</option>
        <option value="landscape">Video YouTube 16:9 (3840×2160)</option>
        <option value="square">Podcast 1:1 (2160×2160)</option>
      </select>
    </div>

    <button type="button" class="btn btn-primary" :disabled="sending || busy" @click="generate">
      <ImagePlus class="size-4" />{{ busy ? 'Membuat thumbnail…' : clip.cover?.url ? 'Buat ulang thumbnail' : 'Buat thumbnail' }}
    </button>
    <p class="hint text-xs">
      JPG resolusi 4K sesuai saran YouTube. Bingkai & zoom mengikuti "Tampilan video".<template v-if="clip.source && clip.source_credit"> Kredit sumber ikut tampil di thumbnail.</template>
    </p>
  </div>
</template>

<style scoped>
.cover-swatch {
  position: relative; width: 100%; aspect-ratio: 9 / 13; border-radius: 4px; overflow: hidden;
  display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 1px; padding: 4px 2px 6px;
  background: linear-gradient(180deg, #3d5a2e 0%, #24361b 55%, #0b0e14 100%);
}
.cover-swatch i { font-style: normal; line-height: 1; font-size: 8px; font-weight: 800; }
.sw-volt { background: var(--accent, #C8F542); color: #0b0e14; padding: 1px 3px; border-radius: 2px; }
.sw-impact { color: #fff; letter-spacing: .02em; text-shadow: 0 0 1px #000, 1px 1px 0 #000, -1px -1px 0 #000, 1px -1px 0 #000, -1px 1px 0 #000; }
.sw-accent { color: var(--accent, #C8F542); }
.sw-news { align-self: stretch; background: rgb(11 14 20 / .8); border-left: 2px solid var(--accent, #C8F542); padding: 3px 3px; }
.sw-news i { color: #fff; font-size: 7px; }
.sw-rule { align-self: flex-start; margin-left: 3px; width: 8px; height: 1.5px; background: var(--accent, #C8F542); }
.sw-min { align-self: flex-start; margin-left: 3px; color: #fff; font-weight: 500 !important; font-size: 7px !important; }
.cover-swatch[data-style="impact"], .cover-swatch[data-style="duo"] { justify-content: center; }
</style>
