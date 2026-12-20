<script setup lang="ts">
import { Play, Trash2, Check, Layers } from 'lucide-vue-next'
const props = defineProps<{ clip: any; deleting?: boolean; selectable?: boolean; order?: number }>()
const emit = defineEmits<{ delete: [clip: any]; select: [clip: any] }>()
const published = computed(() => props.clip.publications?.some((p: any) => p.status === 'published'))
const selected = computed(() => !!props.order)
const rendering = computed(() => ['queued', 'rendering'].includes(props.clip.render_status))
const NuxtLink = resolveComponent('NuxtLink')
function onClick() {
  if (props.selectable) emit('select', props.clip)
}
</script>

<template>
  <!-- mode pilih: tombol (tidak membuka editor); mode biasa: tautan ke editor -->
  <component :is="selectable ? 'button' : NuxtLink" :to="selectable ? undefined : `/app/clips/${clip.id}`"
    :type="selectable ? 'button' : undefined" :aria-pressed="selectable ? selected : undefined"
    class="group card overflow-hidden flex flex-col text-left hover:border-line-strong focus-visible:border-accent transition-colors"
    :class="selectable && selected ? '!border-accent ring-2 ring-accent/40' : ''" @click="onClick">
    <div class="relative aspect-[9/16] bg-canvas overflow-hidden">
      <img v-if="clip.thumbnail_url" :src="clip.thumbnail_url" alt="" class="size-full object-cover" loading="lazy"
        :class="selectable && !selected ? 'opacity-70' : ''">
      <div v-else-if="rendering" class="absolute inset-0 grid place-items-center px-3 cc-shimmer">
        <RenderProgress size="sm" :progress="clip.render_status === 'rendering' ? clip.render_progress : null" label="Merender preview" />
      </div>
      <div v-else class="absolute inset-0 grid place-items-center text-xs text-muted px-4 text-center">Preview dibuat saat dibuka</div>
      <span v-if="rendering && clip.thumbnail_url" class="absolute left-2 bottom-2 chip !bg-ink-950/80 !border-transparent text-[11px] flex items-center gap-1.5">
        <span class="size-2 rounded-full bg-accent animate-pulse" />Merender{{ clip.render_status === 'rendering' && clip.render_progress ? ` ${clip.render_progress}%` : '…' }}</span>
      <span class="absolute right-2 bottom-2 mono text-xs px-1.5 rounded-sm bg-ink-950/80 text-ink-100">{{ timecode(clip.duration_ms) }}</span>

      <template v-if="selectable">
        <span class="absolute left-2 top-2 size-8 rounded-full grid place-items-center text-sm font-bold border-2 transition-colors"
          :class="selected ? 'bg-accent text-accent-fg border-accent' : 'bg-ink-950/60 border-white/70 text-transparent'">
          <span v-if="selected" class="mono">{{ order }}</span><Check v-else class="size-4" /></span>
      </template>
      <template v-else>
        <span v-if="published" class="absolute left-2 top-2 chip !bg-ink-950/80 !border-transparent text-mint-400">Tayang</span>
        <button v-else type="button" :disabled="deleting" aria-label="Hapus clip" title="Hapus clip"
          class="absolute right-2 top-2 z-10 size-8 rounded-md bg-ink-950/80 text-ink-100 grid place-items-center
                 opacity-0 group-hover:opacity-100 focus-visible:opacity-100 hover:text-danger transition-opacity disabled:opacity-50"
          @click.prevent.stop="$emit('delete', clip)"><Trash2 class="size-4" /></button>
        <span class="absolute inset-0 grid place-items-center opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100 transition-opacity bg-ink-950/30">
          <span class="size-11 rounded-full bg-accent text-accent-fg grid place-items-center"><Play class="size-5 translate-x-px" /></span>
        </span>
      </template>
    </div>
    <div class="p-3 flex flex-col gap-2">
      <span v-if="clip.merged" class="chip self-start inline-flex items-center gap-1"><Layers class="size-3" />Gabungan</span>
      <span v-if="clip.output && clip.output.preset !== 'youtube_shorts'" class="chip self-start">{{ clip.output.platform === 'Custom' ? clip.output.name : `${clip.output.platform} ${clip.output.name}` }}</span>
      <span v-else-if="clip.manual" class="chip self-start">Manual</span>
      <ScoreBadge v-else :score="clip.viral_score" class="self-start" />
      <p class="text-[13px] leading-[18px] font-semibold line-clamp-2">“{{ clip.title || clip.hook }}”</p>
      <p v-if="clip.merged" class="mono text-xs text-muted">{{ clip.segments.length }} potongan</p>
      <p v-else class="mono text-xs text-muted">{{ timecode(clip.start_ms) }} → {{ timecode(clip.end_ms) }}</p>
    </div>
  </component>
</template>

<style scoped>
.cc-shimmer { background: linear-gradient(110deg, transparent 30%, rgb(255 255 255 / .05) 50%, transparent 70%) 0 0 / 250% 100%; animation: cc-shimmer 1.8s linear infinite; }
@keyframes cc-shimmer { to { background-position: -250% 0; } }
@media (prefers-reduced-motion: reduce) { .cc-shimmer { animation: none; } }
</style>
