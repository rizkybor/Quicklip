<script setup lang="ts">
defineProps<{ title: string; subtitle: string }>()
</script>

<template>
  <div class="min-h-dvh grid place-items-center p-6">
    <div class="w-full max-w-[400px] flex flex-col gap-6">
      <NuxtLink to="/" class="self-center" aria-label="Quicklip, ke beranda"><AppLogo :size="36" text-class="text-xl" /></NuxtLink>
      <div class="card p-6 flex flex-col gap-5">
        <div><h1 class="text-xl font-bold leading-7">{{ title }}</h1><p class="hint mt-1">{{ subtitle }}</p></div>
        <slot />
      </div>
    </div>
  </div>
</template>
