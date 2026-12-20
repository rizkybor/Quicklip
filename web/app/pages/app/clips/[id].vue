<script setup lang="ts">
import { ArrowLeft, Pause, Play, Download, Send, FileText, Check, AlertTriangle, Undo2, Languages, Music, Upload } from 'lucide-vue-next'

definePageMeta({ layout: 'app', middleware: 'auth' })
const route = useRoute()
const { api, token } = useApi()
const config = useRuntimeConfig()
const toast = useToast()
const { workspace } = useSession()

const clip = ref<any>(null)
const draft = reactive<any>({})
const saving = ref(false)
const exporting = ref(false)
const publishOpen = ref(false)
const editing = ref<number | string | null>(null)
const translating = ref(false)
const music = useMusic()
const bgm = ref<HTMLAudioElement>()
const musicInput = ref<HTMLInputElement>()
const editText = ref('')

const video = ref<HTMLVideoElement>()
const stage = ref<HTMLElement>()
const timeline = ref<HTMLElement>()
const playing = ref(false)
const nowMs = ref(0)
let raf = 0

useHead(() => ({ title: `${clip.value?.title || 'Editor clip'} · Quicklip` }))

// ───────── data ─────────
const EDITABLE = ['start_ms', 'end_ms', 'caption_template', 'caption_style', 'caption_overrides', 'caption_language', 'crop', 'source_credit', 'channel_watermark', 'music_track_id', 'music_volume', 'source_volume', 'music_offset_ms', 'title', 'description', 'hashtags'] as const

function resetDraft(c: any) {
  for (const k of EDITABLE) draft[k] = JSON.parse(JSON.stringify(c[k] ?? (k === 'caption_overrides' ? {} : null)))
  draft.caption_overrides = {}
  draft.hashtagsText = (c.hashtags || []).join(' ')
}

