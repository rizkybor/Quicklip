<script setup lang="ts">
import { ArrowLeft, Pause, Play, Download, Send, FileText, Check, AlertTriangle, Undo2, Languages, Music, Upload, Layers, ArrowUp, ArrowDown, Trash2, Sparkles, Captions, Mic, Crop, Stamp, Youtube, FileAudio, MonitorSmartphone, ArrowLeftRight, Plus, Pencil, ImagePlus, Monitor, Tablet, Smartphone, PanelLeftClose, PanelLeftOpen, PanelRightClose, PanelRightOpen } from 'lucide-vue-next'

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
const EDITABLE = ['start_ms', 'end_ms', 'segments', 'caption_template', 'caption_style', 'caption_overrides', 'caption_language', 'crop', 'source_credit', 'channel_watermark', 'music_track_id', 'music_volume', 'source_volume', 'music_offset_ms', 'title', 'description', 'hashtags', 'output', 'cover_intro_ms'] as const

function resetDraft(c: any) {
  for (const k of EDITABLE) draft[k] = JSON.parse(JSON.stringify(c[k] ?? (k === 'caption_overrides' ? {} : null)))
  draft.dub_enabled = !!c.dub?.enabled
  draft.dub_offset_ms = c.dub?.offset_ms ?? 0
  draft.dub_source_volume = c.dub?.source_volume ?? 15
  draft.caption_overrides = {}
  draft.hashtagsText = (c.hashtags || []).join(' ')
}

async function load() {
  clip.value = (await api<any>(`/clips/${route.params.id}`)).data
  resetDraft(clip.value)
  if (clip.value.description_auto?.status === 'processing') pollDescribe() // clip manual baru: AI masih menulis
}
onMounted(async () => {
  try { await load() } catch (e: any) { toast.error('Clip tidak ditemukan', e.message); return navigateTo('/app') }
  window.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => { cancelAnimationFrame(raf); window.removeEventListener('keydown', onKey) })

const words = computed<any[]>(() => clip.value?.transcript ?? [])
const textOf = (w: any) => draft.caption_overrides?.[w.i] ?? w.w
// Clip gabungan = beberapa potongan diputar berurutan. Clip biasa = satu potongan [start, end].
const merged = computed(() => !!clip.value?.merged)
const segs = computed<{ start_ms: number; end_ms: number }[]>(() => merged.value && draft.segments?.length
  ? draft.segments : [{ start_ms: draft.start_ms, end_ms: draft.end_ms }])
const segIdx = ref(0)
const inClip = (w: any) => segs.value.some(s => w.s >= s.start_ms && w.e <= s.end_ms)
const segOffset = (i: number) => segs.value.slice(0, i).reduce((n, s) => n + s.end_ms - s.start_ms, 0)
/** Posisi di clip hasil (ms) untuk posisi video sumber saat ini. */
const clipNow = computed(() => {
  const s = segs.value[segIdx.value] ?? segs.value[0]!
  return segOffset(segIdx.value) + Math.min(Math.max(0, nowMs.value - s.start_ms), s.end_ms - s.start_ms)
})
function segIndexOf(ms: number) {
  const i = segs.value.findIndex(s => ms >= s.start_ms && ms < s.end_ms)
  return i < 0 ? segIdx.value : i
}
/** Lompat ke posisi di clip hasil (ms) → potongan + posisi di video sumber. */
function seekClip(ms: number) {
  let rest = Math.max(0, ms)
  for (let i = 0; i < segs.value.length; i++) {
    const s = segs.value[i]!
    const len = s.end_ms - s.start_ms
    if (rest < len || i === segs.value.length - 1) { segIdx.value = i; seek(s.start_ms + Math.min(rest, len - 1)); return }
    rest -= len
  }
}
function moveSeg(i: number, d: number) {
  const next = [...draft.segments]
  const j = i + d
  if (j < 0 || j >= next.length) return
  ;[next[i], next[j]] = [next[j], next[i]]
  draft.segments = next
}
function removeSeg(i: number) { draft.segments = draft.segments.filter((_: any, k: number) => k !== i) }
// Tambah potongan baru di akhir clip gabungan (maks 20 potongan, total ≤ 3 menit).
const MAX_SEGS = 20
const CLIP_MAX_MS = 180000
const addingSeg = ref(false)
const segRoom = computed(() => CLIP_MAX_MS - segs.value.reduce((n, s) => n + s.end_ms - s.start_ms, 0))
const canAddSeg = computed(() => segs.value.length < MAX_SEGS && segRoom.value >= 1000)
function addSeg(seg: { start_ms: number, end_ms: number }) {
  draft.segments = [...draft.segments, seg]
  addingSeg.value = false
  nextTick(() => seekClip(segOffset(draft.segments.length - 1)))
  toast.success('Potongan ditambahkan', 'Simpan untuk merender ulang clip.')
}
// Ubah rentang potongan yang sudah ada (bebas sepanjang video sumber; total tetap ≤ 3 menit).
const editingSeg = ref<number | null>(null)
const editPick = computed(() => {
  const i = editingSeg.value
  const s = i === null ? null : segs.value[i]
  if (!s) return null
  return { maxMs: segRoom.value + (s.end_ms - s.start_ms), excludeClipId: clip.value?.id, initial: s, used: segs.value.filter((_, k) => k !== i) }
})
function updateSeg(seg: { start_ms: number, end_ms: number }) {
  const i = editingSeg.value
  if (i === null) return
  draft.segments = draft.segments.map((s: any, k: number) => (k === i ? seg : s))
  editingSeg.value = null
  nextTick(() => seekClip(segOffset(i)))
  toast.success(`Potongan ${i + 1} diubah`, 'Simpan untuk merender ulang clip.')
}
const showTranslation = computed(() => draft.caption_language === 'id' && !!clip.value?.has_translation)
const translation = computed<any[]>(() => clip.value?.translation ?? [])
const showDub = computed(() => draft.caption_language === 'dub' && !!draft.dub_enabled && clip.value?.dub?.status === 'done')
/** Caption dubbing; geser lokal saat posisi mulai dubbing diubah (dihitung ulang server setelah disimpan). */
const dubWords = computed<any[]>(() => {
  const delta = (draft.dub_offset_ms ?? 0) - (clip.value?.dub?.offset_ms ?? 0)
  return (clip.value?.dub_captions ?? []).map((w: any) => ({ ...w, s: w.s + delta, e: w.e + delta }))
})
const clipWords = computed(() => (showDub.value ? dubWords.value : (showTranslation.value ? translation.value : words.value).filter(inClip)).map(w => ({ ...w, w: textOf(w) })))
const ctxStart = computed(() => Math.max(0, Math.min(words.value[0]?.s ?? 0, draft.start_ms) - 500))
const ctxEnd = computed(() => Math.max(words.value.at(-1)?.e ?? 0, draft.end_ms) + 500)
const fitMode = computed(() => draft.crop?.mode === 'fit')

// ───────── tampilan video (bingkai 9:16) ─────────
// Rumus sama dengan render.py (crop_box / fit_box): elemen video berukuran EW×EH (satuan lebar layar),
// digeser oleh x/y seperti CSS object-position, diperbesar oleh zoom 1–3.
const srcAspect = ref(16 / 9)
// tinggi bingkai keluaran dalam satuan lebarnya (9:16 → 1,78; 4:5 → 1,25; 16:9 → 0,56)
const screenH = computed(() => (draft.output?.height || 1920) / (draft.output?.width || 1080))
const view = computed(() => ({
  x: draft.crop?.x ?? 0.5, y: draft.crop?.y ?? 0.5, zoom: draft.crop?.zoom ?? 1, bg: draft.crop?.bg ?? 'blur',
  filter: draft.crop?.filter ?? 'normal',
}))
const box = computed(() => {
  const a = srcAspect.value, z = view.value.zoom
  const ew = fitMode.value ? z : z * Math.max(1, a * screenH.value)
  return { ew, eh: ew / a }
})
const videoStyle = computed(() => {
  const { ew, eh } = box.value
  return {
    width: `${ew * 100}%`, height: `${(eh / screenH.value) * 100}%`,
    left: `${view.value.x * (1 - ew) * 100}%`, top: `${(view.value.y * (screenH.value - eh) / screenH.value) * 100}%`,
    filter: colorFilterCss(view.value.filter) || undefined,
  }
})
const colorFilters = computed(() => (clip.value?.video_filters ?? clip.value?.cover_effects ?? []).filter((f: any) => !f.style))
const drawStyles = computed(() => (clip.value?.video_filters ?? []).filter((f: any) => f.style))
const isDrawStyle = computed(() => drawStyles.value.some((f: any) => f.id === view.value.filter))
const fitBand = computed(() => fitMode.value && box.value.eh < screenH.value - 0.001) // ada ruang latar
const canPanX = computed(() => box.value.ew > 1.001)
const canPanY = computed(() => Math.abs(screenH.value - box.value.eh) > 0.001)
function setView(patch: Record<string, any>) {
  const mode = patch.mode ?? (fitMode.value ? 'fit' : 'manual')
  draft.crop = { ...draft.crop, ...patch, mode }
}
function setFrameMode(mode: 'fill' | 'fit') {
  setView({ mode: mode === 'fit' ? 'fit' : 'manual', zoom: 1, y: 0.5, ...(mode === 'fit' && !draft.crop?.bg ? { bg: 'blur' } : {}) })
}
function resetView() { setView({ x: 0.5, y: 0.5, zoom: 1 }) }
const frameSummary = computed(() => {
  const parts = [fitMode.value ? 'Seluruh frame' : FRAME_MODES.value[1]!.l]
  if (view.value.zoom > 1.001) parts.push(`zoom ${Math.round(view.value.zoom * 100)}%`)
  if (fitMode.value && fitBand.value) parts.push(view.value.bg === 'black' ? 'latar hitam' : 'latar blur')
  if (view.value.filter !== 'normal') {
    const f = (clip.value?.video_filters || clip.value?.cover_effects || []).find((e: any) => e.id === view.value.filter)
    parts.push(f?.style ? `gaya ${f.label}` : `filter ${f?.label ?? view.value.filter}`)
  }
  return parts.join(' · ')
})

// Geser video langsung di preview. Klik tanpa geser tetap play/pause.
let drag: { px: number; py: number; x: number; y: number; w: number; moved: boolean } | null = null
function onPointerDown(e: PointerEvent) {
  if (e.button !== 0) return
  drag = { px: e.clientX, py: e.clientY, x: view.value.x, y: view.value.y, w: stage.value?.clientWidth || 1, moved: false }
  ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
}
function onPointerMove(e: PointerEvent) {
  if (!drag) return
  const dx = (e.clientX - drag.px) / drag.w, dy = (e.clientY - drag.py) / drag.w
  if (!drag.moved && Math.hypot(dx, dy) * drag.w < 5) return
  drag.moved = true
  const { ew, eh } = box.value
  const clamp = (v: number) => Math.round(Math.max(0, Math.min(1, v)) * 1000) / 1000
  const patch: Record<string, number> = {}
  if (canPanX.value) patch.x = clamp(drag.x + dx / (1 - ew))
  if (canPanY.value) patch.y = clamp(drag.y + dy / (screenH.value - eh))
  if (Object.keys(patch).length) setView(patch)
}
function onPointerUp() {
  const wasDrag = drag?.moved
  drag = null
  if (!wasDrag) toggle()
}
function onWheel(e: WheelEvent) {
  if (!e.ctrlKey && !e.metaKey) return // pinch trackpad / Ctrl+scroll = zoom
  e.preventDefault()
  setView({ zoom: Math.round(Math.max(1, Math.min(3, view.value.zoom - e.deltaY * 0.01)) * 100) / 100 })
}
const durationMs = computed(() => segs.value.reduce((n, s) => n + s.end_ms - s.start_ms, 0))

const dirty = computed(() => {
  if (!clip.value) return false
  const tags = parseTags(draft.hashtagsText)
  return draft.start_ms !== clip.value.start_ms || draft.end_ms !== clip.value.end_ms
    || (merged.value && JSON.stringify(draft.segments) !== JSON.stringify(clip.value.segments))
    || draft.caption_template !== clip.value.caption_template
    || JSON.stringify(draft.caption_style) !== JSON.stringify(clip.value.caption_style)
    || stable(draft.crop) !== stable(clip.value.crop)
    || outKey(draft.output) !== outKey(clip.value.output)
    || !!draft.source_credit !== !!clip.value.source_credit
    || draft.caption_language !== clip.value.caption_language
    || (draft.music_track_id ?? null) !== (clip.value.music_track_id ?? null)
    || draft.music_volume !== clip.value.music_volume || draft.source_volume !== clip.value.source_volume
    || draft.music_offset_ms !== clip.value.music_offset_ms
    || !!draft.channel_watermark !== !!clip.value.channel_watermark
    || !!draft.dub_enabled !== !!clip.value.dub?.enabled || draft.dub_offset_ms !== clip.value.dub?.offset_ms
    || draft.dub_source_volume !== clip.value.dub?.source_volume
    || (draft.cover_intro_ms ?? 0) !== (clip.value.cover_intro_ms ?? 0)
    || Object.keys(draft.caption_overrides).length > 0
    || (draft.title ?? '') !== (clip.value.title ?? '') || (draft.description ?? '') !== (clip.value.description ?? '')
    || JSON.stringify(tags) !== JSON.stringify(clip.value.hashtags)
})

/** JSON dengan kunci terurut: urutan kunci crop dari server bisa berbeda dari draf. */
function stable(o: any) {
  return JSON.stringify(Object.keys(o ?? {}).sort().reduce((a: any, k) => { a[k] = o[k]; return a }, {}))
}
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
      output: draft.output?.preset === 'custom' ? { preset: 'custom', width: draft.output.width, height: draft.output.height } : { preset: draft.output?.preset ?? 'youtube_shorts' },
    }
    if (Object.keys(draft.caption_overrides).length) body.caption_overrides = draft.caption_overrides
    if ((draft.cover_intro_ms ?? 0) !== (clip.value.cover_intro_ms ?? 0)) body.cover_intro_ms = draft.cover_intro_ms ?? 0
    if (merged.value) { body.segments = draft.segments; delete body.start_ms; delete body.end_ms }
    if (clip.value.dub?.status === 'done') Object.assign(body, { dub_enabled: !!draft.dub_enabled, dub_offset_ms: draft.dub_offset_ms, dub_source_volume: draft.dub_source_volume })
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
    const s = segs.value[segIdx.value] ?? segs.value[0]!
    if (nowMs.value >= s.end_ms) {
      if (segIdx.value < segs.value.length - 1) { segIdx.value++; v.currentTime = segs.value[segIdx.value]!.start_ms / 1000 }
      else { v.pause(); segIdx.value = 0; v.currentTime = segs.value[0]!.start_ms / 1000; nowMs.value = segs.value[0]!.start_ms }
    }
  }
  if (playing.value) raf = requestAnimationFrame(tick)
}
function toggle() {
  const v = video.value
  if (!v) return
  if (v.paused) {
    if (merged.value) {
      const s = segs.value[segIdx.value]!
      if (nowMs.value < s.start_ms || nowMs.value >= s.end_ms - 50) { segIdx.value = 0; v.currentTime = segs.value[0]!.start_ms / 1000 }
    } else if (nowMs.value < draft.start_ms || nowMs.value >= draft.end_ms - 50) v.currentTime = draft.start_ms / 1000
    v.play()
  } else v.pause()
}
function seek(ms: number) {
  if (video.value) video.value.currentTime = ms / 1000
  nowMs.value = ms
}
function onMeta() {
  const v = video.value
  if (v?.videoWidth && v.videoHeight) srcAspect.value = v.videoWidth / v.videoHeight
  segIdx.value = 0; seek(segs.value[0]!.start_ms)
}
function onKey(e: KeyboardEvent) {
  if ((e.target as HTMLElement)?.closest('input,textarea,select')) return
  if (e.code === 'Space') { e.preventDefault(); toggle() }
}
watch(playing, p => { if (p) raf = requestAnimationFrame(tick) })

