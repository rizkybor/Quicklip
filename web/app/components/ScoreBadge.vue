<script setup lang="ts">
const props = defineProps<{ score: number }>()
const tier = computed(() =>
  props.score >= 85 ? { label: 'Sangat kuat', dot: 'var(--accent)', border: 'var(--accent)' }
  : props.score >= 70 ? { label: 'Kuat', dot: 'var(--info)', border: 'var(--border)' }
  : props.score >= 40 ? { label: 'Cukup', dot: 'var(--warning)', border: 'var(--border)' }
  : { label: 'Lemah', dot: 'var(--text-muted)', border: 'var(--border)' })
</script>

<template>
  <span class="chip" :style="{ borderColor: tier.border }" :title="`Viral score ${score} dari 100`">
    <i class="size-2 rounded-full" :style="{ background: tier.dot }" />
    <b class="mono font-semibold">{{ score }}</b> {{ tier.label }}
  </span>
</template>
