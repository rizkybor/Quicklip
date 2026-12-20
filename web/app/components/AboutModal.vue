<script setup lang="ts">
/** "Tentang Quicklip" versi ringkas untuk di dalam dashboard. Halaman lengkapnya (/about) ada di landing page. */
import { X, Scissors, Captions, Mic, MonitorSmartphone, FileText, Send, ImagePlus } from 'lucide-vue-next'
const emit = defineEmits<{ close: [] }>()
const closeBtn = ref<HTMLButtonElement>()

const features = [
  { icon: Scissors, title: 'Pilih momen', body: 'AI, analisis lokal, atau manual. Clip bisa digabung, maks 3 menit.' },
  { icon: Captions, title: 'Caption & terjemahan', body: 'Whisper lokal, caption per kata, terjemahan ke Indonesia.' },
  { icon: Mic, title: 'Dubbing', body: 'Unggah rekaman suaramu, caption & terjemahan otomatis.' },
  { icon: MonitorSmartphone, title: 'Multi-platform', body: 'Shorts, Reels, Story, Feed, Facebook, atau custom. Filter warna & pratinjau perangkat.' },
  { icon: ImagePlus, title: 'Thumbnail', body: '5 gaya teks, 6 efek, JPG 4K sesuai saran YouTube.' },
  { icon: FileText, title: 'Judul & deskripsi', body: 'Referensi niche, template, dan deskripsi otomatis.' },
  { icon: Send, title: 'Publish', body: 'Download MP4 atau publish terjadwal ke YouTube.' },
]

function onKey(e: KeyboardEvent) { if (e.key === 'Escape') emit('close') }
onMounted(() => { document.addEventListener('keydown', onKey); nextTick(() => closeBtn.value?.focus()) })
onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 bg-ink-950/60 grid items-end sm:place-items-center sm:p-4" @click.self="emit('close')">
      <div class="card w-full max-w-[560px] p-5 sm:p-6 flex flex-col gap-5 max-h-[92dvh] overflow-y-auto !rounded-b-none sm:!rounded-lg pb-[calc(20px+env(safe-area-inset-bottom))] sm:pb-6"
        style="box-shadow: var(--shadow-overlay)" role="dialog" aria-modal="true" aria-labelledby="about-title">
        <div class="flex items-start gap-3">
          <AppLogo :size="40" :wordmark="false" />
          <div class="flex-1 min-w-0">
            <h2 id="about-title" class="text-lg font-bold leading-6">Tentang Quicklip</h2>
            <p class="hint text-sm">Ubah video panjang jadi clip pendek siap publish.</p>
          </div>
          <button ref="closeBtn" class="btn btn-ghost btn-sm !px-2 -mr-1" aria-label="Tutup" @click="emit('close')"><X /></button>
        </div>

        <ul class="grid sm:grid-cols-2 gap-2">
          <li v-for="f in features" :key="f.title" class="rounded-md border border-line p-3 flex gap-3">
            <span class="size-8 rounded-md bg-accent-soft text-accent-text grid place-items-center shrink-0"><component :is="f.icon" class="size-4" /></span>
            <span class="min-w-0">
              <span class="block text-sm font-semibold">{{ f.title }}</span>
              <span class="block hint text-xs leading-snug">{{ f.body }}</span>
            </span>
          </li>
        </ul>

        <p class="hint text-xs leading-relaxed">
          Clip dari link YouTube atau Vidio wajib mencantumkan atribusi pembuat aslinya; izin hak cipta dan penggunaan di luar itu tanggung jawab pengguna, di luar tanggung jawab Quicklip. Video sumber dihapus otomatis
          setelah 7 hari (Free) atau 30 hari (berbayar). AI hanya dipakai saat fitur AI dijalankan, lewat penyedia
          yang dipilih di Pengaturan → AI.
        </p>
        <p class="text-xs text-muted">© {{ new Date().getFullYear() }} Quicklip · Dibuat di Indonesia</p>
      </div>
    </div>
  </Teleport>
</template>
