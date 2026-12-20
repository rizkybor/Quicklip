<script setup lang="ts">
import { X, Play, Pause, Flag, FlagOff, Repeat } from 'lucide-vue-next'
// Clip manual: kreator menandai titik mulai & akhir sendiri di video proxy, lalu lanjut ke editor.
// Timeline "zoom" di sekitar titik Mulai memberi panduan durasi (15/30/45/60 dtk …) untuk memilih Akhir.
/**
 * `pick` = mode "tambah potongan" untuk clip gabungan: tidak membuat clip baru, tapi mengembalikan
 * rentang terpilih lewat event `picked`. `maxMs` = sisa durasi yang masih boleh dipakai.
 */
const props = defineProps<{ video: any, pick?: { maxMs: number, excludeClipId?: string, used?: { start_ms: number, end_ms: number }[], initial?: { start_ms: number, end_ms: number } } }>()
const emit = defineEmits<{ close: [], picked: [seg: { start_ms: number, end_ms: number }] }>()
const { api } = useApi()
const toast = useToast()
const player = ref<HTMLVideoElement>()
const zoomBar = ref<HTMLElement>()
const now = ref(0)
const playing = ref(false)
const totalMs = computed(() => (props.video.duration_sec || 0) * 1000)
// Mode edit potongan: mulai dari rentang potongan yang sedang diedit.
const initial = props.pick?.initial
const start = ref(initial?.start_ms ?? 0)
const end = ref(initial?.end_ms ?? Math.min(props.pick ? Math.max(1000, Math.min(30000, props.pick.maxMs)) : 30000, totalMs.value))
const startMarked = ref(!!initial)
const busy = ref(false)
let stopAt: number | null = null

const MIN = props.pick ? 1000 : 5000
const MAX = props.pick ? Math.max(0, props.pick.maxMs) : 180000
const PRESETS = [15, 30, 45, 60, 90]
const MARKS = [15, 30, 45, 60, 90, 120, 180]

const length = computed(() => end.value - start.value)
const error = computed(() => length.value < MIN ? `Minimal ${MIN / 1000} detik.` : length.value > MAX
  ? (props.pick ? `Sisa durasi clip tinggal ${timecode(MAX)} (maks 3 menit total).` : 'Maksimal 3 menit.') : '')
const zone = computed(() => error.value ? 'bad' : length.value <= 60000 && length.value >= 15000 ? 'ideal' : 'ok')
const zoneText = computed(() => ({
  bad: error.value,
  ideal: 'Pas untuk Shorts (15–60 dtk)',
  ok: length.value < 15000 ? 'Pendek: cocok untuk satu momen cepat' : 'Lebih dari 60 dtk: pastikan tetap padat',
}[zone.value]))

// ───── timeline zoom: dari 5 dtk sebelum Mulai sampai lewat Akhir (maks Mulai + 3 menit) ─────
const winFrom = computed(() => Math.max(0, start.value - 5000))
const winTo = computed(() => Math.min(totalMs.value, Math.max(start.value + 75000, Math.min(end.value + 15000, start.value + MAX + 5000))))
const zp = (ms: number) => ((Math.min(Math.max(ms, winFrom.value), winTo.value) - winFrom.value) / Math.max(1, winTo.value - winFrom.value)) * 100
const marks = computed(() => MARKS.map(s => ({ s, ms: start.value + s * 1000 })).filter(m => m.ms <= winTo.value && m.ms <= totalMs.value))

/** Panduan live: posisi playhead relatif ke Mulai dan jarak ke penanda berikutnya. */
const guide = computed(() => {
  const rel = now.value - start.value
  if (rel < 0) return { rel, text: `${timecode(-rel)} sebelum Mulai` }
  const next = MARKS.find(s => s * 1000 > rel)
  return { rel, text: next ? `Posisi +${timecode(rel)} dari Mulai · ${Math.ceil((next * 1000 - rel) / 1000)} dtk lagi ke ${timecode(next * 1000)}` : `Posisi +${timecode(rel)} dari Mulai` }
})

