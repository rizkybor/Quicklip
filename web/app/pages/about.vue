<script setup lang="ts">
import { ArrowRight, Scissors, Captions, Mic, MonitorSmartphone, FileText, Send, ShieldCheck, Trash2, Cpu, BadgeCheck, ImagePlus } from 'lucide-vue-next'
useHead({
  title: 'Tentang Quicklip',
  meta: [{ name: 'description', content: 'Quicklip membantu kreator mengubah video panjang menjadi clip pendek siap publish untuk YouTube Shorts, Instagram, dan Facebook.' }],
})
const { token } = useApi()

const features = [
  { icon: Scissors, title: 'Pilih momen', body: 'Tiga mode: otomatis dengan AI, otomatis tanpa AI (analisis lokal), atau kamu tentukan sendiri titik mulai dan akhirnya. Clip bisa digabung, maksimal 3 menit.' },
  { icon: Captions, title: 'Caption & terjemahan', body: 'Transkripsi lokal dengan Whisper, caption per kata dengan lima gaya, dan terjemahan ke Bahasa Indonesia.' },
  { icon: Mic, title: 'Dubbing', body: 'Unggah rekaman suaramu sendiri. Rekaman ditranskripsi jadi caption dan diterjemahkan otomatis bila berbahasa lain.' },
  { icon: MonitorSmartphone, title: 'Format multi-platform', body: 'YouTube Shorts, Instagram Reels/Story/Feed, Facebook, atau resolusi custom. Atur zoom, posisi bingkai, dan filter warna langsung di preview, lalu cek tampilannya di bingkai desktop, tablet, atau ponsel.' },
  { icon: ImagePlus, title: 'Thumbnail', body: 'Dari frame clip mana pun, dengan 5 gaya teks dan 6 efek foto. JPG 4K sesuai saran YouTube: 2160×3840 untuk Shorts, 3840×2160 untuk video, 1:1 untuk podcast.' },
  { icon: FileText, title: 'Judul & deskripsi', body: 'Referensi judul sesuai niche video, template deskripsi, dan deskripsi otomatis yang ditulis AI bila tersambung.' },
  { icon: Send, title: 'Publish', body: 'Download MP4 atau publish ke YouTube dengan jadwal dan batas harian per channel.' },
]

const principles = [
  { icon: BadgeCheck, title: 'Kredit pemilik video', body: 'Atribusi wajib: clip dari link YouTube atau Vidio menyertakan nama pembuat asli dan link sumber di video dan deskripsi. Izin hak cipta dan penggunaan di luar itu sepenuhnya tanggung jawab pengguna, di luar tanggung jawab Quicklip.' },
  { icon: ShieldCheck, title: 'Anti judul asal-asalan', body: 'Judul yang generik atau clickbait berlebihan ditandai, supaya clip tetap jujur terhadap isinya.' },
  { icon: Trash2, title: 'Video sumber tidak disimpan selamanya', body: 'File video sumber dihapus otomatis setelah 7 hari (plan Free) atau 30 hari (plan berbayar). Clip yang sudah jadi tetap tersimpan.' },
  { icon: Cpu, title: 'AI hanya saat dibutuhkan', body: 'Transkripsi berjalan di server Quicklip. Teks transkrip baru dikirim ke penyedia AI (Claude bawaan, atau Gemini/GPT dengan kunci sendiri) saat kamu memakai fitur AI: analisis momen, niche, terjemahan, atau deskripsi otomatis.' },
]

const stack = ['Laravel', 'Nuxt', 'PostgreSQL', 'Redis', 'FFmpeg', 'Whisper', 'Claude oleh Anthropic']
</script>

