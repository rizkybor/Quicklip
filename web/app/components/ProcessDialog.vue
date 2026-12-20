<script setup lang="ts">
import { X } from 'lucide-vue-next'
const props = defineProps<{ video: any }>()
const emit = defineEmits<{ close: []; started: [job: any] }>()
const { api } = useApi()
const { workspace, refreshWorkspace } = useSession()
const toast = useToast()
// Tebakan awal dari judul; kreator tetap bisa mengganti.
const FOOTBALL = /\b(vs\.?|v\.?|fc|united|liga|league|cup|piala|match|pertandingan|sepak ?bola|football|soccer|derby|highlights?|copa|serie a|premier|laliga|bundesliga|ligue)\b/i
const form = reactive({
  duration: FOOTBALL.test(props.video.title || '') ? '15-30' : '30-60',
  max_clips: 8, caption_template: 'bold_pop', prompt: '',
  content_type: FOOTBALL.test(props.video.title || '') ? 'sports' : 'talk',
  language: 'auto',
  translate_to: 'id' as string | null,
  analysis: 'ai' as 'ai' | 'local' | 'manual',
  transcribe: true,
})
const METHODS = [
  { value: 'ai', label: 'Otomatis + AI', hint: 'Claude membaca komentar/obrolan. Paling akurat.' },
  { value: 'local', label: 'Otomatis tanpa AI', hint: 'Lokal: Whisper + analisis audio & kata kunci.' },
  { value: 'manual', label: 'Manual', hint: 'Kamu pilih sendiri titik mulai & akhir clip.' },
] as const
const manual = computed(() => form.analysis === 'manual')
const CONTENT_TYPES = [
  { value: 'talk', label: 'Obrolan / podcast', hint: 'Dipotong per kalimat utuh' },
  { value: 'sports', label: 'Pertandingan sepak bola', hint: 'Gol, penyelamatan & peluang dari sorak penonton dan komentator' },
]
const busy = ref(false)
const canPrompt = computed(() => !!workspace.value?.plan.features.prompt_clipping)
const enough = computed(() => (workspace.value?.credit_balance ?? 0) >= props.video.credit_cost)

async function start() {
  busy.value = true
  try {
    const body: any = { ...form, prompt: form.prompt || null }
    if (manual.value) { delete body.duration; delete body.max_clips; delete body.prompt; body.translate_to = null }
    const res = await api<any>(`/videos/${props.video.id}/process`, { method: 'POST', body })
    await refreshWorkspace()
    toast.info(manual.value ? 'Menyiapkan video' : 'Analisis dimulai',
      manual.value ? 'Setelah siap, klik "Buat clip manual" di halaman video.'
        : `${props.video.credit_cost} kredit dipakai. Kredit dikembalikan otomatis kalau proses gagal.`)
    emit('started', res.data)
  } catch (e: any) {
    toast.error('Tidak bisa memulai', e.message)
  } finally { busy.value = false }
}
const DURATIONS = [{ k: '15-30', l: '15–30 dtk' }, { k: '30-60', l: '30–60 dtk' }, { k: '60-90', l: '60–90 dtk' }, { k: '90-180', l: '1:30–3:00' }]
</script>

