export interface Plan {
  id: string; code: string; name: string; price_idr: number; monthly_credits: number
  max_video_minutes: number; max_channels: number; features: Record<string, any>
}
export interface Workspace {
  id: string; name: string; role: string; credit_balance: number; plan: Plan
  custom_vocabulary: string[]; channels_count: number; subscription: any
}

/** State sesi global: user + workspace aktif (saldo kredit selalu terlihat di sidebar). */
export function useSession() {
  const user = useState<{ id: string; name: string; email: string } | null>('user', () => null)
  const workspace = useState<Workspace | null>('workspace', () => null)
  const { api, token } = useApi()

  async function load() {
    const me = await api<any>('/me')
    user.value = me.user
    workspace.value = me.workspace
  }

  async function refreshWorkspace() {
    workspace.value = (await api<any>('/workspace')).data
  }

  async function login(email: string, password: string) {
    const res = await api<any>('/auth/login', { method: 'POST', body: { email, password } })
    token.value = res.token
    await load()
  }

  async function register(name: string, email: string, password: string) {
    const res = await api<any>('/auth/register', { method: 'POST', body: { name, email, password } })
    token.value = res.token
    await load()
  }

  async function logout() {
    try { await api('/auth/logout', { method: 'POST' }) } catch {}
    token.value = null
    user.value = null
    workspace.value = null
    await navigateTo('/login')
  }

  return { user, workspace, token, load, refreshWorkspace, login, register, logout }
}
