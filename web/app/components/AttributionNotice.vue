<script setup lang="ts">
/**
 * Peringatan atribusi untuk video milik orang lain (impor YouTube/Vidio).
 * `off` = watermark sumber dimatikan → tampil sebagai peringatan yang lebih tegas.
 */
import { BadgeCheck, AlertTriangle } from 'lucide-vue-next'
withDefaults(defineProps<{ off?: boolean; compact?: boolean }>(), { off: false, compact: false })
</script>

<template>
  <div class="rounded-md border p-2.5 flex gap-2 text-xs leading-[18px]" role="note"
    :class="off ? 'border-warning bg-[color-mix(in_oklab,var(--warning)_10%,transparent)]' : 'border-line bg-surface-muted'">
    <AlertTriangle v-if="off" class="size-4 shrink-0 text-warning mt-px" aria-hidden="true" />
    <BadgeCheck v-else class="size-4 shrink-0 text-accent-text mt-px" aria-hidden="true" />
    <p>
      <b>Wajib cantumkan atribusi.</b>
      <template v-if="off"> Watermark sumber sedang dimatikan. Quicklip menyarankan tetap menampilkan nama pembuat asli di video.</template>
      <template v-else> Quicklip menyarankan nama pembuat asli dan link sumber selalu ditampilkan di video dan deskripsi.</template>
      <span v-if="!compact" class="text-muted"> Izin hak cipta dan penggunaan konten di luar itu sepenuhnya tanggung jawab pengguna, di luar tanggung jawab Quicklip.</span>
    </p>
  </div>
</template>
