<script setup lang="ts">
import { LayoutTemplate, Sparkles } from 'lucide-vue-next'
const props = defineProps<{ vars: Record<string, string>; current?: string | null; credit?: string | null; busy?: boolean }>()
const emit = defineEmits<{ apply: [string]; auto: [string] }>()
const templates = useDescriptionTemplates()
const toast = useToast()
const picked = ref('')
onMounted(async () => {
  try { await templates.load(); picked.value = templates.all.value[0]?.id ?? '' } catch (e: any) { toast.error('Template tidak bisa dimuat', e.message) }
})

const selected = computed(() => templates.all.value.find(t => t.id === picked.value))
const preview = computed(() => selected.value ? fillTemplate(selected.value.body, props.vars) : '')

function apply() {
  const existing = (props.current || '').replace(props.credit || '\u0000', '').trim()
  if (existing && !confirm('Ganti deskripsi yang sekarang dengan template ini?')) return
  emit('apply', preview.value)
}
</script>

<template>
  <div class="flex flex-col gap-2 rounded-md border border-line p-3">
    <span class="hint text-xs flex items-center gap-1.5"><LayoutTemplate class="size-3.5" />Template deskripsi</span>
    <div class="flex gap-2">
      <select v-model="picked" class="input flex-1 min-w-0" aria-label="Pilih template deskripsi">
        <optgroup v-if="templates.data.value?.custom.length" label="Template saya">
          <option v-for="t in templates.data.value.custom" :key="t.id" :value="t.id">{{ t.name }}</option>
        </optgroup>
        <optgroup label="Bawaan Quicklip">
          <option v-for="t in templates.data.value?.builtin ?? []" :key="t.id" :value="t.id">{{ t.name }}</option>
        </optgroup>
      </select>
      <button type="button" class="btn shrink-0" :disabled="!preview" @click="apply">Pakai</button>
    </div>
    <button type="button" class="btn btn-primary btn-sm" :disabled="!selected || busy" @click="emit('auto', picked)">
      <Sparkles class="size-4" />{{ busy ? 'Sedang menulis…' : 'Isi otomatis dengan AI' }}</button>
    <p class="hint text-xs">AI menulis deskripsi mengikuti template ini dari isi clip. Bila AI belum tersambung, deskripsi diisi dari template.</p>
    <p v-if="selected?.hint" class="hint text-xs">{{ selected.hint }}</p>
    <pre v-if="preview" class="text-[12px] leading-[18px] whitespace-pre-wrap font-[inherit] rounded bg-surface-muted p-2.5 max-h-40 overflow-y-auto text-muted">{{ preview }}</pre>
    <NuxtLink to="/app/settings#templates" class="hint text-xs underline self-start">Kelola template saya</NuxtLink>
  </div>
</template>