function onTime() {
  const v = player.value!
  now.value = Math.round(v.currentTime * 1000)
  if (stopAt !== null && now.value >= stopAt) { v.pause(); stopAt = null }
}
function seek(ms: number) {
  const t = Math.max(0, Math.min(totalMs.value, ms))
  if (player.value) player.value.currentTime = t / 1000
  now.value = t
}
function setStart(ms: number) {
  start.value = Math.max(0, Math.min(ms, totalMs.value - MIN))
  startMarked.value = true
  // Akhir lama di luar batas → sarankan 30 dtk dari Mulai yang baru.
  if (end.value - start.value < MIN || end.value - start.value > MAX) end.value = Math.min(totalMs.value, start.value + 30000)
}
function setEnd(ms: number) {
  end.value = Math.max(0, Math.min(ms, totalMs.value))
  if (end.value - start.value < MIN) start.value = Math.max(0, end.value - 30000)
}
const markStart = () => setStart(now.value)
const markEnd = () => setEnd(now.value)
function preset(sec: number) { setEnd(start.value + sec * 1000); seek(end.value - 3000) }

function playFrom(ms: number, until: number | null) {
  const v = player.value
  if (!v) return
  stopAt = until
  v.currentTime = ms / 1000
  v.play()
}
const previewRange = () => playFrom(start.value, end.value)
const previewEnd = () => playFrom(Math.max(start.value, end.value - 3000), end.value)

/** Klik / geser di timeline zoom. */
function zoomMs(clientX: number) {
  const r = zoomBar.value!.getBoundingClientRect()
  return Math.round(winFrom.value + ((clientX - r.left) / r.width) * (winTo.value - winFrom.value))
}
function dragHandle(which: 'start' | 'end', e: PointerEvent) {
  ;(e.target as HTMLElement).setPointerCapture(e.pointerId)
  const move = (ev: PointerEvent) => {
    const ms = Math.round(zoomMs(ev.clientX) / 100) * 100
    if (which === 'start') start.value = Math.max(0, Math.min(ms, end.value - MIN))
    else end.value = Math.min(totalMs.value, Math.max(ms, start.value + MIN))
  }
  const up = () => {
    window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up)
    seek(which === 'start' ? start.value : Math.max(start.value, end.value - 3000))
  }
  window.addEventListener('pointermove', move); window.addEventListener('pointerup', up)
}

/** "1:23" / "83" / "1:02:03" → ms */
function parse(s: string, fallback: number) {
  const parts = s.trim().split(':').map(Number)
  if (!parts.length || parts.some(n => Number.isNaN(n))) return fallback
  const sec = parts.reduce((acc, n) => acc * 60 + n, 0)
  return Math.max(0, Math.min(totalMs.value, Math.round(sec * 1000)))
}

function onKey(e: KeyboardEvent) {
  if ((e.target as HTMLElement)?.closest('input,textarea,select')) return
  if (e.key === 'Escape') emit('close')
  else if (e.key === 'i' || e.key === 'I') { e.preventDefault(); markStart() }
  else if (e.key === 'o' || e.key === 'O') { e.preventDefault(); markEnd() }
  else if (e.code === 'Space' && e.target === document.body) { e.preventDefault(); playing.value ? player.value?.pause() : player.value?.play() }
}
onMounted(() => { window.addEventListener('keydown', onKey); if (initial) nextTick(() => seek(initial.start_ms)) })
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))

// Mode pick: rentang clip lain dari video yang sama sebagai pintasan.
const otherClips = ref<any[]>([])
if (props.pick) {
  api<any>(`/videos/${props.video.id}/clips`).then((r) => {
    otherClips.value = (r.data ?? []).filter((c: any) => c.id !== props.pick?.excludeClipId && !c.merged)
  }).catch(() => {})
}
const isUsed = (c: any) => (props.pick?.used ?? []).some(u => c.start_ms < u.end_ms && c.end_ms > u.start_ms)
function useClip(c: any) {
  start.value = c.start_ms; end.value = c.end_ms; startMarked.value = true
  seek(c.start_ms)
}

async function create() {
  if (error.value) return
  if (props.pick) {
    emit('picked', { start_ms: Math.round(start.value), end_ms: Math.round(end.value) })
    return
  }
  busy.value = true
  try {
    const res = await api<any>(`/videos/${props.video.id}/clips`, { method: 'POST', body: { start_ms: start.value, end_ms: end.value } })
    toast.success('Clip dibuat', 'Atur caption, bingkai, dan backsound di editor.')
    await navigateTo(`/app/clips/${res.data.id}`)
  } catch (e: any) {
    toast.error('Tidak bisa membuat clip', e.message)
  } finally { busy.value = false }
}
const ZONE_CLS = { ideal: 'text-success border-success/50 bg-success/10', ok: 'text-warning border-warning/50 bg-warning/10', bad: 'text-danger border-danger/50 bg-danger/10' } as const
</script>

