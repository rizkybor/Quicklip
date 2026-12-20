<script setup lang="ts">
import { Film, LayoutGrid, Send, Settings, LogOut } from 'lucide-vue-next'
const { user, workspace, logout } = useSession()
const route = useRoute()
const nav = [
  { to: '/app', label: 'Video', icon: LayoutGrid, exact: true },
  { to: '/app/publications', label: 'Publikasi', icon: Send },
  { to: '/app/settings', label: 'Pengaturan', icon: Settings },
]
const isActive = (n: any) => (n.exact ? route.path === n.to || route.path.startsWith('/app/videos') || route.path.startsWith('/app/clips') : route.path.startsWith(n.to))
</script>

<template>
  <div class="min-h-dvh flex">
    <aside class="w-[248px] shrink-0 border-r border-line bg-surface-muted flex flex-col gap-6 p-4 sticky top-0 h-dvh">
      <NuxtLink to="/app" class="flex items-center gap-2 px-2 pt-1">
        <span class="size-7 rounded-md bg-accent text-accent-fg grid place-items-center"><Film class="size-4" /></span>
        <span class="font-extrabold tracking-tight text-lg">Quicklip</span>
      </NuxtLink>
      <nav class="flex flex-col gap-1" aria-label="Navigasi utama">
        <NuxtLink v-for="n in nav" :key="n.to" :to="n.to"
          class="flex items-center gap-3 h-9 px-3 rounded-md text-sm font-medium transition-colors"
          :class="isActive(n) ? 'bg-soft text-fg' : 'text-muted hover:text-fg hover:bg-soft'">
          <component :is="n.icon" class="size-4" />{{ n.label }}
        </NuxtLink>
      </nav>
      <div class="mt-auto flex flex-col gap-3">
        <CreditMeter />
        <div class="flex items-center gap-2 px-1">
          <div class="min-w-0 flex-1">
            <p class="text-[13px] font-semibold truncate">{{ user?.name }}</p>
            <p class="text-xs text-muted truncate">{{ workspace?.name }} · {{ workspace?.plan.name }}</p>
          </div>
          <button class="btn btn-ghost btn-sm !px-2" aria-label="Keluar" title="Keluar" @click="logout"><LogOut /></button>
        </div>
      </div>
    </aside>
    <main class="flex-1 min-w-0">
      <slot />
    </main>
  </div>
</template>
