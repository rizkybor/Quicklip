<script setup lang="ts">
import { Film } from 'lucide-vue-next'
defineProps<{ title: string; subtitle: string }>()
</script>

<template>
  <div class="min-h-dvh grid place-items-center p-6">
    <div class="w-full max-w-[400px] flex flex-col gap-6">
      <NuxtLink to="/" class="flex items-center gap-2 self-center">
        <span class="size-8 rounded-md bg-accent text-accent-fg grid place-items-center"><Film class="size-4" /></span>
        <span class="font-extrabold tracking-tight text-xl">Quicklip</span>
      </NuxtLink>
      <div class="card p-6 flex flex-col gap-5">
        <div><h1 class="text-xl font-bold leading-7">{{ title }}</h1><p class="hint mt-1">{{ subtitle }}</p></div>
        <slot />
      </div>
    </div>
  </div>
</template>
