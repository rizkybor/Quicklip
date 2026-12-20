export interface Toast { id: number; tone: 'success' | 'error' | 'info'; title: string; detail?: string }

export function useToast() {
  const toasts = useState<Toast[]>('toasts', () => [])
  function push(tone: Toast['tone'], title: string, detail?: string) {
    const id = Date.now() + Math.random()
    toasts.value.push({ id, tone, title, detail })
    // Error tetap tampil sampai ditutup; sukses/info hilang setelah 5 detik.
    if (tone !== 'error') setTimeout(() => dismiss(id), 5000)
  }
  function dismiss(id: number) {
    toasts.value = toasts.value.filter(t => t.id !== id)
  }
  return {
    toasts, dismiss,
    success: (t: string, d?: string) => push('success', t, d),
    error: (t: string, d?: string) => push('error', t, d),
    info: (t: string, d?: string) => push('info', t, d),
  }
}
