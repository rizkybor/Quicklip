export function timecode(ms: number, withMs = false) {
  const t = Math.max(0, Math.round(ms))
  const h = Math.floor(t / 3600000), m = Math.floor((t % 3600000) / 60000), s = Math.floor((t % 60000) / 1000)
  const base = (h ? `${h}:${String(m).padStart(2, '0')}` : `${m}`) + `:${String(s).padStart(2, '0')}`
  return withMs ? `${base}.${String(t % 1000).padStart(3, '0').slice(0, 1)}` : base
}

export function duration(sec?: number | null) {
  if (!sec) return '–'
  const m = Math.floor(sec / 60), s = sec % 60
  return m >= 60 ? `${Math.floor(m / 60)} j ${m % 60} mnt` : m ? `${m} mnt ${s} dtk` : `${s} dtk`
}

export function rupiah(n: number) {
  return n === 0 ? 'Rp0' : 'Rp' + n.toLocaleString('id-ID')
}

export function bytes(n: number) {
  if (n < 1024 ** 2) return `${(n / 1024).toFixed(0)} KB`
  if (n < 1024 ** 3) return `${(n / 1024 ** 2).toFixed(1).replace('.', ',')} MB`
  return `${(n / 1024 ** 3).toFixed(2).replace('.', ',')} GB`
}

export function relative(iso?: string | null) {
  if (!iso) return ''
  const diff = (Date.now() - new Date(iso).getTime()) / 1000
  if (diff < 60) return 'baru saja'
  if (diff < 3600) return `${Math.floor(diff / 60)} menit lalu`
  if (diff < 86400) return `${Math.floor(diff / 3600)} jam lalu`
  return new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
}

export const STEP_LABELS: Record<string, string> = {
  ingest: 'Ingest', transcribe: 'Transkrip', analyze: 'Analisis', refine: 'Refine', render_preview: 'Preview',
}

export const TEMPLATE_LABELS: Record<string, string> = {
  bold_pop: 'Bold Pop', clean: 'Clean', karaoke: 'Karaoke', highlight: 'Highlight', minimal: 'Minimal',
}