<template>
  <div>
    <header class="max-w-[1100px] mx-auto px-6 h-16 flex items-center gap-6">
      <NuxtLink to="/" aria-label="Quicklip, ke beranda"><AppLogo :size="30" /></NuxtLink>
      <div class="ml-auto flex gap-2">
        <NuxtLink v-if="token" to="/app" class="btn btn-primary btn-sm">Buka dashboard</NuxtLink>
        <template v-else>
          <NuxtLink to="/login" class="btn btn-ghost btn-sm">Masuk</NuxtLink>
          <NuxtLink to="/register" class="btn btn-primary btn-sm">Coba gratis</NuxtLink>
        </template>
      </div>
    </header>

    <main class="max-w-[1100px] mx-auto px-6 pb-20">
      <section class="py-12 lg:py-20 grid lg:grid-cols-[1.2fr_1fr] gap-10 items-center">
        <div class="flex flex-col gap-5">
          <p class="eyebrow">Tentang Quicklip</p>
          <h1 class="text-[34px] leading-[40px] lg:text-[48px] lg:leading-[54px] font-extrabold tracking-tight">
            Dari video panjang ke clip pendek yang siap tayang.</h1>
          <p class="text-[17px] leading-7 text-muted max-w-[560px]">
            Quicklip dibuat untuk kreator Indonesia yang punya podcast, webinar, siaran langsung, atau rekaman pertandingan,
            dan ingin mengubahnya jadi clip pendek tanpa menghabiskan jam di timeline editor.
            Kamu tetap memegang kendali: setiap clip bisa diperiksa, dipotong ulang, dan diubah sebelum dipublikasikan.</p>
          <div class="flex flex-wrap gap-2">
            <NuxtLink :to="token ? '/app' : '/register'" class="btn btn-primary">{{ token ? 'Buka dashboard' : 'Mulai gratis' }}<ArrowRight /></NuxtLink>
            <NuxtLink to="/#cara-kerja" class="btn">Lihat cara kerja</NuxtLink>
          </div>
        </div>
        <div class="card p-8 grid place-items-center gap-6 bg-[radial-gradient(circle_at_30%_20%,rgb(200_245_66/.12),transparent_60%)]">
          <AppLogo :size="120" :wordmark="false" />
          <div class="text-center">
            <p class="text-2xl font-extrabold tracking-tight">Quicklip</p>
            <p class="hint mt-1">Q untuk quick, garis di bawahnya untuk potongan clip di timeline.</p>
          </div>
        </div>
      </section>

      <section class="flex flex-col gap-6" aria-labelledby="h-fitur">
        <h2 id="h-fitur" class="text-2xl font-bold tracking-tight">Apa yang dikerjakan Quicklip</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
          <article v-for="f in features" :key="f.title" class="card p-5 flex flex-col gap-2">
            <span class="size-9 rounded-md bg-accent-soft text-accent grid place-items-center"><component :is="f.icon" class="size-[18px]" /></span>
            <h3 class="font-semibold">{{ f.title }}</h3>
            <p class="text-[14px] leading-6 text-muted">{{ f.body }}</p>
          </article>
        </div>
      </section>

      <section class="mt-16 flex flex-col gap-6" aria-labelledby="h-prinsip">
        <div><h2 id="h-prinsip" class="text-2xl font-bold tracking-tight">Prinsip kami</h2>
          <p class="hint mt-1">Cara Quicklip memperlakukan karya orang lain dan data kamu.</p></div>
        <div class="grid sm:grid-cols-2 gap-3">
          <article v-for="p in principles" :key="p.title" class="card p-5 flex gap-4">
            <component :is="p.icon" class="size-5 text-accent shrink-0 mt-0.5" />
            <div><h3 class="font-semibold">{{ p.title }}</h3><p class="text-[14px] leading-6 text-muted mt-1">{{ p.body }}</p></div>
          </article>
        </div>
      </section>

      <section class="mt-16 card p-6 lg:p-8 flex flex-col lg:flex-row lg:items-center gap-6" aria-labelledby="h-stack">
        <div class="flex-1"><h2 id="h-stack" class="text-xl font-bold tracking-tight">Dibangun dengan</h2>
          <p class="hint mt-1">Komponen open source yang teruji, ditambah Claude untuk bagian yang butuh pemahaman bahasa.</p></div>
        <ul class="flex flex-wrap gap-2"><li v-for="t in stack" :key="t" class="chip">{{ t }}</li></ul>
      </section>
    </main>

    <footer class="border-t border-line">
      <div class="max-w-[1100px] mx-auto px-6 py-8 flex flex-wrap gap-4 justify-between hint text-xs">
        <span class="flex items-center gap-2"><AppLogo :size="18" :wordmark="false" />© 2026 Quicklip</span>
        <span class="flex gap-4"><NuxtLink to="/" class="hover:text-fg">Beranda</NuxtLink><span>Dibuat di Indonesia</span></span>
      </div>
    </footer>
  </div>
</template>
