<script setup lang="ts">
import { ExternalLink } from 'lucide-vue-next'
definePageMeta({ layout: 'app', middleware: 'auth' })
useHead({ title: 'Publikasi · Quicklip' })
const { api } = useApi()
const toast = useToast()
const items = ref<any[]>([])
let timer: any
async function load() {
  items.value = (await api<any>('/publications')).data
  clearTimeout(timer)
  if (items.value.some(p => ['scheduled', 'uploading'].includes(p.status) && new Date(p.publish_at) <= new Date())) timer = setTimeout(load, 3000)
}
onMounted(load)
onBeforeUnmount(() => clearTimeout(timer))
async function cancel(p: any) {
  try { await api(`/publications/${p.id}`, { method: 'DELETE' }); toast.success('Jadwal dibatalkan'); load() }
  catch (e: any) { toast.error('Gagal', e.message) }
}
const statusLabel: Record<string, [string, string]> = {
  scheduled: ['Terjadwal', 'var(--info)'], uploading: ['Mengupload', 'var(--info)'], published: ['Tayang', 'var(--success)'],
  failed: ['Gagal', 'var(--danger)'], canceled: ['Dibatalkan', 'var(--text-muted)'],
}
</script>

<template>
  <div class="max-w-[1080px] mx-auto px-8 py-8 flex flex-col gap-6">
    <header><h1 class="text-[28px] leading-9 font-bold">Publikasi</h1><p class="hint">Status upload ke YouTube, diurutkan dari yang terbaru.</p></header>
    <div v-if="!items.length" class="card p-10 text-center"><p class="font-semibold">Belum ada yang dipublish</p><p class="hint mt-1">Buka clip, rapikan, lalu klik Publish.</p></div>
    <table v-else class="card w-full text-[13px]">
      <thead><tr class="text-left text-muted border-b border-line"><th class="p-3 font-medium">Judul</th><th class="p-3 font-medium">Channel</th><th class="p-3 font-medium">Tayang</th><th class="p-3 font-medium">Status</th><th /></tr></thead>
      <tbody>
        <tr v-for="p in items" :key="p.id" class="border-b border-line last:border-0">
          <td class="p-3"><NuxtLink :to="`/app/clips/${p.clip_id}`" class="font-semibold hover:underline">{{ p.title }}</NuxtLink></td>
          <td class="p-3 text-muted">{{ p.channel?.title }}</td>
          <td class="p-3 mono text-muted whitespace-nowrap">{{ new Date(p.publish_at).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) }}</td>
          <td class="p-3"><span class="chip"><i class="size-2 rounded-full" :style="{ background: statusLabel[p.status]?.[1] }" />{{ statusLabel[p.status]?.[0] || p.status }}</span>
            <p v-if="p.error" class="hint hint-error text-xs mt-1">{{ p.error }}</p></td>
          <td class="p-3 text-right whitespace-nowrap">
            <a v-if="p.youtube_url && !p.channel?.is_mock" :href="p.youtube_url" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"><ExternalLink />Buka</a>
            <span v-else-if="p.youtube_video_id" class="hint text-xs mono">{{ p.youtube_video_id }}</span>
            <button v-if="p.status === 'scheduled' && new Date(p.publish_at) > new Date()" class="btn btn-ghost btn-sm" @click="cancel(p)">Batalkan</button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
