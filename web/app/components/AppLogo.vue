<script setup lang="ts">
/** Logo Quicklip: huruf Q berisi tombol play, ekornya garis potong/timeline, di kotak Volt. */
withDefaults(defineProps<{ size?: number; wordmark?: boolean; textClass?: string }>(), { size: 32, wordmark: true, textClass: 'text-lg' })
</script>

<template>
  <span class="inline-flex items-center gap-2.5">
    <svg :width="size" :height="size" viewBox="0 0 64 64" class="shrink-0" :role="wordmark ? undefined : 'img'"
      :aria-hidden="wordmark ? 'true' : undefined" :aria-label="wordmark ? undefined : 'Quicklip'">
      <rect width="64" height="64" rx="16" fill="#C8F542" />
      <circle cx="29" cy="29" r="15" fill="none" stroke="#0B0E14" stroke-width="6" />
      <path d="M25 22.5v13L35.5 29z" fill="#0B0E14" />
      <path d="M29 44h21" stroke="#0B0E14" stroke-width="6" stroke-linecap="round" />
    </svg>
    <span v-if="wordmark" class="font-extrabold tracking-tight leading-none" :class="textClass">Quicklip</span>
  </span>
</template>
