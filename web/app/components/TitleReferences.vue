<script setup lang="ts">
import { Compass, Sparkles, Cpu, Plus } from 'lucide-vue-next'
const props = defineProps<{ clip: any; modelValue?: string | null; tags?: string }>()
const emit = defineEmits<{ 'update:modelValue': [string]; tag: [string] }>()
const { api } = useApi()
const toast = useToast()

const niche = ref<any>(props.clip.niche ?? null)
const refs = ref<any[]>(props.clip.title_references ?? [])
const status = ref<string | null>(props.clip.niche_status ?? null)
const error = ref('')
let timer: any

async function start(mode: 'ai' | 'local') {
  error.value = ''
  try {
    await api(`/videos/${props.clip.source_video_id}/niche`, { method: 'POST', body: { mode } })
    status.value = 'pending'
    poll()
  } catch (e: any) { toast.error('Tidak bisa memulai analisis', e.message) }
}

async function poll() {
  clearTimeout(timer)
  const v = (await api<any>(`/videos/${props.clip.source_video_id}`)).data
  status.value = v.niche_status
  if (v.niche_status === 'pending') { timer = setTimeout(poll, 2500); return }
  if (v.niche_status === 'failed') { error.value = v.niche_error || 'Analisis niche gagal.'; return }
  const c = (await api<any>(`/clips/${props.clip.id}`)).data
  niche.value = c.niche; refs.value = c.title_references ?? []
  toast.success(`Niche: ${c.niche?.niche}`, 'Referensi judul sudah diperbarui.')
}
onMounted(() => { if (status.value === 'pending') poll() })
onBeforeUnmount(() => clearTimeout(timer))

const currentTags = computed(() => (props.tags || '').toLowerCase().split(/[\s,]+/).map(t => '#' + t.replace(/^#+/, '')))
const missingTags = computed(() => (niche.value?.hashtags ?? []).filter((t: string) => !currentTags.value.includes(t.toLowerCase())))
</script>

<template>
  <div class="flex flex-col gap-2">
    <div class="flex items-center gap-2 flex-wrap">
      <span class="hint text-xs flex items-center gap-1.5"><Compass class="size-3.5" />Referensi judul</span>
      <span v-if="niche" class="inline-flex items-center gap-1 h-6 px-2 rounded-full text-[11px] font-semibold bg-surface-muted border border-line text-accent" :title="niche.sub_niche || ''">Niche: {{ niche.niche }}</span>
      <span v-if="niche?.source" class="hint text-[11px]">{{ niche.source === 'ai' ? 'oleh AI' : 'tanpa AI' }}</span>
    </div>

    <p v-if="status === 'pending'" class="hint text-xs flex items-center gap-2" role="status">
      <span class="size-3 rounded-full border-2 border-accent border-t-transparent animate-spin" />Mencari niche yang cocok…
    </p>

    <template v-else>
      <div v-if="refs.length" class="flex flex-col gap-1.5">
        <button v-for="o in refs" :key="o.title" type="button"
          class="text-left text-[13px] leading-5 rounded-md border border-line px-2.5 py-1.5 hover:border-line-strong"
          :class="modelValue === o.title ? 'border-accent' : ''" @click="emit('update:modelValue', o.title)">
          <span class="eyebrow !text-[10px] block">{{ o.style }}</span>{{ o.title }}</button>
      </div>

      <details v-if="niche?.formulas?.length" class="text-[13px] group">
        <summary class="hint text-xs cursor-pointer select-none">Pola judul yang lazim di niche ini ({{ niche.formulas.length }})</summary>
        <ul class="mt-1.5 flex flex-col gap-1.5">
          <li v-for="f in niche.formulas" :key="f.pattern" class="rounded-md bg-surface-muted px-2.5 py-1.5">
            <span class="mono text-[11px] text-muted block">{{ f.pattern }}</span>
            <button type="button" class="text-left hover:underline" @click="emit('update:modelValue', f.example)">{{ f.example }}</button>
          </li>
        </ul>
      </details>

      <div v-if="missingTags.length" class="flex flex-wrap gap-1.5 items-center">
        <span class="hint text-xs">Hashtag niche:</span>
        <button v-for="t in missingTags" :key="t" type="button" class="inline-flex items-center gap-1 h-6 px-2 rounded-full text-[11px] font-semibold bg-surface-muted border border-line hover:border-line-strong" @click="emit('tag', t)"><Plus class="size-3" />{{ t }}</button>
      </div>

      <div v-if="!niche" class="rounded-md border border-dashed border-line-strong p-3 flex flex-col gap-2">
        <p class="text-[13px] leading-5">Cari niche yang paling cocok untuk video ini, lalu dapatkan referensi judul sesuai gaya niche tersebut.</p>
        <div class="flex gap-2 flex-wrap">
          <button type="button" class="btn btn-sm" @click="start('ai')"><Sparkles />Cari dengan AI</button>
          <button type="button" class="btn btn-ghost btn-sm" @click="start('local')"><Cpu />Tanpa AI</button>
        </div>
      </div>
      <div v-else class="flex gap-3 items-center">
        <span class="hint text-xs">Analisis ulang:</span>
        <button type="button" class="hint text-xs underline hover:text-fg" @click="start('ai')">dengan AI</button>
        <button type="button" class="hint text-xs underline hover:text-fg" @click="start('local')">tanpa AI</button>
      </div>
      <p v-if="error" class="hint hint-error text-xs" role="alert">{{ error }}</p>
    </template>
  </div>
</template>
