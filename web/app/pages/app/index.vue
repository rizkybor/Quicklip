<script setup lang="ts">
import { Scissors, Trash2, RotateCw, Film, Clapperboard, Loader, Coins, Youtube, Upload, ChevronRight, Link2, HardDrive } from 'lucide-vue-next'
definePageMeta({ layout: 'app', middleware: 'auth' })
const NuxtLinkCmp = resolveComponent('NuxtLink')
/** Ringkasan file sumber, mis. "2,47 GB · 1080p · MP4 · AV1". */
const specLine = (v: any) => [bytes(v.size_bytes), v.width && v.height ? `${Math.min(v.width, v.height)}p` : null, v.format].filter(Boolean).join(' · ')
useHead({ title: 'Video · Quicklip' })
const { api } = useApi()
const toast = useToast()
const { user, workspace } = useSession()
const videos = ref<any[]>([])
const loading = ref(true)
const processing = ref<any>(null)
const filter = ref<'all' | 'ready' | 'active' | 'todo'>('all')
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

const ACTIVE = ['processing', 'uploading', 'importing']
const groups = {
  all: () => true,
  ready: (v: any) => v.status === 'ready',
  active: (v: any) => ACTIVE.includes(v.status),
  todo: (v: any) => ['uploaded', 'failed'].includes(v.status),
}
const shown = computed(() => videos.value.filter(groups[filter.value]))
const count = (k: keyof typeof groups) => videos.value.filter(groups[k]).length
const TABS = [
  { k: 'all', l: 'Semua' }, { k: 'ready', l: 'Selesai' }, { k: 'active', l: 'Berjalan' }, { k: 'todo', l: 'Perlu aksi' },
] as const

const stats = computed<any[]>(() => [
  { label: 'Video', value: videos.value.length, icon: Film },
  { label: 'Clip dibuat', short: 'Clip', value: videos.value.reduce((n, v) => n + (v.clips_count || 0), 0), icon: Clapperboard },
  { label: 'Sedang berjalan', short: 'Berjalan', value: count('active'), icon: Loader },
  { label: 'Sisa kredit', short: 'Kredit', value: workspace.value?.credit_balance ?? 0, icon: Coins, suffix: 'mnt', to: '/app/settings#billing' },
])
const greeting = computed(() => {
  const h = new Date().getHours()
  return `${h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 19 ? 'Selamat sore' : 'Selamat malam'}, ${(user.value?.name || '').split(' ')[0]}`
})
const openTo = (v: any) => (['ready', 'expired'].includes(v.status) ? `/app/videos/${v.id}` : undefined)
</script>

