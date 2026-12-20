import type { FetchOptions } from 'ofetch'

export class ApiError extends Error {
  constructor(public status: number, message: string, public data: any) {
    super(message)
  }
}

/** Client API Laravel: Bearer token dari cookie, error jadi ApiError dengan pesan Bahasa Indonesia. */
export function useApi() {
  const config = useRuntimeConfig()
  const token = useCookie<string | null>('ql_token', { sameSite: 'lax', secure: !import.meta.dev, maxAge: 60 * 60 * 24 * 30 })

  async function api<T = any>(path: string, opts: FetchOptions<'json'> & { method?: any } = {}): Promise<T> {
    try {
      return await $fetch<T>(path, {
        baseURL: config.public.apiBase,
        ...opts,
        headers: {
          Accept: 'application/json',
          ...(token.value ? { Authorization: `Bearer ${token.value}` } : {}),
          ...(opts.headers as Record<string, string> | undefined),
        },
      } as any)
    } catch (e: any) {
      const status = e?.response?.status ?? 0
      const data = e?.data ?? {}
      if (status === 401 && import.meta.client) {
        token.value = null
        if (!location.pathname.startsWith('/login')) navigateTo('/login')
      }
      const first = data?.errors ? (Object.values(data.errors)[0] as string[])[0] : null
      throw new ApiError(status, first || data?.message || (status ? `Permintaan gagal (${status}).` : 'Tidak bisa terhubung ke server.'), data)
    }
  }

  return { api, token }
}
