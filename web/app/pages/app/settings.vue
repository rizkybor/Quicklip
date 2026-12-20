<script setup lang="ts">
import { Youtube, Trash2, Plus, Music, Upload, CreditCard, Stamp, FileText, BookA, Sparkles, Check, ExternalLink, PlugZap } from 'lucide-vue-next'
definePageMeta({ layout: 'app', middleware: 'auth' })
useHead({ title: 'Pengaturan · Quicklip' })
const { api } = useApi()
const { workspace, refreshWorkspace } = useSession()
const music = useMusic()
const musicFile = ref<HTMLInputElement>()
onMounted(() => music.load(true).catch(() => {}))
async function addMusic(e: any) {
  const f = e.target.files?.[0]
  e.target.value = ''
  if (!f) return
  try { const t = await music.upload(f); toast.success('Backsound ditambahkan', t.name) } catch (err: any) { toast.error('Gagal mengunggah', err.message) }
}
async function removeMusic(t: any) {
  if (!confirm(`Hapus “${t.name}” dari pustaka? Clip yang memakainya kembali tanpa backsound.`)) return
  try { await music.remove(t.id); toast.success('Backsound dihapus') } catch (err: any) { toast.error('Gagal menghapus', err.message) }
}
const toast = useToast()
const plans = ref<any[]>([])
const channels = ref<any[]>([])
const ledger = ref<any[]>([])
const newChannel = ref('')
const newChannelId = ref('')
const vocab = ref('')
const POSITIONS = [
  { k: 'top_left', l: 'Kiri atas' }, { k: 'top_right', l: 'Kanan atas' }, { k: 'center', l: 'Tengah' },
  { k: 'bottom_left', l: 'Kiri bawah' }, { k: 'bottom_right', l: 'Kanan bawah' },
]
const mark = reactive({ text: '', enabled: true, position: 'top_right', size: 4, opacity: 80 })
const yearly = ref(false)
const busy = ref('')

async function load() {
  const [p, c, l] = await Promise.all([api<any>('/plans'), api<any>('/channels'), api<any>('/billing/ledger')])
  plans.value = p.data; channels.value = c.data; ledger.value = l.data
  vocab.value = (workspace.value?.custom_vocabulary || []).join(', ')
  const w = workspace.value
  Object.assign(mark, {
    text: w?.watermark_text || (channels.value[0] ? '@' + channels.value[0].title.replace(/\s+/g, '') : ''),
    enabled: w?.watermark_default ?? true, ...(w?.watermark_style || {}),
  })
}
onMounted(load)

async function run(key: string, fn: () => Promise<any>, ok: string) {
  busy.value = key
  try { await fn(); await refreshWorkspace(); await load(); toast.success(ok) }
  catch (e: any) { toast.error('Gagal', e.message) }
  finally { busy.value = '' }
}
const connect = () => run('channel', () => api('/channels', { method: 'POST', body: { title: newChannel.value, channel_id: newChannelId.value.trim() || null } }).then(() => { newChannel.value = ''; newChannelId.value = '' }), 'Channel terhubung (simulasi)')
const disconnect = (c: any) => confirm(`Putuskan ${c.title}?`) && run('del' + c.id, () => api(`/channels/${c.id}`, { method: 'DELETE' }), 'Channel diputus')
const checkout = (code: string) => run('plan' + code, () => api('/billing/checkout', { method: 'POST', body: { plan: code, interval: yearly.value ? 'year' : 'month' } }), 'Plan aktif (pembayaran simulasi)')
const topup = () => run('topup', () => api('/billing/topup', { method: 'POST' }), '100 menit ditambahkan')
const saveMark = () => run('mark', () => api('/workspace', { method: 'PATCH', body: {
  watermark_text: mark.text.trim() || null, watermark_default: mark.enabled,
  watermark_style: { position: mark.position, size: mark.size, opacity: mark.opacity },
} }), 'Watermark channel disimpan')
const saveVocab = () => run('vocab', () => api('/workspace', { method: 'PATCH', body: { custom_vocabulary: vocab.value.split(',').map(s => s.trim()).filter(Boolean) } }), 'Kosakata disimpan')

