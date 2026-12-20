<script setup lang="ts">
import { ArrowRight, Check } from 'lucide-vue-next'

useSeoMeta({
  title: 'Quicklip: podcast 60 menit jadi 10 YouTube Shorts',
  description: 'Upload video panjang, Quicklip memilih momen terkuat, memotong 9:16, memberi caption Bahasa Indonesia, lalu publish ke YouTube Shorts. Mulai gratis 30 menit per bulan.',
  ogTitle: 'Quicklip: podcast 60 menit jadi 10 YouTube Shorts',
  ogDescription: 'Clipper AI untuk kreator Indonesia. Harga rupiah, caption paham bahasa campur.',
  ogType: 'website',
})

const { token } = useApi()
const { data: plans } = await useAsyncData('plans', () =>
  $fetch<any>('/plans', { baseURL: useRuntimeConfig().public.apiBase }).then(r => r.data).catch(() => []))

const faqs = [
  { q: 'Video apa yang paling cocok?', a: 'Podcast, webinar, talkshow, dan livestream dengan obrolan yang padat. Video musik atau tanpa ucapan belum didukung karena pemilihan momen berbasis transkrip.' },
  { q: 'Bagaimana kredit dihitung?', a: '1 kredit = 1 menit video sumber yang dianalisis. Video 45 menit memakai 45 kredit, berapa pun jumlah clip yang dihasilkan. Edit, render ulang, dan download tidak memotong kredit. Kalau proses gagal, kredit kembali otomatis.' },
  { q: 'Apakah aman untuk monetisasi YouTube?', a: 'Quicklip sengaja membatasi 5 Shorts per channel per hari secara default, menolak judul clickbait generik, dan mendorong kamu merapikan setiap clip sebelum publish. Tetap pastikan kamu punya hak atas konten sumbernya.' },
  { q: 'Bisa memotong video orang lain?', a: 'Bisa. Tempel link YouTube publik atau video Vidio gratis. Atribusi wajib: nama pembuat asli dan link sumber otomatis dicantumkan di setiap clip, dan Quicklip menyarankan untuk tidak menghapusnya. Izin hak cipta dan penggunaan di luar itu sepenuhnya tanggung jawabmu, di luar tanggung jawab Quicklip.' },
  { q: 'Bayarnya pakai apa?', a: 'Rupiah, lewat QRIS, virtual account, e-wallet, atau kartu kredit. Tahunan hemat 20%.' },
]

useHead({
  script: [{
    type: 'application/ld+json',
    innerHTML: JSON.stringify([
      { '@context': 'https://schema.org', '@type': 'SoftwareApplication', name: 'Quicklip', applicationCategory: 'MultimediaApplication',
        operatingSystem: 'Web', offers: { '@type': 'Offer', price: '0', priceCurrency: 'IDR' } },
      { '@context': 'https://schema.org', '@type': 'FAQPage',
        mainEntity: faqs.map(f => ({ '@type': 'Question', name: f.q, acceptedAnswer: { '@type': 'Answer', text: f.a } })) },
    ]),
  }],
})

const demoWords = ['Gaji', 'pertama', 'gue', 'langsung', 'masuk', 'reksa', 'dana,', 'dan', 'itu', 'salah', 'besar.']
</script>

