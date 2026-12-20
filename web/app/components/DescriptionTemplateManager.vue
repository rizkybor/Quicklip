<script setup lang="ts">
import { Plus, Trash2, Pencil, Copy } from 'lucide-vue-next'
const templates = useDescriptionTemplates()
const toast = useToast()
const editing = ref<{ id?: string; name: string; body: string } | null>(null)
const saving = ref(false)
const bodyEl = ref<HTMLTextAreaElement>()
onMounted(() => templates.load(true).catch((e: any) => toast.error('Template tidak bisa dimuat', e.message)))

const custom = computed(() => templates.data.value?.custom ?? [])
const builtin = computed(() => templates.data.value?.builtin ?? [])
const variables = computed(() => templates.data.value?.variables ?? {})
const SAMPLE = {
  judul: 'Gol Dembélé bawa PSG unggul', ringkasan: 'Dembélé membuka skor lewat tendangan kaki kiri dari luar kotak.',
  hook: 'Dembélé, dari luar kotak!', niche: 'Sepak bola', kata_kunci: 'PSG, Dembélé, Coupe de France',
  hashtag: '#psg #sepakbola #Shorts', channel: 'Channel Kamu', sumber: 'Sumber video asli: FFF — https://youtube.com/…',
}

const tok = (k: string) => '{' + k + '}'
function startNew(from?: any) {
  editing.value = { name: from ? `${from.name} (salinan)` : '', body: from?.body ?? '{judul}\n\n{ringkasan}\n\n{hashtag}' }
}
function insertVar(k: string) {
  if (!editing.value) return
  const el = bodyEl.value
  const token = `{${k}}`
  const pos = el?.selectionStart ?? editing.value.body.length
  editing.value.body = editing.value.body.slice(0, pos) + token + editing.value.body.slice(el?.selectionEnd ?? pos)
  nextTick(() => { el?.focus(); el?.setSelectionRange(pos + token.length, pos + token.length) })
}
async function persist(list: any[], message: string) {
  saving.value = true
  try { await templates.saveCustom(list); toast.success(message); return true } catch (e: any) { toast.error('Gagal menyimpan', e.message); return false } finally { saving.value = false }
}
async function save() {
  const e = editing.value!
  const list = e.id ? custom.value.map(t => (t.id === e.id ? e : t)) : [...custom.value, e]
  if (await persist(list, 'Template disimpan')) editing.value = null
}
async function remove(t: any) {
  if (!confirm(`Hapus template “${t.name}”?`)) return
  await persist(custom.value.filter(x => x.id !== t.id), 'Template dihapus')
}
</script>

<template>
  <section id="templates" class="flex flex-col gap-3 scroll-mt-[calc(112px+env(safe-area-inset-top))] lg:scroll-mt-16">
    <div class="flex items-end gap-3">
      <div class="flex-1">
        <h2 class="settings-title">Template deskripsi</h2>
        <p class="hint">Dipakai di editor clip dan saat publish. Kredit video asli selalu ditambahkan otomatis.</p>
      </div>
      <button v-if="!editing" class="btn btn-sm shrink-0" :disabled="custom.length >= 10" @click="startNew()"><Plus />Template baru</button>
    </div>

    <form v-if="editing" class="card p-4 flex flex-col gap-3" @submit.prevent="save">
      <label class="field"><span class="label">Nama template</span><input v-model="editing.name" class="input" maxlength="60" required placeholder="Gaya channel saya"></label>
      <label class="field"><span class="label">Isi</span><textarea ref="bodyEl" v-model="editing.body" class="input mono !text-[13px]" rows="7" maxlength="2000" required /></label>
      <div class="flex flex-wrap gap-1.5 items-center">
        <span class="hint text-xs">Sisipkan:</span>
        <button v-for="(label, k) in variables" :key="k" type="button" :title="label"
          class="inline-flex items-center h-7 px-2.5 rounded-full text-xs mono bg-surface-muted border border-line hover:border-line-strong" @click="insertVar(k as string)">{{ tok(k as string) }}</button>
      </div>
      <div class="flex flex-col gap-1">
        <span class="hint text-xs">Pratinjau dengan contoh data · baris yang variabelnya kosong otomatis dihapus</span>
        <pre class="text-[12px] leading-[18px] whitespace-pre-wrap font-[inherit] rounded bg-surface-muted p-3 text-muted">{{ fillTemplate(editing.body, SAMPLE) }}</pre>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" class="btn btn-ghost" @click="editing = null">Batal</button>
        <button class="btn btn-primary" :disabled="saving">{{ saving ? 'Menyimpan…' : 'Simpan template' }}</button>
      </div>
    </form>

    <ul v-if="custom.length" class="rounded-md border border-line divide-y divide-line max-h-[360px] overflow-y-auto overscroll-contain">
      <li v-for="t in custom" :key="t.id" class="p-3 flex items-start gap-3">
        <div class="flex-1 min-w-0">
          <p class="font-semibold text-sm">{{ t.name }}</p>
          <p class="hint text-xs mono truncate">{{ t.body.replace(/\n+/g, ' ⏎ ') }}</p>
        </div>
        <button class="btn btn-ghost btn-sm !px-2" aria-label="Edit template" @click="editing = { ...t }"><Pencil /></button>
        <button class="btn btn-ghost btn-sm !px-2" aria-label="Hapus template" @click="remove(t)"><Trash2 /></button>
      </li>
    </ul>

    <details class="rounded-md border border-line p-3">
      <summary class="text-sm font-semibold cursor-pointer select-none">Template bawaan ({{ builtin.length }})</summary>
      <ul class="mt-2 flex flex-col gap-2">
        <li v-for="t in builtin" :key="t.id" class="rounded-md bg-surface-muted p-3 flex items-start gap-3">
          <div class="flex-1 min-w-0">
            <p class="font-semibold text-sm">{{ t.name }}</p>
            <p class="hint text-xs">{{ t.hint }}</p>
          </div>
          <button class="btn btn-ghost btn-sm shrink-0" :disabled="custom.length >= 10" @click="startNew(t)"><Copy />Salin & ubah</button>
        </li>
      </ul>
    </details>
  </section>
</template>
