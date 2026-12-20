/** Template deskripsi: bawaan + buatan workspace, dibagi antara editor, publish, dan Pengaturan. */
export function useDescriptionTemplates() {
  const { api } = useApi()
  const data = useState<{ builtin: any[]; custom: any[]; variables: Record<string, string> } | null>('desc-templates', () => null)

  async function load(force = false) {
    if (data.value && !force) return data.value
    data.value = (await api<any>('/description-templates')).data
    return data.value
  }

  async function saveCustom(templates: { id?: string; name: string; body: string }[]) {
    data.value = (await api<any>('/description-templates', { method: 'PUT', body: { templates } })).data
    return data.value
  }

  const all = computed(() => [
    ...(data.value?.custom ?? []).map(t => ({ ...t, custom: true })),
    ...(data.value?.builtin ?? []),
  ])

  return { data, all, load, saveCustom }
}

/**
 * Isi {variabel} di template. Baris yang memuat variabel kosong dibuang supaya tidak ada
 * sisa seperti "Topik: " atau "Subscribe  untuk…". Variabel yang tidak dikenal dibiarkan.
 */
export function fillTemplate(body: string, vars: Record<string, string>): string {
  const lines = body.split('\n').filter((line) => {
    const used = [...line.matchAll(/\{(\w+)\}/g)].map(m => m[1]!)
    return !used.some(k => k in vars && !String(vars[k] ?? '').trim())
  })
  return lines.join('\n')
    .replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]).trim() : m))
    .replace(/\n{3,}/g, '\n\n')
    .trim()
}

/** Variabel template dari clip, memakai judul & hashtag draf yang sedang diedit. */
export function templateVars(clip: any, title?: string, tagsText?: string): Record<string, string> {
  const base = { ...(clip?.template_vars ?? {}) }
  if (title?.trim()) base.judul = title.trim()
  if (tagsText !== undefined) {
    const tags = tagsText.split(/[\s,]+/).filter(Boolean).map(t => '#' + t.replace(/^#+/, ''))
    if (!tags.some(t => t.toLowerCase() === '#shorts')) tags.push('#Shorts')
    base.hashtag = tags.join(' ')
  }
  return base
}