<template>
  <div>
    <header class="max-w-[1200px] mx-auto px-6 h-16 flex items-center gap-6">
      <NuxtLink to="/" aria-label="Quicklip, ke beranda"><AppLogo :size="30" /></NuxtLink>
      <nav class="hidden md:flex gap-5 text-sm text-muted ml-4">
        <a href="#cara-kerja" class="hover:text-fg">Cara kerja</a><a href="#harga" class="hover:text-fg">Harga</a><a href="#faq" class="hover:text-fg">FAQ</a><NuxtLink to="/about" class="hover:text-fg">Tentang</NuxtLink>
      </nav>
      <div class="ml-auto flex gap-2">
        <template v-if="token"><NuxtLink to="/app" class="btn btn-primary btn-sm">Buka dashboard</NuxtLink></template>
        <template v-else>
          <NuxtLink to="/login" class="btn btn-ghost btn-sm">Masuk</NuxtLink>
          <NuxtLink to="/register" class="btn btn-primary btn-sm">Coba gratis</NuxtLink>
        </template>
      </div>
    </header>

    <!-- Hero: produk asli di depan, angka konkret -->
    <section class="max-w-[1200px] mx-auto px-6 pt-16 pb-20 grid md:grid-cols-[1.1fr_1fr] gap-12 items-center">
      <div class="flex flex-col gap-6">
        <p class="eyebrow">Clipper AI untuk kreator Indonesia</p>
        <h1 class="text-[44px] md:text-[56px] leading-[1.05] font-extrabold tracking-[-0.02em]">Podcast 60 menit jadi 10 Shorts yang siap tayang.</h1>
        <p class="text-lg leading-7 text-muted max-w-[520px]">Upload video panjang. Quicklip membaca transkripnya, memilih momen yang bisa berdiri sendiri, memotong 9:16, memberi caption kata per kata, lalu publish ke YouTube. Kamu tinggal merapikan dan memutuskan.</p>
        <div class="flex gap-3">
          <NuxtLink to="/register" class="btn btn-primary btn-lg">Coba gratis 30 menit<ArrowRight /></NuxtLink>
          <a href="#cara-kerja" class="btn btn-lg">Lihat cara kerjanya</a>
        </div>
        <dl class="grid grid-cols-3 gap-6 pt-4 border-t border-line max-w-[520px]">
          <div><dt class="hint text-xs">Target waktu proses</dt><dd class="mono text-xl font-semibold">&lt; 12 mnt</dd><dd class="hint text-xs">untuk video 60 menit</dd></div>
          <div><dt class="hint text-xs">Harga mulai</dt><dd class="mono text-xl font-semibold">Rp495</dd><dd class="hint text-xs">per menit video</dd></div>
          <div><dt class="hint text-xs">Caption</dt><dd class="text-xl font-semibold">ID + EN</dd><dd class="hint text-xs">termasuk bahasa campur</dd></div>
        </dl>
      </div>

      <!-- miniatur editor asli -->
      <div class="card p-4 grid grid-cols-[1fr_200px] gap-4" aria-label="Tampilan editor Quicklip">
        <div class="flex flex-col gap-3 min-w-0">
          <div class="flex items-center justify-between"><span class="eyebrow">Transkrip</span><ScoreBadge :score="91" /></div>
          <p class="text-[14px] leading-7">
            <span class="text-muted">Jadi waktu itu gue baru lulus. </span>
            <template v-for="(w, i) in demoWords" :key="i"><span class="rounded px-px bg-accent-soft" :class="[i === 0 ? 'border-l-2 border-accent pl-1' : '', i === 3 ? 'underline decoration-info decoration-2 underline-offset-4' : '']">{{ w }}</span>{{ ' ' }}</template>
            <span class="text-muted">Kenapa? Karena gue nggak punya dana darurat.</span>
          </p>
          <ul class="flex flex-col gap-1 text-[12px] text-muted mt-auto">
            <li class="flex gap-1.5 items-center"><Check class="size-3.5 text-success" />Mulai & berhenti di batas kalimat</li>
            <li class="flex gap-1.5 items-center"><Check class="size-3.5 text-success" />Hook di 3 detik pertama</li>
            <li class="flex gap-1.5 items-center"><Check class="size-3.5 text-success" />Bisa dipahami tanpa video asli</li>
          </ul>
          <div class="relative h-8 rounded-md bg-surface-muted border border-line">
            <div v-for="n in 14" :key="n" class="absolute top-1/2 -translate-y-1/2 h-2.5 rounded-full"
              :style="{ left: `${n * 6.5 - 4}%`, width: '5%', background: n > 3 && n < 10 ? 'var(--accent)' : 'var(--border-strong)' }" />
            <div class="absolute inset-y-[-4px] w-0.5 bg-info" style="left: 41%" />
          </div>
        </div>
        <div class="relative aspect-[9/16] rounded-lg bg-ink-950 overflow-hidden border border-line [container-type:inline-size]">
          <div class="absolute inset-0 grid place-items-center"><div class="w-[46%] aspect-square rounded-full bg-ink-700 -translate-y-[30%]" /></div>
          <div class="absolute inset-x-[34%] top-[47%] h-[40%] rounded-t-full bg-ink-700" />
          <p class="absolute inset-x-2 top-[66%] text-center font-extrabold text-[15cqw] leading-tight text-white" style="-webkit-text-stroke: .09em #000; paint-order: stroke fill">gue <span class="text-volt-400">langsung</span></p>
          <span class="absolute right-2 bottom-2 mono text-[10px] px-1 rounded-sm bg-ink-950/80 text-ink-100">0:42</span>
        </div>
      </div>
    </section>

    <!-- Cara kerja: alur nyata, bukan grid 3 kartu -->
    <section id="cara-kerja" class="border-y border-line bg-surface-muted">
      <div class="max-w-[1200px] mx-auto px-6 py-20 flex flex-col gap-10">
        <div class="max-w-[640px]"><h2 class="text-[28px] leading-9 font-bold">Dari satu video panjang ke jadwal Shorts seminggu</h2>
          <p class="hint mt-2 text-base">Ilustrasi alur untuk podcast keuangan 58 menit.</p></div>
        <ol class="grid md:grid-cols-4 gap-px bg-[var(--border)] rounded-lg overflow-hidden border border-line">
          <li v-for="(s, i) in [
            { t: 'Upload', d: 'File 1,8 GB diunggah berpotongan; koneksi putus tidak mengulang dari nol.', m: 'Estimasi: 58 kredit' },
            { t: 'Transkrip & analisis', d: 'Transkrip per kata, lalu AI menilai setiap segmen: hook, angka, kontras, konteks.', m: 'Hanya clip yang lolos quality gate' },
            { t: 'Rapikan', d: 'Klik kata untuk trim, perbaiki ejaan nama, pilih template caption, pilih judul.', m: 'Edit tidak memotong kredit' },
            { t: 'Publish', d: 'Langsung atau terjadwal ke channel YouTube, maksimal 5 per hari per channel.', m: 'Mis. Sen–Jum, 19.00 WIB' },
          ]" :key="s.t" class="bg-bg p-5 flex flex-col gap-2">
            <span class="mono text-xs text-muted">0{{ i + 1 }}</span>
            <h3 class="font-semibold">{{ s.t }}</h3>
            <p class="text-[13px] leading-5 text-muted">{{ s.d }}</p>
            <p class="mono text-xs mt-auto pt-2 text-accent-text">{{ s.m }}</p>
          </li>
        </ol>
        <div class="grid md:grid-cols-2 gap-6">
          <div class="card p-5">
            <p class="eyebrow">Judul yang ditolak Quicklip</p>
            <p class="mt-2 line-through text-muted">Kamu TIDAK AKAN PERCAYA ini!!! 😱🔥</p>
            <p class="hint hint-error text-xs mt-1">Frasa generik, huruf kapital berlebihan, emoji berlebihan.</p>
          </div>
          <div class="card p-5">
            <p class="eyebrow">Judul yang disarankan</p>
            <p class="mt-2 font-semibold">Kenapa dana darurat dulu, baru reksa dana</p>
            <p class="hint text-xs mt-1">Menyebut topik nyata dari clip, 1 hashtag #Shorts + 2–4 topik.</p>
          </div>
        </div>
      </div>
    </section>

    <section id="harga" class="max-w-[1200px] mx-auto px-6 py-20 flex flex-col gap-8">
      <div><h2 class="text-[28px] leading-9 font-bold">Harga dalam rupiah</h2><p class="hint mt-2 text-base">1 kredit = 1 menit video sumber. Edit dan render ulang tidak memotong kredit.</p></div>
      <div class="grid md:grid-cols-4 gap-3">
        <div v-for="p in plans" :key="p.code" class="card p-5 flex flex-col gap-3" :class="p.code === 'pro' ? '!border-accent' : ''">
          <h3 class="font-semibold">{{ p.name }}</h3>
          <p><span class="text-3xl font-bold">{{ rupiah(p.price_idr) }}</span><span class="hint">/bln</span></p>
          <p class="mono text-[13px]">{{ p.monthly_credits }} menit / bulan</p>
          <ul class="text-[13px] leading-5 text-muted flex flex-col gap-1">
            <li>{{ p.features.watermark ? '720p dengan watermark' : '1080p tanpa watermark' }}</li>
            <li>{{ p.max_channels === 0 ? 'Download saja' : p.max_channels >= 100 ? 'Channel tanpa batas' : `${p.max_channels} channel YouTube` }}</li>
            <li v-if="p.features.schedule">Jadwal publish</li>
            <li v-if="p.features.prompt_clipping">Cari momen dengan prompt</li>
            <li v-if="p.features.members">Tim & approval klien</li>
          </ul>
          <NuxtLink to="/register" class="btn btn-sm mt-auto" :class="p.code === 'pro' ? 'btn-primary' : ''">{{ p.code === 'free' ? 'Mulai gratis' : `Pilih ${p.name}` }}</NuxtLink>
        </div>
      </div>
    </section>

    <section id="faq" class="border-t border-line">
      <div class="max-w-[760px] mx-auto px-6 py-20 flex flex-col gap-6">
        <h2 class="text-[28px] leading-9 font-bold">Pertanyaan yang sering masuk</h2>
        <details v-for="f in faqs" :key="f.q" class="card p-4 group">
          <summary class="font-semibold cursor-pointer list-none flex justify-between gap-4">{{ f.q }}<span class="text-muted group-open:rotate-45 transition-transform">+</span></summary>
          <p class="mt-2 text-[15px] leading-6 text-muted">{{ f.a }}</p>
        </details>
      </div>
    </section>

    <footer class="border-t border-line">
      <div class="max-w-[1200px] mx-auto px-6 py-8 flex justify-between hint text-xs">
        <span class="flex items-center gap-2"><AppLogo :size="18" :wordmark="false" />© 2026 Quicklip</span>
        <span class="flex gap-4"><NuxtLink to="/about" class="hover:text-fg">Tentang Quicklip</NuxtLink><span>Dibuat di Indonesia</span></span>
      </div>
    </footer>
  </div>
</template>
