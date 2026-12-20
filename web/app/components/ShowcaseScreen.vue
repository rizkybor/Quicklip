<script setup lang="ts">
import { UploadCloud, Link2, Check, Layers, ChevronDown, PanelLeftClose, PanelRightClose, Send, CalendarClock } from 'lucide-vue-next'

// Ilustrasi layar dashboard (CSS murni, dekoratif). Warna dikunci ke tema gelap agar
// terlihat seperti aplikasi aslinya di tema landing apa pun.
defineProps<{ screen: 'video' | 'clips' | 'editor' | 'thumb' | 'publish' | 'settings' }>()

const nav = [
  { k: ['video', 'clips', 'editor', 'thumb'], l: 'Video' },
  { k: ['publish'], l: 'Publikasi' },
  { k: ['settings'], l: 'Pengaturan' },
]
const urls: Record<string, string> = {
  video: 'app', clips: 'app/videos/podcast-uang', editor: 'app/clips/9', thumb: 'app/clips/9#thumbnail',
  publish: 'app/publications', settings: 'app/settings',
}
</script>

<template>
  <div class="ss" aria-hidden="true">
    <div class="ss-bar">
      <i /><i /><i />
      <span class="ss-url">quicklip.id/{{ urls[screen] }}</span>
    </div>
    <div class="ss-app">
      <!-- sidebar -->
      <aside class="ss-side">
        <span class="ss-logo"><b />Quicklip</span>
        <span class="ss-cap">WORKSPACE</span>
        <span v-for="n in nav" :key="n.l" class="ss-nav" :class="{ on: n.k.includes(screen) }">{{ n.l }}</span>
        <span class="ss-credit"><span>Kredit</span><b>1.240 mnt</b><i><s style="width:62%" /></i></span>
      </aside>

      <main class="ss-main">
        <!-- 01 Pustaka video -->
        <template v-if="screen === 'video'">
          <div class="ss-head"><b>Video kamu</b><span class="ss-btn ss-primary"><UploadCloud />Upload</span><span class="ss-btn"><Link2 />Tempel link</span></div>
          <div class="ss-drop">
            <UploadCloud class="ss-drop-ic" />
            <span>podcast-keuangan-eps12.mp4 · 1,8 GB</span>
            <i class="ss-prog"><s class="ss-anim-fill" style="width:68%" /></i>
            <small>Mengunggah 68% · lanjut otomatis bila koneksi putus</small>
          </div>
          <div class="ss-rows">
            <div v-for="r in [
              { t: 'Ngobrol Uang Eps. 12: Dana darurat', m: '58:12 · 1,8 GB · MP4', s: '12 clip', c: 'ok' },
              { t: 'Roma 3–4 Real Madrid | Highlights', m: '09:47 · 212 MB · YouTube', s: 'Transkrip 64%', c: 'run' },
              { t: 'Webinar UMKM: Jualan di Shorts', m: '1:02:30 · 2,4 GB · MP4', s: 'Antre', c: 'wait' },
            ]" :key="r.t" class="ss-row">
              <span class="ss-thumb" />
              <span class="flex-1 min-w-0"><b class="ss-trunc">{{ r.t }}</b><small class="mono">{{ r.m }}</small></span>
              <span class="ss-pill" :class="r.c">{{ r.s }}</span>
            </div>
          </div>
        </template>

        <!-- 02 Clip -->
        <template v-else-if="screen === 'clips'">
          <div class="ss-head"><b>Ngobrol Uang Eps. 12</b><span class="ss-btn ss-primary"><Layers />Gabung 2 clip</span></div>
          <div class="ss-clips">
            <div v-for="(c, i) in [
              { s: 94, t: 'Dana darurat dulu, baru investasi', sel: true },
              { s: 91, t: 'Gaji pertama langsung ke reksa dana', sel: true },
              { s: 87, t: 'Cicilan maksimal 30% gaji', render: 72 },
              { s: 82, t: 'Kapan boleh pakai paylater' },
            ]" :key="i" class="ss-clip" :class="{ sel: c.sel }">
              <div class="ss-clip-v">
                <span class="ss-score">{{ c.s }}</span>
                <span v-if="c.sel" class="ss-check"><Check /></span>
                <div v-if="c.render" class="ss-ring" :style="{ '--p': c.render }"><b>{{ c.render }}%</b></div>
                <p v-else class="ss-cap-txt">gue <em>langsung</em></p>
              </div>
              <small class="ss-trunc">{{ c.t }}</small>
            </div>
          </div>
        </template>

        <!-- 03 Editor -->
        <template v-else-if="screen === 'editor'">
          <div class="ss-head"><PanelLeftClose class="ss-ic" /><b>Clip #9</b><span class="ml-auto ss-btn">Download MP4</span><span class="ss-btn ss-primary"><Send />Publish</span><PanelRightClose class="ss-ic" /></div>
          <div class="ss-editor">
            <div class="ss-col">
              <small class="ss-eyebrow">TRANSKRIP</small>
              <p class="ss-words"><i v-for="(w, i) in 'Jadi gaji pertama gue langsung masuk reksa dana, dan itu salah besar. Kenapa? Karena belum ada dana darurat.'.split(' ')" :key="i" :class="{ hl: i > 1 && i < 9, cur: i === 4 }">{{ w }}</i></p>
            </div>
            <div class="ss-stage">
              <div class="ss-seg"><span>Desktop</span><span>Tablet</span><span class="on">Mobile</span></div>
              <div class="ss-phone"><div class="ss-phone-s"><p class="ss-cap-txt">gue <em>langsung</em></p><i class="ss-yt" /></div></div>
              <div class="ss-tl"><s v-for="n in 5" :key="n" :class="{ on: n === 2 }" /></div>
            </div>
            <div class="ss-col">
              <span v-for="(s, i) in ['Caption', 'Tampilan video', 'Audio & backsound', 'Thumbnail', 'Metadata YouTube']" :key="s" class="ss-sec" :class="{ open: i === 0 }">{{ s }}<ChevronDown /></span>
              <div class="ss-chips"><i class="on">Clean</i><i>Bold Pop</i><i>Karaoke</i></div>
            </div>
          </div>
        </template>

        <!-- 04 Thumbnail -->
        <template v-else-if="screen === 'thumb'">
          <div class="ss-head"><b>Thumbnail</b><span class="mono ss-dim">2160×3840 · JPG</span></div>
          <div class="ss-thumbgrid">
            <div class="ss-cover"><span class="ss-credit-tag">Sumber: Ngobrol Uang</span><i>DANA</i><i>DARURAT</i><i class="dim">DULU</i></div>
            <div class="flex flex-col gap-3 min-w-0">
              <small class="ss-eyebrow">GAYA TEKS</small>
              <div class="ss-styles"><span v-for="(s, i) in ['Sorot', 'Impact', 'Editorial', 'Duo', 'Elegan']" :key="s" :class="{ on: i === 0 }">{{ s }}</span></div>
              <small class="ss-eyebrow">EFEK FOTO</small>
              <div class="ss-chips"><i>Normal</i><i class="on">Vivid</i><i>Sinematik</i><i>Dramatis</i><i>Mono</i><i>Glow</i></div>
              <div class="ss-switch"><span class="ss-tog" />Tampilkan di awal video · 1 dtk</div>
              <span class="ss-btn ss-primary self-start">Buat thumbnail</span>
            </div>
          </div>
        </template>

        <!-- 05 Publikasi -->
        <template v-else-if="screen === 'publish'">
          <div class="ss-head"><b>Publikasi</b><span class="ss-btn"><CalendarClock />Jadwal minggu ini</span></div>
          <div class="ss-pubgrid">
            <div class="ss-steps">
              <div class="ss-step done"><i><Check /></i><span><b>Render video final</b><small class="mono">1080×1920 siap</small></span></div>
              <div class="ss-step done"><i><Check /></i><span><b>Upload ke channel</b><small class="mono">Terkirim</small></span></div>
              <div class="ss-step now"><i /><span><b>Terjadwal</b><small class="mono">Jum, 19.00 WIB</small></span></div>
            </div>
            <div class="ss-week">
              <div v-for="d in [
                { d: 'Sen', t: 'Dana darurat dulu', s: 'Tayang' },
                { d: 'Sel', t: 'Cicilan maksimal 30%', s: 'Tayang' },
                { d: 'Rab', t: 'Gaji pertama ke mana', s: 'Tayang' },
                { d: 'Kam', t: 'Paylater: kapan boleh', s: '19.00' },
                { d: 'Jum', t: 'Asuransi sebelum investasi', s: '19.00' },
              ]" :key="d.d" class="ss-day">
                <span class="mono">{{ d.d }}</span><b class="ss-trunc">{{ d.t }}</b><span class="ss-pill" :class="d.s === 'Tayang' ? 'ok' : 'wait'">{{ d.s }}</span>
              </div>
            </div>
          </div>
        </template>

        <!-- 06 Pengaturan -->
        <template v-else>
          <div class="ss-head"><b>Pengaturan</b></div>
          <div class="ss-setgrid">
            <div class="ss-card"><small class="ss-eyebrow">CHANNEL YOUTUBE</small><span class="ss-chan"><i />@ngobroluang<span class="ss-pill ok">Terhubung</span></span></div>
            <div class="ss-card"><small class="ss-eyebrow">AI</small><div class="ss-chips"><i class="on">Claude</i><i>Gemini</i><i>GPT</i><i>Kompatibel OpenAI</i></div><span class="ss-key mono">sk-••••••••••••</span></div>
            <div class="ss-card"><small class="ss-eyebrow">PLAN & KREDIT</small><span class="ss-plan"><b>Pro</b><span class="mono">1.240 / 2.000 mnt</span></span><i class="ss-prog"><s style="width:62%" /></i></div>
            <div class="ss-card"><small class="ss-eyebrow">WATERMARK</small><span class="ss-wm">@ngobroluang</span><div class="ss-chips"><i class="on">Pojok</i><i>Bawah</i></div></div>
          </div>
        </template>
      </main>
    </div>
  </div>
