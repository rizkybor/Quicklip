<script setup lang="ts">
import { Scissors, Trash2, RotateCw } from 'lucide-vue-next'
definePageMeta({ layout: 'app', middleware: 'auth' })
useHead({ title: 'Video · Quicklip' })
const { api } = useApi()
const toast = useToast()
const videos = ref<any[]>([])
const loading = ref(true)
const processing = ref<any>(null)
let timer: any

async function load() {
  try {
    const prev = new Map(videos.value.map(v => [v.id, v.status]))
    videos.value = (await api<any>('/videos')).data
    for (const v of videos.value) {
      if (prev.get(v.id) !== 'importing') continue
      if (v.status === 'uploaded') { toast.success('Import selesai', `${v.title} · estimasi ${v.credit_cost} kredit`); processing.value = v }
      else if (v.status === 'failed') toast.error('Import gagal', v.error)
    }
  }
  catch (e: any) { toast.error('Gagal memuat video', e.message) }
  finally { loading.value = false }
  clearTimeout(timer)
  if (videos.value.some(v => ['processing', 'uploading', 'importing'].includes(v.status))) timer = setTimeout(load, 2000)
}
onMounted(load)
onBeforeUnmount(() => clearTimeout(timer))

async function remove(v: any) {
  if (!confirm(`Hapus “${v.title}” beserta semua clip-nya?`)) return
  try { await api(`/videos/${v.id}`, { method: 'DELETE' }); toast.success('Video dihapus'); load() }
  catch (e: any) { toast.error('Tidak bisa menghapus', e.message) }
}

const statusText: Record<string, string> = {
  uploading: 'Mengunggah', importing: 'Mengimpor dari YouTube', uploaded: 'Siap diproses', processing: 'Diproses', ready: 'Selesai', failed: 'Gagal', expired: 'Sumber dihapus',
}
</script>

<template>
  <div class="max-w-[1080px] mx-auto px-8 py-8 flex flex-col gap-8">
    <header>
      <h1 class="text-[28px] leading-9 font-bold">Video</h1>
      <p class="hint">Upload video panjang, Quicklip memilih momen yang paling kuat untuk Shorts.</p>
    </header>

    <UploadPanel @uploaded="(v) => { load(); if (v.status === 'uploaded') processing = v }" @imported="load" />

    <section class="flex flex-col gap-3">
      <h2 class="eyebrow">Semua video</h2>
      <div v-if="loading" class="card p-6 hint">Memuat…</div>
      <div v-else-if="!videos.length" class="card p-10 text-center">
        <p class="font-semibold">Belum ada video</p>
        <p class="hint mt-1">Mulai dengan podcast atau webinar 20–60 menit; hasil terbaik dari video dengan obrolan yang padat.</p>
      </div>
      <ul v-else class="card divide-y divide-[var(--border)]">
        <li v-for="v in videos" :key="v.id" class="p-4 flex gap-4 items-center">
          <NuxtLink :to="v.status === 'ready' ? `/app/videos/${v.id}` : undefined" class="w-[128px] aspect-video rounded-md bg-canvas overflow-hidden shrink-0 border border-line">
            <img v-if="v.thumbnail_url" :src="v.thumbnail_url" alt="" class="size-full object-cover">
          </NuxtLink>
          <div class="flex-1 min-w-0 flex flex-col gap-2">
            <div class="flex items-baseline gap-3">
              <NuxtLink :to="`/app/videos/${v.id}`" class="font-semibold truncate hover:underline">{{ v.title }}</NuxtLink>
              <span class="hint shrink-0 text-xs">{{ relative(v.created_at) }}</span>
            </div>
            <div class="flex items-center gap-3 text-[13px] text-muted">
              <span class="mono">{{ duration(v.duration_sec) }}</span>
              <span>·</span>
              <span :class="v.status === 'failed' ? 'text-danger' : v.status === 'ready' ? 'text-success' : ''">{{ statusText[v.status] || v.status }}</span>
              <template v-if="v.status === 'ready'"><span>·</span><span>{{ v.clips_count }} clip</span></template>
            </div>
            <JobProgress v-if="v.status === 'processing' && v.latest_job" :job="v.latest_job" class="max-w-[520px]" />
            <div v-if="v.status === 'importing'" class="max-w-[520px] flex items-center gap-3">
              <div class="flex-1 h-1.5 rounded-full bg-line-strong overflow-hidden">
                <span class="block h-full bg-info transition-[width]" :style="{ width: v.size_bytes ? `${Math.min(100, (v.uploaded_bytes / v.size_bytes) * 100)}%` : '4%' }" />
              </div>
              <span class="mono text-xs text-muted shrink-0">{{ v.size_bytes ? `${bytes(v.uploaded_bytes)} / ${bytes(v.size_bytes)}` : 'memeriksa link…' }}</span>
            </div>
            <p v-if="v.status === 'failed' && v.error" class="hint hint-error">{{ v.error }}</p>
          </div>
          <div class="flex gap-2 shrink-0">
            <NuxtLink v-if="v.status === 'ready'" :to="`/app/videos/${v.id}`" class="btn">Lihat clip</NuxtLink>
            <button v-if="v.status === 'uploaded'" class="btn btn-primary" @click="processing = v"><Scissors />Proses video</button>
            <button v-if="v.status === 'failed' && v.duration_sec" class="btn" @click="processing = v"><RotateCw />Coba lagi</button>
            <button v-if="v.status !== 'processing'" class="btn btn-ghost !px-2.5" :aria-label="`Hapus ${v.title}`" @click="remove(v)"><Trash2 /></button>
          </div>
        </li>
      </ul>
    </section>

    <ProcessDialog v-if="processing" :video="processing" @close="processing = null" @started="processing = null; load()" />
  </div>
</template>
