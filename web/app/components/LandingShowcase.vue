<script setup lang="ts">
import { ChevronDown, Film, Clapperboard, PanelsTopLeft, ImagePlus, Send, Settings2, Check } from 'lucide-vue-next'

// Showcase menu dashboard untuk landing page. Mockup layar adalah ilustrasi CSS yang meniru
// tata letak dashboard asli (bukan screenshot), jadi ringan dan selalu sesuai tema.
const items = [
  { k: 'video', icon: Film, menu: 'Dashboard › Video', t: 'Pustaka video',
    d: 'Semua video sumber di satu tempat: upload file, tempel link YouTube atau Vidio, lalu pantau prosesnya.',
    pts: ['Upload hingga 3 GB, berpotongan & bisa dilanjutkan', 'Mode proses AI, analisis lokal, atau potong manual', 'Durasi, ukuran, dan format file terlihat di daftar'] },
  { k: 'clips', icon: Clapperboard, menu: 'Video › Clip', t: 'Clip terpilih',
    d: 'Momen terbaik diurutkan dengan skor. Pilih beberapa untuk digabung jadi satu clip.',
    pts: ['Skor hook, angka, kontras, dan konteks per clip', 'Gabung hingga 3 menit dari beberapa momen', 'Progres render tampil langsung di kartu'] },
  { k: 'editor', icon: PanelsTopLeft, menu: 'Clip › Editor', t: 'Editor clip',
    d: 'Transkrip, pratinjau, dan pengaturan dalam satu layar. Panel kiri dan kanan bisa disembunyikan.',
    pts: ['Klik kata untuk trim atau koreksi', 'Pratinjau di bingkai Desktop, Tablet, Mobile', 'Caption, filter warna, audio, dubbing, format output'] },
  { k: 'thumb', icon: ImagePlus, menu: 'Editor › Thumbnail', t: 'Thumbnail',
    d: 'Ambil frame dari clip, tulis judul, pilih gaya. Bisa juga dipasang di detik pertama video.',
    pts: ['5 gaya teks dan 6 efek foto', 'JPG 4K: 2160×3840, 3840×2160, 2160×2160', 'Tanpa watermark, kredit sumber tetap tampil'] },
  { k: 'publish', icon: Send, menu: 'Dashboard › Publikasi', t: 'Publikasi',
    d: 'Publish langsung atau terjadwal. Setiap tahap terlihat: render, upload, tayang.',
    pts: ['Jadwal per channel, maksimal 5 Shorts per hari', 'Status render → upload → tayang secara langsung', 'Riwayat dan link video di halaman Publikasi'] },
  { k: 'settings', icon: Settings2, menu: 'Dashboard › Pengaturan', t: 'Pengaturan',
    d: 'Hubungkan channel, pilih AI, atur watermark, backsound, dan kosakata khusus.',
    pts: ['Kunci Claude, Gemini, GPT, atau API kompatibel OpenAI', 'Plan, kredit, dan riwayat pemakaian', 'Watermark channel dan pustaka backsound'] },
] as const

type Key = typeof items[number]['k']
const active = ref<Key>('video')
const auto = ref(true)
const paused = ref(false)
const DURATION = 7000
let timer: ReturnType<typeof setInterval> | undefined