<template>
  <div class="fixed inset-0 z-40 bg-ink-950/60 grid items-end sm:place-items-center sm:p-4" @click.self="emit('close')" @keydown.esc="emit('close')">
    <div class="card w-full max-w-[480px] p-5 sm:p-6 flex flex-col gap-5 max-h-[92dvh] overflow-y-auto !rounded-b-none sm:!rounded-lg pb-[calc(20px+env(safe-area-inset-bottom))] sm:pb-6" style="box-shadow: var(--shadow-overlay)" role="dialog" aria-modal="true" aria-labelledby="pd-title">
      <div class="flex items-start gap-3">
        <div class="flex-1 min-w-0">
          <h2 id="pd-title" class="text-xl font-semibold leading-7">Proses video</h2>
          <p class="hint truncate">{{ video.title }} · {{ duration(video.duration_sec) }}</p>
        </div>
        <button class="btn btn-ghost btn-sm !px-2" aria-label="Tutup" @click="emit('close')"><X /></button>
      </div>

      <fieldset class="field">
        <legend class="label mb-1.5">Cara memilih momen</legend>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
          <label v-for="m in METHODS" :key="m.value"
            class="rounded-md border p-2.5 cursor-pointer transition-colors flex flex-col gap-0.5"
            :class="form.analysis === m.value ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'">
            <input v-model="form.analysis" type="radio" :value="m.value" class="sr-only">
            <span class="text-[13px] font-semibold">{{ m.label }}</span>
            <span class="hint text-xs leading-4">{{ m.hint }}</span>
          </label>
        </div>
      </fieldset>
      <label v-if="manual" class="flex items-start gap-2 text-[13px] -mt-2">
        <input v-model="form.transcribe" type="checkbox" class="accent-[var(--accent)] size-4 mt-0.5">
        <span>Buat caption otomatis dari suara
          <span class="hint text-xs block">Whisper berjalan lokal di server, tanpa layanan AI luar. Matikan kalau clip tidak butuh caption.</span></span>
      </label>

      <fieldset class="field">
        <legend class="label mb-1.5">Jenis konten</legend>
        <div class="grid grid-cols-2 gap-2">
          <label v-for="t in CONTENT_TYPES" :key="t.value"
            class="rounded-md border p-3 cursor-pointer transition-colors flex flex-col gap-0.5"
            :class="form.content_type === t.value ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'">
            <input v-model="form.content_type" type="radio" :value="t.value" class="sr-only">
            <span class="text-sm font-semibold">{{ t.label }}</span>
            <span class="hidden sm:block hint text-xs">{{ t.hint }}</span>
          </label>
        </div>
        <p v-if="form.content_type === 'sports'" class="hint text-xs mt-1.5">
          Clip memakai bingkai seluruh lapangan dengan latar blur. Pelacakan bola belum ada, jadi atur ulang posisinya di editor bila perlu.
        </p>
      </fieldset>

      <label class="field">
        <span class="label">Bahasa di video</span>
        <select v-model="form.language" class="input">
          <option value="auto">Deteksi otomatis</option>
          <option value="id">Bahasa Indonesia</option>
          <option value="en">Bahasa Inggris</option>
        </select>
      </label>
      <label v-if="form.language !== 'id' && !manual" class="flex items-start gap-2 text-[13px] -mt-2">
        <input type="checkbox" class="accent-[var(--accent)] size-4 mt-0.5" :checked="form.translate_to === 'id'"
          @change="(e: any) => form.translate_to = e.target.checked ? 'id' : null">
        <span>Terjemahkan caption ke Bahasa Indonesia bila videonya berbahasa lain
          <span class="hint text-xs block">Untuk clip terbaik saja. Kandidat lain bisa diterjemahkan dari editor.</span></span>
      </label>

      <template v-if="!manual">
      <fieldset class="field">
        <legend class="label mb-1.5">Durasi target clip</legend>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
          <label v-for="d in DURATIONS" :key="d.k"
            class="h-10 rounded-md border grid place-items-center text-sm font-semibold cursor-pointer transition-colors"
            :class="form.duration === d.k ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'">
            <input v-model="form.duration" type="radio" :value="d.k" class="sr-only">{{ d.l }}
          </label>
        </div>
        <span class="hint text-xs mt-1">Setiap clip maksimal 3 menit (batas YouTube Shorts).</span>
      </fieldset>

      <div class="grid grid-cols-2 gap-3">
        <label class="field"><span class="label">Jumlah clip maks</span>
          <input v-model.number="form.max_clips" class="input" type="number" min="1" max="20"></label>
        <label class="field"><span class="label">Template caption</span>
          <select v-model="form.caption_template" class="input">
            <option v-for="(l, k) in TEMPLATE_LABELS" :key="k" :value="k">{{ l }}</option>
          </select></label>
      </div>

      <label class="field">
        <span class="label">Cari topik tertentu <span class="text-muted font-normal">(opsional)</span></span>
        <input v-model="form.prompt" class="input" :disabled="!canPrompt" maxlength="300"
          :placeholder="!canPrompt ? 'Tersedia mulai plan Pro' : form.content_type === 'sports' ? 'mis. hanya gol dan penyelamatan kiper' : 'mis. momen saat bintang tamu bahas investasi'">
      </label>
      </template>

      <div class="rounded-md bg-surface-muted border border-line p-3 flex justify-between text-[13px]">
        <span class="text-muted">{{ manual ? 'Biaya persiapan' : 'Biaya analisis' }}</span>
        <span><b class="mono">{{ video.credit_cost }} kredit</b> <span class="text-muted">dari {{ workspace?.credit_balance }}</span></span>
      </div>
      <p v-if="!enough" class="hint hint-error">Kredit tidak cukup. <NuxtLink to="/app/settings#billing" class="underline">Upgrade atau top-up</NuxtLink>.</p>

      <div class="grid grid-cols-2 sm:flex sm:justify-end gap-2">
        <button class="btn btn-ghost" @click="emit('close')">Batal</button>
        <button class="btn btn-primary" :disabled="busy || !enough" @click="start">{{ busy ? 'Memulai…' : 'Proses video' }}</button>
      </div>
    </div>
  </div>
</template>
