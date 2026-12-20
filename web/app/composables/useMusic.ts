/** Pustaka backsound workspace (dibagi antara editor clip dan Pengaturan). */
export function useMusic() {
  const { api } = useApi()
  const tracks = useState<any[]>('music-tracks', () => [])
  const loaded = useState('music-loaded', () => false)
  const uploading = ref(false)

  async function load(force = false) {
    if (loaded.value && !force) return
    tracks.value = (await api<any>('/music')).data
    loaded.value = true
  }

  async function upload(file: File) {
    const fd = new FormData()
    fd.append('file', file)
    uploading.value = true
    try {
      const t = (await api<any>('/music', { method: 'POST', body: fd })).data
      tracks.value = [t, ...tracks.value]
      return t
    } finally { uploading.value = false }
  }

  async function remove(id: string) {
    await api(`/music/${id}`, { method: 'DELETE' })
    tracks.value = tracks.value.filter(t => t.id !== id)
  }

  return { tracks, load, upload, remove, uploading }
}
