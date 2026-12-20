<script setup lang="ts">
import { Heart, MessageSquare, Share2, Repeat2, Bookmark, Home, Plus, Search, Bell, Menu, Mic, Play, Volume2, ArrowUp, ArrowDown, Wifi, BatteryFull, Library, CircleUser, MoreVertical } from 'lucide-vue-next'
/**
 * Mockup perangkat silver untuk pratinjau clip: desktop (monitor 16:10 bergaya iMac), tablet (3:4), ponsel (9:19,5).
 * Dengan `chrome`, layar diisi tampilan mirip pemutar Shorts (di-blur, hanya ilustrasi) di sekitar clip,
 * supaya posisi caption & tanda bisa dicek terhadap tombol-tombol platform.
 * Tinggi maksimum dari variabel CSS --dev-h (set lewat class pemanggil). Isi slot memakai unit container
 * (100cqw/100cqh) dari area video.
 */
withDefaults(defineProps<{
  device: 'desktop' | 'tablet' | 'mobile'
  chrome?: boolean
  ratio?: number          // lebar/tinggi clip
  title?: string | null
  channel?: string | null
}>(), { chrome: true, ratio: 9 / 16 })

const ACTIONS = [
  { i: Heart, n: '12 rb' }, { i: MessageSquare, n: '348' }, { i: Bookmark, n: 'Simpan' }, { i: Share2, n: 'Bagikan' }, { i: Repeat2, n: '' },
]
const NAV = [Home, Play, Plus, Library, CircleUser]
</script>

<template>
  <div class="dev" :data-device="device" :style="{ '--clip-ar': ratio }">
    <div class="dev-body">
      <div class="dev-screen">
        <!-- tanpa UI platform: clip saja -->
        <div v-if="!chrome" class="dev-video dev-video-full"><slot /></div>

        <!-- ───── desktop: top bar, sidebar, video tengah, aksi di kanan ───── -->
        <div v-else-if="device === 'desktop'" class="yt yt-desk">
          <header class="yt-ui yt-top" aria-hidden="true">
            <Menu class="yt-ic" /><span class="yt-logo" /><span class="yt-search"><Search class="yt-ic-s" /></span><span class="yt-round"><Mic class="yt-ic-s" /></span>
            <span class="ml-auto yt-pill" /><Bell class="yt-ic" /><span class="yt-avatar" />
          </header>
          <nav class="yt-ui yt-side" aria-hidden="true">
            <span v-for="n in 9" :key="n" class="yt-row" :class="n === 2 ? 'yt-row-on' : ''"><span class="yt-dot" /><span class="yt-line" :style="{ width: `${40 + (n * 17) % 40}%` }" /></span>
          </nav>
          <main class="yt-main">
            <div class="yt-ui yt-info" aria-hidden="true">
              <span class="flex items-center gap-[4%]"><span class="yt-avatar" /><span class="yt-text">{{ channel || '@channelkamu' }}</span><span class="yt-sub" /></span>
              <span class="yt-title">{{ title || 'Judul Shorts kamu' }}</span>
            </div>
            <div class="yt-videowrap">
              <div class="dev-video"><slot /></div>
              <div class="yt-ui yt-overlay-top" aria-hidden="true"><Play class="yt-ic" /><Volume2 class="yt-ic" /><MoreVertical class="yt-ic ml-auto" /></div>
              <span class="yt-progress" aria-hidden="true" />
            </div>
            <div class="yt-ui yt-actions" aria-hidden="true">
              <span v-for="(a, k) in ACTIONS" :key="k" class="yt-act"><span class="yt-btn"><component :is="a.i" class="yt-ic-s" /></span><span v-if="a.n" class="yt-n">{{ a.n }}</span></span>
            </div>
            <div class="yt-ui yt-arrows" aria-hidden="true"><span class="yt-btn"><ArrowUp class="yt-ic-s" /></span><span class="yt-btn"><ArrowDown class="yt-ic-s" /></span></div>
          </main>
        </div>

        <!-- ───── tablet & ponsel: status bar, video, aksi melayang, info bawah, navigasi bawah ───── -->
        <div v-else class="yt yt-touch" :data-device="device">
          <div class="yt-ui yt-status" aria-hidden="true"><span>19.00</span><span class="ml-auto flex items-center gap-[3%]"><Wifi class="yt-ic-xs" /><BatteryFull class="yt-ic-xs" /></span></div>
          <div v-if="device === 'tablet'" class="yt-ui yt-top" aria-hidden="true">
            <span class="yt-logo" /><span class="yt-search"><Search class="yt-ic-s" /></span><Bell class="yt-ic" /><span class="yt-avatar" />
          </div>
          <div class="yt-stage">
            <div class="yt-videowrap">
              <div class="dev-video"><slot /></div>
              <span class="yt-progress" aria-hidden="true" />
            </div>
            <div class="yt-ui yt-actions" aria-hidden="true">
              <span v-for="(a, k) in ACTIONS" :key="k" class="yt-act"><span class="yt-btn"><component :is="a.i" class="yt-ic-s" /></span><span v-if="a.n" class="yt-n">{{ a.n }}</span></span>
            </div>
            <div class="yt-ui yt-info" aria-hidden="true">
              <span class="flex items-center gap-[4%]"><span class="yt-avatar" /><span class="yt-text">{{ channel || '@channelkamu' }}</span><span class="yt-sub" /></span>
              <span class="yt-title">{{ title || 'Judul Shorts kamu' }}</span>
            </div>
          </div>
          <nav class="yt-ui yt-nav" aria-hidden="true">
            <span v-for="(Ic, k) in NAV" :key="k" class="yt-navi" :class="k === 1 ? 'yt-navi-on' : ''"><component :is="Ic" class="yt-ic" /></span>
          </nav>
        </div>
      </div>
      <!-- detail perangkat (dekoratif) -->
      <template v-if="device === 'mobile'">
        <span class="dev-island" aria-hidden="true" />
        <span class="dev-btn dev-power" aria-hidden="true" />
        <span class="dev-btn dev-vol dev-vol-up" aria-hidden="true" />
        <span class="dev-btn dev-vol dev-vol-down" aria-hidden="true" />
      </template>
      <template v-else-if="device === 'tablet'">
        <span class="dev-cam" aria-hidden="true" />
        <span class="dev-btn dev-top" aria-hidden="true" />
      </template>
      <span v-else class="dev-logo" aria-hidden="true" />
    </div>
    <template v-if="device === 'desktop'">
      <span class="dev-neck" aria-hidden="true" />
      <span class="dev-foot" aria-hidden="true" />
    </template>
  </div>
