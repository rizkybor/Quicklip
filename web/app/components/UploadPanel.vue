<script setup lang="ts">
import { Upload, Link2 } from 'lucide-vue-next'
const emit = defineEmits<{ uploaded: [video: any]; imported: [video: any] }>()
const { api } = useApi()
const toast = useToast()
const dragging = ref(false)
const progress = ref<{ name: string; sent: number; total: number } | null>(null)
const input = ref<HTMLInputElement>()
const ACCEPT = ['mp4', 'mov', 'mkv', 'webm']
const narrow = ref(false)
onMounted(() => { narrow.value = window.matchMedia('(max-width: 639px)').matches })
const { workspace } = useSession()
const maxBytes = computed(() => workspace.value?.max_video_bytes || 8 * 1024 ** 3)
const maxGb = computed(() => Math.round(maxBytes.value / 1024 ** 3))

async function upload(file: File) {
  const ext = file.name.split('.').pop()?.toLowerCase() || ''
  if (!ACCEPT.includes(ext)) return toast.error('Format belum didukung', 'Pakai MP4, MOV, MKV, atau WebM.')
  if (file.size > maxBytes.value) return toast.error('File terlalu besar', `Ukuran maksimal ${maxGb.value} GB per video.`)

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

// FR-INGEST-02: import link YouTube publik; kredit ke pemilik asli selalu dicantumkan
const link = ref('')
const importing = ref(false)
const YT = /^(https?:\/\/)?((www|m|music)\.)?(youtube\.com\/(watch\?|shorts\/|live\/)|youtu\.be\/)/i

async function importLink() {
  if (!YT.test(link.value.trim())) return toast.error('Link tidak dikenali', 'Tempel link video YouTube, mis. youtube.com/watch?v=…')
  importing.value = true
  try {
    const res = await api<any>('/imports', { method: 'POST', body: { url: link.value.trim() } })
    toast.success('Import dimulai', 'Videonya sedang diunduh. Pantau progresnya di daftar.')
    link.value = ''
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
  <div>
  <div class="card p-3 transition-colors" :class="dragging ? '!border-accent bg-accent-soft' : ''"
    @dragover.prevent="dragging = true" @dragleave.self="dragging = false" @drop.prevent="onDrop">
    <div v-if="progress" class="px-1 py-1.5">
      <div class="flex justify-between text-[13px] gap-3">
        <span class="truncate font-semibold">{{ progress.name }}</span>
        <span class="mono text-muted shrink-0">{{ bytes(progress.sent) }} / {{ bytes(progress.total) }}</span>
      </div>
      <div class="mt-2 h-1 rounded-full bg-line-strong overflow-hidden">
        <span class="block h-full bg-info transition-[width]" :style="{ width: `${(progress.sent / progress.total) * 100}%` }" />
      </div>
    </div>

    <form v-else class="flex items-center gap-2" @submit.prevent="importLink">
      <div class="relative flex-1 min-w-0">
        <Link2 class="size-4 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
        <input v-model="link" class="input w-full !pl-9 !border-transparent !bg-transparent focus:!border-line-strong" type="url" inputmode="url"
          aria-label="Link video YouTube" :placeholder="dragging ? 'Lepas untuk mengunggah' : narrow ? 'Tempel link YouTube' : 'Tempel link YouTube, atau seret video ke sini'" :disabled="importing">
      </div>
      <button v-if="link.trim()" class="btn btn-primary btn-sm shrink-0" :disabled="importing">{{ importing ? 'Mengimpor…' : 'Impor' }}</button>
      <span v-else class="h-5 w-px bg-line-strong shrink-0" aria-hidden="true" />
      <button type="button" class="btn btn-ghost btn-sm shrink-0" @click="input?.click()"><Upload class="size-4" /><span class="sm:hidden">File</span><span class="hidden sm:inline">Unggah file</span></button>
      <input ref="input" type="file" class="hidden" accept="video/mp4,video/quicktime,video/x-matroska,video/webm,.mkv"
        @change="(e: any) => { const f = e.target.files?.[0]; if (f) upload(f); e.target.value = '' }">
    </form>
  </div>
  <p class="hidden sm:block hint text-xs mt-2 px-1">MP4, MOV, MKV, WebM · maks {{ maxGb }} GB · video dari link YouTube otomatis mencantumkan channel aslinya</p>
  </div>
</template>
