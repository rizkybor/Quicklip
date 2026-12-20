<script setup lang="ts">
import { Youtube, Trash2, Plus, Music, Upload } from 'lucide-vue-next'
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
  <div class="app-page flex flex-col gap-8 lg:gap-10">
    <header class="flex flex-col gap-1"><h1 class="page-title">Pengaturan</h1><p class="page-sub">{{ workspace?.name }}</p></header>

    <section id="channels" class="flex flex-col gap-3">
      <h2 class="text-[17px] lg:text-xl font-semibold">Channel YouTube</h2>
      <p class="hint -mt-2">OAuth Google belum dikonfigurasi, jadi channel di sini adalah simulasi: alur publish berjalan penuh tanpa upload sungguhan.</p>
      <ul v-if="channels.length" class="card divide-y divide-[var(--border)]">
        <li v-for="c in channels" :key="c.id" class="p-4 flex items-center gap-3">
          <span class="size-9 rounded-full bg-soft grid place-items-center"><Youtube class="size-4" /></span>
          <div class="flex-1"><p class="font-semibold">{{ c.title }}</p><p class="hint text-xs mono">{{ c.channel_id }}</p></div>
          <span v-if="c.is_mock" class="chip">Simulasi</span>
          <button class="btn btn-ghost btn-sm !px-2" :aria-label="`Putuskan ${c.title}`" @click="disconnect(c)"><Trash2 /></button>
        </li>
      </ul>
      <form class="flex flex-col gap-2 max-w-[560px]" @submit.prevent="connect">
        <div class="flex gap-2">
          <input v-model="newChannel" class="input" placeholder="Nama channel, mis. Ngobrol Duit" aria-label="Nama channel" required>
          <input v-model="newChannelId" class="input mono" placeholder="ID channel (UC…)" aria-label="ID channel YouTube" pattern="UC[A-Za-z0-9_\-]{22}">
          <button class="btn shrink-0" :disabled="busy === 'channel'"><Plus />Hubungkan</button>
        </div>
        <p class="hint text-xs">Isi ID channel asli (YouTube Studio → Settings → Channel → Advanced) supaya link video dari channel ini bisa diimpor.</p>
      </form>
    </section>

    <section id="billing" class="flex flex-col gap-4">
      <div class="flex items-end gap-4">
        <div class="flex-1"><h2 class="text-[17px] lg:text-xl font-semibold">Plan & kredit</h2>
          <p class="hint">1 kredit = 1 menit video sumber yang dianalisis. Kredit dikembalikan otomatis kalau job gagal.</p></div>
        <label class="flex items-center gap-2 text-[13px] font-semibold"><input v-model="yearly" type="checkbox" class="accent-[var(--accent)] size-4">Tahunan (hemat 20%)</label>
      </div>
      <div class="grid grid-cols-4 gap-3">
        <div v-for="p in plans" :key="p.code" class="card p-4 flex flex-col gap-3"
          :class="workspace?.plan.code === p.code ? '!border-accent' : ''">
          <div class="flex items-baseline justify-between"><h3 class="font-semibold">{{ p.name }}</h3>
            <span v-if="workspace?.plan.code === p.code" class="chip !border-accent">Aktif</span></div>
          <p><span class="text-2xl font-bold">{{ rupiah(price(p)) }}</span><span class="hint"> /bulan</span></p>
          <ul class="flex flex-col gap-1 text-[13px] leading-5 text-muted"><li v-for="f in featureList(p)" :key="f">{{ f }}</li></ul>
          <button v-if="p.code !== 'free' && workspace?.plan.code !== p.code" class="btn btn-sm mt-auto"
            :class="p.code === 'pro' ? 'btn-primary' : ''" :disabled="!!busy" @click="checkout(p.code)">
            {{ busy === 'plan' + p.code ? 'Memproses…' : `Pilih ${p.name}` }}</button>
        </div>
      </div>
      <div class="card p-4 flex items-center gap-4">
        <div class="flex-1"><p class="font-semibold">Top-up 100 menit · Rp59.000</p><p class="hint">Berlaku 90 hari, untuk plan berbayar.</p></div>
        <button class="btn" :disabled="workspace?.plan.code === 'free' || !!busy" @click="topup">Top-up</button>
      </div>
      <p class="hint text-xs">Pembayaran berjalan dalam mode simulasi sampai Midtrans/Xendit dikonfigurasi.</p>

      <h3 class="eyebrow mt-2">Riwayat kredit</h3>
      <table class="card w-full text-[13px]">
        <thead><tr class="text-left text-muted border-b border-line"><th class="p-3 font-medium">Waktu</th><th class="p-3 font-medium">Keterangan</th><th class="p-3 font-medium text-right">Perubahan</th><th class="p-3 font-medium text-right">Saldo</th></tr></thead>
        <tbody>
          <tr v-for="l in ledger" :key="l.id" class="border-b border-line last:border-0">
            <td class="p-3 text-muted whitespace-nowrap">{{ relative(l.created_at) }}</td>
            <td class="p-3"><span class="text-muted">{{ reasonLabel[l.reason] }}</span> · {{ l.note }}</td>
            <td class="p-3 text-right mono" :class="l.delta < 0 ? '' : 'text-success'">{{ l.delta > 0 ? '+' : '' }}{{ l.delta }}</td>
            <td class="p-3 text-right mono">{{ l.balance_after }}</td>
          </tr>
        </tbody>
      </table>
    </section>

    <section id="music" class="flex flex-col gap-3 max-w-[640px]">
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-[17px] lg:text-xl font-semibold">Pustaka backsound</h2>
        <button class="btn btn-sm" :disabled="music.uploading.value" @click="musicFile?.click()">
          <Upload class="size-4" />{{ music.uploading.value ? 'Mengunggah…' : 'Unggah lagu' }}</button>
        <input ref="musicFile" type="file" class="hidden" accept=".mp3,.m4a,.aac,.wav,.ogg,audio/*" @change="addMusic">
      </div>
      <p class="hint -mt-2">MP3, M4A, WAV, atau OGG, maks 15 MB. Pilih dan atur volumenya per clip di editor. Pakai musik yang kamu punya hak pakainya.</p>
      <ul v-if="music.tracks.value.length" class="card divide-y divide-line">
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

    <section id="watermark" class="flex flex-col gap-3">
      <h2 class="text-[17px] lg:text-xl font-semibold">Watermark channel</h2>
      <p class="hint -mt-2">Nama atau handle channel kamu di atas video. Bisa dimatikan per clip di editor. Perubahan berlaku untuk render berikutnya.</p>
      <div class="flex gap-6 flex-wrap">
        <div class="flex flex-col gap-3 flex-1 min-w-[280px] max-w-[420px]">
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
        <div class="relative w-[180px] aspect-[9/16] rounded-lg overflow-hidden border border-line bg-gradient-to-b from-ink-700 to-ink-950 [container-type:inline-size]"
          style="--stage-w: 100cqw" aria-label="Pratinjau watermark">
          <ChannelMark v-if="mark.text.trim()" :text="mark.text.trim()" :style-opts="mark" :quicklip-mark="!!workspace?.plan.features.watermark" />
          <span v-if="workspace?.plan.features.watermark" class="absolute top-[8%] right-[6%] text-[length:calc(var(--stage-w)*.04)] font-extrabold text-white/70">Quicklip</span>
        </div>
      </div>
    </section>

    <DescriptionTemplateManager />

    <section class="flex flex-col gap-3 max-w-[640px]">
      <h2 class="text-[17px] lg:text-xl font-semibold">Kosakata khusus</h2>
      <p class="hint -mt-2">Nama orang, brand, dan istilah yang sering salah ditranskrip. Dipakai di analisis berikutnya.</p>
      <textarea v-model="vocab" class="input" rows="3" placeholder="Ngobrol Duit, reksa dana, Bibit, Ajaib" />
      <button class="btn self-start" :disabled="busy === 'vocab'" @click="saveVocab">Simpan kosakata</button>
    </section>
  </div>
</template>
