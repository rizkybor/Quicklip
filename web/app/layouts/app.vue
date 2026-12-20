<script setup lang="ts">
import { LayoutGrid, Send, Settings, LogOut, Coins, UserRound, Info } from 'lucide-vue-next'
const { user, workspace, logout } = useSession()
const route = useRoute()
const nav = [
  { to: '/app', label: 'Video', icon: LayoutGrid, exact: true },
  { to: '/app/publications', label: 'Publikasi', icon: Send },
  { to: '/app/settings', label: 'Pengaturan', icon: Settings },
]
const isActive = (n: any) => (n.exact ? route.path === n.to || route.path.startsWith('/app/videos') || route.path.startsWith('/app/clips') : route.path.startsWith(n.to))
// Editor clip memakai layar penuh dengan bar sendiri; tab bar mobile disembunyikan di sana.
const immersive = computed(() => route.path.startsWith('/app/clips/'))
const initials = computed(() => (user.value?.name || '?').split(/\s+/).slice(0, 2).map(s => s[0]?.toUpperCase()).join(''))
const menuOpen = ref(false)
const aboutOpen = ref(false)
function openAbout() { menuOpen.value = false; aboutOpen.value = true }
watch(() => route.fullPath, () => { menuOpen.value = false })
</script>

<template>
  <div class="min-h-dvh lg:flex">
    <!-- ── Desktop: sidebar ── -->
    <aside class="hidden lg:flex w-[248px] shrink-0 border-r border-line bg-surface-muted flex-col gap-6 p-4 sticky top-0 h-dvh">
      <NuxtLink to="/app" class="px-2 pt-1" aria-label="Quicklip, ke dashboard"><AppLogo :size="32" /></NuxtLink>
      <nav class="flex flex-col gap-0.5" aria-label="Navigasi utama">
        <p class="eyebrow px-3 pb-1.5">Workspace</p>
        <NuxtLink v-for="n in nav" :key="n.to" :to="n.to"
          class="relative flex items-center gap-3 h-9 px-3 rounded-md text-sm font-medium transition-colors"
          :class="isActive(n) ? 'bg-soft text-fg' : 'text-muted hover:text-fg hover:bg-soft'">
          <span v-if="isActive(n)" class="absolute left-0 top-2 bottom-2 w-0.5 rounded-full bg-accent" aria-hidden="true" />
          <component :is="n.icon" class="size-4" />{{ n.label }}
        </NuxtLink>
      </nav>
      <div class="mt-auto flex flex-col gap-3">
        <CreditMeter />
        <div class="flex items-center gap-1">
          <NuxtLink to="/app/profile" class="flex items-center gap-2.5 min-w-0 flex-1 rounded-md p-1 hover:bg-soft transition-colors"
            :class="route.path === '/app/profile' ? 'bg-soft' : ''" title="Profil">
            <span class="size-8 rounded-full bg-ink-700 text-ink-100 grid place-items-center text-xs font-bold shrink-0">{{ initials }}</span>
            <span class="min-w-0 flex-1">
              <span class="block text-[13px] font-semibold truncate">{{ user?.name }}</span>
              <span class="block text-xs text-muted truncate">{{ workspace?.name }} · {{ workspace?.plan.name }}</span>
            </span>
          </NuxtLink>
          <button class="btn btn-ghost btn-sm !px-2" aria-label="Tentang Quicklip" title="Tentang Quicklip" @click="openAbout"><Info /></button>
          <button class="btn btn-ghost btn-sm !px-2" aria-label="Keluar" title="Keluar" @click="logout"><LogOut /></button>
        </div>
      </div>
    </aside>

    <!-- ── Mobile: app bar atas ── -->
    <header v-if="!immersive" class="lg:hidden sticky top-0 z-30 border-b border-line bg-[color-mix(in_oklab,var(--bg)_86%,transparent)] backdrop-blur-xl"
      style="padding-top: env(safe-area-inset-top)">
      <div class="h-14 px-4 flex items-center gap-3">
        <NuxtLink to="/app" class="mr-auto" aria-label="Quicklip, ke dashboard"><AppLogo :size="32" text-class="text-[17px]" /></NuxtLink>
        <NuxtLink to="/app/settings#billing" class="pill tap h-8 px-3 border border-line" aria-label="Sisa kredit">
          <Coins class="size-3.5 text-accent" /><span class="mono">{{ workspace?.credit_balance ?? 0 }}</span>
        </NuxtLink>
        <button class="size-9 rounded-full bg-ink-700 text-ink-100 grid place-items-center text-[13px] font-bold tap" :aria-expanded="menuOpen"
          aria-label="Menu akun" @click="menuOpen = !menuOpen">{{ initials }}</button>
      </div>
      <div v-if="menuOpen" class="absolute right-3 top-[calc(100%+6px)] w-64 card p-2 flex flex-col" style="box-shadow: var(--shadow-overlay)">
        <div class="px-3 py-2">
          <p class="text-sm font-semibold truncate">{{ user?.name }}</p>
          <p class="text-xs text-muted truncate">{{ workspace?.name }} · {{ workspace?.plan.name }}</p>
        </div>
        <div class="px-1 pb-2"><CreditMeter /></div>
        <NuxtLink to="/app/profile" class="btn btn-ghost justify-start"><UserRound />Profil</NuxtLink>
        <button class="btn btn-ghost justify-start" @click="openAbout"><Info />Tentang Quicklip</button>
        <button class="btn btn-ghost justify-start" @click="logout"><LogOut />Keluar</button>
      </div>
    </header>

    <main class="flex-1 min-w-0">
      <slot />
    </main>

    <!-- ── Mobile: tab bar bawah ── -->
    <nav v-if="!immersive" class="lg:hidden fixed inset-x-0 bottom-0 z-30 border-t border-line bg-[color-mix(in_oklab,var(--surface-muted)_90%,transparent)] backdrop-blur-xl"
      style="padding-bottom: env(safe-area-inset-bottom)" aria-label="Navigasi utama">
      <div class="h-16 grid grid-cols-3">
        <NuxtLink v-for="n in nav" :key="n.to" :to="n.to" class="tap flex flex-col items-center justify-center gap-1 text-[11px] font-semibold"
          :class="isActive(n) ? 'text-fg' : 'text-muted'">
          <span class="h-7 w-14 rounded-full grid place-items-center transition-colors" :class="isActive(n) ? 'bg-accent-soft text-accent' : ''">
            <component :is="n.icon" class="size-[20px]" /></span>
          {{ n.label }}
        </NuxtLink>
      </div>
    </nav>
    <AboutModal v-if="aboutOpen" @close="aboutOpen = false" />
  </div>
</template>
