<script setup lang="ts">
defineProps<{ job: any }>()
defineEmits<{ retry: [] }>()
</script>

<template>
  <ol class="flex gap-2 items-start" aria-label="Progress pipeline">
    <li v-for="s in job.steps" :key="s.name" class="flex-1 min-w-0 flex flex-col gap-1.5">
      <div class="h-1 rounded-full bg-line-strong overflow-hidden">
        <span class="block h-full transition-[width] duration-300"
          :style="{ width: (s.status === 'succeeded' || s.status === 'failed' ? 100 : s.progress) + '%',
                    background: s.status === 'succeeded' ? 'var(--success)' : s.status === 'failed' ? 'var(--danger)' : 'var(--info)' }" />
      </div>
      <span class="text-xs leading-4 font-semibold truncate"
        :class="s.status === 'running' ? 'text-fg' : s.status === 'failed' ? 'text-danger' : 'text-muted'">
        {{ STEP_LABELS[s.name] || s.name }}<template v-if="s.status === 'running'"> {{ s.progress }}%</template>
      </span>
    </li>
  </ol>
</template>
