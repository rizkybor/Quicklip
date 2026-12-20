<script setup lang="ts">
import { X, Send, AlertTriangle, Check, Film, UploadCloud, CalendarClock, ExternalLink } from 'lucide-vue-next'
const props = defineProps<{ clip: any }>()
const emit = defineEmits<{ close: []; published: [] }>()
const { api } = useApi()
const { workspace } = useSession()
const toast = useToast()

const channels = ref<any[]>([])
const loading = ref(true)
const busy = ref(false)
const issues = ref<any[]>([])
const error = ref('')
const form = reactive({
  youtube_channel_id: '',
  title: props.clip.title || '',
  description: props.clip.description || '',
  tags: (props.clip.hashtags || []).join(' '),
  privacy: 'public',
  when: 'now' as 'now' | 'schedule',
  publish_at: '',
})
const canPublish = computed(() => !!workspace.value?.plan.features.publish)
const canSchedule = computed(() => !!workspace.value?.plan.features.schedule)

onMounted(async () => {
  try {
    channels.value = (await api<any>('/channels')).data
    form.youtube_channel_id = channels.value[0]?.id ?? ''
  } finally { loading.value = false }
})

// ───────── animasi proses publish: render final → upload → tayang/terjadwal ─────────
const pub = ref<any>(null)        // publikasi yang sedang diproses
const live = ref<any>(null)       // keadaan clip terbaru (render)
const finished = computed(() => !!pub.value?.youtube_video_id && ['published', 'scheduled'].includes(pub.value.status))
const failed = computed(() => pub.value?.status === 'failed')
const scheduled = computed(() => pub.value?.publish_at && new Date(pub.value.publish_at).getTime() > Date.now() + 60_000)
const steps = computed(() => {
  const c = live.value ?? props.clip, p = pub.value
  const rendered = !!c.final_ready || !!p?.youtube_video_id || p?.status === 'uploading'
  const uploaded = !!p?.youtube_video_id
  return [
    { k: 'render', icon: Film, l: 'Render video final', state: rendered ? 'done' : failed.value ? 'error' : 'active',
      sub: rendered ? `${c.output?.width ?? 1080}×${c.output?.height ?? 1920} siap` : c.render_status === 'rendering' ? `${c.render_progress ?? 0}%` : 'Menunggu antrean' },
    { k: 'upload', icon: UploadCloud, l: `Upload ke ${p?.channel?.title ?? 'YouTube'}`, state: uploaded ? 'done' : failed.value && rendered ? 'error' : rendered ? 'active' : 'wait',
      sub: uploaded ? 'Terkirim' : rendered ? 'Mengunggah…' : '' },
    { k: 'live', icon: scheduled.value ? CalendarClock : Send, l: scheduled.value ? 'Terjadwal' : 'Tayang', state: finished.value ? 'done' : 'wait',
      sub: finished.value ? (scheduled.value ? new Date(p.publish_at).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : 'Sudah bisa ditonton') : '' },
  ]
})
const renderActive = computed(() => steps.value[0]?.state === 'active')
let tracking = false
async function track() {
  if (tracking) return
  tracking = true
  try {
    for (let i = 0; i < 300 && pub.value && !finished.value && !failed.value; i++) {
      await new Promise(r => setTimeout(r, 1000))
      const c = (await api<any>(`/clips/${props.clip.id}`)).data
      live.value = c
      pub.value = (c.publications || []).find((x: any) => x.id === pub.value.id) ?? pub.value
    }
    if (finished.value) toast.success(scheduled.value ? 'Clip dijadwalkan' : 'Clip sudah tayang di YouTube')
  } catch { /* proses tetap jalan di server; status terlihat di halaman Publikasi */ } finally { tracking = false }
}
function closeDrawer() {
  if (pub.value) emit('published')
  emit('close')
}
onBeforeUnmount(() => { pub.value = null }) // hentikan polling

