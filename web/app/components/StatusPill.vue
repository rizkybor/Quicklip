<script setup lang="ts">
const props = defineProps<{ status: string }>()
const MAP: Record<string, { label: string; color: string; pulse?: boolean }> = {
  uploading: { label: 'Mengunggah', color: 'var(--info)', pulse: true },
  importing: { label: 'Mengimpor', color: 'var(--info)', pulse: true },
  uploaded: { label: 'Siap diproses', color: 'var(--warning)' },
  processing: { label: 'Diproses', color: 'var(--info)', pulse: true },
  ready: { label: 'Selesai', color: 'var(--success)' },
  failed: { label: 'Gagal', color: 'var(--danger)' },
  expired: { label: 'Sumber dihapus', color: 'var(--text-muted)' },
}
const s = computed(() => MAP[props.status] ?? { label: props.status, color: 'var(--text-muted)' })
</script>

<template>
  <span class="pill" :style="{ color: s.color }">
    <i class="size-1.5 rounded-full bg-current" :class="s.pulse ? 'animate-pulse' : ''" aria-hidden="true" />
    <span class="text-fg/90">{{ s.label }}</span>
  </span>
</template>