// Penyedia AI workspace: bawaan server, atau kunci sendiri (Claude, Gemini, GPT, kompatibel OpenAI).
const AI_HINT: Record<string, string> = {
  server: 'Pakai Claude yang sudah dipasang di server Quicklip.',
  claude: 'Kunci API Anthropic sendiri.',
  gemini: 'Kunci Google AI Studio.',
  openai: 'Kunci API OpenAI.',
  compatible: 'OpenRouter, Groq, Together, DeepSeek, dll.',
}
const ai = reactive({ providers: [] as any[], saved: null as any, provider: 'server', api_key: '', model: '', base_url: '', models: [] as string[], test: null as null | { ok: boolean, message: string }, denied: false })
const aiProvider = computed(() => ai.providers.find(p => p.id === ai.provider))
const aiSameAsSaved = computed(() => ai.saved?.provider === ai.provider && ai.saved?.has_key)
function applyAi(r: any) {
  ai.providers = r.providers
  ai.saved = r.settings
  ai.provider = r.settings.provider
  ai.model = r.settings.model ?? ''
  ai.base_url = r.settings.base_url ?? ''
  ai.api_key = ''
}
async function loadAi() {
  try { applyAi(await api<any>('/workspace/ai')); ai.denied = false } catch { ai.denied = true }
}
onMounted(loadAi)
function pickProvider(id: string) {
  if (ai.provider === id) return
  ai.provider = id
  ai.models = []
  ai.test = null
  ai.api_key = ''
  ai.model = ai.saved?.provider === id ? (ai.saved.model ?? '') : (ai.providers.find(p => p.id === id)?.default_model ?? '')
  ai.base_url = ai.saved?.provider === id ? (ai.saved.base_url ?? '') : ''
}
const aiBody = () => ({ provider: ai.provider, api_key: ai.api_key.trim() || undefined, model: ai.model.trim() || undefined, base_url: ai.provider === 'compatible' ? ai.base_url.trim() : undefined })
async function testAi() {
  busy.value = 'ai-test'
  ai.test = null
  try {
    const r = await api<any>('/workspace/ai/test', { method: 'POST', body: aiBody() })
    ai.test = { ok: r.ok, message: r.message }
    ai.models = r.models ?? []
    if (r.ok && ai.models.length && !ai.models.includes(ai.model)) ai.model = ai.models[0]
  } catch (e: any) { ai.test = { ok: false, message: e.message } } finally { busy.value = '' }
}
const saveAi = () => run('ai', async () => applyAi(await api<any>('/workspace/ai', { method: 'PUT', body: aiBody() })),
  ai.provider === 'server' ? 'Kembali ke AI bawaan server' : 'Pengaturan AI disimpan')
const removeAiKey = () => confirm('Hapus kunci API dan kembali ke AI bawaan server?')
  && run('ai-del', async () => { applyAi(await api<any>('/workspace/ai', { method: 'DELETE' })); ai.models = []; ai.test = null }, 'Kunci API dihapus')

// Navigasi bagian: menempel di atas, bagian yang sedang terlihat ditandai.
const SECTIONS = [
  { id: 'channels', label: 'Channel', icon: Youtube },
  { id: 'ai', label: 'AI', icon: Sparkles },
  { id: 'billing', label: 'Plan & kredit', icon: CreditCard },
  { id: 'music', label: 'Backsound', icon: Music },
  { id: 'watermark', label: 'Watermark', icon: Stamp },
  { id: 'templates', label: 'Template deskripsi', icon: FileText },
  { id: 'vocab', label: 'Kosakata', icon: BookA },
]
const active = ref('channels')
let observer: IntersectionObserver | null = null
onMounted(() => {
  observer = new IntersectionObserver((entries) => {
    const visible = entries.filter(e => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0]
    if (visible) active.value = visible.target.id
  }, { rootMargin: '-120px 0px -55% 0px' })
  nextTick(() => SECTIONS.forEach(x => { const el = document.getElementById(x.id); if (el) observer!.observe(el) }))
})
onBeforeUnmount(() => observer?.disconnect())
function go(id: string) {
  active.value = id
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  history.replaceState(null, '', `#${id}`)
}

const reasonLabel: Record<string, string> = { grant: 'Kredit bulanan', consume: 'Dipakai', refund: 'Refund', topup: 'Top-up' }
const price = (p: any) => (yearly.value ? Math.round(p.price_idr * 0.8) : p.price_idr)
const featureList = (p: any) => [
  `${p.monthly_credits} menit proses / bulan`,
  `Video maks ${p.max_video_minutes >= 60 ? p.max_video_minutes / 60 + ' jam' : p.max_video_minutes + ' menit'}`,
  p.features.watermark ? '720p, ada watermark' : '1080p tanpa watermark',
  p.max_channels === 0 ? 'Download saja' : p.max_channels >= 100 ? 'Channel tanpa batas' : `${p.max_channels} channel YouTube`,
  ...(p.features.schedule ? ['Jadwal publish'] : []),
  ...(p.features.prompt_clipping ? ['Cari momen pakai prompt'] : []),
  ...(p.features.members ? ['Tim & approval klien'] : []),
]
</script>