<template>
  <div class="app-page flex flex-col gap-5 lg:gap-8">
    <header class="flex flex-col gap-1">
      <p class="eyebrow">{{ greeting }}</p>
      <h1 class="page-title">Video</h1>
      <p class="page-sub">Upload video panjang atau tempel link YouTube/Vidio. Quicklip mencari momen terbaik untuk Shorts.</p>
    </header>

    <!-- ringkasan -->
    <!-- mobile: satu kartu ringkas 4 kolom; desktop: 4 tile -->
    <section aria-label="Ringkasan" class="card lg:!bg-transparent lg:!border-0 grid grid-cols-4 lg:gap-4 divide-x divide-[var(--border)] lg:divide-x-0">
      <component :is="s.to ? NuxtLinkCmp : 'div'" v-for="s in stats" :key="s.label" :to="s.to"
        class="px-2 py-3 lg:rounded-lg lg:border lg:border-line lg:bg-surface lg:px-4 lg:py-4 flex flex-col items-center lg:items-start gap-0.5 lg:gap-2 text-center lg:text-left min-w-0"
        :class="s.to ? 'tap lg:hover:border-line-strong transition-colors' : ''">
        <span class="mono text-[18px] leading-6 lg:text-[28px] lg:leading-9 font-semibold order-1 lg:order-2">{{ s.value }}<span v-if="s.suffix" class="hidden lg:inline text-xs text-muted font-normal ml-1">{{ s.suffix }}</span></span>
        <span class="flex items-center gap-1.5 text-[11px] lg:text-xs text-muted font-medium order-2 lg:order-1 truncate max-w-full">
          <component :is="s.icon" class="hidden lg:block size-3.5" /><span class="lg:hidden">{{ s.short ?? s.label }}</span><span class="hidden lg:inline">{{ s.label }}</span></span>
      </component>
    </section>

    <UploadPanel @uploaded="(v) => { load(); if (v.status === 'uploaded') processing = v }" @imported="load" />

    <section class="flex flex-col gap-3">
      <div class="flex items-center gap-3">
        <h2 class="section-title mr-auto">Video kamu</h2>
      </div>
      <!-- filter: segmented control, bisa digeser di layar kecil -->
      <div class="-mx-4 px-4 sm:mx-0 sm:px-0 overflow-x-auto [scrollbar-width:none]">
        <div class="inline-flex gap-1 p-1 rounded-[12px] bg-surface-muted border border-line" role="tablist">
          <button v-for="t in TABS" :key="t.k" role="tab" :aria-selected="filter === t.k"
            class="tap h-8 lg:h-7 px-3 rounded-[9px] text-[13px] font-semibold whitespace-nowrap transition-colors flex items-center gap-1.5"
            :class="filter === t.k ? 'bg-surface text-fg shadow-sm' : 'text-muted hover:text-fg'" @click="filter = t.k">
            {{ t.l }}<span class="mono text-[11px] text-muted">{{ count(t.k) }}</span>
          </button>
        </div>
      </div>

      <div v-if="loading" class="flex flex-col gap-2.5">
        <div v-for="i in 3" :key="i" class="card h-[88px] lg:h-[96px] animate-pulse bg-surface-muted" />
      </div>

      <div v-else-if="!videos.length" class="card px-6 py-12 flex flex-col items-center text-center gap-3">
        <span class="size-12 rounded-full bg-accent-soft text-accent grid place-items-center"><Upload class="size-5" /></span>
        <p class="font-semibold">Belum ada video</p>
        <p class="hint max-w-[420px]">Mulai dengan podcast, webinar, atau pertandingan. Quicklip memotongnya jadi Shorts 9:16 lengkap dengan caption.</p>
      </div>

      <p v-else-if="!shown.length" class="card p-6 hint text-center">Tidak ada video di kategori ini.</p>

      <ul v-else class="flex flex-col gap-2.5 lg:gap-0 lg:rounded-lg lg:border lg:border-line lg:bg-surface lg:divide-y lg:divide-[var(--border)]">
        <li v-for="v in shown" :key="v.id" class="card lg:!border-0 lg:!rounded-none lg:!bg-transparent p-3 lg:p-4 flex flex-col gap-3">
          <div class="flex gap-3 lg:gap-4 items-start lg:items-center">
            <component :is="openTo(v) ? NuxtLinkCmp : 'div'" :to="openTo(v)"
              class="relative w-[112px] lg:w-[152px] aspect-video rounded-[10px] bg-canvas overflow-hidden shrink-0 border border-line tap">
              <img v-if="v.thumbnail_url" :src="v.thumbnail_url" alt="" class="size-full object-cover" loading="lazy">
              <Film v-else class="size-5 text-muted absolute inset-0 m-auto" />
              <span v-if="v.duration_sec" class="absolute right-1 bottom-1 mono text-[10px] lg:text-[11px] px-1 rounded bg-ink-950/80 text-ink-100">{{ duration(v.duration_sec) }}</span>
            </component>

            <div class="flex-1 min-w-0 flex flex-col gap-1.5">
              <component :is="openTo(v) ? NuxtLinkCmp : 'span'" :to="openTo(v)"
                class="font-semibold text-[15px] leading-5 line-clamp-2 lg:line-clamp-1" :class="openTo(v) ? 'hover:underline' : ''">{{ v.title }}</component>
              <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs lg:text-[13px] text-muted">
                <StatusPill :status="v.status" />
                <span class="inline-flex items-center gap-1">
                  <Youtube v-if="v.origin === 'youtube'" class="size-3.5" /><Link2 v-else-if="v.origin === 'vidio'" class="size-3.5" aria-label="Vidio" /><Upload v-else class="size-3.5" />{{ relative(v.created_at) }}
                </span>
                <span v-if="v.size_bytes && !['uploading', 'importing'].includes(v.status)" class="inline-flex items-center gap-1 whitespace-nowrap"
                  :title="v.width ? `${v.width}×${v.height}` : 'Ukuran file sumber'">
                  <HardDrive class="size-3.5 shrink-0" aria-hidden="true" /><span class="mono">{{ specLine(v) }}</span>
                </span>
                <span v-if="v.status === 'ready'">{{ v.clips_count }} clip</span>
              </div>
            </div>

            <!-- aksi desktop -->
            <div class="hidden lg:flex gap-2 shrink-0 items-center">
              <NuxtLink v-if="v.status === 'ready'" :to="`/app/videos/${v.id}`" class="btn btn-sm">Lihat clip<ChevronRight /></NuxtLink>
              <button v-if="v.status === 'uploaded'" class="btn btn-primary btn-sm" @click="processing = v"><Scissors />Proses</button>
              <button v-if="v.status === 'failed' && v.duration_sec" class="btn btn-sm" @click="processing = v"><RotateCw />Coba lagi</button>
              <button v-if="!ACTIVE.includes(v.status)" class="btn btn-ghost btn-sm !px-2" :aria-label="`Hapus ${v.title}`" @click="remove(v)"><Trash2 /></button>
            </div>
            <!-- mobile: hapus di pojok, masuk ke detail lewat ketuk -->
            <button v-if="!ACTIVE.includes(v.status)" class="lg:hidden -mr-1 -mt-1 size-10 grid place-items-center rounded-full text-muted tap"
              :aria-label="`Hapus ${v.title}`" @click="remove(v)"><Trash2 class="size-[18px]" /></button>
          </div>

          <JobProgress v-if="v.status === 'processing' && v.latest_job" :job="v.latest_job" class="lg:pl-[168px] lg:max-w-[700px]" />
          <div v-if="v.status === 'importing'" class="lg:pl-[168px] lg:max-w-[700px] flex items-center gap-3">
            <div class="flex-1 h-1.5 rounded-full bg-line-strong overflow-hidden">
              <span class="block h-full bg-info transition-[width]" :style="{ width: v.size_bytes ? `${Math.min(100, (v.uploaded_bytes / v.size_bytes) * 100)}%` : '4%' }" />
            </div>
            <span class="mono text-xs text-muted shrink-0">{{ v.size_bytes ? `${bytes(v.uploaded_bytes)} / ${bytes(v.size_bytes)}` : 'memeriksa link…' }}</span>
          </div>
          <p v-if="v.status === 'failed' && v.error" class="hint hint-error lg:pl-[168px]">{{ v.error }}</p>

          <!-- aksi mobile: satu tombol utama selebar kartu -->
          <div v-if="['uploaded', 'ready'].includes(v.status) || (v.status === 'failed' && v.duration_sec)" class="lg:hidden">
            <NuxtLink v-if="v.status === 'ready'" :to="`/app/videos/${v.id}`" class="btn w-full">Lihat {{ v.clips_count }} clip<ChevronRight /></NuxtLink>
            <button v-else-if="v.status === 'uploaded'" class="btn btn-primary w-full" @click="processing = v"><Scissors />Proses video · {{ v.credit_cost }} kredit</button>
            <button v-else class="btn w-full" @click="processing = v"><RotateCw />Coba lagi</button>
          </div>
        </li>
      </ul>
    </section>

    <ProcessDialog v-if="processing" :video="processing" @close="processing = null" @started="processing = null; load()" />
  </div>
</template>