</template>

<style scoped>
.ss { --b: #232a37; --s: #171c26; --m: #7d879a; --v: #c8f542; color: #e6e9ef; font-size: 11px;
  border: 1px solid #343d4e; border-radius: 14px; overflow: hidden; background: #0b0e14;
  box-shadow: 0 30px 60px -30px rgb(0 0 0 / .6), 0 0 0 1px rgb(255 255 255 / .02) inset; }
.ss-bar { display: flex; align-items: center; gap: 6px; height: 30px; padding: 0 12px; background: #11151d; border-bottom: 1px solid var(--b); }
.ss-bar > i { width: 9px; height: 9px; border-radius: 50%; background: #343d4e; }
.ss-url { margin: 0 auto; padding: 2px 14px; border-radius: 6px; background: #0b0e14; color: var(--m); font-size: 10px; font-family: ui-monospace, monospace; }
.ss-app { display: grid; grid-template-columns: 118px 1fr; height: 420px; }
.ss-side { display: flex; flex-direction: column; gap: 4px; padding: 12px 8px; border-right: 1px solid var(--b); }
.ss-logo { display: flex; align-items: center; gap: 6px; font-weight: 800; font-size: 12px; margin: 0 4px 10px; }
.ss-logo b { width: 16px; height: 16px; border-radius: 5px; background: var(--v); }
.ss-cap { font-size: 8px; letter-spacing: .08em; color: var(--m); margin: 0 6px 2px; }
.ss-nav { padding: 6px 8px; border-radius: 6px; color: var(--m); }
.ss-nav.on { background: var(--s); color: #fff; box-shadow: inset 2px 0 0 var(--v); }
.ss-credit { margin-top: auto; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px; padding: 8px; border: 1px solid var(--b); border-radius: 8px; font-size: 9px; color: var(--m); }
.ss-credit b { color: #e6e9ef; font-family: ui-monospace, monospace; }
.ss-credit i, .ss-prog { display: block; width: 100%; height: 4px; border-radius: 4px; background: var(--b); overflow: hidden; }
.ss-credit s, .ss-prog s { display: block; height: 100%; background: var(--v); }

.ss-main { min-width: 0; padding: 12px 14px; display: flex; flex-direction: column; gap: 10px; }
.ss-head { display: flex; align-items: center; gap: 6px; }
.ss-head > b { font-size: 13px; margin-right: auto; }
.ss-btn { display: inline-flex; align-items: center; gap: 4px; height: 22px; padding: 0 8px; border-radius: 6px; border: 1px solid var(--b); font-weight: 600; font-size: 10px; white-space: nowrap; }
.ss-btn :deep(svg), .ss-ic { width: 12px; height: 12px; }
.ss-ic { color: var(--m); }
.ss-primary { background: var(--v); border-color: var(--v); color: #0b0e14; }
.ss-dim { color: var(--m); }
.ss-trunc { display: block; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.ss-eyebrow { font-size: 8px; letter-spacing: .08em; color: var(--m); }
.ss-pill { flex-shrink: 0; padding: 2px 7px; border-radius: 99px; font-size: 9px; font-weight: 600; background: var(--s); color: var(--m); }
.ss-pill.ok { background: rgb(61 220 151 / .14); color: #3ddc97; }
.ss-pill.run { background: rgb(200 245 66 / .14); color: var(--v); animation: ss-blink 1.6s ease-in-out infinite; }

/* video */
.ss-drop { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 14px; border: 1px dashed #343d4e; border-radius: 10px; background: rgb(200 245 66 / .03); }
.ss-drop-ic { width: 20px; height: 20px; color: var(--v); animation: ss-bob 2.4s ease-in-out infinite; }
.ss-drop .ss-prog { max-width: 260px; }
.ss-drop small { color: var(--m); font-size: 9px; }
.ss-anim-fill { animation: ss-grow 3s ease-out infinite alternate; }
.ss-rows { display: flex; flex-direction: column; gap: 6px; }
.ss-row { display: flex; align-items: center; gap: 10px; padding: 7px; border: 1px solid var(--b); border-radius: 8px; background: var(--s); }
.ss-row small { color: var(--m); font-size: 9px; }
.ss-thumb { width: 46px; height: 26px; border-radius: 4px; flex-shrink: 0; background: linear-gradient(135deg, #2a3a4f, #1d2a1a); }

/* clip */
.ss-clips { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
.ss-clip { display: flex; flex-direction: column; gap: 5px; min-width: 0; }
.ss-clip small { color: var(--m); font-size: 9px; }
.ss-clip-v { position: relative; aspect-ratio: 9 / 16; border-radius: 8px; overflow: hidden; border: 1px solid var(--b);
  background: radial-gradient(circle at 50% 36%, #3b4658 0 17%, transparent 18%), radial-gradient(ellipse at 50% 86%, #3b4658 0 30%, transparent 31%), #141a24;
  container-type: inline-size; }
.ss-clip.sel .ss-clip-v { border-color: var(--v); box-shadow: 0 0 0 1px var(--v); }
.ss-score { position: absolute; left: 5px; top: 5px; font: 700 9px ui-monospace, monospace; padding: 1px 4px; border-radius: 4px; background: rgb(11 14 20 / .8); color: var(--v); }
.ss-check { position: absolute; right: 5px; top: 5px; width: 14px; height: 14px; border-radius: 4px; background: var(--v); color: #0b0e14; display: grid; place-items: center; }
.ss-check :deep(svg) { width: 10px; height: 10px; }
.ss-cap-txt { position: absolute; inset-inline: 4%; top: 64%; text-align: center; font-weight: 800; font-size: 14cqw; line-height: 1.1; color: #fff; -webkit-text-stroke: .09em #000; paint-order: stroke fill; }
.ss-cap-txt em { font-style: normal; color: var(--v); }
.ss-ring { position: absolute; inset: 0; display: grid; place-items: center; background: rgb(11 14 20 / .55); }
.ss-ring::before { content: ''; position: absolute; width: 52%; aspect-ratio: 1; border-radius: 50%;
  background: conic-gradient(var(--v) calc(var(--p) * 1%), #343d4e 0); -webkit-mask: radial-gradient(closest-side, transparent 78%, #000 80%); mask: radial-gradient(closest-side, transparent 78%, #000 80%);
  animation: ss-spin 6s linear infinite; }
.ss-ring b { position: relative; font: 700 10px ui-monospace, monospace; }

/* editor */
.ss-editor { flex: 1; min-height: 0; display: grid; grid-template-columns: 1fr 1.1fr 1fr; gap: 10px; }
.ss-col { min-width: 0; display: flex; flex-direction: column; gap: 6px; padding: 8px; border: 1px solid var(--b); border-radius: 8px; }
.ss-words { line-height: 1.9; font-size: 10px; overflow-wrap: anywhere; }
.ss-words i { display: inline-block; font-style: normal; margin-right: 3px; }
.ss-words i.hl { background: rgb(200 245 66 / .14); border-radius: 2px; }
.ss-words i.cur { box-shadow: inset 2px 0 0 var(--v); padding-left: 2px; }
.ss-stage { display: flex; flex-direction: column; align-items: center; gap: 8px; min-width: 0; }
.ss-seg { display: flex; gap: 2px; padding: 2px; border: 1px solid var(--b); border-radius: 6px; font-size: 9px; color: var(--m); }
.ss-seg span { padding: 2px 6px; border-radius: 4px; }
.ss-seg .on { background: var(--v); color: #0b0e14; font-weight: 700; }
.ss-phone { height: 210px; aspect-ratio: 9 / 19.5; padding: 4px; border-radius: 18px; background: linear-gradient(145deg, #e6e9ef, #a6afc0); }
.ss-phone-s { position: relative; height: 100%; border-radius: 14px; overflow: hidden; container-type: inline-size;
  background: radial-gradient(circle at 50% 38%, #3b4658 0 18%, transparent 19%), radial-gradient(ellipse at 50% 85%, #3b4658 0 30%, transparent 31%), #141a24; }
.ss-yt { position: absolute; right: 6%; top: 40%; width: 8%; height: 36%; border-radius: 8px; background: repeating-linear-gradient(180deg, rgb(255 255 255 / .35) 0 10%, transparent 10% 22%); filter: blur(.6px); }
.ss-tl { display: flex; gap: 2px; width: 100%; }
.ss-tl s { flex: 1; height: 10px; border-radius: 3px; background: #232a37; }
.ss-tl s.on { background: var(--v); }
.ss-sec { display: flex; align-items: center; justify-content: space-between; padding: 5px 4px; border-bottom: 1px solid var(--b); font-weight: 600; font-size: 10px; }
.ss-sec :deep(svg) { width: 11px; height: 11px; color: var(--m); }
.ss-sec.open :deep(svg) { transform: rotate(180deg); }
.ss-chips { display: flex; flex-wrap: wrap; gap: 4px; }
.ss-chips i { font-style: normal; padding: 3px 7px; border-radius: 6px; border: 1px solid var(--b); font-size: 9px; color: var(--m); }
.ss-chips i.on { border-color: var(--v); color: var(--v); background: rgb(200 245 66 / .08); }

/* thumbnail */
.ss-thumbgrid { flex: 1; display: grid; grid-template-columns: 170px 1fr; gap: 16px; align-items: start; }
.ss-cover { position: relative; aspect-ratio: 9 / 16; border-radius: 10px; overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 3px; padding: 10px 8px 22px;
  background: radial-gradient(circle at 50% 34%, #52617a 0 16%, transparent 17%), radial-gradient(ellipse at 50% 70%, #3e4c62 0 26%, transparent 27%), linear-gradient(180deg, #34507a, #1f3a1c 60%, #0b0e14);
  filter: saturate(1.35) contrast(1.08); box-shadow: 0 16px 30px -18px rgb(200 245 66 / .5); }
.ss-cover i { font-style: normal; font-weight: 900; font-size: 18px; line-height: 1; padding: 3px 6px; border-radius: 3px; background: var(--v); color: #0b0e14; }
.ss-cover i.dim { background: #fff; }
.ss-credit-tag { position: absolute; top: 8px; left: 8px; font-size: 8px; padding: 2px 5px; border-radius: 4px; background: rgb(0 0 0 / .5); }
.ss-styles { display: grid; grid-template-columns: repeat(5, 1fr); gap: 5px; }
.ss-styles span { aspect-ratio: 9 / 12; border-radius: 6px; border: 1px solid var(--b); display: grid; place-items: end center; padding-bottom: 4px; font-size: 8px; color: var(--m);
  background: linear-gradient(180deg, #2a3a4f, #0b0e14); }
.ss-styles span.on { border-color: var(--v); color: var(--v); box-shadow: 0 0 0 1px var(--v); }
.ss-switch { display: flex; align-items: center; gap: 6px; font-size: 10px; }
.ss-tog { position: relative; width: 24px; height: 14px; border-radius: 99px; background: var(--v); }
.ss-tog::after { content: ''; position: absolute; right: 2px; top: 2px; width: 10px; height: 10px; border-radius: 50%; background: #0b0e14; }

/* publikasi */
.ss-pubgrid { flex: 1; display: grid; grid-template-columns: 200px 1fr; gap: 14px; }
.ss-steps { display: flex; flex-direction: column; gap: 14px; padding: 12px; border: 1px solid var(--b); border-radius: 10px; }
.ss-step { display: flex; gap: 8px; align-items: flex-start; }
.ss-step > i { width: 18px; height: 18px; flex-shrink: 0; border-radius: 50%; display: grid; place-items: center; border: 1.5px solid #343d4e; }
.ss-step.done > i { background: var(--v); border-color: var(--v); color: #0b0e14; }
.ss-step.done > i :deep(svg) { width: 11px; height: 11px; }
.ss-step.now > i { border-color: var(--v); animation: ss-pulse 1.6s ease-out infinite; }
.ss-step b { display: block; font-size: 10px; }
.ss-step small { color: var(--m); font-size: 9px; }
.ss-week { display: flex; flex-direction: column; gap: 6px; }
.ss-day { display: grid; grid-template-columns: 30px 1fr auto; align-items: center; gap: 8px; padding: 7px 8px; border: 1px solid var(--b); border-radius: 8px; background: var(--s); }
.ss-day > span.mono { color: var(--m); }

/* pengaturan */
.ss-setgrid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.ss-card { display: flex; flex-direction: column; gap: 8px; padding: 10px; border: 1px solid var(--b); border-radius: 10px; background: var(--s); min-height: 92px; }
.ss-chan { display: flex; align-items: center; gap: 6px; font-weight: 600; }
.ss-chan > i { width: 20px; height: 20px; border-radius: 50%; background: linear-gradient(135deg, var(--v), #3ddc97); }
.ss-chan .ss-pill { margin-left: auto; }
.ss-key { padding: 4px 6px; border-radius: 5px; background: #fff; color: #07090d; font-size: 9px; }
.ss-plan { display: flex; justify-content: space-between; align-items: baseline; }
.ss-plan b { font-size: 14px; }
.ss-wm { align-self: flex-start; padding: 2px 6px; border-radius: 4px; background: rgb(0 0 0 / .45); border: 1px solid var(--b); font-weight: 700; }

@keyframes ss-blink { 50% { opacity: .55 } }
@keyframes ss-bob { 50% { transform: translateY(-3px) } }
@keyframes ss-grow { from { width: 30% } to { width: 82% } }
@keyframes ss-spin { to { transform: rotate(360deg) } }
@keyframes ss-pulse { 0% { box-shadow: 0 0 0 0 rgb(200 245 66 / .5) } 100% { box-shadow: 0 0 0 8px rgb(200 245 66 / 0) } }
@media (prefers-reduced-motion: reduce) { .ss * { animation: none !important; } }
@media (max-width: 640px) {
  .ss-app { grid-template-columns: 1fr; height: auto; min-height: 340px; }
  .ss-side { display: none; }
  .ss-clips { grid-template-columns: repeat(2, 1fr); }
  .ss-editor { grid-template-columns: 1fr; } .ss-editor > .ss-col { display: none; }
  .ss-thumbgrid, .ss-pubgrid, .ss-setgrid { grid-template-columns: 1fr; }
  .ss-cover { max-width: 160px; }
}
</style>
