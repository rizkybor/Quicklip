<script setup lang="ts">
useHead({ title: 'Masuk · Quicklip' })
const { login } = useSession()
const email = ref(''), password = ref(''), error = ref(''), busy = ref(false)
async function submit() {
  busy.value = true; error.value = ''
  try { await login(email.value, password.value); await navigateTo('/app') }
  catch (e: any) { error.value = e.message }
  finally { busy.value = false }
}
</script>

<template>
  <AuthCard title="Masuk ke Quicklip" subtitle="Lanjutkan memotong video jadi Shorts.">
    <form class="flex flex-col gap-4" @submit.prevent="submit">
      <label class="field"><span class="label">Email</span><input v-model="email" class="input" type="email" autocomplete="email" required></label>
      <label class="field"><span class="label">Password</span><input v-model="password" class="input" type="password" autocomplete="current-password" required></label>
      <p v-if="error" class="hint hint-error" role="alert">{{ error }}</p>
      <button class="btn btn-primary btn-lg" :disabled="busy">{{ busy ? 'Memeriksa…' : 'Masuk' }}</button>
      <p class="hint text-center">Belum punya akun? <NuxtLink to="/register" class="text-accent-text font-semibold">Daftar gratis</NuxtLink></p>
    </form>
  </AuthCard>
</template>