</template>

<style scoped>
.dev {
  --silver: #cfd4db; --silver-dark: #8d949e; --silver-light: #f1f3f6;
  display: flex; flex-direction: column; align-items: center; max-width: 100%;
  width: min(100%, calc(var(--dev-h, 480px) * var(--ar)));
}
.dev[data-device="desktop"] { --ar: 1.6; }
.dev[data-device="tablet"] { --ar: 0.75; }
.dev[data-device="mobile"] { --ar: 0.4615; }

/* Badan: rim silver + bezel hitam (padding) */
.dev-body {
  position: relative; width: 100%; aspect-ratio: var(--ar); box-sizing: border-box;
  background: #05070a; border: 3px solid var(--silver);
  box-shadow: 0 0 0 1px var(--silver-dark), inset 0 0 0 1px var(--silver-light), 0 18px 40px -18px rgb(0 0 0 / .6);
}
.dev-screen { position: relative; width: 100%; height: 100%; overflow: hidden; background: #0f0f0f; container-type: size; }

/* Area video: clip mengisi sesuai rasio; unit container di dalam slot mengacu ke sini. */
.dev-video { position: relative; width: 100%; height: 100%; display: grid; place-items: center; overflow: hidden; background: #000; container-type: size; }
.dev-video-full { background: #000; }
.dev-video > :deep(*) { border-radius: 0; border: 0; }

/* Ponsel */
.dev[data-device="mobile"] .dev-body { border-radius: 38px; padding: 7px; }
.dev[data-device="mobile"] .dev-screen { border-radius: 30px; }
.dev-island { position: absolute; top: 14px; left: 50%; width: 30%; height: 3.2%; transform: translateX(-50%); border-radius: 999px; background: #000; box-shadow: 0 0 0 1px #1f2633; z-index: 5; }

/* Tablet */
.dev[data-device="tablet"] .dev-body { border-radius: 24px; padding: 16px; }
.dev[data-device="tablet"] .dev-screen { border-radius: 8px; }
.dev-cam { position: absolute; top: 6px; left: 50%; width: 5px; height: 5px; transform: translateX(-50%); border-radius: 999px; background: #1b2230; box-shadow: inset 0 0 0 1px #2f394b; }

/* Desktop (gaya iMac) */
.dev[data-device="desktop"] .dev-body { border-radius: 12px; padding: 6px 6px 0; aspect-ratio: auto; }
.dev[data-device="desktop"] .dev-screen { aspect-ratio: 16 / 9; height: auto; border-radius: 4px; }
.dev[data-device="desktop"] .dev-body::after {
  content: ''; display: block; height: 22px; margin: 6px -6px 0; border-radius: 0 0 10px 10px;
  background: linear-gradient(180deg, var(--silver-light), var(--silver)); border-top: 1px solid var(--silver-dark);
}
.dev-logo { position: absolute; bottom: 8px; left: 50%; width: 7px; height: 7px; transform: translateX(-50%); border-radius: 999px; background: #9aa1ab; }
.dev-neck { width: 16%; height: 26px; background: linear-gradient(90deg, #b9bfc8, var(--silver-light) 50%, #b9bfc8); clip-path: polygon(8% 0, 92% 0, 100% 100%, 0 100%); }
.dev-foot { width: 32%; height: 6px; border-radius: 0 0 6px 6px; background: linear-gradient(180deg, var(--silver), #aeb4bd); box-shadow: 0 6px 12px -6px rgb(0 0 0 / .6); }

/* Tombol fisik */
.dev-btn { position: absolute; background: linear-gradient(90deg, #b3b9c2, var(--silver-light)); border-radius: 2px; }
.dev-power { right: -6px; top: 24%; width: 3px; height: 11%; }
.dev-vol { left: -6px; width: 3px; height: 7%; background: linear-gradient(270deg, #b3b9c2, var(--silver-light)); }
.dev-vol-up { top: 20%; }
.dev-vol-down { top: 29%; }
.dev-top { top: -6px; right: 14%; width: 9%; height: 3px; background: linear-gradient(180deg, #b3b9c2, var(--silver-light)); }

/* ───────── UI mirip pemutar Shorts (ilustrasi, di-blur) ───────── */
.yt { position: absolute; inset: 0; color: #f1f1f1; font-family: inherit; }
.yt-ui { filter: blur(1.2px); opacity: .9; pointer-events: none; user-select: none; }
.yt-ic { width: var(--ic); height: var(--ic); flex-shrink: 0; }
.yt-ic-s { width: calc(var(--ic) * .8); height: calc(var(--ic) * .8); }
.yt-ic-xs { width: calc(var(--ic) * .6); height: calc(var(--ic) * .6); }
.yt-logo { width: calc(var(--ic) * 3.4); height: calc(var(--ic) * .95); border-radius: 3px; background: linear-gradient(90deg, #e33 0 32%, #ddd 32%); filter: blur(1.5px); flex-shrink: 0; }
.yt-search { flex: 1; max-width: 42%; height: calc(var(--ic) * 1.5); border: 1px solid #333; border-radius: 999px; display: flex; align-items: center; justify-content: flex-end; padding-right: 2%; background: #121212; }
.yt-round, .yt-btn { display: grid; place-items: center; border-radius: 999px; background: #272727; flex-shrink: 0; }
.yt-round { width: calc(var(--ic) * 1.5); height: calc(var(--ic) * 1.5); }
.yt-btn { width: calc(var(--ic) * 1.8); height: calc(var(--ic) * 1.8); }
.yt-pill { width: calc(var(--ic) * 3.6); height: calc(var(--ic) * 1.4); border-radius: 999px; background: #272727; }
.yt-avatar { width: calc(var(--ic) * 1.2); height: calc(var(--ic) * 1.2); border-radius: 999px; background: linear-gradient(135deg, #6b7a99, #3a4458); flex-shrink: 0; }
.yt-sub { width: calc(var(--ic) * 3); height: calc(var(--ic) * 1.2); border-radius: 999px; background: #f1f1f1; flex-shrink: 0; }
.yt-text { font-size: calc(var(--ic) * .62); font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.yt-title { font-size: calc(var(--ic) * .72); font-weight: 700; line-height: 1.25; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.yt-act { display: flex; flex-direction: column; align-items: center; gap: calc(var(--ic) * .15); }
.yt-n { font-size: calc(var(--ic) * .5); font-weight: 600; }
.yt-progress { position: absolute; left: 0; right: 0; bottom: 0; height: 2px; background: rgb(255 255 255 / .25); pointer-events: none; }
.yt-progress::before { content: ''; position: absolute; inset: 0 auto 0 0; width: 8%; background: #f03; }

/* Desktop */
.yt-desk { --ic: 2.4cqh; display: grid; grid-template-columns: 15% 1fr; grid-template-rows: 9% 1fr; grid-template-areas: "top top" "side main"; }
.yt-desk .yt-top { grid-area: top; display: flex; align-items: center; gap: 2.5%; padding: 0 2%; }
.yt-desk .yt-search { margin-left: 12%; }
.yt-side { grid-area: side; display: flex; flex-direction: column; gap: 4%; padding: 3% 8%; }
.yt-row { display: flex; align-items: center; gap: 10%; padding: 4% 6%; border-radius: 6px; }
.yt-row-on { background: #272727; }
.yt-dot { width: calc(var(--ic) * .9); height: calc(var(--ic) * .9); border-radius: 4px; background: #9a9a9a; flex-shrink: 0; }
.yt-line { height: calc(var(--ic) * .45); border-radius: 999px; background: #8a8a8a; }
.yt-main { grid-area: main; position: relative; display: flex; align-items: flex-end; justify-content: center; gap: 1.5%; padding: 1% 0 2%; min-height: 0; }
.yt-desk .yt-info { position: absolute; right: calc(50% + 44cqh * var(--clip-ar) + 4%); bottom: 4%; width: 22%; display: flex; flex-direction: column; gap: calc(var(--ic) * .4); }
.yt-desk .yt-videowrap { position: relative; height: 100%; aspect-ratio: var(--clip-ar); max-width: 46%; border-radius: 8px; overflow: hidden; }
.yt-overlay-top { position: absolute; inset: 0 0 auto 0; display: flex; gap: 5%; padding: 4% 5%; background: linear-gradient(rgb(0 0 0 / .45), transparent); }
.yt-desk .yt-actions { display: flex; flex-direction: column; gap: calc(var(--ic) * .5); padding-bottom: 2%; }
.yt-arrows { position: absolute; right: 2%; top: 50%; transform: translateY(-50%); display: flex; flex-direction: column; gap: calc(var(--ic) * .6); }

/* Tablet & ponsel */
.yt-touch { display: flex; flex-direction: column; }
.yt-touch[data-device="mobile"] { --ic: 4.6cqw; }
.yt-touch[data-device="tablet"] { --ic: 3.4cqw; }
.yt-status { display: flex; align-items: center; padding: 0 7%; height: 5%; font-size: calc(var(--ic) * .6); font-weight: 600; flex-shrink: 0; }
.yt-touch[data-device="mobile"] .yt-status { padding: 0 10%; height: 5.5%; }
.yt-touch .yt-top { display: flex; align-items: center; gap: 3%; padding: 0 4%; height: 6%; flex-shrink: 0; }
.yt-stage { position: relative; flex: 1; min-height: 0; display: flex; justify-content: center; }
.yt-touch .yt-videowrap { position: relative; height: 100%; width: 100%; }
.yt-touch[data-device="tablet"] .yt-videowrap { width: auto; aspect-ratio: var(--clip-ar); max-width: 82%; }
.yt-touch .yt-actions { position: absolute; right: 3%; bottom: 6%; display: flex; flex-direction: column; gap: calc(var(--ic) * .55); }
.yt-touch .yt-info { position: absolute; left: 4%; right: 22%; bottom: 5%; display: flex; flex-direction: column; gap: calc(var(--ic) * .35); }
.yt-touch[data-device="tablet"] .yt-info { left: calc(9% + 2%); right: 24%; }
.yt-nav { display: flex; justify-content: space-around; align-items: center; height: 7.5%; border-top: 1px solid #222; background: #0f0f0f; flex-shrink: 0; }
.yt-touch[data-device="tablet"] .yt-nav { height: 6%; }
.yt-navi { display: grid; place-items: center; opacity: .75; }
.yt-navi-on { opacity: 1; }
</style>
