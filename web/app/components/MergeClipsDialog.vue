<script setup lang="ts">
import { X, ArrowUp, ArrowDown, Trash2, Layers } from 'lucide-vue-next'
// Gabung beberapa clip dari video yang sama jadi satu clip baru; urutan bisa diatur sebelum dibuat.
const props = defineProps<{ videoId: string; clips: any[] }>()
const emit = defineEmits<{ close: []; change: [ids: string[]] }>()
const { api } = useApi()
const toast = useToast()
const list = ref<any[]>([...props.clips])
const title = ref('')
const busy = ref(false)
const MAX = 180000

const total = computed(() => list.value.reduce((n, c) => n + c.duration_ms, 0))
const error = computed(() => list.value.length < 2 ? 'Pilih minimal 2 clip.' : total.value > MAX ? `Total ${timecode(total.value)}, maksimal 3:00 untuk Shorts.` : '')

function move(i: number, d: number) {
  const j = i + d
  if (j < 0 || j >= list.value.length) return
  const next = [...list.value];
  [next[i], next[j]] = [next[j], next[i]]
  list.value = next
}
function remove(i: number) { list.value = list.value.filter((_, k) => k !== i) }
watch(list, l => emit('change', l.map(c => c.id)))

async function create() {
  if (error.value) return
  busy.value = true
  try {
    const res = await api<any>(`/videos/${props.videoId}/clips/merge`, { method: 'POST', body: { clip_ids: list.value.map(c => c.id), title: title.value || null } })
    toast.success('Clip gabungan dibuat', 'Preview sedang dirender. Atur caption dan urutan potongan di editor.')
    await navigateTo(`/app/clips/${res.data.id}`)
  } catch (e: any) {
    toast.error('Tidak bisa menggabungkan', e.message)
  } finally { busy.value = false }
}
</script>

<template>
  <div class="fixed inset-0 z-40 bg-ink-950/60 grid items-end sm:place-items-center sm:p-4" @click.self="emit('close')" @keydown.esc="emit('close')">
    <div class="card w-full max-w-[560px] p-5 sm:p-6 flex flex-col gap-4 max-h-[92dvh] overflow-y-auto !rounded-b-none sm:!rounded-lg pb-[calc(20px+env(safe-area-inset-bottom))] sm:pb-6"
      style="box-shadow: var(--shadow-overlay)" role="dialog" aria-modal="true" aria-labelledby="mg-title">
      <div class="flex items-start gap-3">
        <div class="flex-1 min-w-0">
          <h2 id="mg-title" class="text-xl font-semibold leading-7 flex items-center gap-2"><Layers class="size-5 text-accent" />Gabungkan clip</h2>
          <p class="hint">Clip diputar berurutan dari atas ke bawah. Clip asal tetap ada.</p>
        </div>
        <button class="btn btn-ghost btn-sm !px-2" aria-label="Tutup" @click="emit('close')"><X /></button>
      </div>

      <!-- strip proporsional: gambaran panjang tiap bagian -->
      <div class="flex h-2.5 rounded-full overflow-hidden gap-0.5 bg-line" aria-hidden="true">
        <span v-for="(c, i) in list" :key="c.id" class="h-full" :style="{ flexGrow: c.duration_ms, background: i % 2 ? 'var(--accent)' : 'color-mix(in oklab, var(--accent) 65%, white)' }" />
      </div>

      <ol class="flex flex-col gap-2">
        <li v-for="(c, i) in list" :key="c.id" class="flex items-center gap-3 rounded-md border border-line p-2">
          <span class="size-7 shrink-0 rounded-full bg-accent text-accent-fg grid place-items-center text-xs font-bold mono">{{ i + 1 }}</span>
          <img v-if="c.thumbnail_url" :src="c.thumbnail_url" alt="" class="w-9 aspect-[9/16] rounded object-cover shrink-0">
          <div class="flex-1 min-w-0">
            <p class="text-[13px] leading-[18px] font-semibold line-clamp-2">{{ c.title || c.hook }}</p>
            <p class="mono text-xs text-muted">{{ timecode(c.duration_ms) }} · #{{ c.rank }}</p>
          </div>
          <div class="flex shrink-0">
            <button class="btn btn-ghost btn-sm !px-2" :disabled="i === 0" aria-label="Naikkan" @click="move(i, -1)"><ArrowUp /></button>
            <button class="btn btn-ghost btn-sm !px-2" :disabled="i === list.length - 1" aria-label="Turunkan" @click="move(i, 1)"><ArrowDown /></button>
            <button class="btn btn-ghost btn-sm !px-2" aria-label="Keluarkan dari gabungan" @click="remove(i)"><Trash2 /></button>
          </div>
        </li>
      </ol>

      <label class="field"><span class="label">Judul clip gabungan <span class="hint font-normal">(opsional)</span></span>
        <input v-model="title" class="input" maxlength="100" placeholder="Mis. Semua gol PSG di babak 64 besar"></label>

      <div class="flex items-center justify-between gap-3 text-[13px]">
        <span :class="error && list.length >= 2 ? 'text-danger' : 'text-muted'">Total <b class="mono text-fg">{{ timecode(total) }}</b> · {{ list.length }} clip</span>
        <span v-if="error" class="text-danger text-right">{{ error }}</span>
      </div>

      <div class="grid grid-cols-2 sm:flex sm:justify-end gap-2">
        <button class="btn btn-ghost" @click="emit('close')">Kembali</button>
        <button class="btn btn-primary" :disabled="busy || !!error" @click="create">{{ busy ? 'Menggabungkan…' : 'Gabungkan & buka editor' }}</button>
      </div>
    </div>
  </div>
</template>