// ───────── trim (snap ke batas kata, FR-AI-03) ─────────
const MAX_MS = 180000 // setiap clip maksimal 3 menit
function setStart(w: any) {
  if (draft.end_ms - w.s < 5000) return toast.error('Clip terlalu pendek', 'Durasi minimal 5 detik.')
  if (draft.end_ms - w.s > MAX_MS) return toast.error('Clip terlalu panjang', 'Durasi maksimal 3 menit.')
  draft.start_ms = Math.max(0, w.s - 120); seek(draft.start_ms)
}
function setEnd(w: any) {
  if (w.e - draft.start_ms < 5000) return toast.error('Clip terlalu pendek', 'Durasi minimal 5 detik.')
  if (w.e - draft.start_ms > MAX_MS) return toast.error('Clip terlalu panjang', 'Durasi maksimal 3 menit.')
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
      const w = nearest(ms, 's'); if (w && draft.end_ms - w.s >= 5000 && draft.end_ms - w.s <= MAX_MS) draft.start_ms = Math.max(0, w.s - 120)
    } else {
      const w = nearest(ms, 'e'); if (w && w.e - draft.start_ms >= 5000 && w.e - draft.start_ms <= MAX_MS) draft.end_ms = w.e + 250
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
// Mode koreksi: klik sekali langsung mengedit kata (tanpa harus klik dua kali).
const fixTranscript = ref(false)
const fixTranslation = ref(false)
function onWordClick(w: any, fix: boolean) {
  if (fix) return startEdit(w)
  segIdx.value = segIndexOf(w.s); seek(w.s)
}
const editWidth = computed(() => ({ width: `${Math.min(28, Math.max(5, editText.value.length + 2))}ch` }))
/** Koreksi transkrip yang belum disimpan → terjemahan akan usang setelah disimpan. */
const sourceEditsPending = computed(() => Object.keys(draft.caption_overrides).some(k => !/^[td]/.test(k)))
const translationOutdated = computed(() => !!clip.value?.has_translation && (!!clip.value?.translation_stale || sourceEditsPending.value))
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
  return (((draft.music_offset_ms || 0) + (merged.value ? clipNow.value : Math.max(0, ms - draft.start_ms))) / 1000) % dur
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
watch(video, v => { if (v) nextTick(syncDub) })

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

// ───────── dubbing (rekaman kreator) ─────────
const DUB_LANGS = [
  { k: 'auto', t: 'Deteksi otomatis' }, { k: 'id', t: 'Indonesia' }, { k: 'en', t: 'Inggris' }, { k: 'ms', t: 'Melayu' },
  { k: 'ar', t: 'Arab' }, { k: 'ja', t: 'Jepang' }, { k: 'ko', t: 'Korea' }, { k: 'zh', t: 'Mandarin' }, { k: 'es', t: 'Spanyol' },
  { k: 'fr', t: 'Prancis' }, { k: 'de', t: 'Jerman' }, { k: 'pt', t: 'Portugis' },
]
const langName = (k?: string | null) => DUB_LANGS.find(l => l.k === k)?.t ?? (k || 'Bahasa tidak dikenal')
const dubInput = ref<HTMLInputElement>()
const dubAudio = ref<HTMLAudioElement>()
const dubLanguage = ref('auto')
const dubUploading = ref(false)
const dubOverflow = computed(() => (clip.value?.dub?.duration_ms ?? 0) + (draft.dub_offset_ms ?? 0) - durationMs.value)

async function pollDub() {
  for (let i = 0; i < 150 && clip.value.dub.status === 'processing'; i++) {
    await new Promise(r => setTimeout(r, 2000))
    clip.value = (await api<any>(`/clips/${clip.value.id}`)).data
  }
  resetDraft(clip.value)
  if (clip.value.dub.status === 'done') toast.success('Dubbing siap', clip.value.dub.translated ? 'Caption memakai terjemahan dari rekamanmu. Preview dirender ulang.' : 'Caption mengikuti rekamanmu. Preview dirender ulang.')
  else if (clip.value.dub.status === 'failed') toast.error('Dubbing gagal', clip.value.dub.error)
}
async function uploadDub(e: any) {
  const f = e.target.files?.[0]
  e.target.value = ''
  if (!f || !(await save(true))) return
  const fd = new FormData()
  fd.append('file', f)
  fd.append('language', dubLanguage.value)
  dubUploading.value = true
  try {
    clip.value = (await api<any>(`/clips/${clip.value.id}/dub`, { method: 'POST', body: fd })).data
  } catch (err: any) {
    toast.error('Gagal mengunggah dubbing', err.message)
    return
  } finally { dubUploading.value = false }
  await pollDub()
}
async function removeDub() {
  if (!confirm('Hapus rekaman dubbing? Clip kembali memakai suara dan caption asli.')) return
  try {
    clip.value = (await api<any>(`/clips/${clip.value.id}/dub`, { method: 'DELETE' })).data
    resetDraft(clip.value)
    toast.success('Dubbing dihapus')
  } catch (err: any) { toast.error('Gagal menghapus dubbing', err.message) }
}
/** Pratinjau: rekaman diputar mengikuti posisi clip, suara asli dikecilkan. */
function syncDub() {
  const a = dubAudio.value
  const on = !!draft.dub_enabled && clip.value?.dub?.status === 'done'
  if (video.value) video.value.volume = ((draft.source_volume ?? 100) / 100) * (on ? (draft.dub_source_volume ?? 15) / 100 : 1)
  if (!a) return
  const pos = (clipNow.value - (draft.dub_offset_ms ?? 0)) / 1000
  const inside = on && pos >= 0 && pos < (clip.value.dub.duration_ms ?? 0) / 1000
  if (!inside) { if (!a.paused) a.pause(); return }
  if (Math.abs(a.currentTime - pos) > 0.25) a.currentTime = pos
  if (playing.value && a.paused) a.play().catch(() => {})
  if (!playing.value && !a.paused) a.pause()
}
watch([clipNow, playing, () => draft.dub_enabled, () => draft.dub_offset_ms, () => draft.dub_source_volume, () => draft.source_volume], syncDub)
onMounted(() => { if (clip.value?.dub?.status === 'processing') pollDub() })

// ───────── format output (platform) ─────────
const PLATFORMS = ['YouTube', 'Instagram', 'Facebook', 'Custom'] as const
const presets = computed<any[]>(() => clip.value?.output_presets ?? [])
const platform = ref<string>('YouTube')
const outKey = (o: any) => o ? `${o.preset}:${o.preset === 'custom' ? `${o.width}x${o.height}` : ''}` : ''
function ratioLabel(w: number, h: number) {
  const g = (a: number, b: number): number => (b ? g(b, a % b) : a)
  const d = g(w, h), rw = w / d, rh = h / d
  return rw <= 32 && rh <= 32 ? `${rw}:${rh}` : (w / h).toFixed(2)
}
function pickPreset(p: any) { draft.output = { preset: p.id, width: p.width, height: p.height, platform: p.platform, name: p.name } }
const custom = reactive({ width: 1080, height: 1920 })
watch(() => clip.value?.output, o => {
  if (!o) return
  platform.value = o.platform
  if (o.preset === 'custom') Object.assign(custom, { width: o.width, height: o.height })
}, { immediate: true })
function applyCustom() {
  const even = (v: number) => Math.max(240, Math.min(3840, Math.round((+v || 0) / 2) * 2))
  custom.width = even(custom.width); custom.height = even(custom.height)
  draft.output = { preset: 'custom', width: custom.width, height: custom.height, platform: 'Custom', name: `${custom.width}×${custom.height}` }
}
function customRatio(w: number, h: number) { custom.width = w; custom.height = h; applyCustom() }
function selectPlatform(p: string) {
  platform.value = p
  if (p === 'Custom') { if (draft.output?.preset !== 'custom') { custom.width = draft.output?.width ?? 1080; custom.height = draft.output?.height ?? 1920 } }
  else if (draft.output?.platform !== p) { const first = presets.value.find(x => x.platform === p); if (first) pickPreset(first) }
}
const customInvalid = computed(() => {
  const r = Math.max(custom.width, custom.height) / Math.min(custom.width, custom.height)
  return r > 3 ? 'Rasio maksimal 3:1.' : ''
})
const outputSummary = computed(() => {
  const o = draft.output
  return o ? `${o.platform === 'Custom' ? 'Custom' : `${o.platform} ${o.name}`} · ${o.width}×${o.height} (${ratioLabel(o.width, o.height)})` : ''
})
// Ukuran tampilan pratinjau: Desktop (monitor 16:10), Tablet (layar 3:4), Mobile (layar 9:19,5). Diingat di browser.
const DEVICES = [
  { k: 'desktop', l: 'Desktop', icon: Monitor, hint: 'Seperti di layar monitor (16:10)' },
  { k: 'tablet', l: 'Tablet', icon: Tablet, hint: 'Seperti di layar tablet (3:4)' },
  { k: 'mobile', l: 'Mobile', icon: Smartphone, hint: 'Seperti di layar ponsel (9:19,5)' },
] as const
type Device = typeof DEVICES[number]['k']
const device = ref<Device>('mobile') // default: paling mirip tampilan Shorts
// Panel kiri (transkrip) & kanan (pengaturan) bisa disembunyikan; diingat di browser.
const showLeft = ref(true)
const showRight = ref(true)
const gridCols = computed(() => ({ gridTemplateColumns: `${showLeft.value ? '300px ' : ''}minmax(0,1fr)${showRight.value ? ' 320px' : ''}` }))
function togglePanel(side: 'left' | 'right') {
  const r = side === 'left' ? showLeft : showRight
  r.value = !r.value
  try { localStorage.setItem('ql-editor-panels', JSON.stringify({ left: showLeft.value, right: showRight.value })) } catch { /* storage nonaktif */ }
}
/** Ilustrasi UI pemutar Shorts di sekitar clip (bisa dimatikan). */
const platformUi = ref(true)
function setPlatformUi(on: boolean) {
  platformUi.value = on
  try { localStorage.setItem('ql-editor-platform-ui', on ? '1' : '0') } catch { /* storage nonaktif */ }
}
function setDevice(d: Device) {
  device.value = d
  try { localStorage.setItem('ql-editor-device', d) } catch { /* storage nonaktif */ }
}
onMounted(() => {
  const d = localStorage.getItem('ql-editor-device')
  if (DEVICES.some(x => x.k === d)) device.value = d as Device
  platformUi.value = localStorage.getItem('ql-editor-platform-ui') !== '0'
  try {
    const panels = JSON.parse(localStorage.getItem('ql-editor-panels') || '{}')
    if (panels.left === false) showLeft.value = false
    if (panels.right === false) showRight.value = false
  } catch { /* abaikan */ }
})
const stageStyle = computed(() => {
  const w = draft.output?.width || 1080, h = draft.output?.height || 1920
  return { aspectRatio: `${w} / ${h}`, width: `min(100%, calc(var(--stage-max-h) * ${(w / h).toFixed(4)}))`, '--stage-w': '100cqmin' }
})
const isStory = computed(() => /story/i.test(draft.output?.preset || ''))

const portrait = computed(() => (draft.output?.height ?? 1920) > (draft.output?.width ?? 1080))
const FRAME_MODES = computed(() => [{ k: 'fit' as const, l: 'Seluruh frame' }, { k: 'fill' as const, l: portrait.value ? 'Portrait penuh' : 'Isi penuh' }])
function posLabel(v: number, lo: string, hi: string) {
  return Math.abs(v - 0.5) < 0.02 ? 'Tengah' : v < 0.5 ? `${lo} ${Math.round((0.5 - v) * 200)}%` : `${hi} ${Math.round((v - 0.5) * 200)}%`
}

// ───────── deskripsi otomatis ─────────
const describing = computed(() => clip.value?.description_auto?.status === 'processing')
let describePoll = false
async function pollDescribe() {
  if (describePoll) return
  describePoll = true
  try {
    for (let i = 0; i < 60 && clip.value?.description_auto?.status === 'processing'; i++) {
      await new Promise(r => setTimeout(r, 2000))
      const before = { description: clip.value.description, tags: (clip.value.hashtags || []).join(' ') }
      const fresh = (await api<any>(`/clips/${clip.value.id}`)).data
      if (fresh.description_auto?.status === 'processing') continue
      // Hanya ganti isian yang belum diubah kreator di editor.
      const keepDesc = draft.description !== before.description, keepTags = draft.hashtagsText !== before.tags
      clip.value = { ...clip.value, ...pick(fresh, ['description', 'summary', 'hashtags', 'description_auto', 'template_vars']) }
      if (!keepDesc) draft.description = fresh.description
      if (!keepTags) draft.hashtagsText = (fresh.hashtags || []).join(' ')
      if (fresh.description_auto?.source === 'ai') toast.success('Deskripsi ditulis AI', 'Cek lagi sebelum publish.')
    }
  } catch { /* status tetap terlihat di panel; kreator bisa klik ulang */ } finally { describePoll = false }
}
function pick(o: any, keys: string[]) { return Object.fromEntries(keys.map(k => [k, o[k]])) }
async function autoDescribe(templateId?: string) {
  const existing = (draft.description || '').replace(clip.value.template_vars?.sumber || '\u0000', '').trim()
  const original = (clip.value.description || '').replace(clip.value.template_vars?.sumber || '\u0000', '').trim()
  if (existing && existing !== original && !confirm('Ganti deskripsi yang sedang kamu tulis dengan deskripsi otomatis?')) return
  if (!(await save(true))) return
  try {
    clip.value = (await api<any>(`/clips/${clip.value.id}/describe`, { method: 'POST', body: { template_id: templateId || null } })).data
    draft.description = clip.value.description // isian template langsung tampil selagi AI menulis
    pollDescribe()
  } catch (e: any) { toast.error('Gagal membuat deskripsi', e.message) }
}

// ───────── ringkasan grup sidebar ─────────
const TEMPLATE_NAMES: Record<string, string> = TEMPLATE_LABELS as any
const langOptions = computed(() => [
  { k: 'source', t: 'Asli' },
  ...(clip.value?.has_translation ? [{ k: 'id', t: 'Indonesia' }] : []),
  ...(clip.value?.dub?.status === 'done' && draft.dub_enabled ? [{ k: 'dub', t: 'Dubbing' }] : []),
])
const insightSummary = computed(() => clip.value?.merged ? 'Clip gabungan' : clip.value?.manual ? 'Dipilih manual' : `Skor ${clip.value?.viral_score} · ${clip.value?.score_label}`)
const captionSummary = computed(() => [TEMPLATE_NAMES[draft.caption_template] ?? draft.caption_template,
  ({ top: 'Atas', middle: 'Tengah', bottom: 'Bawah' } as any)[draft.caption_style?.position || 'bottom'],
  langOptions.value.find(l => l.k === draft.caption_language)?.t].filter(Boolean).join(' · '))
const dubSummary = computed(() => {
  const d = clip.value?.dub
  if (!d?.status) return 'Belum ada rekaman'
  if (d.status === 'processing') return 'Sedang diproses…'
  if (d.status === 'failed') return 'Gagal diproses'
  return draft.dub_enabled ? `Aktif · ${langName(d.language)}${d.translated ? ' → Indonesia' : ''}` : 'Ada rekaman · tidak dipakai'
})
const audioSummary = computed(() => `${track.value ? track.value.name : 'Tanpa backsound'} · suara asli ${draft.source_volume ?? 100}%`)
const coverSummary = computed(() => {
  const c = clip.value?.cover
  if (c?.status === 'processing') return 'Sedang dibuat…'
  if (c?.url) return `${(clip.value.cover_styles || []).find((s: any) => s.id === c.settings?.style)?.label ?? 'Siap'} · ${draft.cover_intro_ms > 0 ? 'di awal video' : 'siap diunduh'}`
  return 'Buat dari frame clip'
})
const markSummary = computed(() => [clip.value?.source ? `Sumber ${draft.source_credit ? 'tampil' : 'tersembunyi'}` : null,
  `Channel ${draft.channel_watermark ? 'tampil' : 'mati'}`].filter(Boolean).join(' · '))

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
    if (clip.value.translation_status === 'done') toast.success('Caption diterjemahkan', 'Pakai "Koreksi terjemahan" untuk mengganti kata yang kurang pas. Preview dirender ulang.')
    else if (clip.value.translation_status === 'failed') toast.error('Terjemahan gagal', clip.value.translation_error || 'Coba lagi sebentar lagi.')
  } catch (e: any) {
    toast.error('Tidak bisa menerjemahkan', e.message)
  } finally { translating.value = false }
}

