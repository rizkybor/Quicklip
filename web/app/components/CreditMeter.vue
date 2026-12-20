<script setup lang="ts">
const { workspace } = useSession()
const balance = computed(() => workspace.value?.credit_balance ?? 0)
const monthly = computed(() => workspace.value?.plan.monthly_credits ?? 1)
const pct = computed(() => Math.min(100, (balance.value / monthly.value) * 100))
const state = computed(() => (balance.value <= 0 ? 'empty' : pct.value < 20 ? 'low' : 'ok'))
</script>

<template>
  <NuxtLink to="/app/settings#billing" class="block rounded-md border p-3 bg-surface-muted border-line hover:border-line-strong transition-colors">
    <div class="flex justify-between text-xs leading-4 text-muted">
      <span>{{ state === 'empty' ? 'Kredit habis' : state === 'low' ? 'Kredit menipis' : 'Kredit' }}</span>
      <b class="mono font-semibold text-fg">{{ balance }} / {{ monthly }} mnt</b>
    </div>
    <div class="mt-1.5 h-1.5 rounded-full bg-line-strong overflow-hidden">
      <span class="block h-full rounded-full" :style="{ width: `${Math.max(2, pct)}%`, background: state === 'ok' ? 'var(--accent)' : state === 'low' ? 'var(--warning)' : 'var(--danger)' }" />
    </div>
  </NuxtLink>
</template>