function open(k: Key) {
  auto.value = false
  active.value = k
}
function next() {
  const i = items.findIndex(it => it.k === active.value)
  active.value = items[(i + 1) % items.length]!.k
}
onMounted(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) { auto.value = false; return }
  timer = setInterval(() => { if (auto.value && !paused.value) next() }, DURATION)
})
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
  <section id="showcase" class="relative overflow-hidden border-y border-line bg-surface-muted">
    <div class="sc-glow" aria-hidden="true" />
    <div class="relative max-w-[1200px] mx-auto px-6 py-20 flex flex-col gap-10">
      <div class="max-w-[640px]">
        <p class="eyebrow">Showcase</p>
        <h2 class="text-[28px] leading-9 font-bold mt-1">Isi dashboard Quicklip</h2>
        <p class="hint mt-2 text-base">Enam menu yang paling sering dipakai, dari video mentah sampai Shorts tayang.</p>
      </div>

      <div class="grid lg:grid-cols-[minmax(0,420px)_minmax(0,1fr)] gap-8 items-start"
        @mouseenter="paused = true" @mouseleave="paused = false">
        <!-- akordeon -->
        <div class="flex flex-col gap-2">
          <div v-for="(it, i) in items" :key="it.k" class="sc-item" :class="{ 'is-open': active === it.k }">
            <h3>
              <button type="button" class="w-full flex items-center gap-3 p-4 text-left cursor-pointer"
                :aria-expanded="active === it.k" :aria-controls="`sc-${it.k}`" @click="open(it.k)">
                <span class="sc-icon"><component :is="it.icon" class="size-4" /></span>
                <span class="flex-1 min-w-0">
                  <span class="block font-semibold">{{ it.t }}</span>
                  <span class="block mono text-[11px] text-muted mt-0.5">0{{ i + 1 }} · {{ it.menu }}</span>
                </span>
                <ChevronDown class="size-4 text-muted transition-transform duration-300" :class="active === it.k ? 'rotate-180' : ''" />
              </button>
            </h3>
            <div :id="`sc-${it.k}`" class="sc-body" role="region">
              <div class="min-h-0 overflow-hidden">
                <div class="px-4 pb-4 flex flex-col gap-3">
                  <p class="text-[14px] leading-6 text-muted">{{ it.d }}</p>
                  <ul class="flex flex-col gap-1.5 text-[13px]">
                    <li v-for="p in it.pts" :key="p" class="flex gap-2 items-start"><Check class="size-3.5 mt-1 text-accent-text shrink-0" />{{ p }}</li>
                  </ul>
                  <!-- di layar kecil mockup tampil di dalam item -->
                  <div class="lg:hidden pt-1"><ShowcaseScreen :screen="it.k" /></div>
                </div>
              </div>
            </div>
            <span v-if="active === it.k && auto" :key="`${it.k}-bar`" class="sc-bar" :class="{ paused }" :style="{ animationDuration: `${DURATION}ms` }" />
          </div>
        </div>

        <!-- mockup layar (desktop) -->
        <div class="hidden lg:block lg:sticky lg:top-6">
          <Transition name="sc-swap" mode="out-in">
            <ShowcaseScreen :key="active" :screen="active" />
          </Transition>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.sc-glow { position: absolute; inset: -30% -10% auto auto; width: 720px; height: 720px; border-radius: 50%;
  background: radial-gradient(closest-side, rgb(200 245 66 / .10), transparent); pointer-events: none; }

.sc-item { position: relative; border: 1px solid var(--border); border-radius: 12px; background: var(--bg);
  transition: border-color .3s, box-shadow .3s, background .3s; overflow: hidden; }
.sc-item:hover { border-color: var(--border-strong); }
.sc-item.is-open { border-color: rgb(200 245 66 / .45);
  background: linear-gradient(180deg, rgb(200 245 66 / .06), transparent 60%), var(--bg);
  box-shadow: 0 0 0 1px rgb(200 245 66 / .12), 0 18px 40px -24px rgb(200 245 66 / .35); }
.sc-icon { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 9px; flex-shrink: 0;
  border: 1px solid var(--border); color: var(--text-muted); transition: all .3s; }
.is-open .sc-icon { background: var(--accent); border-color: var(--accent); color: var(--accent-fg); }

.sc-body { display: grid; grid-template-rows: 0fr; transition: grid-template-rows .4s cubic-bezier(.2,.8,.2,1); }
.is-open .sc-body { grid-template-rows: 1fr; }

.sc-bar { position: absolute; left: 0; bottom: 0; height: 2px; width: 100%; background: var(--accent);
  transform-origin: left; animation: sc-fill linear forwards; }
.sc-bar.paused { animation-play-state: paused; }
@keyframes sc-fill { from { transform: scaleX(0) } to { transform: scaleX(1) } }

.sc-swap-enter-active, .sc-swap-leave-active { transition: opacity .25s, transform .25s; }
.sc-swap-enter-from { opacity: 0; transform: translateY(8px) scale(.99); }
.sc-swap-leave-to { opacity: 0; transform: translateY(-6px) scale(.99); }

@media (prefers-reduced-motion: reduce) {
  .sc-body, .sc-item, .sc-swap-enter-active, .sc-swap-leave-active { transition: none; }
}
</style>