// ───────── export ─────────
/** Progres render final untuk animasi (null = masih antre). */
const renderProgress = ref<number | null>(null)
const renderLabel = computed(() => {
  const p = renderProgress.value
  if (p == null) return 'Menunggu antrean render'
  if (p < 3) return 'Menyiapkan potongan & caption'
  if (p < 97) return 'Merender video'
  return 'Menyelesaikan file'
})
async function waitFinal() {
  renderProgress.value = null
  for (let i = 0; i < 270; i++) {
    const c = (await api<any>(`/clips/${clip.value.id}`)).data
    if (c.final_ready) { renderProgress.value = 100; await new Promise(r => setTimeout(r, 500)); clip.value = { ...clip.value, ...c }; return true }
    if (c.render_status === 'failed') throw new Error('Render final gagal. Coba lagi.')
    renderProgress.value = c.render_status === 'rendering' ? Math.max(renderProgress.value ?? 0, c.render_progress ?? 0) : null
    await new Promise(r => setTimeout(r, 1000))
  }
  throw new Error('Render terlalu lama. Coba lagi sebentar lagi.')
}
async function download() {
  if (!(await save(true))) return
  exporting.value = true
  try {
    if (!clip.value.final_ready) {
      await api(`/clips/${clip.value.id}/render`, { method: 'POST' })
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
      <button type="button" class="btn btn-ghost btn-sm !px-2" :aria-pressed="showLeft" aria-controls="panel-transkrip"
        :title="showLeft ? 'Sembunyikan panel transkrip' : 'Tampilkan panel transkrip'" @click="togglePanel('left')">
        <PanelLeftClose v-if="showLeft" /><PanelLeftOpen v-else /></button>
      <span class="hidden lg:inline text-muted">/</span>
      <span class="text-sm font-semibold truncate flex-1">Clip #{{ clip.rank }}</span>
      <span v-if="dirty" class="hidden lg:inline hint text-xs">Ada perubahan belum disimpan</span>
      <button v-if="dirty" class="btn btn-ghost btn-sm !px-2 lg:!px-3" aria-label="Batalkan perubahan" @click="resetDraft(clip)"><Undo2 /><span class="hidden lg:inline">Batalkan</span></button>
      <button class="btn btn-sm !px-2.5 lg:!px-3" :disabled="!dirty || saving" @click="save()"><Check /><span class="hidden sm:inline">{{ saving ? 'Menyimpan…' : 'Simpan' }}</span></button>
      <button class="btn btn-sm !px-2.5 lg:!px-3" :disabled="exporting" aria-label="Download MP4" @click="download"><Download /><span class="hidden sm:inline">{{ exporting ? 'Merender…' : 'Download MP4' }}</span></button>
      <button class="btn btn-primary btn-sm" @click="openPublish"><Send />Publish</button>
      <button type="button" class="btn btn-ghost btn-sm !px-2" :aria-pressed="showRight" aria-controls="panel-pengaturan"
        :title="showRight ? 'Sembunyikan panel pengaturan' : 'Tampilkan panel pengaturan'" @click="togglePanel('right')">
        <PanelRightClose v-if="showRight" /><PanelRightOpen v-else /></button>
    </header>

    <div class="flex-1 lg:min-h-0 flex flex-col lg:grid transition-[grid-template-columns] duration-200" :style="gridCols">
      <!-- transkrip -->
      <section v-show="showLeft" id="panel-transkrip" class="order-2 lg:order-none border-b lg:border-b-0 lg:border-r border-line flex flex-col min-h-0 max-h-[50dvh] lg:max-h-none" aria-label="Transkrip">
        <div class="px-4 py-3 border-b border-line flex items-center justify-between">
          <h2 class="eyebrow">Transkrip</h2>
          <button type="button" class="h-7 px-2 rounded-md border text-xs font-semibold inline-flex items-center gap-1 transition-colors"
            :class="fixTranscript ? 'border-accent bg-accent-soft text-fg' : 'border-line text-muted hover:text-fg'" :aria-pressed="fixTranscript"
            @click="fixTranscript = !fixTranscript; editing = null"><Pencil class="size-3.5" />{{ fixTranscript ? 'Selesai koreksi' : 'Koreksi kata' }}</button>
        </div>
        <div class="flex-1 overflow-y-auto px-4 py-3 text-[15px] leading-7">
          <template v-for="w in words" :key="w.i">
            <span v-if="editing === w.i" class="inline-flex">
              <input v-model="editText" class="input !h-7 !px-1.5 text-sm" :style="editWidth" autofocus maxlength="80"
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
              :title="fixTranscript ? 'Klik untuk mengoreksi' : w.c < 0.65 ? 'Confidence rendah: cek ejaannya (klik dua kali untuk edit)' : 'Klik dua kali untuk edit teks caption'"
              @click="onWordClick(w, fixTranscript)" @dblclick="startEdit(w)">{{ textOf(w) }}</span>{{ ' ' }}
          </template>
        </div>
        <div v-if="merged" class="border-t border-line p-3 hint text-xs">Transkrip berisi ucapan dari semua potongan, sesuai urutan tayang.</div>
        <div v-else class="border-t border-line p-3 flex flex-col gap-2">
          <p class="hint text-xs">Kata terakhir yang diklik jadi acuan:</p>
          <div class="flex gap-2">
            <button class="btn btn-sm flex-1" @click="setStart(words.find(w => w.s >= nowMs - 5) || words[0])">Mulai di sini</button>
            <button class="btn btn-sm flex-1" @click="setEnd([...words].reverse().find(w => w.s <= nowMs + 5) || words.at(-1))">Akhiri di sini</button>
          </div>
        </div>
      </section>

      <!-- preview -->
      <section class="relative order-1 lg:order-none bg-canvas flex flex-col min-h-0 items-center justify-center-safe gap-4 p-4 lg:p-6 lg:overflow-y-auto">
        <!-- animasi render final (Download MP4) -->
        <Transition name="fade">
          <div v-if="exporting" class="absolute inset-0 z-30 grid place-items-center bg-ink-950/70 backdrop-blur-sm p-6">
            <div class="card p-6 w-[280px] max-w-full flex flex-col items-center gap-4" style="box-shadow: var(--shadow-overlay)">
              <RenderProgress :progress="renderProgress" :label="renderLabel"
                :sub="`${draft.output?.width ?? 1080}×${draft.output?.height ?? 1920} · ${timecode(durationMs)} · download mulai otomatis`" />
            </div>
          </div>
        </Transition>
        <div class="flex items-center gap-1 rounded-md border border-line p-0.5 bg-surface" role="radiogroup" aria-label="Ukuran tampilan pratinjau">
          <button v-for="d in DEVICES" :key="d.k" type="button" role="radio" :aria-checked="device === d.k" :title="d.hint"
            class="h-7 px-2.5 rounded-[5px] text-xs font-semibold inline-flex items-center gap-1.5 transition-colors"
            :class="device === d.k ? 'bg-accent text-accent-fg' : 'text-muted hover:text-fg'" @click="setDevice(d.k)">
            <component :is="d.icon" class="size-3.5" />{{ d.l }}</button>
          <span class="w-px h-5 bg-line mx-0.5" aria-hidden="true" />
          <button type="button" role="switch" :aria-checked="platformUi" title="Tampilkan tombol & teks platform di sekitar clip (ilustrasi)"
            class="h-7 px-2.5 rounded-[5px] text-xs font-semibold transition-colors" :class="platformUi ? 'bg-accent-soft text-fg' : 'text-muted hover:text-fg'"
            @click="setPlatformUi(!platformUi)">UI Shorts</button>
        </div>
        <!-- bingkai perangkat: pratinjau clip seperti tampil di layar tablet / ponsel -->
        <DeviceFrame :device="device" :chrome="platformUi" :ratio="(draft.output?.width || 1080) / (draft.output?.height || 1920)"
          :title="draft.title || clip.hook" :channel="workspace?.watermark_text" class="shrink-0 [--dev-h:min(52dvh,480px)] lg:[--dev-h:min(560px,calc(100dvh-320px))]">
        <div ref="stage" class="relative rounded-lg overflow-hidden bg-ink-950 border border-line [container-type:size] [--stage-max-h:min(58dvh,560px)] lg:[--stage-max-h:min(640px,calc(100dvh-300px))]"
          :style="[stageStyle, { '--stage-max-h': '100cqh' }]">
          <!-- mode "fit": seluruh frame di tengah, latar blur (perkiraan; hasil render memakai video asli yang di-blur) -->
          <div v-if="fitBand && view.bg === 'black'" class="absolute inset-0 bg-black" />
          <img v-else-if="fitBand && clip.thumbnail_url" :src="clip.thumbnail_url" alt="" aria-hidden="true"
            class="absolute inset-0 size-full object-cover scale-110" :style="{ filter: `blur(24px) brightness(.75) ${colorFilterCss(view.filter)}` }">
          <video v-if="clip.video?.proxy_url" ref="video" :src="clip.video.proxy_url"
            class="absolute max-w-none object-fill touch-none select-none"
            :class="canPanX || canPanY ? 'cursor-grab active:cursor-grabbing' : 'cursor-pointer'"
            :style="videoStyle" playsinline preload="auto"
            @loadedmetadata="onMeta" @play="playing = true" @pause="playing = false; tick()" @seeked="tick(); syncBgm()"
            @pointerdown="onPointerDown" @pointermove="onPointerMove" @pointerup="onPointerUp" @pointercancel="drag = null" @wheel="onWheel" />
          <div v-else class="absolute inset-0 grid place-items-center p-6 text-center hint">Video sumber sudah dihapus (lewat masa retensi). Clip final tetap bisa didownload.</div>
          <CaptionOverlay :words="clipWords" :time-ms="nowMs" :template="draft.caption_template" :style-opts="draft.caption_style"
            :active-color="clip.video?.brand?.active" />
          <span v-if="clip.source && draft.source_credit"
            class="absolute top-[8%] left-[5%] max-w-[60%] truncate rounded-md bg-black/45 px-[1.8%] py-[0.9%] text-[length:calc(var(--stage-w)*.03)] font-medium text-white/95">
            {{ clip.source.overlay }}</span>
          <ChannelMark v-if="draft.channel_watermark && workspace?.watermark_text" :text="workspace.watermark_text"
            :style-opts="workspace.watermark_style" :quicklip-mark="!!workspace?.plan.features.watermark" :credit="!!(clip.source && draft.source_credit)" />
          <span v-if="workspace?.plan.features.watermark" class="absolute top-[8%] right-[6%] text-[length:calc(var(--stage-w)*.04)] font-extrabold text-white/70">Quicklip</span>
          <!-- thumbnail di awal video (pratinjau) -->
          <img v-if="draft.cover_intro_ms > 0 && clip.cover?.url && clipNow < Math.max(draft.cover_intro_ms, 120)" :src="clip.cover.url" alt=""
            aria-hidden="true" class="absolute inset-0 size-full object-cover pointer-events-none">
        </div>
        </DeviceFrame>

        <div class="w-full max-w-[560px] flex flex-col gap-3">
          <div class="flex items-center gap-3">
            <button class="btn btn-sm !px-2.5" :aria-label="playing ? 'Jeda' : 'Putar'" @click="toggle"><Pause v-if="playing" /><Play v-else /></button>
            <span class="mono text-[13px]">{{ timecode(clipNow, true) }} / {{ timecode(durationMs, true) }}</span>
            <span class="hidden lg:inline hint text-xs ml-auto"><span class="kbd">Spasi</span> putar/jeda</span>
          </div>
          <!-- clip gabungan: strip potongan proporsional + daftar urutan -->
          <template v-if="merged">
            <div class="relative flex h-10 gap-0.5 rounded-md overflow-hidden border border-line bg-surface" role="group" aria-label="Potongan clip">
              <button v-for="(s, i) in segs" :key="i + '-' + s.start_ms" class="relative h-full text-[11px] font-semibold mono transition-colors"
                :style="{ flexGrow: s.end_ms - s.start_ms, flexBasis: 0 }"
                :class="i === segIdx ? 'bg-accent text-accent-fg' : 'bg-accent-soft text-fg hover:bg-accent/40'"
                :aria-label="`Putar potongan ${i + 1}`" @click="seekClip(segOffset(i))">{{ i + 1 }}</button>
              <div class="absolute inset-y-0 w-0.5 bg-info pointer-events-none" :style="{ left: (clipNow / Math.max(1, durationMs) * 100) + '%' }" />
            </div>
            <ol class="flex flex-col gap-1.5">
              <li v-for="(s, i) in segs" :key="'l' + i + s.start_ms" class="flex items-center gap-2 rounded-md border px-2 py-1.5 text-[13px]"
                :class="i === segIdx ? 'border-accent' : 'border-line'">
                <span class="size-6 shrink-0 rounded-full bg-accent text-accent-fg grid place-items-center text-[11px] font-bold mono">{{ i + 1 }}</span>
                <button class="flex-1 text-left mono text-xs text-muted hover:text-fg" @click="seekClip(segOffset(i))">
                  {{ timecode(s.start_ms) }} → {{ timecode(s.end_ms) }} · <span class="text-fg">{{ timecode(s.end_ms - s.start_ms) }}</span></button>
                <button class="btn btn-ghost btn-sm !px-1.5 !h-8" :disabled="!clip.video?.proxy_url" :aria-label="`Ubah durasi potongan ${i + 1}`" title="Ubah durasi" @click="editingSeg = i"><Pencil /></button>
                <button class="btn btn-ghost btn-sm !px-1.5 !h-8" :disabled="i === 0" aria-label="Naikkan" @click="moveSeg(i, -1)"><ArrowUp /></button>
                <button class="btn btn-ghost btn-sm !px-1.5 !h-8" :disabled="i === segs.length - 1" aria-label="Turunkan" @click="moveSeg(i, 1)"><ArrowDown /></button>
                <button class="btn btn-ghost btn-sm !px-1.5 !h-8" :disabled="segs.length <= 2" aria-label="Hapus potongan" @click="removeSeg(i)"><Trash2 /></button>
              </li>
            </ol>
            <button class="btn btn-sm self-start" :disabled="!canAddSeg || !clip.video?.proxy_url" @click="addingSeg = true"
              :title="canAddSeg ? '' : segs.length >= MAX_SEGS ? 'Maksimal 20 potongan' : 'Durasi clip sudah 3 menit'"><Plus />Tambah potongan</button>
            <p class="hint text-xs flex items-center gap-1.5"><Layers class="size-3.5" />Clip gabungan · {{ segs.length }} potongan · sisa {{ timecode(Math.max(0, segRoom)) }} dari 3 menit · simpan untuk merender ulang</p>
          </template>
          <!-- timeline trim: handle volt, playhead ice -->
          <div v-else ref="timeline" class="relative h-10 rounded-md bg-surface border border-line cursor-pointer select-none" @click="scrub">
            <div v-for="w in words" :key="'t' + w.i" class="absolute top-1/2 -translate-y-1/2 h-3 rounded-full"
              :style="{ left: pct(w.s) + '%', width: Math.max(0.15, pct(w.e) - pct(w.s)) + '%', background: inClip(w) ? 'var(--accent)' : 'var(--border-strong)', opacity: inClip(w) ? .85 : 1 }" />
            <div class="absolute inset-y-0 border-y-2 border-accent pointer-events-none rounded-sm"
              :style="{ left: pct(draft.start_ms) + '%', width: (pct(draft.end_ms) - pct(draft.start_ms)) + '%' }" />
            <button v-for="h in (['start', 'end'] as const)" :key="h" class="absolute inset-y-[-4px] w-3 -ml-1.5 rounded-sm bg-accent cursor-ew-resize"
              :style="{ left: pct(h === 'start' ? draft.start_ms : draft.end_ms) + '%' }"
              :aria-label="h === 'start' ? 'Geser awal clip' : 'Geser akhir clip'" @pointerdown.stop.prevent="dragHandle(h, $event)" @click.stop />
            <div class="absolute inset-y-[-6px] w-0.5 bg-info pointer-events-none" :style="{ left: pct(nowMs) + '%' }" />
          </div>
          <p v-if="!merged" class="hint text-xs mono">{{ timecode(draft.start_ms, true) }} → {{ timecode(draft.end_ms, true) }} · handle menempel ke awal/akhir kalimat</p>
        </div>
      </section>

      <!-- properti -->
      <aside v-show="showRight" id="panel-pengaturan" class="order-3 lg:order-none lg:border-l border-line lg:overflow-y-auto pb-[env(safe-area-inset-bottom)]">
        <EditorSection id="insight" title="Kenapa clip ini" :icon="Sparkles" :summary="insightSummary">
          <p class="text-[13px] leading-5">{{ clip.reason }}</p>
          <ul class="flex flex-col gap-1.5">
            <li v-for="q in qualityChecks" :key="q.code" class="flex gap-2 items-start text-[13px] leading-5">
              <Check v-if="q.ok" class="size-4 mt-0.5 text-success shrink-0" /><AlertTriangle v-else class="size-4 mt-0.5 text-warning shrink-0" />
              <span :class="q.ok ? '' : 'text-fg'">{{ q.label }}</span>
            </li>
          </ul>
          <p v-if="lowConf" class="hint text-xs">{{ lowConf }} kata bergaris putus-putus kuning: confidence transkrip rendah, cek ejaannya.</p>
        </EditorSection>

        <EditorSection id="caption" title="Caption" :icon="Captions" :summary="captionSummary" default-open>
          <div class="field">
            <span class="label">Bahasa caption</span>
            <div v-if="langOptions.length > 1" class="grid gap-2" :class="langOptions.length > 2 ? 'grid-cols-3' : 'grid-cols-2'">
              <button v-for="l in langOptions" :key="l.k"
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
            <div class="flex items-center justify-between gap-2">
              <span class="label">Teks terjemahan</span>
              <button type="button" class="h-7 px-2 rounded-md border text-xs font-semibold inline-flex items-center gap-1 transition-colors"
                :class="fixTranslation ? 'border-accent bg-accent-soft text-fg' : 'border-line text-muted hover:text-fg'" :aria-pressed="fixTranslation"
                @click="fixTranslation = !fixTranslation; editing = null"><Pencil class="size-3.5" />{{ fixTranslation ? 'Selesai' : 'Koreksi terjemahan' }}</button>
            </div>
            <div v-if="translationOutdated" class="rounded-md border border-warning bg-[color-mix(in_oklab,var(--warning)_10%,transparent)] p-2.5 flex flex-col gap-2 text-xs leading-[18px]" role="status">
              <p class="flex gap-2"><AlertTriangle class="size-4 shrink-0 text-warning" aria-hidden="true" />
                <span>{{ sourceEditsPending ? 'Kamu mengoreksi transkrip.' : 'Transkrip atau potongan berubah setelah diterjemahkan.' }}
                  Terjemahkan ulang supaya terjemahan ikut koreksi terbaru. Koreksi manual di terjemahan akan diganti hasil baru.</span></p>
              <button class="btn btn-sm self-start" :disabled="translating || clip.translation_status === 'pending'" @click="translate">
                <Languages class="size-4" />{{ sourceEditsPending ? 'Simpan & terjemahkan ulang' : 'Terjemahkan ulang' }}</button>
            </div>
            <p class="text-[14px] leading-7 rounded-md border p-2 max-h-40 overflow-y-auto" :class="fixTranslation ? 'border-accent' : 'border-line'">
              <template v-for="w in translation.filter(inClip)" :key="w.i">
                <input v-if="editing === w.i" v-model="editText" class="input !h-7 !px-1.5 text-sm" :style="editWidth" autofocus maxlength="80"
                  @keydown.enter="commitEdit(w)" @keydown.esc="editing = null" @blur="commitEdit(w)">
                <span v-else class="rounded px-px cursor-pointer hover:bg-soft"
                  :class="[nowMs >= w.s && nowMs <= w.e ? 'underline decoration-info decoration-2 underline-offset-4' : '', draft.caption_overrides[w.i] ? 'text-accent-text' : '']"
                  :title="fixTranslation ? 'Klik untuk mengganti kata ini' : 'Klik dua kali untuk mengoreksi'" @click="fixTranslation ? startEdit(w) : seek(w.s)" @dblclick="startEdit(w)">{{ textOf(w) }}</span>{{ ' ' }}
              </template>
            </p>
            <span class="hint text-xs">{{ fixTranslation ? 'Klik kata yang salah, ketik penggantinya (boleh beberapa kata), lalu Enter. Simpan untuk merender ulang.' : 'Ada kata yang salah? Klik "Koreksi terjemahan" lalu ketik sendiri penggantinya.' }}</span>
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
        </EditorSection>

        <EditorSection id="dub" title="Dubbing" :icon="Mic" :summary="dubSummary" :badge="clip.dub.status === 'processing' ? 'proses' : undefined">
          <audio v-if="clip.dub.url" ref="dubAudio" :src="clip.dub.url" preload="auto" class="hidden" />
          <p v-if="!clip.dub.status" class="text-[13px] leading-5">Unggah rekaman suaramu sendiri. Rekaman ditranskripsi otomatis untuk caption, dan
            diterjemahkan ke Bahasa Indonesia bila berbahasa lain.</p>

          <div v-if="clip.dub.status === 'processing' || dubUploading" class="rounded-md border border-line p-3 flex items-center gap-3" role="status">
            <span class="size-4 rounded-full border-2 border-accent border-t-transparent animate-spin shrink-0" />
            <span class="text-[13px] leading-5">{{ dubUploading ? 'Mengunggah rekaman…' : 'Mentranskripsi & menerjemahkan rekaman…' }}</span>
          </div>

          <template v-else-if="clip.dub.status === 'done'">
            <div class="rounded-md border border-line p-3 flex flex-col gap-1">
              <p class="text-[13px] font-semibold truncate flex items-center gap-2"><FileAudio class="size-4 shrink-0 text-muted" />{{ clip.dub.name }}</p>
              <p class="hint text-xs">{{ timecode(clip.dub.duration_ms) }} · {{ langName(clip.dub.language) }}{{ clip.dub.translated ? ' → diterjemahkan ke Indonesia' : '' }}</p>
              <p v-if="clip.dub.error" class="text-xs text-warning">{{ clip.dub.error }}</p>
            </div>
            <label class="flex items-center gap-2 text-[13px]">
              <input v-model="draft.dub_enabled" type="checkbox" class="accent-[var(--accent)] size-4">Pakai dubbing di clip ini
            </label>
            <template v-if="draft.dub_enabled">
              <label class="field"><span class="label flex justify-between">Mulai dubbing di <span class="mono text-muted">{{ timecode(draft.dub_offset_ms || 0, true) }}</span></span>
                <input v-model.number="draft.dub_offset_ms" type="range" min="0" :max="Math.max(0, durationMs - 1000)" step="100" class="accent-[var(--accent)]"></label>
              <label class="field"><span class="label flex justify-between">Suara asli saat dubbing <span class="mono text-muted">{{ draft.dub_source_volume }}%</span></span>
                <input v-model.number="draft.dub_source_volume" type="range" min="0" max="100" step="5" class="accent-[var(--accent)]"></label>
              <p v-if="dubOverflow > 0" class="text-xs text-warning">Rekaman {{ timecode(dubOverflow) }} lebih panjang dari clip; sisanya terpotong.</p>
              <div v-if="dubWords.length" class="field">
                <span class="label">Teks dubbing{{ clip.dub.translated ? ' (terjemahan)' : '' }}</span>
                <p class="text-[14px] leading-7 rounded-md border border-line p-2 max-h-40 overflow-y-auto">
                  <template v-for="w in dubWords" :key="w.i">
                    <input v-if="editing === w.i" v-model="editText" class="input !h-7 !w-28 !px-1.5 text-sm" autofocus
                      @keydown.enter="commitEdit(w)" @keydown.esc="editing = null" @blur="commitEdit(w)">
                    <span v-else class="rounded px-px cursor-pointer hover:bg-soft"
                      :class="nowMs >= w.s && nowMs <= w.e ? 'underline decoration-info decoration-2 underline-offset-4' : ''"
                      title="Klik dua kali untuk mengoreksi" @click="segIdx = segIndexOf(w.s); seek(w.s)" @dblclick="startEdit(w)">{{ textOf(w) }}</span>{{ ' ' }}
                  </template>
                </p>
                <details v-if="clip.dub_original" class="hint text-xs"><summary class="cursor-pointer">Teks asli rekaman</summary><p class="mt-1 leading-5">{{ clip.dub_original }}</p></details>
              </div>
            </template>
          </template>
          <p v-else-if="clip.dub.status === 'failed'" class="text-xs text-danger" role="alert">{{ clip.dub.error }}</p>

          <div v-if="clip.dub.status !== 'processing' && !dubUploading" class="flex flex-col gap-2">
            <label v-if="clip.dub.status !== 'done'" class="field"><span class="label">Bahasa rekaman</span>
              <select v-model="dubLanguage" class="input">
                <option v-for="l in DUB_LANGS" :key="l.k" :value="l.k">{{ l.t }}</option>
              </select></label>
            <div class="flex gap-2">
              <button class="btn btn-sm flex-1" @click="dubInput?.click()"><Upload class="size-4" />{{ clip.dub.status === 'done' ? 'Ganti rekaman' : 'Unggah rekaman' }}</button>
              <button v-if="clip.dub.status" class="btn btn-ghost btn-sm !px-2.5" aria-label="Hapus dubbing" @click="removeDub"><Trash2 class="size-4" /></button>
            </div>
            <input ref="dubInput" type="file" class="hidden" accept="audio/*,.mp3,.m4a,.aac,.wav,.ogg,.webm,.mp4" @change="uploadDub">
            <p class="hint text-xs">MP3, M4A, WAV, OGG, WEBM · maks 50 MB. Bisa rekam pakai aplikasi perekam suara di HP.</p>
          </div>
        </EditorSection>

        <EditorSection id="output" title="Format output" :icon="MonitorSmartphone" :summary="outputSummary">
          <div class="grid grid-cols-4 gap-1 rounded-md bg-soft p-1" role="tablist" aria-label="Platform">
            <button v-for="p in PLATFORMS" :key="p" role="tab" :aria-selected="platform === p"
              class="h-8 rounded text-[12px] font-semibold" :class="platform === p ? 'bg-surface shadow-sm' : 'text-muted hover:text-[var(--text)]'"
              @click="selectPlatform(p)">{{ p }}</button>
          </div>
          <div v-if="platform !== 'Custom'" class="grid grid-cols-4 gap-1.5">
            <button v-for="p in presets.filter(x => x.platform === platform)" :key="p.id"
              class="rounded-md border px-1 py-2 flex flex-col items-center gap-1 text-[11.5px] leading-4 font-semibold text-center"
              :class="draft.output?.preset === p.id ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
              :aria-pressed="draft.output?.preset === p.id" @click="pickPreset(p)">
              <span class="h-8 grid place-items-center" aria-hidden="true">
                <span class="block rounded-[3px] border border-current bg-current/40"
                  :style="{ width: `${Math.round(32 * Math.min(1, p.width / p.height))}px`, height: `${Math.round(32 * Math.min(1, p.height / p.width))}px` }" /></span>
              <span>{{ p.name }}</span>
              <span class="mono text-[10px] text-muted font-normal">{{ ratioLabel(p.width, p.height) }}</span>
            </button>
          </div>
          <template v-else>
            <div class="flex items-end gap-2">
              <label class="field flex-1"><span class="label">Lebar (px)</span>
                <input v-model.number="custom.width" type="number" min="240" max="3840" step="2" class="input mono" @change="applyCustom"></label>
              <button class="btn btn-ghost btn-sm !px-2 mb-1" aria-label="Tukar lebar dan tinggi" title="Tukar"
                @click="customRatio(custom.height, custom.width)"><ArrowLeftRight class="size-4" /></button>
              <label class="field flex-1"><span class="label">Tinggi (px)</span>
                <input v-model.number="custom.height" type="number" min="240" max="3840" step="2" class="input mono" @change="applyCustom"></label>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <button v-for="r in [[1080, 1920], [1080, 1350], [1080, 1080], [1920, 1080], [1440, 1080]]" :key="r.join()" class="chip hover:border-muted"
                @click="customRatio(r[0]!, r[1]!)">{{ ratioLabel(r[0]!, r[1]!) }}</button>
            </div>
            <p v-if="customInvalid" class="text-xs text-danger" role="alert">{{ customInvalid }}</p>
          </template>
          <p class="hint text-xs">Kualitas final mengikuti plan{{ workspace?.plan.features.watermark ? ' (Free: 720p)' : ' (maks 1080p)' }}. Preview dirender ulang setelah disimpan.</p>
          <p v-if="isStory" class="hint text-xs">Story: area ±14% atas dan ±20% bawah tertutup tombol aplikasi; caption posisi Tengah paling aman.</p>
          <p v-else-if="draft.output && draft.output.width > draft.output.height" class="hint text-xs">Format mendatar: cocok untuk feed/video Facebook, bukan Shorts/Reels.</p>
        </EditorSection>

        <EditorSection id="frame" title="Tampilan video" :icon="Crop" :summary="frameSummary">
          <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Bingkai video">
            <button v-for="m in FRAME_MODES" :key="m.k" role="radio" :aria-checked="(fitMode ? 'fit' : 'fill') === m.k"
              class="rounded-md border p-2 flex flex-col items-center gap-1.5 text-[12px] font-semibold"
              :class="(fitMode ? 'fit' : 'fill') === m.k ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
              @click="setFrameMode(m.k)">
              <span class="relative w-7 aspect-[9/16] rounded-[3px] border border-current overflow-hidden" aria-hidden="true">
                <span v-if="m.k === 'fill'" class="absolute inset-0 bg-current opacity-60" />
                <template v-else><span class="absolute inset-0 bg-current opacity-15" /><span class="absolute inset-x-0 top-1/2 -translate-y-1/2 h-[32%] bg-current opacity-60" /></template>
              </span>
              {{ m.l }}<span v-if="m.k === 'fit'" class="text-[10px] font-normal text-muted -mt-1">default</span>
            </button>
          </div>
          <p class="hint text-xs">{{ fitMode ? 'Seluruh frame terlihat (cocok untuk pertandingan). Zoom untuk memperbesar area penting.' : `Video memenuhi bingkai ${ratioLabel(draft.output?.width ?? 1080, draft.output?.height ?? 1920)}. Geser untuk memusatkan pembicara atau objek.` }}</p>

          <label class="field"><span class="label flex justify-between">Zoom <span class="mono text-muted">{{ Math.round(view.zoom * 100) }}%</span></span>
            <input type="range" min="1" max="3" step="0.05" class="accent-[var(--accent)]" :value="view.zoom"
              @input="(e: any) => setView({ zoom: +e.target.value })"></label>
          <label class="field"><span class="label flex justify-between">Posisi horizontal <span class="mono text-muted">{{ posLabel(view.x, 'Kiri', 'Kanan') }}</span></span>
            <input type="range" min="0" max="1" step="0.01" class="accent-[var(--accent)]" :value="view.x" :disabled="!canPanX"
              @input="(e: any) => setView({ x: +e.target.value })"></label>
          <label class="field"><span class="label flex justify-between">Posisi vertikal <span class="mono text-muted">{{ posLabel(view.y, 'Atas', 'Bawah') }}</span></span>
            <input type="range" min="0" max="1" step="0.01" class="accent-[var(--accent)]" :value="view.y" :disabled="!canPanY"
              @input="(e: any) => setView({ y: +e.target.value })"></label>
          <div class="grid grid-cols-3 gap-2">
            <button v-for="p in [{ l: 'Kiri', x: 0 }, { l: 'Tengah', x: 0.5 }, { l: 'Kanan', x: 1 }]" :key="p.l" class="btn btn-sm"
              :disabled="!canPanX" @click="setView({ x: p.x })">{{ p.l }}</button>
          </div>
          <div v-if="fitMode && fitBand" class="field">
            <span class="label">Latar</span>
            <div class="grid grid-cols-2 gap-2">
              <button v-for="b in [{ k: 'blur', l: 'Blur' }, { k: 'black', l: 'Hitam' }]" :key="b.k"
                class="h-8 rounded-md border text-[13px] font-semibold"
                :class="view.bg === b.k ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
                @click="setView({ bg: b.k })">{{ b.l }}</button>
            </div>
          </div>
          <div class="field">
            <span class="label">Filter warna</span>
            <div class="grid grid-cols-3 gap-1.5" role="radiogroup" aria-label="Filter warna video">
              <button v-for="ef in colorFilters" :key="ef.id" type="button" role="radio" :aria-checked="view.filter === ef.id"
                class="rounded-md border p-1 flex items-center gap-1.5 text-[11px] font-semibold"
                :class="view.filter === ef.id ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'" @click="setView({ filter: ef.id })">
                <span class="size-7 shrink-0 rounded-[4px] overflow-hidden bg-ink-800" aria-hidden="true">
                  <img v-if="clip.thumbnail_url" :src="clip.thumbnail_url" alt="" class="size-full object-cover" :style="{ filter: colorFilterCss(ef.id) || undefined }">
                </span>{{ ef.label }}
              </button>
            </div>
          </div>
          <div v-if="drawStyles.length" class="field">
            <span class="label">Gaya gambar</span>
            <div class="grid grid-cols-3 gap-1.5" role="radiogroup" aria-label="Gaya gambar video">
              <button v-for="ef in drawStyles" :key="ef.id" type="button" role="radio" :aria-checked="view.filter === ef.id"
                class="rounded-md border p-1 flex items-center gap-1.5 text-[11px] font-semibold"
                :class="view.filter === ef.id ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
                @click="setView({ filter: view.filter === ef.id ? 'normal' : ef.id })">
                <span class="size-7 shrink-0 rounded-[4px] overflow-hidden bg-ink-800" aria-hidden="true">
                  <img v-if="clip.thumbnail_url" :src="clip.thumbnail_url" alt="" class="size-full object-cover" :style="{ filter: colorFilterCss(ef.id) || undefined }">
                </span>{{ ef.label }}
              </button>
            </div>
            <p class="hint text-xs">Mengubah seluruh video jadi gambar {{ isDrawStyle ? (drawStyles.find((d: any) => d.id === view.filter)?.label ?? '').toLowerCase() : 'manga, anime, aksi retro, atau sketsa' }}.
              Pratinjau di atas hanya perkiraan sampai preview selesai dirender. Render 2–4× lebih lama dari biasa. Klik lagi untuk mematikan.</p>
          </div>
          <div class="flex items-center justify-between gap-2">
            <span class="hint text-xs">Seret video di preview untuk menggeser · Ctrl + scroll untuk zoom</span>
            <button class="btn btn-ghost btn-sm shrink-0" @click="resetView"><Undo2 class="size-4" />Reset</button>
          </div>
        </EditorSection>

        <EditorSection id="audio" title="Audio & backsound" :icon="Music" :summary="audioSummary">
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
        </EditorSection>

        <EditorSection id="marks" title="Watermark & sumber" :icon="Stamp" :summary="markSummary">
          <template v-if="clip.source">
          <p class="text-[13px] leading-5">Dari <b>{{ clip.source.owner }}</b> ·
            <a :href="clip.source.url" target="_blank" rel="noopener" class="underline break-all">{{ clip.source.url }}</a></p>
          <label class="flex items-center gap-2 text-[13px]">
            <input v-model="draft.source_credit" type="checkbox" class="accent-[var(--accent)] size-4">Tampilkan watermark sumber di video
          </label>
          <p class="hint text-xs">Kredit di deskripsi selalu ada: <span class="mono">{{ clip.source.line }}</span></p>
          <AttributionNotice :off="!draft.source_credit" />
          </template>
          <span class="label mt-1">Watermark channel</span>
          <label class="flex items-center gap-2 text-[13px]" :class="workspace?.watermark_text ? '' : 'opacity-60'">
            <input v-model="draft.channel_watermark" type="checkbox" class="accent-[var(--accent)] size-4" :disabled="!workspace?.watermark_text">
            Tampilkan <b class="mono">{{ workspace?.watermark_text || '@channel' }}</b> di video
          </label>
          <p class="hint text-xs">
            <template v-if="workspace?.watermark_text">Posisi, ukuran, dan transparansi diatur di </template>
            <template v-else>Belum ada teks watermark. Atur di </template>
            <NuxtLink to="/app/settings#watermark" class="underline">Pengaturan</NuxtLink>.
          </p>
        </EditorSection>

        <EditorSection id="thumbnail" title="Thumbnail" :icon="ImagePlus" :summary="coverSummary" :badge="clip.cover?.status === 'processing' ? 'proses' : undefined">
          <ThumbnailPanel v-model:intro="draft.cover_intro_ms" :clip="clip" :now-ms="clipNow" :title="draft.title" :before-generate="() => save(true)"
            @seek="seekClip" @update="c => clip.cover = c" @synced="ms => { if ((draft.cover_intro_ms ?? 0) === (clip.cover_intro_ms ?? 0)) draft.cover_intro_ms = ms; clip.cover_intro_ms = ms }" />
        </EditorSection>

        <EditorSection id="meta" title="Metadata YouTube" :icon="Youtube" :summary="draft.title || 'Judul belum diisi'">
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
          <TitleReferences :clip="clip" v-model="draft.title" :tags="draft.hashtagsText" @tag="t => draft.hashtagsText = `${draft.hashtagsText || ''} ${t}`.trim()" />
          <div class="field">
            <div class="flex items-center justify-between gap-2">
              <label for="clip-description" class="label">Deskripsi</label>
              <span v-if="describing" class="text-xs text-muted flex items-center gap-1.5" role="status">
                <span class="size-3 rounded-full border-2 border-accent border-t-transparent animate-spin" />AI sedang menulis…</span>
              <span v-else-if="clip.description_auto?.source === 'ai'" class="text-xs text-muted flex items-center gap-1"><Sparkles class="size-3.5" />Ditulis AI</span>
              <span v-else-if="clip.description_auto?.source === 'template'" class="text-xs text-muted">Dari template</span>
            </div>
            <textarea id="clip-description" v-model="draft.description" class="input" rows="6" />
            <span v-if="!describing && clip.description_auto?.source === 'template' && clip.description_auto?.error" class="hint text-xs">
              {{ clip.description_auto.error }}</span>
            <span v-if="clip.source" class="hint text-xs">Kredit video asli selalu ditambahkan otomatis saat disimpan dan saat publish.</span>
          </div>
          <DescriptionTemplatePicker :vars="templateVars(clip, draft.title, draft.hashtagsText)" :current="draft.description" :credit="clip.template_vars?.sumber"
            :busy="describing" @apply="t => draft.description = t" @auto="autoDescribe" />
          <label class="field"><span class="label">Hashtag</span><input v-model="draft.hashtagsText" class="input" placeholder="#Shorts #investasi">
            <span class="hint text-xs">3–5 hashtag, wajib #Shorts.</span></label>
          <ul v-if="!dirty && clip.hashtag_issues.length"><li v-for="i in clip.hashtag_issues" :key="i.code" class="hint hint-error text-xs">{{ i.message }}</li></ul>
          <button class="btn btn-ghost btn-sm self-start" @click="downloadSrt"><FileText />Download SRT</button>
        </EditorSection>
      </aside>
    </div>

    <PublishDrawer v-if="publishOpen" :clip="clip" @close="publishOpen = false" @published="load()" />
    <ManualClipDialog v-if="addingSeg && clip?.video" :video="clip.video" :pick="{ maxMs: segRoom, excludeClipId: clip.id, used: segs }"
      @picked="addSeg" @close="addingSeg = false" />
    <ManualClipDialog v-if="editPick && clip?.video" :key="`edit-${editingSeg}`" :video="clip.video" :pick="editPick"
      @picked="updateSeg" @close="editingSeg = null" />
  </div>
</template>

<style>
.fade-enter-active, .fade-leave-active { transition: opacity .2s ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; }
</style>