async function load() {
  clip.value = (await api<any>(`/clips/${route.params.id}`)).data
  resetDraft(clip.value)
}
onMounted(async () => {
  try { await load() } catch (e: any) { toast.error('Clip tidak ditemukan', e.message); return navigateTo('/app') }
  window.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => { cancelAnimationFrame(raf); window.removeEventListener('keydown', onKey) })

const words = computed<any[]>(() => clip.value?.transcript ?? [])
const textOf = (w: any) => draft.caption_overrides?.[w.i] ?? w.w
const inClip = (w: any) => w.s >= draft.start_ms && w.e <= draft.end_ms
const showTranslation = computed(() => draft.caption_language === 'id' && !!clip.value?.has_translation)
const translation = computed<any[]>(() => clip.value?.translation ?? [])
const clipWords = computed(() => (showTranslation.value ? translation.value : words.value).filter(inClip).map(w => ({ ...w, w: textOf(w) })))
const ctxStart = computed(() => Math.max(0, Math.min(words.value[0]?.s ?? 0, draft.start_ms) - 500))
const ctxEnd = computed(() => Math.max(words.value.at(-1)?.e ?? 0, draft.end_ms) + 500)
const fitMode = computed(() => draft.crop?.mode === 'fit')
const durationMs = computed(() => (draft.end_ms ?? 0) - (draft.start_ms ?? 0))

const dirty = computed(() => {
  if (!clip.value) return false
  const tags = parseTags(draft.hashtagsText)
  return draft.start_ms !== clip.value.start_ms || draft.end_ms !== clip.value.end_ms
    || draft.caption_template !== clip.value.caption_template
    || JSON.stringify(draft.caption_style) !== JSON.stringify(clip.value.caption_style)
    || JSON.stringify(draft.crop) !== JSON.stringify(clip.value.crop)
    || !!draft.source_credit !== !!clip.value.source_credit
    || draft.caption_language !== clip.value.caption_language
    || (draft.music_track_id ?? null) !== (clip.value.music_track_id ?? null)
    || draft.music_volume !== clip.value.music_volume || draft.source_volume !== clip.value.source_volume
    || draft.music_offset_ms !== clip.value.music_offset_ms
    || !!draft.channel_watermark !== !!clip.value.channel_watermark
    || Object.keys(draft.caption_overrides).length > 0
    || (draft.title ?? '') !== (clip.value.title ?? '') || (draft.description ?? '') !== (clip.value.description ?? '')
    || JSON.stringify(tags) !== JSON.stringify(clip.value.hashtags)
})

function parseTags(s: string) {
  return (s || '').split(/[\s,]+/).filter(Boolean).map(t => '#' + t.replace(/^#+/, ''))
}

async function save(silent = false) {
  if (!dirty.value) return true
  saving.value = true
  try {
    const body: any = {
      start_ms: draft.start_ms, end_ms: draft.end_ms, caption_template: draft.caption_template,
      caption_style: draft.caption_style, crop: draft.crop, source_credit: !!draft.source_credit, caption_language: draft.caption_language, music_track_id: draft.music_track_id || null, music_volume: draft.music_volume, source_volume: draft.source_volume, music_offset_ms: draft.music_offset_ms, channel_watermark: !!draft.channel_watermark, title: draft.title || null,
      description: draft.description || null, hashtags: parseTags(draft.hashtagsText),
    }
    if (Object.keys(draft.caption_overrides).length) body.caption_overrides = draft.caption_overrides
    clip.value = (await api<any>(`/clips/${clip.value.id}`, { method: 'PATCH', body })).data
    resetDraft(clip.value)
    if (!silent) toast.success('Perubahan disimpan', 'Preview clip dirender ulang di latar belakang.')
    return true
  } catch (e: any) {
    toast.error('Gagal menyimpan', e.message)
    return false
  } finally { saving.value = false }
}

// ───────── playback ─────────
function tick() {
  const v = video.value
  if (v) {
    nowMs.value = v.currentTime * 1000
    if (nowMs.value >= draft.end_ms) { v.pause(); v.currentTime = draft.start_ms / 1000; nowMs.value = draft.start_ms }
  }
  if (playing.value) raf = requestAnimationFrame(tick)
}
function toggle() {
  const v = video.value
  if (!v) return
  if (v.paused) {
    if (nowMs.value < draft.start_ms || nowMs.value >= draft.end_ms - 50) v.currentTime = draft.start_ms / 1000
    v.play()
  } else v.pause()
}
function seek(ms: number) {
  if (video.value) video.value.currentTime = ms / 1000
  nowMs.value = ms
}
function onMeta() { seek(draft.start_ms) }
function onKey(e: KeyboardEvent) {
  if ((e.target as HTMLElement)?.closest('input,textarea,select')) return
  if (e.code === 'Space') { e.preventDefault(); toggle() }
}
watch(playing, p => { if (p) raf = requestAnimationFrame(tick) })

// ───────── trim (snap ke batas kata, FR-AI-03) ─────────
function setStart(w: any) {
  if (draft.end_ms - w.s < 5000) return toast.error('Clip terlalu pendek', 'Durasi minimal 5 detik.')
  draft.start_ms = Math.max(0, w.s - 120); seek(draft.start_ms)
}
function setEnd(w: any) {
  if (w.e - draft.start_ms < 5000) return toast.error('Clip terlalu pendek', 'Durasi minimal 5 detik.')
  draft.end_ms = w.e + 250
}
const pct = (ms: number) => ((ms - ctxStart.value) / (ctxEnd.value - ctxStart.value)) * 100

function dragHandle(which: 'start' | 'end', e: PointerEvent) {
  const el = timeline.value!
  const rect = el.getBoundingClientRect()
  ;(e.target as HTMLElement).setPointerCapture(e.pointerId)
  const move = (ev: PointerEvent) => {
    const ms = ctxStart.value + ((ev.clientX - rect.left) / rect.width) * (ctxEnd.value - ctxStart.value)
    if (which === 'start') {
      const w = nearest(ms, 's'); if (w && draft.end_ms - w.s >= 5000) draft.start_ms = Math.max(0, w.s - 120)
    } else {
      const w = nearest(ms, 'e'); if (w && w.e - draft.start_ms >= 5000) draft.end_ms = w.e + 250
    }
  }
  const up = () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); seek(draft.start_ms) }
  window.addEventListener('pointermove', move); window.addEventListener('pointerup', up)
}
function nearest(ms: number, key: 's' | 'e') {
  // Utamakan awal/akhir kalimat supaya clip tidak kepotong di tengah kalimat.
  const candidates = words.value.filter((w, i) => key === 's'
    ? i === 0 || /[.?!]$/.test(words.value[i - 1].w) || w.s - words.value[i - 1].e > 600
    : /[.?!]$/.test(w.w))
  const pool = candidates.length ? candidates : words.value
  return pool.reduce((best: any, w: any) => (!best || Math.abs(w[key] - ms) < Math.abs(best[key] - ms) ? w : best), null)
}
function scrub(e: MouseEvent) {
  const rect = timeline.value!.getBoundingClientRect()
  seek(ctxStart.value + ((e.clientX - rect.left) / rect.width) * (ctxEnd.value - ctxStart.value))
}

// ───────── edit caption per kata ─────────
function startEdit(w: any) { editing.value = w.i; editText.value = textOf(w) }
function commitEdit(w: any) {
  const t = editText.value.trim()
  if (t && t !== w.w) draft.caption_overrides[w.i] = t
  else delete draft.caption_overrides[w.i]
  editing.value = null
}

// ───────── backsound (opsional) ─────────
const track = computed(() => music.tracks.value.find(t => t.id === draft.music_track_id) || null)
onMounted(() => music.load().catch(() => {}))

/** Posisi lagu (detik) untuk waktu video ms: offset + jarak dari awal clip, berputar seperti di render. */
function musicPos(ms: number) {
  const dur = track.value?.duration_sec || 1
  return (((draft.music_offset_ms || 0) + Math.max(0, ms - draft.start_ms)) / 1000) % dur
}
function syncBgm() {
  const a = bgm.value
  if (!a || !track.value) return
  a.volume = (draft.music_volume ?? 25) / 100
  if (Math.abs(a.currentTime - musicPos(nowMs.value)) > 0.25) a.currentTime = musicPos(nowMs.value)
  if (playing.value && a.paused) a.play().catch(() => {})
  if (!playing.value && !a.paused) a.pause()
}
watch([playing, () => draft.music_track_id, () => draft.music_offset_ms], () => nextTick(syncBgm))
watch(() => draft.music_volume, v => { if (bgm.value) bgm.value.volume = (v ?? 25) / 100 })
watch(() => draft.source_volume, v => { if (video.value) video.value.volume = (v ?? 100) / 100 }, { immediate: true })
watch(video, v => { if (v) v.volume = (draft.source_volume ?? 100) / 100 })

async function pickMusicFile(e: any) {
  const f = e.target.files?.[0]
  e.target.value = ''
  if (!f) return
  try {
    const t = await music.upload(f)
    draft.music_track_id = t.id
    toast.success('Backsound ditambahkan', `${t.name} dipasang di clip ini. Simpan untuk merender ulang.`)
  } catch (err: any) { toast.error('Gagal mengunggah backsound', err.message) }
}

// ───────── terjemahan caption ─────────
async function translate() {
  if (!(await save(true))) return
  translating.value = true
  try {
    clip.value = (await api<any>(`/clips/${clip.value.id}/translate`, { method: 'POST' })).data
    for (let i = 0; i < 90 && clip.value.translation_status === 'pending'; i++) {
      await new Promise(r => setTimeout(r, 2000))
      clip.value = (await api<any>(`/clips/${clip.value.id}`)).data
    }
    resetDraft(clip.value)
    if (clip.value.translation_status === 'done') toast.success('Caption diterjemahkan', 'Klik dua kali kata terjemahan untuk mengoreksi. Preview dirender ulang.')
    else if (clip.value.translation_status === 'failed') toast.error('Terjemahan gagal', clip.value.translation_error || 'Coba lagi sebentar lagi.')
  } catch (e: any) {
    toast.error('Tidak bisa menerjemahkan', e.message)
  } finally { translating.value = false }
}

// ───────── export ─────────
async function waitFinal() {
  for (let i = 0; i < 180; i++) {
    const c = (await api<any>(`/clips/${clip.value.id}`)).data
    if (c.final_ready) { clip.value = { ...clip.value, ...c }; return true }
    if (c.render_status === 'failed') throw new Error('Render final gagal. Coba lagi.')
    await new Promise(r => setTimeout(r, 1500))
  }
  throw new Error('Render terlalu lama. Coba lagi sebentar lagi.')
}
async function download() {
  if (!(await save(true))) return
  exporting.value = true
  try {
    if (!clip.value.final_ready) {
      await api(`/clips/${clip.value.id}/render`, { method: 'POST' })
      toast.info('Merender 1080×1920', 'Biasanya selesai dalam kurang dari semenit.')
      await waitFinal()
    }
    const { url } = await api<any>(`/clips/${clip.value.id}/download`)
    window.location.href = url
  } catch (e: any) { toast.error('Download gagal', e.message) }
  finally { exporting.value = false }
}
async function downloadSrt() {
  const res = await fetch(`${config.public.apiBase}/clips/${clip.value.id}/srt`, { headers: { Authorization: `Bearer ${token.value}` } })
  const a = document.createElement('a')
  a.href = URL.createObjectURL(await res.blob()); a.download = `clip-${clip.value.rank}.srt`; a.click()
}
async function openPublish() {
  if (await save(true)) publishOpen.value = true
}

const templates = Object.entries(TEMPLATE_LABELS)
const qualityChecks = computed(() => clip.value?.quality?.checks ?? [])
const lowConf = computed(() => clipWords.value.filter(w => w.c < 0.65 && !draft.caption_overrides[w.i]).length)
</script>

<template>
  <div v-if="clip" class="min-h-dvh lg:h-dvh flex flex-col">
    <!-- top bar -->
    <header class="sticky top-0 z-20 lg:static h-14 shrink-0 border-b border-line flex items-center gap-2 lg:gap-4 px-2 lg:px-4 bg-bg" style="padding-top: env(safe-area-inset-top)">
      <NuxtLink :to="`/app/videos/${clip.source_video_id}`" class="btn btn-ghost btn-sm !px-2 lg:!px-3" aria-label="Kembali"><ArrowLeft /><span class="hidden lg:inline max-w-[260px] truncate">{{ clip.video?.title }}</span></NuxtLink>
      <span class="hidden lg:inline text-muted">/</span>
      <span class="text-sm font-semibold truncate flex-1">Clip #{{ clip.rank }}</span>
      <span v-if="dirty" class="hidden lg:inline hint text-xs">Ada perubahan belum disimpan</span>
      <button v-if="dirty" class="btn btn-ghost btn-sm !px-2 lg:!px-3" aria-label="Batalkan perubahan" @click="resetDraft(clip)"><Undo2 /><span class="hidden lg:inline">Batalkan</span></button>
      <button class="btn btn-sm !px-2.5 lg:!px-3" :disabled="!dirty || saving" @click="save()"><Check /><span class="hidden sm:inline">{{ saving ? 'Menyimpan…' : 'Simpan' }}</span></button>
      <button class="btn btn-sm !px-2.5 lg:!px-3" :disabled="exporting" aria-label="Download MP4" @click="download"><Download /><span class="hidden sm:inline">{{ exporting ? 'Merender…' : 'Download MP4' }}</span></button>
      <button class="btn btn-primary btn-sm" @click="openPublish"><Send />Publish</button>
    </header>

    <div class="flex-1 lg:min-h-0 flex flex-col lg:grid lg:grid-cols-[360px_1fr_320px]">
      <!-- transkrip -->
      <section class="order-2 lg:order-none border-b lg:border-b-0 lg:border-r border-line flex flex-col min-h-0 max-h-[50dvh] lg:max-h-none" aria-label="Transkrip">
        <div class="px-4 py-3 border-b border-line flex items-center justify-between">
          <h2 class="eyebrow">Transkrip</h2>
          <span class="hint text-xs">Klik kata untuk lompat</span>
        </div>
        <div class="flex-1 overflow-y-auto px-4 py-3 text-[15px] leading-7">
          <template v-for="w in words" :key="w.i">
            <span v-if="editing === w.i" class="inline-flex">
              <input v-model="editText" class="input !h-7 !w-28 !px-1.5 text-sm" autofocus
                @keydown.enter="commitEdit(w)" @keydown.esc="editing = null" @blur="commitEdit(w)">
            </span>
            <span v-else
              class="group relative rounded px-px cursor-pointer hover:bg-soft"
              :class="[
                inClip(w) ? 'bg-accent-soft' : 'text-muted',
                Math.abs(w.s - draft.start_ms) < 200 ? 'border-l-2 border-accent pl-1' : '',
                nowMs >= w.s && nowMs <= w.e ? 'underline decoration-info decoration-2 underline-offset-4' : '',
                w.c < 0.65 && !draft.caption_overrides[w.i] ? 'underline decoration-dashed decoration-warning underline-offset-4' : '',
              ]"
              :title="w.c < 0.65 ? 'Confidence rendah: cek ejaannya (klik dua kali untuk edit)' : 'Klik dua kali untuk edit teks caption'"
              @click="seek(w.s)" @dblclick="startEdit(w)">{{ textOf(w) }}</span>{{ ' ' }}
          </template>
        </div>
        <div class="border-t border-line p-3 flex flex-col gap-2">
          <p class="hint text-xs">Kata terakhir yang diklik jadi acuan:</p>
          <div class="flex gap-2">
            <button class="btn btn-sm flex-1" @click="setStart(words.find(w => w.s >= nowMs - 5) || words[0])">Mulai di sini</button>
            <button class="btn btn-sm flex-1" @click="setEnd([...words].reverse().find(w => w.s <= nowMs + 5) || words.at(-1))">Akhiri di sini</button>
          </div>
        </div>
      </section>

      <!-- preview -->
      <section class="order-1 lg:order-none bg-canvas flex flex-col min-h-0 items-center justify-center gap-4 p-4 lg:p-6">
        <div ref="stage" class="relative h-[min(58dvh,560px)] lg:h-full max-h-[640px] aspect-[9/16] rounded-lg overflow-hidden bg-ink-950 border border-line [container-type:inline-size]"
          style="--stage-w: 100cqw">
          <!-- mode "fit": seluruh frame di tengah, latar blur (perkiraan; hasil render memakai video asli yang di-blur) -->
          <img v-if="fitMode && clip.thumbnail_url" :src="clip.thumbnail_url" alt="" aria-hidden="true"
            class="absolute inset-0 size-full object-cover scale-110 blur-xl brightness-75">
          <video v-if="clip.video?.proxy_url" ref="video" :src="clip.video.proxy_url" class="relative size-full"
            :class="fitMode ? 'object-contain' : 'object-cover'"
            :style="fitMode ? undefined : { objectPosition: `${(draft.crop?.x ?? 0.5) * 100}% 50%` }" playsinline preload="auto"
            @loadedmetadata="onMeta" @play="playing = true" @pause="playing = false; tick()" @seeked="tick(); syncBgm()" @click="toggle" />
          <div v-else class="absolute inset-0 grid place-items-center p-6 text-center hint">Video sumber sudah dihapus (lewat masa retensi). Clip final tetap bisa didownload.</div>
          <CaptionOverlay :words="clipWords" :time-ms="nowMs" :template="draft.caption_template" :style-opts="draft.caption_style"
            :active-color="clip.video?.brand?.active" />
          <span v-if="clip.source && draft.source_credit"
            class="absolute top-[8%] left-[5%] max-w-[60%] truncate rounded-md bg-black/45 px-[1.8%] py-[0.9%] text-[length:calc(var(--stage-w)*.03)] font-medium text-white/95">
            {{ clip.source.overlay }}</span>
          <ChannelMark v-if="draft.channel_watermark && workspace?.watermark_text" :text="workspace.watermark_text"
            :style-opts="workspace.watermark_style" :quicklip-mark="!!workspace?.plan.features.watermark" :credit="!!(clip.source && draft.source_credit)" />
          <span v-if="workspace?.plan.features.watermark" class="absolute top-[8%] right-[6%] text-[length:calc(var(--stage-w)*.04)] font-extrabold text-white/70">Quicklip</span>
        </div>

        <div class="w-full max-w-[560px] flex flex-col gap-3">
          <div class="flex items-center gap-3">
            <button class="btn btn-sm !px-2.5" :aria-label="playing ? 'Jeda' : 'Putar'" @click="toggle"><Pause v-if="playing" /><Play v-else /></button>
            <span class="mono text-[13px]">{{ timecode(Math.max(0, nowMs - draft.start_ms), true) }} / {{ timecode(durationMs, true) }}</span>
            <span class="hidden lg:inline hint text-xs ml-auto"><span class="kbd">Spasi</span> putar/jeda</span>
          </div>
          <!-- timeline trim: handle volt, playhead ice -->
          <div ref="timeline" class="relative h-10 rounded-md bg-surface border border-line cursor-pointer select-none" @click="scrub">
            <div v-for="w in words" :key="'t' + w.i" class="absolute top-1/2 -translate-y-1/2 h-3 rounded-full"
              :style="{ left: pct(w.s) + '%', width: Math.max(0.15, pct(w.e) - pct(w.s)) + '%', background: inClip(w) ? 'var(--accent)' : 'var(--border-strong)', opacity: inClip(w) ? .85 : 1 }" />
            <div class="absolute inset-y-0 border-y-2 border-accent pointer-events-none rounded-sm"
              :style="{ left: pct(draft.start_ms) + '%', width: (pct(draft.end_ms) - pct(draft.start_ms)) + '%' }" />
            <button v-for="h in (['start', 'end'] as const)" :key="h" class="absolute inset-y-[-4px] w-3 -ml-1.5 rounded-sm bg-accent cursor-ew-resize"
              :style="{ left: pct(h === 'start' ? draft.start_ms : draft.end_ms) + '%' }"
              :aria-label="h === 'start' ? 'Geser awal clip' : 'Geser akhir clip'" @pointerdown.stop.prevent="dragHandle(h, $event)" @click.stop />
            <div class="absolute inset-y-[-6px] w-0.5 bg-info pointer-events-none" :style="{ left: pct(nowMs) + '%' }" />
          </div>
          <p class="hint text-xs mono">{{ timecode(draft.start_ms, true) }} → {{ timecode(draft.end_ms, true) }} · handle menempel ke awal/akhir kalimat</p>
        </div>
      </section>

      <!-- properti -->
      <aside class="order-3 lg:order-none lg:border-l border-line lg:overflow-y-auto pb-[env(safe-area-inset-bottom)]">
        <div class="p-4 flex flex-col gap-3 border-b border-line">
          <div class="flex items-center justify-between"><h2 class="eyebrow">Kenapa clip ini</h2><span v-if="clip.manual" class="chip">Manual</span><ScoreBadge v-else :score="clip.viral_score" /></div>
          <p class="text-[13px] leading-5">{{ clip.reason }}</p>
          <ul class="flex flex-col gap-1.5">
            <li v-for="q in qualityChecks" :key="q.code" class="flex gap-2 items-start text-[13px] leading-5">
              <Check v-if="q.ok" class="size-4 mt-0.5 text-success shrink-0" /><AlertTriangle v-else class="size-4 mt-0.5 text-warning shrink-0" />
              <span :class="q.ok ? '' : 'text-fg'">{{ q.label }}</span>
            </li>
          </ul>
          <p v-if="lowConf" class="hint text-xs">{{ lowConf }} kata bergaris putus-putus kuning: confidence transkrip rendah, cek ejaannya.</p>
        </div>

        <div class="p-4 flex flex-col gap-3 border-b border-line">
          <h2 class="eyebrow">Caption</h2>
          <div class="field">
            <span class="label">Bahasa caption</span>
            <div v-if="clip.has_translation" class="grid grid-cols-2 gap-2">
              <button v-for="l in [{ k: 'source', t: 'Asli' }, { k: 'id', t: 'Indonesia' }]" :key="l.k"
                class="h-8 rounded-md border text-[13px] font-semibold"
                :class="draft.caption_language === l.k ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
                @click="draft.caption_language = l.k">{{ l.t }}</button>
            </div>
            <button class="btn btn-sm" :disabled="translating || clip.translation_status === 'pending'" @click="translate">
              <Languages class="size-4" />
              {{ translating || clip.translation_status === 'pending' ? 'Menerjemahkan…' : clip.has_translation ? 'Terjemahkan ulang' : 'Terjemahkan ke Indonesia' }}
            </button>
            <span v-if="clip.translation_status === 'failed' && !translating" class="text-xs text-danger">{{ clip.translation_error }}</span>
          </div>
          <div v-if="showTranslation" class="field">
            <span class="label">Teks terjemahan</span>
            <p class="text-[14px] leading-7 rounded-md border border-line p-2 max-h-40 overflow-y-auto">
              <template v-for="w in translation.filter(inClip)" :key="w.i">
                <input v-if="editing === w.i" v-model="editText" class="input !h-7 !w-28 !px-1.5 text-sm" autofocus
                  @keydown.enter="commitEdit(w)" @keydown.esc="editing = null" @blur="commitEdit(w)">
                <span v-else class="rounded px-px cursor-pointer hover:bg-soft"
                  :class="nowMs >= w.s && nowMs <= w.e ? 'underline decoration-info decoration-2 underline-offset-4' : ''"
                  title="Klik dua kali untuk mengoreksi" @click="seek(w.s)" @dblclick="startEdit(w)">{{ textOf(w) }}</span>{{ ' ' }}
              </template>
            </p>
            <span class="hint text-xs">Kalau durasi clip diubah, klik "Terjemahkan ulang" supaya bagian baru ikut diterjemahkan.</span>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <button v-for="[k, l] in templates" :key="k" class="h-9 rounded-md border text-[13px] font-semibold transition-colors"
              :class="draft.caption_template === k ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
              @click="draft.caption_template = k">{{ l }}</button>
          </div>
          <div class="field">
            <span class="label">Posisi</span>
            <div class="grid grid-cols-3 gap-2">
              <button v-for="p in [{ k: 'top', l: 'Atas' }, { k: 'middle', l: 'Tengah' }, { k: 'bottom', l: 'Bawah' }]" :key="p.k"
                class="h-8 rounded-md border text-[13px] font-semibold"
                :class="(draft.caption_style?.position || 'bottom') === p.k ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
                @click="draft.caption_style = { ...draft.caption_style, position: p.k }">{{ p.l }}</button>
            </div>
          </div>
          <label class="flex items-center gap-2 text-[13px]">
            <input type="checkbox" class="accent-[var(--accent)] size-4" :checked="!!draft.caption_style?.uppercase"
              @change="(e: any) => draft.caption_style = { ...draft.caption_style, uppercase: e.target.checked }">Huruf kapital semua
          </label>
          <div class="field">
            <span class="label">Bingkai</span>
            <div class="grid grid-cols-2 gap-2">
              <button v-for="m in [{ k: 'crop', l: 'Isi layar' }, { k: 'fit', l: 'Seluruh frame' }]" :key="m.k"
                class="h-8 rounded-md border text-[13px] font-semibold"
                :class="(fitMode ? 'fit' : 'crop') === m.k ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
                @click="draft.crop = { ...draft.crop, mode: m.k === 'fit' ? 'fit' : 'manual' }">{{ m.l }}</button>
            </div>
            <span class="hint text-xs">Seluruh frame cocok untuk pertandingan: lapangan utuh terlihat dengan latar blur.</span>
          </div>
          <label v-if="!fitMode" class="field"><span class="label">Reframe horizontal</span>
            <input type="range" min="0" max="1" step="0.01" class="accent-[var(--accent)]" :value="draft.crop?.x ?? 0.5"
              @input="(e: any) => draft.crop = { ...draft.crop, x: +e.target.value, mode: 'manual' }">
            <span class="hint text-xs">Deteksi wajah belum aktif; geser untuk memusatkan pembicara.</span>
          </label>
        </div>

        <div class="p-4 flex flex-col gap-3 border-b border-line">
          <h2 class="eyebrow">Backsound</h2>
          <audio v-if="track?.url" ref="bgm" :src="track.url" loop preload="auto" class="hidden" />
          <div class="flex gap-2">
            <select v-model="draft.music_track_id" class="input flex-1 min-w-0" aria-label="Pilih backsound">
              <option :value="null">Tanpa backsound</option>
              <option v-for="t in music.tracks.value" :key="t.id" :value="t.id">{{ t.name }} · {{ timecode(t.duration_sec * 1000) }}</option>
            </select>
            <button class="btn btn-sm shrink-0" :disabled="music.uploading.value" title="Unggah MP3/M4A/WAV/OGG, maks 15 MB" @click="musicInput?.click()">
              <Upload class="size-4" />{{ music.uploading.value ? 'Mengunggah…' : 'Unggah' }}
            </button>
            <input ref="musicInput" type="file" class="hidden" accept=".mp3,.m4a,.aac,.wav,.ogg,audio/*" @change="pickMusicFile">
          </div>
          <template v-if="draft.music_track_id">
            <label class="field"><span class="label flex justify-between">Volume backsound <span class="mono text-muted">{{ draft.music_volume }}%</span></span>
              <input v-model.number="draft.music_volume" type="range" min="0" max="100" step="5" class="accent-[var(--accent)]"></label>
            <label class="field"><span class="label flex justify-between">Mulai lagu dari <span class="mono text-muted">{{ timecode(draft.music_offset_ms || 0) }}</span></span>
              <input v-model.number="draft.music_offset_ms" type="range" min="0" :max="Math.max(0, (track?.duration_sec || 1) * 1000 - 1000)" step="1000" class="accent-[var(--accent)]"></label>
          </template>
          <label class="field"><span class="label flex justify-between">Volume suara asli <span class="mono text-muted">{{ draft.source_volume }}%</span></span>
            <input v-model.number="draft.source_volume" type="range" min="0" max="100" step="5" class="accent-[var(--accent)]"></label>
          <p class="hint text-xs"><Music class="size-3 inline -mt-0.5" /> Opsional. Pakai musik yang kamu punya hak pakainya (mis. YouTube Audio Library) supaya clip tidak kena klaim hak cipta.</p>
        </div>

        <div v-if="clip.source" class="p-4 flex flex-col gap-3 border-b border-line">
          <h2 class="eyebrow">Sumber video</h2>
          <p class="text-[13px] leading-5">Dari <b>{{ clip.source.owner }}</b> ·
            <a :href="clip.source.url" target="_blank" rel="noopener" class="underline break-all">{{ clip.source.url }}</a></p>
          <label class="flex items-center gap-2 text-[13px]">
            <input v-model="draft.source_credit" type="checkbox" class="accent-[var(--accent)] size-4">Tampilkan watermark sumber di video
          </label>
          <p class="hint text-xs">Watermark bisa dimatikan. Kredit di deskripsi tetap ada: <span class="mono">{{ clip.source.line }}</span></p>
        </div>

        <div class="p-4 flex flex-col gap-2 border-b border-line">
          <h2 class="eyebrow">Watermark channel</h2>
          <label class="flex items-center gap-2 text-[13px]" :class="workspace?.watermark_text ? '' : 'opacity-60'">
            <input v-model="draft.channel_watermark" type="checkbox" class="accent-[var(--accent)] size-4" :disabled="!workspace?.watermark_text">
            Tampilkan <b class="mono">{{ workspace?.watermark_text || '@channel' }}</b> di video
          </label>
          <p class="hint text-xs">
            <template v-if="workspace?.watermark_text">Posisi, ukuran, dan transparansi diatur di </template>
            <template v-else>Belum ada teks watermark. Atur di </template>
            <NuxtLink to="/app/settings#watermark" class="underline">Pengaturan</NuxtLink>.
          </p>
        </div>

        <div class="p-4 flex flex-col gap-3">
          <h2 class="eyebrow">Metadata YouTube</h2>
          <label class="field"><span class="label">Judul</span>
            <input v-model="draft.title" class="input" maxlength="100">
            <span class="hint text-xs flex justify-between"><span>Sebut topik clip-nya secara spesifik.</span><span class="mono">{{ (draft.title || '').length }}/100</span></span>
          </label>
          <ul v-if="!dirty && clip.title_issues.length" class="flex flex-col gap-1">
            <li v-for="i in clip.title_issues" :key="i.code" class="hint hint-error text-xs">{{ i.message }}</li>
          </ul>
          <div v-if="clip.title_options?.length" class="flex flex-col gap-1.5">
            <span class="hint text-xs">Opsi dari AI:</span>
            <button v-for="o in clip.title_options" :key="o.title" class="text-left text-[13px] leading-5 rounded-md border border-line px-2.5 py-1.5 hover:border-line-strong"
              :class="draft.title === o.title ? 'border-accent' : ''" @click="draft.title = o.title">
              <span class="eyebrow !text-[10px] block">{{ o.style }}</span>{{ o.title }}</button>
          </div>
          <label class="field"><span class="label">Deskripsi</span><textarea v-model="draft.description" class="input" rows="4" />
            <span v-if="clip.source" class="hint text-xs">Kredit video asli selalu ditambahkan otomatis saat disimpan dan saat publish.</span></label>
          <label class="field"><span class="label">Hashtag</span><input v-model="draft.hashtagsText" class="input" placeholder="#Shorts #investasi">
            <span class="hint text-xs">3–5 hashtag, wajib #Shorts.</span></label>
          <ul v-if="!dirty && clip.hashtag_issues.length"><li v-for="i in clip.hashtag_issues" :key="i.code" class="hint hint-error text-xs">{{ i.message }}</li></ul>
          <button class="btn btn-ghost btn-sm self-start" @click="downloadSrt"><FileText />Download SRT</button>
        </div>
      </aside>
    </div>

    <PublishDrawer v-if="publishOpen" :clip="clip" @close="publishOpen = false" @published="load()" />
  </div>
</template>
