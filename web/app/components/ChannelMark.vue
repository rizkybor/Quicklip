<script setup lang="ts">
// Pratinjau watermark channel di panggung 9:16. Posisi & ukuran sama dengan render worker
// (captions.mark_box): ukuran = % lebar video, margin 6%, atas 8%, bawah berhenti di 80% (UI Shorts).
const props = defineProps<{ text: string; styleOpts?: any; quicklipMark?: boolean; credit?: boolean }>()
const pos = computed(() => props.styleOpts?.position || 'top_right')
const css = computed(() => {
  const s = props.styleOpts || {}
  const shiftTop = (pos.value === 'top_right' && props.quicklipMark) || (pos.value === 'top_left' && props.credit)
  const top = shiftTop ? '12.5%' : '8%'
  const base: Record<string, string> = {
    fontSize: `calc(var(--stage-w) * ${(s.size ?? 4) / 100})`,
    opacity: String((s.opacity ?? 80) / 100),
  }
  const at: Record<string, Record<string, string>> = {
    top_left: { top, left: '6%' },
    top_right: { top, right: '6%' },
    center: { top: '50%', left: '50%', transform: 'translate(-50%, -50%)' },
    bottom_left: { bottom: '20%', left: '6%' },
    bottom_right: { bottom: '20%', right: '6%' },
  }
  return { ...base, ...at[pos.value] }
})
</script>

<template>
  <span class="absolute font-extrabold text-white whitespace-nowrap pointer-events-none leading-none"
    style="font-family: 'Plus Jakarta Sans', sans-serif; -webkit-text-stroke: 0.5px rgba(0,0,0,.55)" :style="css">{{ text }}</span>
</template>