async function submit(acknowledge = false) {
  busy.value = true; error.value = ''
  try {
    const res = await api<any>(`/clips/${props.clip.id}/publications`, {
      method: 'POST',
      body: {
        youtube_channel_id: form.youtube_channel_id, title: form.title, description: form.description,
        tags: form.tags.split(/[\s,]+/).filter(Boolean).map((t: string) => '#' + t.replace(/^#+/, '')),
        privacy: form.privacy, acknowledge_warnings: acknowledge,
        publish_at: form.when === 'schedule' && form.publish_at ? new Date(form.publish_at).toISOString() : null,
      },
    })
    if (res.nudges?.[0]) toast.info('Tips', res.nudges[0])
    pub.value = res.data
    track()
  } catch (e: any) {
    if (e.data?.code === 'slop_warnings') issues.value = e.data.issues
    else error.value = e.message
  } finally { busy.value = false }
}
</script>

<template>
  <div class="fixed inset-0 z-40 bg-ink-950/50" @click.self="closeDrawer">
    <aside class="absolute right-0 inset-y-0 w-[440px] max-w-full bg-surface border-l border-line flex flex-col" style="box-shadow: var(--shadow-overlay)"
      role="dialog" aria-modal="true" aria-labelledby="pub-title">
      <header class="h-14 px-5 border-b border-line flex items-center">
        <h2 id="pub-title" class="text-lg font-semibold flex-1">Publish ke YouTube Shorts</h2>
        <button class="btn btn-ghost btn-sm !px-2" aria-label="Tutup" @click="closeDrawer"><X /></button>
      </header>

      <!-- proses publish -->
      <div v-if="pub" class="flex-1 overflow-y-auto p-6 flex flex-col gap-6">
        <div class="flex flex-col items-center gap-3 pt-4 text-center">
          <div v-if="finished" class="pub-done relative size-28 grid place-items-center" aria-hidden="true">
            <span v-for="n in 12" :key="n" class="pub-spark" :style="{ '--a': `${n * 30}deg`, '--d': `${(n % 3) * 60}ms` }" />
            <span class="pub-badge size-20 rounded-full bg-accent text-accent-fg grid place-items-center">
              <svg viewBox="0 0 24 24" class="size-10" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path class="pub-check" d="M5 12.5l4.5 4.5L19 7.5" /></svg>
            </span>
          </div>
          <div v-else-if="failed" class="size-20 rounded-full bg-[color-mix(in_oklab,var(--danger)_18%,transparent)] text-danger grid place-items-center"><AlertTriangle class="size-9" /></div>
          <RenderProgress v-else-if="renderActive" :progress="live?.render_status === 'rendering' ? live.render_progress : null" label="Merender video final" sub="Publish lanjut otomatis setelah render selesai" />
          <div v-else class="pub-upload relative size-28 grid place-items-center" aria-hidden="true">
            <span class="pub-orbit" /><span class="size-16 rounded-full bg-accent-soft text-accent grid place-items-center"><UploadCloud class="size-8 pub-bob" /></span>
          </div>
          <div v-if="finished || failed || !renderActive">
            <p class="text-lg font-semibold">{{ finished ? (scheduled ? 'Clip terjadwal' : 'Clip sudah tayang') : failed ? 'Publish gagal' : 'Mengunggah ke YouTube' }}</p>
            <p class="hint text-sm mt-1">{{ failed ? pub.error : finished ? pub.title : 'Jangan khawatir, proses tetap jalan walau panel ini ditutup.' }}</p>
          </div>
        </div>

        <ol class="flex flex-col">
          <li v-for="(st, i) in steps" :key="st.k" class="relative flex gap-3 pb-5 last:pb-0">
            <span v-if="i < steps.length - 1" class="absolute left-[15px] top-8 bottom-0 w-0.5 rounded-full overflow-hidden bg-line">
              <span class="block w-full bg-accent transition-all duration-700" :style="{ height: st.state === 'done' ? '100%' : '0%' }" /></span>
            <span class="relative z-10 size-8 shrink-0 rounded-full grid place-items-center border-2 transition-colors"
              :class="{ done: 'bg-accent border-accent text-accent-fg', active: 'border-accent text-accent pub-pulse', wait: 'border-line text-muted', error: 'border-danger text-danger' }[st.state]">
              <Check v-if="st.state === 'done'" class="size-4" /><component :is="st.icon" v-else class="size-4" /></span>
            <span class="flex flex-col pt-1">
              <span class="text-[14px] font-semibold leading-5" :class="st.state === 'wait' ? 'text-muted' : ''">{{ st.l }}</span>
              <span v-if="st.sub" class="hint text-xs mono">{{ st.sub }}</span>
            </span>
          </li>
        </ol>

        <div class="mt-auto flex flex-col gap-2">
          <a v-if="finished && pub.youtube_url" :href="pub.youtube_url" target="_blank" rel="noopener" class="btn btn-primary"><ExternalLink class="size-4" />Lihat di YouTube</a>
          <NuxtLink v-if="finished || failed" to="/app/publications" class="btn">Buka halaman Publikasi</NuxtLink>
          <button type="button" class="btn btn-ghost" @click="closeDrawer">{{ finished || failed ? 'Tutup' : 'Tutup, lanjut di latar belakang' }}</button>
        </div>
      </div>

      <div v-else-if="!canPublish" class="p-5 flex flex-col gap-3">
        <p class="font-semibold">Publish langsung tersedia mulai plan Creator</p>
        <p class="hint">Di plan Free kamu tetap bisa download MP4 (720p, ber-watermark) dan upload manual.</p>
        <NuxtLink to="/app/settings#billing" class="btn btn-primary self-start">Lihat plan</NuxtLink>
      </div>

      <div v-else-if="!loading && !channels.length" class="p-5 flex flex-col gap-3">
        <p class="font-semibold">Belum ada channel terhubung</p>
        <p class="hint">Hubungkan channel YouTube dulu di Pengaturan.</p>
        <NuxtLink to="/app/settings#channels" class="btn btn-primary self-start">Hubungkan channel</NuxtLink>
      </div>

      <form v-else class="flex-1 overflow-y-auto p-5 flex flex-col gap-4" @submit.prevent="submit(false)">
        <label class="field"><span class="label">Channel</span>
          <select v-model="form.youtube_channel_id" class="input" required>
            <option v-for="c in channels" :key="c.id" :value="c.id">{{ c.title }}{{ c.is_mock ? ' (simulasi)' : '' }}</option>
          </select></label>
        <label class="field"><span class="label">Judul</span><input v-model="form.title" class="input" maxlength="100" required>
          <span class="hint text-xs text-right mono">{{ form.title.length }}/100</span></label>
        <TitleReferences :clip="clip" v-model="form.title" :tags="form.tags" @tag="t => form.tags = `${form.tags} ${t}`.trim()" />
        <label class="field"><span class="label">Deskripsi</span><textarea v-model="form.description" class="input" rows="6" /></label>
        <DescriptionTemplatePicker :vars="templateVars(clip, form.title, form.tags)" :current="form.description" :credit="clip.template_vars?.sumber"
          @apply="t => form.description = t" />
        <label class="field"><span class="label">Hashtag</span><input v-model="form.tags" class="input"></label>
        <label class="field"><span class="label">Visibilitas</span>
          <select v-model="form.privacy" class="input">
            <option value="public">Publik</option><option value="unlisted">Tidak publik</option><option value="private">Pribadi</option>
          </select></label>
        <fieldset class="field">
          <legend class="label mb-1.5">Waktu tayang</legend>
          <div class="grid grid-cols-2 gap-2">
            <label class="h-9 rounded-md border grid place-items-center text-[13px] font-semibold cursor-pointer"
              :class="form.when === 'now' ? 'border-accent bg-accent-soft' : 'border-line-strong'"><input v-model="form.when" type="radio" value="now" class="sr-only">Sekarang</label>
            <label class="h-9 rounded-md border grid place-items-center text-[13px] font-semibold"
              :class="[form.when === 'schedule' ? 'border-accent bg-accent-soft' : 'border-line-strong', canSchedule ? 'cursor-pointer' : 'opacity-45 cursor-not-allowed']"
              :title="canSchedule ? '' : 'Jadwal tersedia mulai plan Pro'"><input v-model="form.when" type="radio" value="schedule" class="sr-only" :disabled="!canSchedule">Jadwalkan</label>
          </div>
          <input v-if="form.when === 'schedule'" v-model="form.publish_at" type="datetime-local" class="input mt-2" required>
          <span class="hint text-xs mt-1">Maksimal 5 Shorts per channel per hari supaya channel tidak terlihat seperti produksi massal.</span>
        </fieldset>

        <div v-if="!clip.edited" class="rounded-md border border-line bg-surface-muted p-3 text-[13px] leading-5">
          Clip ini belum kamu edit sama sekali. Shorts yang dikurasi (hook, caption rapi, trim) cenderung lebih orisinal di mata penonton dan YouTube.
        </div>

        <div v-if="issues.length" class="rounded-md border border-warning p-3 flex flex-col gap-2" role="alert">
          <p class="font-semibold text-[13px] flex items-center gap-2"><AlertTriangle class="size-4 text-warning" />Metadata terlihat generik</p>
          <ul class="list-disc pl-5 text-[13px] leading-5"><li v-for="i in issues" :key="i.code + i.message">{{ i.message }}</li></ul>
          <button type="button" class="btn btn-sm self-start" :disabled="busy" @click="submit(true)">Tetap publish</button>
        </div>
        <AttributionNotice v-if="clip.source" :off="!clip.source_credit" />
        <p v-if="error" class="hint hint-error" role="alert">{{ error }}</p>

        <div class="mt-auto pt-2 flex justify-end gap-2">
          <button type="button" class="btn btn-ghost" @click="emit('close')">Batal</button>
          <button class="btn btn-primary" :disabled="busy"><Send />{{ busy ? 'Mengirim…' : form.when === 'schedule' ? 'Jadwalkan' : 'Publish sekarang' }}</button>
        </div>
      </form>
    </aside>
  </div>
</template>

<style scoped>
.pub-pulse { animation: pub-pulse 1.4s ease-out infinite; }
@keyframes pub-pulse { 0% { box-shadow: 0 0 0 0 rgb(200 245 66 / .5); } 100% { box-shadow: 0 0 0 10px rgb(200 245 66 / 0); } }
.pub-orbit { position: absolute; inset: 6px; border-radius: 999px; border: 2px dashed rgb(200 245 66 / .5); animation: pub-spin 6s linear infinite; }
@keyframes pub-spin { to { transform: rotate(360deg); } }
.pub-bob { animation: pub-bob 1.2s ease-in-out infinite; }
@keyframes pub-bob { 50% { transform: translateY(-4px); } }
.pub-badge { animation: pub-pop .45s cubic-bezier(.2, 1.6, .4, 1) both; box-shadow: 0 0 0 8px rgb(200 245 66 / .15); }
@keyframes pub-pop { from { transform: scale(.3); opacity: 0; } }
.pub-check { stroke-dasharray: 24; stroke-dashoffset: 24; animation: pub-draw .45s .3s ease-out forwards; }
@keyframes pub-draw { to { stroke-dashoffset: 0; } }
.pub-spark { position: absolute; left: 50%; top: 50%; width: 6px; height: 6px; margin: -3px; border-radius: 999px; background: var(--accent);
  animation: pub-burst .8s var(--d) cubic-bezier(.1, .7, .3, 1) both; }
.pub-spark:nth-child(3n) { background: #6EE7B7; }
.pub-spark:nth-child(4n) { background: #fff; width: 4px; height: 4px; }
@keyframes pub-burst {
  0% { transform: rotate(var(--a)) translateY(0) scale(.4); opacity: 1; }
  100% { transform: rotate(var(--a)) translateY(-56px) scale(1); opacity: 0; }
}
@media (prefers-reduced-motion: reduce) {
  .pub-pulse, .pub-orbit, .pub-bob, .pub-badge, .pub-spark { animation: none; }
  .pub-check { animation: none; stroke-dashoffset: 0; }
  .pub-spark { display: none; }
}
</style>
