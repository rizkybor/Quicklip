<script setup lang="ts">
import { ChevronDown } from 'lucide-vue-next'
// Grup properti di sidebar editor (accordion). Status buka/tutup diingat per grup di browser.
const props = defineProps<{ id: string; title: string; icon?: any; summary?: string; defaultOpen?: boolean; badge?: string }>()
const KEY = 'ql-editor-sections'
const open = ref(!!props.defaultOpen)
onMounted(() => {
  try {
    const saved = JSON.parse(localStorage.getItem(KEY) || '{}')
    if (props.id in saved) open.value = !!saved[props.id]
  } catch { /* abaikan state rusak */ }
})
function toggle() {
  open.value = !open.value
  try {
    const saved = JSON.parse(localStorage.getItem(KEY) || '{}')
    localStorage.setItem(KEY, JSON.stringify({ ...saved, [props.id]: open.value }))
  } catch { /* storage penuh/nonaktif */ }
}
/** Dibuka dari luar, mis. saat proses dubbing selesai. */
defineExpose({ open: () => { if (!open.value) toggle() } })
</script>

<template>
  <section class="border-b border-line" :aria-labelledby="`sec-${id}`">
    <h2 :id="`sec-${id}`">
      <button type="button" class="w-full flex items-center gap-3 px-4 h-14 text-left hover:bg-soft transition-colors"
        :aria-expanded="open" :aria-controls="`sec-${id}-body`" @click="toggle">
        <span class="size-8 shrink-0 rounded-md grid place-items-center border transition-colors"
          :class="open ? 'border-accent/50 bg-accent-soft text-accent' : 'border-line text-muted'">
          <component :is="icon" v-if="icon" class="size-4" />
        </span>
        <span class="flex-1 min-w-0">
          <span class="flex items-center gap-2 text-[14px] font-semibold leading-5">{{ title }}
            <span v-if="badge" class="text-[10px] font-bold uppercase tracking-wide px-1.5 rounded bg-accent text-accent-fg">{{ badge }}</span></span>
          <span v-if="summary" class="block hint text-xs truncate">{{ summary }}</span>
        </span>
        <ChevronDown class="size-4 shrink-0 text-muted transition-transform duration-200" :class="open ? 'rotate-180' : ''" />
      </button>
    </h2>
    <!-- grid-rows 0fr → 1fr: animasi tinggi tanpa mengukur konten -->
    <div :id="`sec-${id}-body`" class="grid transition-[grid-template-rows] duration-200 ease-out" :class="open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
      <div class="overflow-hidden" :inert="!open || undefined">
        <div class="px-4 pb-4 pt-1 flex flex-col gap-3">
          <slot />
        </div>
      </div>
    </div>
  </section>
</template>
