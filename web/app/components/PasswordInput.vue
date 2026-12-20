<script setup lang="ts">
import { Eye, EyeOff } from 'lucide-vue-next'
/** Input password dengan tombol mata untuk menampilkan/menyembunyikan isi. Atribut lain diteruskan ke <input>. */
defineOptions({ inheritAttrs: false })
const model = defineModel<string>({ default: '' })
const visible = ref(false)
</script>

<template>
  <span class="relative block">
    <input v-model="model" v-bind="$attrs" :type="visible ? 'text' : 'password'" class="input w-full pr-11" spellcheck="false" autocapitalize="off">
    <button type="button" class="absolute inset-y-0 right-0 w-11 grid place-items-center text-muted hover:text-[var(--text)] rounded-r-[inherit]"
      :aria-label="visible ? 'Sembunyikan password' : 'Lihat password'" :aria-pressed="visible" :title="visible ? 'Sembunyikan' : 'Lihat'"
      @click="visible = !visible">
      <EyeOff v-if="visible" class="size-[18px]" /><Eye v-else class="size-[18px]" />
    </button>
  </span>
</template>
