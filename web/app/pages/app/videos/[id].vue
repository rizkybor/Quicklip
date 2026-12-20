<script setup lang="ts">
import { ArrowLeft, Scissors } from 'lucide-vue-next'
definePageMeta({ layout: 'app', middleware: 'auth' })
const route = useRoute()
const { api } = useApi()
const toast = useToast()
const video = ref<any>(null)
const clips = ref<any[]>([])
const tab = ref<'best' | 'other'>('best')
const reprocess = ref(false)
const manualOpen = ref(false)
let timer: any

const best = computed(() => clips.value.filter(c => c.visible))
const other = computed(() => clips.value.filter(c => !c.visible))
useHead(() => ({ title: `${video.value?.title ?? 'Video'} · Quicklip` }))

async function load() {
  try {
    const [v, c] = await Promise.all([api<any>(`/videos/${route.params.id}`), api<any>(`/videos/${route.params.id}/clips`)])
    const wasProcessing = video.value?.status === 'processing'
    video.value = v.data
    clips.value = c.data
    if (wasProcessing && v.data.status === 'ready') toast.success(`${best.value.length} clip siap ditinjau`, 'Urut dari viral score tertinggi.')
    if (wasProcessing && v.data.status === 'failed') toast.error('Proses gagal', `${v.data.error} Kredit sudah dikembalikan.`)
  } catch (e: any) { toast.error('Gagal memuat', e.message) }
  clearTimeout(timer)
  const busy = video.value?.status === 'processing' || clips.value.some(c => ['queued', 'rendering'].includes(c.render_status))
  if (busy) timer = setTimeout(load, 2000)
}
onMounted(load)

const deleting = ref<string | null>(null)
async function removeClip(c: any) {
  if (!confirm(`Hapus clip “${c.hook}”? Tindakan ini tidak bisa dibatalkan.`)) return
  deleting.value = c.id
  try {
    await api(`/clips/${c.id}`, { method: 'DELETE' })
    clips.value = clips.value.filter(x => x.id !== c.id)
    toast.success('Clip dihapus')
  } catch (e: any) {
    toast.error('Tidak bisa menghapus', e.message)
  } finally { deleting.value = null }
}
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <div v-if="video" class="app-page !max-w-[1180px] flex flex-col gap-5 lg:gap-6">
    <NuxtLink to="/app" class="hint inline-flex items-center gap-1 hover:text-fg w-fit"><ArrowLeft class="size-4" />Semua video</NuxtLink>
    <header class="flex flex-col lg:flex-row lg:items-end gap-3 lg:gap-6">
      <div class="flex-1 min-w-0">
        <h1 class="page-title line-clamp-2 lg:truncate">{{ video.title }}</h1>
        <p class="hint mono">{{ duration(video.duration_sec) }} · {{ video.width }}×{{ video.height }}</p>
      </div>
      <div class="grid grid-cols-2 lg:flex gap-2 shrink-0">
        <button v-if="video.status === 'ready'" class="btn btn-primary" @click="manualOpen = true"><Scissors />Clip manual</button>
        <button v-if="['ready', 'failed'].includes(video.status)" class="btn" @click="reprocess = true">Proses ulang</button>
      </div>
    </header>

    <section v-if="video.status === 'processing' && video.latest_job" class="card p-4 flex flex-col gap-3">
      <div class="flex justify-between items-baseline">
        <span class="font-semibold">{{ video.latest_job.settings?.analysis === 'manual' ? 'Menyiapkan video' : 'Menganalisis video' }}</span>
        <span class="hint">Halaman ini diperbarui otomatis</span>
      </div>
      <JobProgress :job="video.latest_job" />
    </section>
    <p v-if="video.status === 'failed'" class="card p-4 hint hint-error">{{ video.error }} Kredit untuk job ini sudah dikembalikan.</p>

    <template v-if="clips.length">
      <div class="flex gap-1 border-b border-line overflow-x-auto [scrollbar-width:none]" role="tablist">
        <button v-for="t in [{ k: 'best', l: `Clip terbaik (${best.length})` }, { k: 'other', l: `Kandidat lain (${other.length})` }]" :key="t.k"
          role="tab" :aria-selected="tab === t.k" class="h-10 px-3 -mb-px border-b-2 text-sm font-semibold transition-colors"
          :class="tab === t.k ? 'border-accent text-fg' : 'border-transparent text-muted hover:text-fg'" @click="tab = t.k as any">{{ t.l }}</button>
      </div>
      <p v-if="tab === 'other'" class="hint -mt-2">Skor di bawah 40: biasanya butuh konteks atau hook-nya lemah. Tetap bisa diedit dan dipakai.</p>
      <div class="grid grid-cols-2 sm:grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-3 lg:gap-4">
        <ClipCard v-for="c in (tab === 'best' ? best : other)" :key="c.id" :clip="c" :deleting="deleting === c.id" @delete="removeClip" />
      </div>
    </template>

    <p v-if="video.status === 'ready' && !clips.length" class="card p-6 hint text-center">
      Video siap. Klik <b>Buat clip manual</b> untuk memilih bagian sendiri, atau <b>Proses ulang</b> untuk mencari momen otomatis.
    </p>
    <ManualClipDialog v-if="manualOpen" :video="video" @close="manualOpen = false" />
    <ProcessDialog v-if="reprocess" :video="video" @close="reprocess = false" @started="reprocess = false; load()" />
  </div>
</template>
