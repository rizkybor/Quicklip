<script setup lang="ts">
import { X, Send, AlertTriangle } from 'lucide-vue-next'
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
    toast.success(form.when === 'schedule' ? 'Clip dijadwalkan' : 'Clip sedang diupload ke YouTube', res.nudges?.[0])
    emit('published'); emit('close')
  } catch (e: any) {
    if (e.data?.code === 'slop_warnings') issues.value = e.data.issues
    else error.value = e.message
  } finally { busy.value = false }
}
</script>

<template>
  <div class="fixed inset-0 z-40 bg-ink-950/50" @click.self="emit('close')">
    <aside class="absolute right-0 inset-y-0 w-[440px] max-w-full bg-surface border-l border-line flex flex-col" style="box-shadow: var(--shadow-overlay)"
      role="dialog" aria-modal="true" aria-labelledby="pub-title">
      <header class="h-14 px-5 border-b border-line flex items-center">
        <h2 id="pub-title" class="text-lg font-semibold flex-1">Publish ke YouTube Shorts</h2>
        <button class="btn btn-ghost btn-sm !px-2" aria-label="Tutup" @click="emit('close')"><X /></button>
      </header>

      <div v-if="!canPublish" class="p-5 flex flex-col gap-3">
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
