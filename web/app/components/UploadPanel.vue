<script setup lang="ts">
import { Upload, Link2 } from 'lucide-vue-next'
const emit = defineEmits<{ uploaded: [video: any]; imported: [video: any] }>()
const { api } = useApi()
const toast = useToast()
const dragging = ref(false)
const progress = ref<{ name: string; sent: number; total: number } | null>(null)
const input = ref<HTMLInputElement>()
const ACCEPT = ['mp4', 'mov', 'mkv', 'webm']

async function upload(file: File) {
  const ext = file.name.split('.').pop()?.toLowerCase() || ''
  if (!ACCEPT.includes(ext)) return toast.error('Format belum didukung', 'Pakai MP4, MOV, MKV, atau WebM.')
  if (file.size > 2 * 1024 ** 3) return toast.error('File terlalu besar', 'Ukuran maksimal 2 GB per video.')

  progress.value = { name: file.name, sent: 0, total: file.size }
  try {
    const init = await api<any>('/uploads', { method: 'POST', body: { filename: file.name, size: file.size } })
    const id = init.video.id, size = init.chunk_bytes
    for (let i = 0, n = 0; i < file.size; i += size, n++) {
      const blob = file.slice(i, i + size)
      // percobaan ulang per potongan supaya koneksi putus sebentar tidak mengulang dari awal
      for (let attempt = 0; ; attempt++) {
        try {
          await api(`/uploads/${id}/chunks?index=${n}`, { method: 'POST', body: blob, headers: { 'Content-Type': 'application/octet-stream' } })
          break
        } catch (e) {
          if (attempt >= 3) throw e
          await new Promise(r => setTimeout(r, 1000 * 2 ** attempt))
        }
      }
      progress.value.sent = Math.min(file.size, i + size)
    }
    const res = await api<any>(`/uploads/${id}/complete`, { method: 'POST' }).catch((e: any) => {
      if (e.data?.video) return { data: e.data.video, error: e.message }
      throw e
    })
    if (res.error) toast.error('Video tidak bisa diproses', res.error)
    else toast.success('Upload selesai', `${duration(res.data.duration_sec)} · estimasi ${res.data.credit_cost} kredit`)
    emit('uploaded', res.data)
  } catch (e: any) {
    toast.error('Upload gagal', e.message)
  } finally {
    progress.value = null
  }
}

// FR-INGEST-02: import link YouTube, hanya video dari channel sendiri yang sudah terhubung
const link = ref('')
const rights = ref(false)
const importing = ref(false)
const YT = /^(https?:\/\/)?((www|m|music)\.)?(youtube\.com\/(watch\?|shorts\/|live\/)|youtu\.be\/)/i

async function importLink() {
  if (!YT.test(link.value.trim())) return toast.error('Link tidak dikenali', 'Tempel link video YouTube, mis. youtube.com/watch?v=…')
  if (!rights.value) return toast.error('Konfirmasi hak dulu', 'Centang pernyataan bahwa video ini milikmu.')
  importing.value = true
  try {
    const res = await api<any>('/imports', { method: 'POST', body: { url: link.value.trim(), rights_confirmed: true } })
    toast.success('Import dimulai', 'Kami cek kepemilikan channel, lalu unduh videonya. Pantau progresnya di daftar.')
    link.value = ''; rights.value = false
    emit('imported', res.data)
  } catch (e: any) {
    toast.error('Tidak bisa mengimpor', e.message)
  } finally {
    importing.value = false
  }
}

function onDrop(e: DragEvent) {
  dragging.value = false
  const f = e.dataTransfer?.files?.[0]
  if (f) upload(f)
}
</script>

<template>
  <div class="flex flex-col gap-3">
  <div class="card border-dashed p-6 flex items-center gap-5 transition-colors"
    :class="dragging ? '!border-accent bg-accent-soft' : ''"
    @dragover.prevent="dragging = true" @dragleave="dragging = false" @drop.prevent="onDrop">
    <span class="size-12 rounded-lg bg-soft grid place-items-center shrink-0"><Upload class="size-5" /></span>
    <div v-if="!progress" class="flex-1">
      <p class="font-semibold">Seret video panjang ke sini</p>
      <p class="hint">MP4, MOV, MKV, WebM · maks 2 GB · durasi mengikuti plan kamu</p>
    </div>
    <div v-else class="flex-1 min-w-0">
      <div class="flex justify-between text-[13px] gap-3">
        <span class="truncate font-semibold">{{ progress.name }}</span>
        <span class="mono text-muted shrink-0">{{ bytes(progress.sent) }} / {{ bytes(progress.total) }}</span>
      </div>
      <div class="mt-2 h-1.5 rounded-full bg-line-strong overflow-hidden">
        <span class="block h-full bg-info transition-[width]" :style="{ width: `${(progress.sent / progress.total) * 100}%` }" />
      </div>
    </div>
    <button class="btn btn-primary" :disabled="!!progress" @click="input?.click()"><Upload />Pilih file</button>
    <input ref="input" type="file" class="hidden" accept="video/mp4,video/quicktime,video/x-matroska,video/webm,.mkv"
      @change="(e: any) => { const f = e.target.files?.[0]; if (f) upload(f); e.target.value = '' }">
  </div>

  <form class="card p-4 flex flex-col gap-3" @submit.prevent="importLink">
    <div class="flex items-center gap-3">
      <span class="size-9 rounded-md bg-soft grid place-items-center shrink-0"><Link2 class="size-4" /></span>
      <input v-model="link" class="input flex-1" type="url" inputmode="url" aria-label="Link video YouTube"
        placeholder="Atau tempel link video YouTube dari channel kamu" :disabled="importing">
      <button class="btn shrink-0" :disabled="importing || !link.trim()">Impor</button>
    </div>
    <label class="flex items-start gap-2 text-[13px] text-muted pl-12">
      <input v-model="rights" type="checkbox" class="mt-0.5">
      <span>Video ini milik channel saya yang terhubung di Pengaturan, atau saya punya izin tertulis untuk memakainya.</span>
    </label>
  </form>
  </div>
</template>
