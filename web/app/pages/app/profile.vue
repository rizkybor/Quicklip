<script setup lang="ts">
import { User, KeyRound, MonitorSmartphone, Building2, LogOut, Check } from 'lucide-vue-next'
definePageMeta({ layout: 'app', middleware: 'auth' })
useHead({ title: 'Profil · Quicklip' })
const { api } = useApi()
const toast = useToast()
const { user, logout } = useSession()

const data = ref<any>(null)
const form = reactive({ name: '', email: '', current_password: '' })
const pw = reactive({ current_password: '', password: '', password_confirmation: '' })
const errors = ref<Record<string, string>>({})
const busy = ref('')

async function load() {
  data.value = await api<any>('/profile')
  form.name = data.value.user.name
  form.email = data.value.user.email
  form.current_password = ''
}
onMounted(() => load().catch((e: any) => toast.error('Profil tidak bisa dimuat', e.message)))

const initials = computed(() => (form.name || '?').split(/\s+/).slice(0, 2).map(s => s[0]?.toUpperCase()).join(''))
const emailChanged = computed(() => !!data.value && form.email.trim().toLowerCase() !== data.value.user.email.toLowerCase())
const profileDirty = computed(() => !!data.value && (form.name.trim() !== data.value.user.name || emailChanged.value))
const joined = computed(() => data.value ? new Date(data.value.user.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : '')

const rules = computed(() => [
  { ok: pw.password.length >= 8, label: 'Minimal 8 karakter' },
  { ok: /[a-z]/i.test(pw.password) && /\d/.test(pw.password), label: 'Ada huruf dan angka' },
  { ok: !!pw.password && pw.password === pw.password_confirmation, label: 'Konfirmasi sama' },
])

function fieldErrors(e: any) {
  const errs = e?.data?.errors ?? e?.errors
  errors.value = errs ? Object.fromEntries(Object.entries(errs).map(([k, v]: any) => [k, v[0]])) : {}
}

async function saveProfile() {
  busy.value = 'profile'; errors.value = {}
  try {
    const body: any = { name: form.name.trim() }
    if (emailChanged.value) Object.assign(body, { email: form.email.trim(), current_password: form.current_password })
    data.value = await api<any>('/profile', { method: 'PATCH', body })
    user.value = { ...user.value!, name: data.value.user.name, email: data.value.user.email }
    form.current_password = ''
    toast.success('Profil disimpan')
  } catch (e: any) { fieldErrors(e); toast.error('Gagal menyimpan profil', e.message) }
  finally { busy.value = '' }
}

async function savePassword() {
  busy.value = 'password'; errors.value = {}
  try {
    data.value = await api<any>('/profile/password', { method: 'PUT', body: { ...pw } })
    Object.assign(pw, { current_password: '', password: '', password_confirmation: '' })
    toast.success('Password diganti', 'Perangkat lain sudah dikeluarkan.')
  } catch (e: any) { fieldErrors(e); toast.error('Gagal mengganti password', e.message) }
  finally { busy.value = '' }
}

async function revoke(s: any) {
  if (!confirm(`Keluarkan sesi "${device(s.device)}"?`)) return
  try { await api(`/profile/sessions/${s.id}`, { method: 'DELETE' }); await load(); toast.success('Sesi dikeluarkan') }
  catch (e: any) { toast.error('Gagal', e.message) }
}
async function revokeOthers() {
  if (!confirm('Keluar dari semua perangkat lain? Perangkat ini tetap masuk.')) return
  try { await api('/profile/sessions', { method: 'DELETE' }); await load(); toast.success('Semua perangkat lain dikeluarkan') }
  catch (e: any) { toast.error('Gagal', e.message) }
}

/** Nama perangkat ringkas dari user agent: "Chrome · macOS". */
function device(ua: string) {
  if (!ua || ua === 'web') return 'Perangkat tidak dikenal'
  const b = /Edg\//.test(ua) ? 'Edge' : /OPR\//.test(ua) ? 'Opera' : /Firefox\//.test(ua) ? 'Firefox' : /Chrome\//.test(ua) ? 'Chrome'
    : /Safari\//.test(ua) ? 'Safari' : /curl|python|okhttp/i.test(ua) ? 'Aplikasi/skrip' : 'Browser'
  const os = /iPhone|iPad/.test(ua) ? 'iOS' : /Android/.test(ua) ? 'Android' : /Mac OS X|Macintosh/.test(ua) ? 'macOS'
    : /Windows/.test(ua) ? 'Windows' : /Linux/.test(ua) ? 'Linux' : ''
  return [b, os].filter(Boolean).join(' · ')
}
const roleLabel: Record<string, string> = { owner: 'Pemilik', admin: 'Admin', editor: 'Editor', viewer: 'Peninjau' }
</script>

<template>
  <div class="app-page flex flex-col gap-6 lg:gap-8 max-w-[880px]">
    <header class="flex items-center gap-4">
      <span class="size-14 lg:size-16 rounded-full bg-accent text-accent-fg grid place-items-center text-xl font-extrabold shrink-0" aria-hidden="true">{{ initials }}</span>
      <div class="min-w-0">
        <h1 class="page-title truncate">{{ data?.user.name ?? 'Profil' }}</h1>
        <p class="page-sub truncate">{{ data?.user.email }}<span v-if="joined"> · bergabung {{ joined }}</span></p>
      </div>
    </header>

    <div v-if="!data" class="card p-6 hint" role="status">Memuat profil…</div>
    <template v-else>
      <section class="card p-4 lg:p-5 flex flex-col gap-4" aria-labelledby="h-data">
        <h2 id="h-data" class="flex items-center gap-2 font-semibold"><User class="size-4 text-muted" />Data diri</h2>
        <form class="grid sm:grid-cols-2 gap-3" @submit.prevent="saveProfile">
          <label class="field"><span class="label">Nama</span>
            <input v-model="form.name" class="input" maxlength="100" required autocomplete="name">
            <span v-if="errors.name" class="hint hint-error text-xs">{{ errors.name }}</span></label>
          <label class="field"><span class="label">Email</span>
            <input v-model="form.email" type="email" class="input" maxlength="191" required autocomplete="email">
            <span v-if="errors.email" class="hint hint-error text-xs">{{ errors.email }}</span></label>
          <label v-if="emailChanged" class="field sm:col-span-2"><span class="label">Password saat ini (wajib untuk mengganti email)</span>
            <PasswordInput v-model="form.current_password" required autocomplete="current-password" />
            <span v-if="errors.current_password" class="hint hint-error text-xs">{{ errors.current_password }}</span></label>
          <div class="sm:col-span-2"><button class="btn btn-primary" :disabled="!profileDirty || busy === 'profile'">
            {{ busy === 'profile' ? 'Menyimpan…' : 'Simpan profil' }}</button></div>
        </form>
      </section>

      <section class="card p-4 lg:p-5 flex flex-col gap-4" aria-labelledby="h-pw">
        <div><h2 id="h-pw" class="flex items-center gap-2 font-semibold"><KeyRound class="size-4 text-muted" />Password</h2>
          <p class="hint text-xs mt-1">Setelah diganti, semua perangkat lain otomatis keluar.</p></div>
        <form class="grid sm:grid-cols-3 gap-3" @submit.prevent="savePassword">
          <label class="field"><span class="label">Password saat ini</span>
            <PasswordInput v-model="pw.current_password" required autocomplete="current-password" />
            <span v-if="errors.current_password && !emailChanged" class="hint hint-error text-xs">{{ errors.current_password }}</span></label>
          <label class="field"><span class="label">Password baru</span>
            <PasswordInput v-model="pw.password" required minlength="8" autocomplete="new-password" />
            <span v-if="errors.password" class="hint hint-error text-xs">{{ errors.password }}</span></label>
          <label class="field"><span class="label">Ulangi password baru</span>
            <PasswordInput v-model="pw.password_confirmation" required autocomplete="new-password" /></label>
          <ul class="sm:col-span-3 flex flex-wrap gap-x-4 gap-y-1 text-xs" aria-label="Syarat password">
            <li v-for="r in rules" :key="r.label" class="flex items-center gap-1" :class="r.ok ? 'text-success' : 'text-muted'">
              <Check class="size-3.5" :class="r.ok ? '' : 'opacity-30'" />{{ r.label }}</li>
          </ul>
          <div class="sm:col-span-3"><button class="btn" :disabled="!rules.every(r => r.ok) || !pw.current_password || busy === 'password'">
            {{ busy === 'password' ? 'Menyimpan…' : 'Ganti password' }}</button></div>
        </form>
      </section>

      <section class="card flex flex-col" aria-labelledby="h-sess">
        <div class="p-4 lg:p-5 flex items-start justify-between gap-3 border-b border-line">
          <div><h2 id="h-sess" class="flex items-center gap-2 font-semibold"><MonitorSmartphone class="size-4 text-muted" />Sesi login</h2>
            <p class="hint text-xs mt-1">Login berlaku 30 hari sejak masuk. Keluarkan perangkat yang tidak kamu kenali.</p></div>
          <button v-if="data.sessions.length > 1" class="btn btn-sm shrink-0" @click="revokeOthers">Keluar dari perangkat lain</button>
        </div>
        <ul class="divide-y divide-line max-h-[360px] overflow-y-auto overscroll-contain">
          <li v-for="s in data.sessions" :key="s.id" class="px-4 lg:px-5 py-3 flex items-center gap-3">
            <div class="min-w-0 flex-1">
              <p class="text-[14px] font-semibold flex items-center gap-2">{{ device(s.device) }}
                <span v-if="s.current" class="chip !border-accent text-[11px]">Perangkat ini</span></p>
              <p class="hint text-xs">Terakhir aktif {{ s.last_used_at ? relative(s.last_used_at) : relative(s.created_at) }} · masuk {{ relative(s.created_at) }}</p>
            </div>
            <button v-if="!s.current" class="btn btn-ghost btn-sm" @click="revoke(s)">Keluarkan</button>
          </li>
        </ul>
      </section>

      <section class="card p-4 lg:p-5 flex flex-col gap-3" aria-labelledby="h-ws">
        <h2 id="h-ws" class="flex items-center gap-2 font-semibold"><Building2 class="size-4 text-muted" />Workspace</h2>
        <ul class="flex flex-col gap-2">
          <li v-for="m in data.memberships" :key="m.id" class="flex items-center justify-between gap-3 text-[14px]">
            <span class="font-semibold truncate">{{ m.name }}</span>
            <span class="flex gap-2 shrink-0"><span class="chip">{{ roleLabel[m.role] ?? m.role }}</span><span class="chip">{{ m.plan }}</span></span>
          </li>
        </ul>
        <NuxtLink to="/app/settings" class="hint text-xs underline self-start">Atur workspace, plan &amp; channel di Pengaturan</NuxtLink>
      </section>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <NuxtLink to="/about" class="hint text-xs underline">Tentang Quicklip</NuxtLink>
        <button class="btn btn-ghost" @click="logout"><LogOut />Keluar dari perangkat ini</button>
      </div>
    </template>
  </div>
</template>