<template>
  <div class="app-page flex flex-col gap-5 lg:gap-6">
    <header class="flex flex-col gap-1"><h1 class="page-title">Pengaturan</h1><p class="page-sub">{{ workspace?.name }} · plan {{ workspace?.plan.name }}</p></header>

    <nav class="sticky top-[calc(56px+env(safe-area-inset-top))] lg:top-0 z-20 -mx-4 sm:-mx-6 lg:-mx-8 px-4 sm:px-6 lg:px-8 py-2 border-b border-line bg-[color-mix(in_oklab,var(--bg)_88%,transparent)] backdrop-blur-xl"
      aria-label="Bagian pengaturan">
      <ul class="flex gap-1.5 overflow-x-auto no-scrollbar">
        <li v-for="x in SECTIONS" :key="x.id" class="shrink-0">
          <a :href="`#${x.id}`" class="h-8 px-3 rounded-full inline-flex items-center gap-1.5 text-[13px] font-semibold border transition-colors"
            :class="active === x.id ? 'border-accent bg-accent-soft text-fg' : 'border-line text-muted hover:text-fg'"
            :aria-current="active === x.id ? 'true' : undefined" @click.prevent="go(x.id)">
            <component :is="x.icon" class="size-3.5" />{{ x.label }}</a>
        </li>
      </ul>
    </nav>

    <section id="channels" class="settings-card" aria-labelledby="h-channels">
      <div class="settings-head">
        <h2 id="h-channels" class="settings-title">Channel YouTube</h2>
        <p class="hint">OAuth Google belum dikonfigurasi, jadi channel di sini adalah simulasi: alur publish berjalan penuh tanpa upload sungguhan.</p>
      </div>
      <ul v-if="channels.length" class="rounded-md border border-line divide-y divide-line max-h-[300px] overflow-y-auto overscroll-contain">
        <li v-for="c in channels" :key="c.id" class="p-3 flex items-center gap-3">
          <span class="size-9 rounded-full bg-soft grid place-items-center shrink-0"><Youtube class="size-4" /></span>
          <div class="flex-1 min-w-0"><p class="font-semibold truncate">{{ c.title }}</p><p class="hint text-xs mono truncate">{{ c.channel_id }}</p></div>
          <span v-if="c.is_mock" class="chip shrink-0">Simulasi</span>
          <button class="btn btn-ghost btn-sm !px-2" :aria-label="`Putuskan ${c.title}`" @click="disconnect(c)"><Trash2 /></button>
        </li>
      </ul>
      <form class="flex flex-col gap-2" @submit.prevent="connect">
        <div class="grid sm:grid-cols-[1fr_1fr_auto] gap-2">
          <input v-model="newChannel" class="input" placeholder="Nama channel, mis. Ngobrol Duit" aria-label="Nama channel" required>
          <input v-model="newChannelId" class="input mono" placeholder="ID channel (UC…)" aria-label="ID channel YouTube" pattern="UC[A-Za-z0-9_\-]{22}">
          <button class="btn" :disabled="busy === 'channel'"><Plus />Hubungkan</button>
        </div>
        <p class="hint text-xs">Isi ID channel asli (YouTube Studio → Settings → Channel → Advanced) supaya link video dari channel ini bisa diimpor.</p>
      </form>
    </section>

    <section id="ai" class="settings-card" aria-labelledby="h-ai">
      <div class="settings-head">
        <h2 id="h-ai" class="settings-title">AI</h2>
        <p class="hint">Penyedia AI untuk mencari momen, judul, niche, terjemahan, dan deskripsi otomatis. Kunci disimpan terenkripsi dan tidak pernah ditampilkan lagi.</p>
      </div>
      <p v-if="ai.denied" class="hint text-sm">Hanya pemilik atau admin workspace yang bisa mengatur AI.</p>
      <template v-else-if="ai.saved">
        <div class="flex flex-wrap items-center gap-2 text-sm">
          <span class="chip"><Check class="size-3.5" />Aktif: {{ ai.providers.find(p => p.id === ai.saved.provider)?.label }}</span>
          <span v-if="ai.saved.model" class="chip mono">{{ ai.saved.model }}</span>
          <span v-if="ai.saved.key_hint" class="chip mono">kunci {{ ai.saved.key_hint }}</span>
        </div>

        <div role="radiogroup" aria-label="Penyedia AI" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
          <button v-for="p in ai.providers" :key="p.id" type="button" role="radio" :aria-checked="ai.provider === p.id"
            class="text-left rounded-md border p-3 flex flex-col gap-1 transition-colors last:col-span-2 sm:last:col-span-1"
            :class="ai.provider === p.id ? 'border-accent bg-accent-soft' : 'border-line hover:border-fg/30'" @click="pickProvider(p.id)">
            <span class="font-semibold text-sm flex items-center gap-1.5">{{ p.label }}
              <Check v-if="ai.saved.provider === p.id" class="size-3.5 text-accent-text" aria-label="aktif" /></span>
            <span class="hint text-xs leading-snug">{{ AI_HINT[p.id] }}</span>
          </button>
        </div>

        <form v-if="ai.provider !== 'server'" class="flex flex-col gap-3 max-w-[720px]" @submit.prevent="saveAi">
          <label v-if="ai.provider === 'compatible'" class="flex flex-col gap-1.5">
            <span class="text-sm font-semibold">Base URL</span>
            <input v-model="ai.base_url" class="input mono" type="url" placeholder="https://openrouter.ai/api/v1" required>
            <span class="hint text-xs">Endpoint yang kompatibel dengan OpenAI (<span class="mono">/chat/completions</span>, <span class="mono">/models</span>). Wajib https.</span>
          </label>
          <div class="flex flex-col gap-1.5">
            <div class="flex items-center justify-between gap-2">
              <label for="ai-key" class="text-sm font-semibold">Kunci API</label>
              <a v-if="aiProvider?.key_url" :href="aiProvider.key_url" target="_blank" rel="noopener noreferrer" class="text-xs text-muted hover:text-fg inline-flex items-center gap-1">
                Dapatkan kunci<ExternalLink class="size-3" /></a>
            </div>
            <PasswordInput id="ai-key" v-model="ai.api_key" class="mono" autocomplete="off" spellcheck="false"
              :placeholder="aiSameAsSaved ? `Tersimpan (${ai.saved.key_hint}) — kosongkan untuk tetap memakai` : 'Tempel kunci API'" :required="!aiSameAsSaved" />
          </div>
          <label class="flex flex-col gap-1.5">
            <span class="text-sm font-semibold">Model</span>
            <select v-if="ai.models.length" v-model="ai.model" class="input mono">
              <option v-for="m in ai.models" :key="m" :value="m">{{ m }}</option>
            </select>
            <input v-else v-model="ai.model" class="input mono" :placeholder="aiProvider?.default_model ?? 'Nama model, atau klik Tes koneksi'" spellcheck="false">
            <span class="hint text-xs">Pilih model yang mendukung output JSON. Model yang lebih kuat memberi pilihan momen yang lebih baik.</span>
          </label>
          <p v-if="ai.test" role="status" class="text-sm" :class="ai.test.ok ? 'text-fg' : 'text-danger'">{{ ai.test.message }}</p>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="btn" :disabled="!!busy || (!ai.api_key && !aiSameAsSaved)" @click="testAi"><PlugZap />{{ busy === 'ai-test' ? 'Mengetes…' : 'Tes koneksi' }}</button>
            <button class="btn btn-primary" :disabled="!!busy">Simpan</button>
            <button v-if="ai.saved.has_key" type="button" class="btn btn-ghost" :disabled="!!busy" @click="removeAiKey"><Trash2 />Hapus kunci</button>
          </div>
        </form>
        <div v-else-if="ai.saved.provider !== 'server'" class="flex gap-2">
          <button class="btn btn-primary" :disabled="!!busy" @click="saveAi">Pakai AI bawaan server</button>
        </div>
      </template>
    </section>

    <section id="billing" class="settings-card" aria-labelledby="h-billing">
      <div class="flex flex-wrap items-end gap-3">
        <div class="settings-head flex-1 min-w-[240px]">
          <h2 id="h-billing" class="settings-title">Plan & kredit</h2>
          <p class="hint">1 kredit = 1 menit video sumber yang dianalisis. Kredit dikembalikan otomatis kalau job gagal.</p>
        </div>
        <label class="flex items-center gap-2 text-[13px] font-semibold"><input v-model="yearly" type="checkbox" class="accent-[var(--accent)] size-4">Tahunan (hemat 20%)</label>
      </div>
      <!-- HP: kartu plan digeser menyamping; tablet/desktop: grid -->
      <div class="flex sm:grid sm:grid-cols-2 xl:grid-cols-4 gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 sm:mx-0 sm:px-0 sm:overflow-visible"
        aria-label="Pilihan plan">
        <div v-for="p in plans" :key="p.code" class="min-w-[78%] sm:min-w-0 snap-start rounded-lg border p-4 flex flex-col gap-3"
          :class="workspace?.plan.code === p.code ? 'border-accent bg-accent-soft/40' : 'border-line'">
          <div class="flex items-baseline justify-between"><h3 class="font-semibold">{{ p.name }}</h3>
            <span v-if="workspace?.plan.code === p.code" class="chip !border-accent">Aktif</span></div>
          <p><span class="text-2xl font-bold">{{ rupiah(price(p)) }}</span><span class="hint"> /bulan</span></p>
          <ul class="flex flex-col gap-1 text-[13px] leading-5 text-muted"><li v-for="f in featureList(p)" :key="f">{{ f }}</li></ul>
          <button v-if="p.code !== 'free' && workspace?.plan.code !== p.code" class="btn btn-sm mt-auto"
            :class="p.code === 'pro' ? 'btn-primary' : ''" :disabled="!!busy || workspace?.role !== 'owner'" @click="checkout(p.code)">
            {{ busy === 'plan' + p.code ? 'Memproses…' : `Pilih ${p.name}` }}</button>
        </div>
      </div>
      <p v-if="workspace && workspace.role !== 'owner'" class="hint text-xs">Hanya pemilik workspace yang bisa mengganti plan atau top-up.</p>
      <div class="rounded-lg border border-line p-4 flex flex-wrap items-center gap-4">
        <div class="flex-1 min-w-[200px]"><p class="font-semibold">Top-up 100 menit · Rp59.000</p><p class="hint">Berlaku 90 hari, untuk plan berbayar.</p></div>
        <button class="btn" :disabled="workspace?.plan.code === 'free' || !!busy || workspace?.role !== 'owner'" @click="topup">Top-up</button>
      </div>
      <p class="hint text-xs">Pembayaran berjalan dalam mode simulasi sampai Midtrans/Xendit dikonfigurasi.</p>

      <div class="flex items-baseline justify-between mt-1">
        <h3 class="eyebrow">Riwayat kredit</h3>
        <span class="hint text-xs">{{ ledger.length }} transaksi terakhir</span>
      </div>
      <div class="rounded-md border border-line max-h-[360px] overflow-auto overscroll-contain" tabindex="0" aria-label="Riwayat kredit, bisa digulir">
        <table class="w-full min-w-[520px] text-[13px]">
          <thead class="sticky top-0 z-10 bg-surface">
            <tr class="text-left text-muted border-b border-line"><th class="p-3 font-medium">Waktu</th><th class="p-3 font-medium">Keterangan</th><th class="p-3 font-medium text-right">Perubahan</th><th class="p-3 font-medium text-right">Saldo</th></tr>
          </thead>
          <tbody>
            <tr v-for="l in ledger" :key="l.id" class="border-b border-line last:border-0">
              <td class="p-3 text-muted whitespace-nowrap">{{ relative(l.created_at) }}</td>
              <td class="p-3"><span class="text-muted">{{ reasonLabel[l.reason] }}</span> · {{ l.note }}</td>
              <td class="p-3 text-right mono" :class="l.delta < 0 ? '' : 'text-success'">{{ l.delta > 0 ? '+' : '' }}{{ l.delta }}</td>
              <td class="p-3 text-right mono">{{ l.balance_after }}</td>
            </tr>
            <tr v-if="!ledger.length"><td colspan="4" class="p-4 hint text-center">Belum ada transaksi.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section id="music" class="settings-card" aria-labelledby="h-music">
      <div class="flex items-start justify-between gap-3">
        <div class="settings-head">
          <h2 id="h-music" class="settings-title">Pustaka backsound</h2>
          <p class="hint">MP3, M4A, WAV, atau OGG, maks 15 MB. Pilih dan atur volumenya per clip di editor. Pakai musik yang kamu punya hak pakainya.</p>
        </div>
        <button class="btn btn-sm shrink-0" :disabled="music.uploading.value" @click="musicFile?.click()">
          <Upload class="size-4" />{{ music.uploading.value ? 'Mengunggah…' : 'Unggah lagu' }}</button>
        <input ref="musicFile" type="file" class="hidden" accept=".mp3,.m4a,.aac,.wav,.ogg,audio/*" @change="addMusic">
      </div>
      <ul v-if="music.tracks.value.length" class="rounded-md border border-line divide-y divide-line max-h-[320px] overflow-y-auto overscroll-contain">
        <li v-for="t in music.tracks.value" :key="t.id" class="flex items-center gap-3 p-3">
          <Music class="size-4 text-muted shrink-0" />
          <span class="flex-1 min-w-0 truncate text-[14px] font-semibold">{{ t.name }}</span>
          <audio v-if="t.url" :src="t.url" controls preload="none" class="hidden sm:block h-8 w-56 max-w-[45%]" />
          <span class="mono text-xs text-muted">{{ timecode(t.duration_sec * 1000) }}</span>
          <button class="btn btn-ghost btn-sm" :aria-label="`Hapus ${t.name}`" @click="removeMusic(t)"><Trash2 class="size-4" /></button>
        </li>
      </ul>
      <p v-else class="hint">Belum ada backsound.</p>
    </section>

    <section id="watermark" class="settings-card" aria-labelledby="h-watermark">
      <div class="settings-head">
        <h2 id="h-watermark" class="settings-title">Watermark channel</h2>
        <p class="hint">Nama atau handle channel kamu di atas video. Bisa dimatikan per clip di editor. Perubahan berlaku untuk render berikutnya.</p>
      </div>
      <div class="flex gap-6 flex-wrap">
        <div class="flex flex-col gap-3 flex-1 min-w-[260px] max-w-[440px]">
          <label class="field"><span class="label">Teks watermark</span>
            <input v-model="mark.text" class="input" maxlength="40" placeholder="@namachannel"></label>
          <div class="field">
            <span class="label">Posisi</span>
            <div class="grid grid-cols-3 gap-2">
              <button v-for="p in POSITIONS" :key="p.k" type="button" class="h-8 rounded-md border text-[13px] font-semibold"
                :class="mark.position === p.k ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-muted'"
                @click="mark.position = p.k">{{ p.l }}</button>
            </div>
          </div>
          <label class="field"><span class="label flex justify-between">Ukuran <span class="mono text-muted">{{ mark.size }}% lebar</span></span>
            <input v-model.number="mark.size" type="range" min="2" max="10" step="0.5" class="accent-[var(--accent)]"></label>
          <label class="field"><span class="label flex justify-between">Transparansi <span class="mono text-muted">{{ mark.opacity }}% terlihat</span></span>
            <input v-model.number="mark.opacity" type="range" min="10" max="100" step="5" class="accent-[var(--accent)]"></label>
          <label class="flex items-center gap-2 text-[13px]">
            <input v-model="mark.enabled" type="checkbox" class="accent-[var(--accent)] size-4">Aktifkan otomatis di clip baru</label>
          <button class="btn self-start" :disabled="busy === 'mark'" @click="saveMark">Simpan watermark</button>
        </div>
        <div class="relative w-[160px] sm:w-[180px] aspect-[9/16] rounded-lg overflow-hidden border border-line bg-gradient-to-b from-ink-700 to-ink-950 [container-type:inline-size]"
          style="--stage-w: 100cqw" aria-label="Pratinjau watermark">
          <ChannelMark v-if="mark.text.trim()" :text="mark.text.trim()" :style-opts="mark" :quicklip-mark="!!workspace?.plan.features.watermark" />
          <span v-if="workspace?.plan.features.watermark" class="absolute top-[8%] right-[6%] text-[length:calc(var(--stage-w)*.04)] font-extrabold text-white/70">Quicklip</span>
        </div>
      </div>
    </section>

    <div class="settings-card"><DescriptionTemplateManager /></div>

    <section id="vocab" class="settings-card" aria-labelledby="h-vocab">
      <div class="settings-head">
        <h2 id="h-vocab" class="settings-title">Kosakata khusus</h2>
        <p class="hint">Nama orang, brand, dan istilah yang sering salah ditranskrip. Dipakai di analisis berikutnya dan saat transkripsi dubbing.</p>
      </div>
      <textarea v-model="vocab" class="input max-w-[720px]" rows="3" placeholder="Ngobrol Duit, reksa dana, Bibit, Ajaib" />
      <button class="btn self-start" :disabled="busy === 'vocab'" @click="saveVocab">Simpan kosakata</button>
    </section>
  </div>
</template>
