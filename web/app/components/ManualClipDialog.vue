<script setup lang="ts">
import { X, Play, Pause } from 'lucide-vue-next'
// Clip manual: kreator menandai titik mulai & akhir sendiri di video proxy, lalu lanjut ke editor.
const props = defineProps<{ video: any }>()
const emit = defineEmits<{ close: [] }>()
const { api } = useApi()
const toast = useToast()
const player = ref<HTMLVideoElement>()
const now = ref(0)
const playing = ref(false)
const totalMs = computed(() => (props.video.duration_sec || 0) * 1000)
const start = ref(0)
const end = ref(Math.min(30000, totalMs.value))
const busy = ref(false)
let stopAt: number | null = null

const length = computed(() => end.value - start.value)
const error = computed(() =>
  length.value < 5000 ? 'Minimal 5 detik.' : length.value > 180000 ? 'Maksimal 3 menit.' : '')

function onTime() {
  const v = player.value!
  now.value = Math.round(v.currentTime * 1000)
  if (stopAt !== null && now.value >= stopAt) { v.pause(); stopAt = null }
}
function seek(ms: number) { if (player.value) player.value.currentTime = Math.max(0, ms) / 1000 }
function markStart() { start.value = now.value; if (end.value <= start.value) end.value = Math.min(totalMs.value, start.value + 30000) }
function markEnd() { end.value = now.value; if (end.value <= start.value) start.value = Math.max(0, end.value - 30000) }
function previewRange() {
  const v = player.value
  if (!v) return
  stopAt = end.value
  v.currentTime = start.value / 1000
  v.play()
}
/** "1:23" / "83" / "1:02:03" → ms */
function parse(s: string, fallback: number) {
  const parts = s.trim().split(':').map(Number)
  if (!parts.length || parts.some(n => Number.isNaN(n))) return fallback
  const sec = parts.reduce((acc, n) => acc * 60 + n, 0)
  return Math.max(0, Math.min(totalMs.value, Math.round(sec * 1000)))
}

async function create() {
  if (error.value) return
  busy.value = true
  try {
    const res = await api<any>(`/videos/${props.video.id}/clips`, { method: 'POST', body: { start_ms: start.value, end_ms: end.value } })
    toast.success('Clip dibuat', 'Atur caption, bingkai, dan backsound di editor.')
    await navigateTo(`/app/clips/${res.data.id}`)
  } catch (e: any) {
    toast.error('Tidak bisa membuat clip', e.message)
  } finally { busy.value = false }
}
</script>

<template>
  <div class="fixed inset-0 z-40 bg-ink-950/60 grid items-end sm:place-items-center sm:p-4" @click.self="emit('close')" @keydown.esc="emit('close')">
    <div class="card w-full max-w-[720px] p-5 sm:p-6 flex flex-col gap-4 max-h-[92dvh] overflow-y-auto !rounded-b-none sm:!rounded-lg pb-[calc(20px+env(safe-area-inset-bottom))] sm:pb-6" style="box-shadow: var(--shadow-overlay)" role="dialog" aria-modal="true" aria-labelledby="mc-title">
      <div class="flex items-start gap-3">
        <div class="flex-1 min-w-0">
          <h2 id="mc-title" class="text-xl font-semibold leading-7">Buat clip manual</h2>
          <p class="hint">Putar video, lalu tandai titik mulai dan akhir clip.</p>
        </div>
        <button class="btn btn-ghost btn-sm !px-2" aria-label="Tutup" @click="emit('close')"><X /></button>
      </div>

      <video v-if="video.proxy_url" ref="player" :src="video.proxy_url" controls preload="metadata"
        class="w-full aspect-video rounded-md bg-ink-950" @timeupdate="onTime" @seeked="onTime"
        @play="playing = true" @pause="playing = false" />
      <p v-else class="hint hint-error">Preview video belum tersedia. Proses video dengan mode Manual dulu.</p>

      <!-- rentang di sepanjang video -->
      <div class="relative h-2 rounded-full bg-line-strong cursor-pointer" aria-hidden="true"
        @click="(e: any) => seek((e.offsetX / e.currentTarget.clientWidth) * totalMs)">
        <span class="absolute inset-y-0 rounded-full bg-accent" :style="{ left: `${start / totalMs * 100}%`, width: `${length / totalMs * 100}%` }" />
        <span class="absolute -top-1 w-0.5 h-4 bg-fg" :style="{ left: `${now / totalMs * 100}%` }" />
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-[1fr_1fr_auto] gap-3 items-end">
        <label class="field"><span class="label">Mulai</span>
          <div class="flex gap-2">
            <input class="input mono flex-1 min-w-0" :value="timecode(start)" @change="(e: any) => start = parse(e.target.value, start)">
            <button class="btn btn-sm shrink-0" title="Pakai posisi video sekarang" @click="markStart">Tandai</button>
          </div></label>
        <label class="field"><span class="label">Akhir</span>
          <div class="flex gap-2">
            <input class="input mono flex-1 min-w-0" :value="timecode(end)" @change="(e: any) => end = parse(e.target.value, end)">
            <button class="btn btn-sm shrink-0" title="Pakai posisi video sekarang" @click="markEnd">Tandai</button>
          </div></label>
        <button class="btn btn-sm col-span-2 sm:col-span-1" :disabled="!!error" @click="playing ? player?.pause() : previewRange()">
          <component :is="playing ? Pause : Play" class="size-4" />Putar rentang</button>
      </div>
      <p class="text-[13px]" :class="error ? 'text-danger' : 'text-muted'">
        Durasi clip <b class="mono">{{ timecode(Math.max(0, length)) }}</b>{{ error ? ` · ${error}` : ' · bisa dirapikan lagi di editor' }}</p>

      <div class="grid grid-cols-2 sm:flex sm:justify-end gap-2">
        <button class="btn btn-ghost" @click="emit('close')">Batal</button>
        <button class="btn btn-primary" :disabled="busy || !!error || !video.proxy_url" @click="create">{{ busy ? 'Membuat…' : 'Buat clip & buka editor' }}</button>
      </div>
    </div>
  </div>
</template>
