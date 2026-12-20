<script setup lang="ts">
import { X } from 'lucide-vue-next'
const { toasts, dismiss } = useToast()
</script>

<template>
  <div class="fixed right-4 bottom-4 z-50 flex flex-col gap-2 w-[360px] max-w-[calc(100vw-2rem)]">
    <div v-for="t in toasts" :key="t.id" :role="t.tone === 'error' ? 'alert' : 'status'"
      class="card flex gap-3 items-start px-4 py-3" style="box-shadow: var(--shadow-overlay)">
      <span class="mt-[7px] size-2 rounded-full shrink-0"
        :style="{ background: t.tone === 'success' ? 'var(--success)' : t.tone === 'error' ? 'var(--danger)' : 'var(--info)' }" />
      <p class="flex-1 text-sm leading-5">{{ t.title }}<small v-if="t.detail" class="block text-[13px] text-muted">{{ t.detail }}</small></p>
      <button class="text-muted hover:text-fg" aria-label="Tutup" @click="dismiss(t.id)"><X class="size-4" /></button>
    </div>
  </div>
</template>
