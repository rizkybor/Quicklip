<script setup lang="ts">
import { Play, Trash2 } from 'lucide-vue-next'
const props = defineProps<{ clip: any; deleting?: boolean }>()
defineEmits<{ delete: [clip: any] }>()
const published = computed(() => props.clip.publications?.some((p: any) => p.status === 'published'))
</script>

<template>
  <NuxtLink :to="`/app/clips/${clip.id}`"
    class="group card overflow-hidden flex flex-col hover:border-line-strong focus-visible:border-accent transition-colors">
    <div class="relative aspect-[9/16] bg-canvas overflow-hidden">
      <img v-if="clip.thumbnail_url" :src="clip.thumbnail_url" alt="" class="size-full object-cover" loading="lazy">
      <div v-else class="absolute inset-0 grid place-items-center text-xs text-muted px-4 text-center">
        {{ clip.render_status === 'rendering' || clip.render_status === 'queued' ? 'Merender preview…' : 'Preview dibuat saat dibuka' }}
      </div>
      <span class="absolute right-2 bottom-2 mono text-xs px-1.5 rounded-sm bg-ink-950/80 text-ink-100">{{ timecode(clip.duration_ms) }}</span>
      <span v-if="published" class="absolute left-2 top-2 chip !bg-ink-950/80 !border-transparent text-mint-400">Tayang</span>
      <button v-else type="button" :disabled="deleting" aria-label="Hapus clip" title="Hapus clip"
        class="absolute right-2 top-2 z-10 size-8 rounded-md bg-ink-950/80 text-ink-100 grid place-items-center
               opacity-0 group-hover:opacity-100 focus-visible:opacity-100 hover:text-danger transition-opacity disabled:opacity-50"
        @click.prevent.stop="$emit('delete', clip)"><Trash2 class="size-4" /></button>
      <span class="absolute inset-0 grid place-items-center opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100 transition-opacity bg-ink-950/30">
        <span class="size-11 rounded-full bg-accent text-accent-fg grid place-items-center"><Play class="size-5 translate-x-px" /></span>
      </span>
    </div>
    <div class="p-3 flex flex-col gap-2">
      <span v-if="clip.manual" class="chip self-start">Manual</span>
      <ScoreBadge v-else :score="clip.viral_score" class="self-start" />
      <p class="text-[13px] leading-[18px] font-semibold line-clamp-2">“{{ clip.hook }}”</p>
      <p class="mono text-xs text-muted">{{ timecode(clip.start_ms) }} → {{ timecode(clip.end_ms) }}</p>
    </div>
  </NuxtLink>
</template>