<template>
  <div class="fixed inset-0 z-40 bg-ink-950/60 grid items-end sm:place-items-center sm:p-4" @click.self="emit('close')">
    <div class="card w-full max-w-[760px] p-4 sm:p-6 flex flex-col gap-4 max-h-[94dvh] overflow-y-auto !rounded-b-none sm:!rounded-lg pb-[calc(16px+env(safe-area-inset-bottom))] sm:pb-6"
      style="box-shadow: var(--shadow-overlay)" role="dialog" aria-modal="true" aria-labelledby="mc-title">
      <div class="flex items-start gap-3">
        <div class="flex-1 min-w-0">
          <h2 id="mc-title" class="text-xl font-semibold leading-7">{{ pick?.initial ? 'Ubah potongan' : pick ? 'Tambah potongan' : 'Buat clip manual' }}</h2>
          <p class="hint">Putar video, tandai <b class="text-fg">Mulai</b>, lalu ikuti panduan durasi untuk menentukan <b class="text-fg">Akhir</b>.</p>
        </div>
        <button class="btn btn-ghost btn-sm !px-2" aria-label="Tutup" @click="emit('close')"><X /></button>
      </div>

      <video v-if="video.proxy_url" ref="player" :src="video.proxy_url" controls preload="metadata" playsinline
        class="w-full aspect-video rounded-md bg-ink-950" @timeupdate="onTime" @seeked="onTime"
        @play="playing = true" @pause="playing = false" />
      <p v-else class="hint hint-error">Preview video belum tersedia. Proses video dengan mode Manual dulu.</p>

      <!-- titik Mulai / Akhir -->
      <div class="grid grid-cols-2 gap-2 sm:gap-3">
        <div class="rounded-md border p-3 flex flex-col gap-2" :class="startMarked ? 'border-accent' : 'border-line'">
          <div class="flex items-center justify-between">
            <span class="eyebrow">Mulai</span>
            <span class="hidden sm:inline kbd">I</span>
          </div>
          <input class="input mono !text-[17px] !h-11" aria-label="Waktu mulai" :value="timecode(start)"
            @change="(e: any) => setStart(parse(e.target.value, start))">
          <button class="btn btn-sm" @click="markStart"><Flag class="size-4" />Tandai di sini</button>
        </div>
        <div class="rounded-md border p-3 flex flex-col gap-2" :class="zone === 'bad' ? 'border-danger/60' : 'border-line'">
          <div class="flex items-center justify-between">
            <span class="eyebrow">Akhir</span>
            <span class="hidden sm:inline kbd">O</span>
          </div>
          <input class="input mono !text-[17px] !h-11" aria-label="Waktu akhir" :value="timecode(end)"
            @change="(e: any) => setEnd(parse(e.target.value, end))">
          <button class="btn btn-sm" @click="markEnd"><FlagOff class="size-4" />Tandai di sini</button>
        </div>
      </div>

      <!-- panduan durasi -->
      <section class="rounded-md border border-line bg-surface-muted p-3 sm:p-4 flex flex-col gap-3" aria-label="Panduan durasi">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
          <span class="inline-flex items-center gap-2 h-8 px-3 rounded-full border text-[13px] font-semibold" :class="ZONE_CLS[zone]">
            <span class="mono text-[15px]">{{ timecode(Math.max(0, length)) }}</span>{{ zoneText }}</span>
          <span class="hint text-xs sm:ml-auto" aria-live="polite">{{ guide.text }}</span>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
          <span class="hint text-xs mr-1">Akhir otomatis:</span>
          <button v-for="p in PRESETS" :key="p" type="button"
            class="h-8 px-3 rounded-full border text-[13px] font-semibold mono transition-colors"
            :class="Math.abs(length - p * 1000) < 500 ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
            :disabled="start + p * 1000 > totalMs" @click="preset(p)">+{{ p }} dtk</button>
        </div>

        <!-- timeline zoom di sekitar Mulai -->
        <div class="flex flex-col gap-1">
          <div ref="zoomBar" class="relative h-12 rounded-md bg-surface border border-line cursor-pointer select-none touch-none"
            @click="(e: MouseEvent) => seek(zoomMs(e.clientX))">
            <!-- zona ideal 15–60 dtk -->
            <div class="absolute inset-y-0 bg-success/10 border-x border-success/30 pointer-events-none"
              :style="{ left: zp(start + 15000) + '%', width: (zp(start + 60000) - zp(start + 15000)) + '%' }" />
            <!-- rentang terpilih -->
            <div class="absolute inset-y-2 rounded-sm bg-accent/35 border-y-2 border-accent pointer-events-none"
              :style="{ left: zp(start) + '%', width: (zp(end) - zp(start)) + '%' }" />
            <!-- penanda durasi dari Mulai -->
            <div v-for="m in marks" :key="m.s" class="absolute inset-y-0 w-px pointer-events-none"
              :class="m.s === 30 || m.s === 60 ? 'bg-fg/50' : 'bg-fg/20'" :style="{ left: zp(m.ms) + '%' }" />
            <!-- handle -->
            <button v-for="h in (['start', 'end'] as const)" :key="h" type="button"
              class="absolute inset-y-[-3px] w-3.5 -ml-[7px] rounded-sm bg-accent cursor-ew-resize shadow"
              :style="{ left: zp(h === 'start' ? start : end) + '%' }" :aria-label="h === 'start' ? 'Geser Mulai' : 'Geser Akhir'"
              @pointerdown.stop.prevent="dragHandle(h, $event)" @click.stop />
            <!-- playhead -->
            <div class="absolute inset-y-[-5px] w-0.5 bg-info pointer-events-none" :style="{ left: zp(now) + '%' }" />
          </div>
          <div class="relative h-4 text-[10px] mono text-muted" aria-hidden="true">
            <span v-for="m in marks" :key="'l' + m.s" class="absolute -translate-x-1/2" :class="m.s === 30 || m.s === 60 ? 'text-fg font-semibold' : ''"
              :style="{ left: zp(m.ms) + '%' }">{{ timecode(m.s * 1000) }}</span>
          </div>
          <p class="hint text-xs">Garis = durasi dihitung dari Mulai. Area hijau = 15–60 dtk. Geser handle atau ketuk timeline untuk melompat.</p>
        </div>

        <div class="grid grid-cols-2 sm:flex gap-2">
          <button class="btn btn-sm" :disabled="!!error" @click="playing ? player?.pause() : previewRange()">
            <component :is="playing ? Pause : Play" class="size-4" />{{ playing ? 'Jeda' : 'Putar rentang' }}</button>
          <button class="btn btn-sm" :disabled="!!error" @click="previewEnd"><Repeat class="size-4" />Cek 3 dtk terakhir</button>
        </div>
      </section>

      <!-- posisi di seluruh video -->
      <div class="flex flex-col gap-1">
        <span class="hint text-xs">Seluruh video · {{ timecode(totalMs) }}</span>
        <div class="relative h-1.5 rounded-full bg-line-strong cursor-pointer" aria-hidden="true"
          @click="(e: any) => seek((e.offsetX / e.currentTarget.clientWidth) * totalMs)">
          <span class="absolute inset-y-0 rounded-full bg-accent min-w-[3px]" :style="{ left: `${start / totalMs * 100}%`, width: `${length / totalMs * 100}%` }" />
          <span class="absolute -top-1 w-0.5 h-3.5 bg-fg" :style="{ left: `${now / totalMs * 100}%` }" />
        </div>
      </div>

      <div v-if="pick && otherClips.length" class="flex flex-col gap-1.5">
        <span class="eyebrow">Atau ambil dari clip lain</span>
        <div class="flex gap-1.5 overflow-x-auto no-scrollbar pb-0.5">
          <button v-for="c in otherClips" :key="c.id" type="button"
            class="shrink-0 rounded-md border px-2.5 py-1.5 text-left max-w-[220px] hover:border-line-strong transition-colors"
            :class="start === c.start_ms && end === c.end_ms ? 'border-accent bg-accent-soft' : 'border-line'" @click="useClip(c)">
            <span class="block text-[13px] font-semibold truncate">{{ c.title || c.hook || 'Clip' }}</span>
            <span class="block mono text-[11px] text-muted">{{ timecode(c.start_ms) }} → {{ timecode(c.end_ms) }}<span v-if="isUsed(c)" class="font-sans text-warning"> · sudah dipakai</span></span>
          </button>
        </div>
      </div>

      <div class="flex flex-col-reverse sm:flex-row sm:items-center gap-2 sm:gap-3">
        <p class="hint text-xs flex-1">Bisa dirapikan lagi di editor (menempel ke awal/akhir kalimat).<span class="hidden sm:inline"> Pintasan: <span class="kbd">I</span> Mulai, <span class="kbd">O</span> Akhir.</span></p>
        <div class="grid grid-cols-2 sm:flex gap-2">
          <button class="btn btn-ghost" @click="emit('close')">Batal</button>
          <button class="btn btn-primary" :disabled="busy || !!error || !video.proxy_url" @click="create">{{ pick?.initial ? 'Simpan potongan' : pick ? 'Tambahkan potongan' : busy ? 'Membuat…' : 'Buat clip' }}</button>
        </div>
      </div>
    </div>
  </div>
</template>
