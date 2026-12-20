<script setup lang="ts">
useHead({ title: 'Daftar · Quicklip' })
const { register } = useSession()
const name = ref(''), email = ref(''), password = ref(''), error = ref(''), busy = ref(false)
async function submit() {
  busy.value = true; error.value = ''
  try { await register(name.value, email.value, password.value); await navigateTo('/app') }
  catch (e: any) { error.value = e.message }
  finally { busy.value = false }
}
</script>

<template>
  <AuthCard title="Buat akun Quicklip" subtitle="Gratis 30 menit proses per bulan, tanpa kartu kredit.">
    <form class="flex flex-col gap-4" @submit.prevent="submit">
      <label class="field"><span class="label">Nama</span><input v-model="name" class="input" autocomplete="name" required></label>
      <label class="field"><span class="label">Email</span><input v-model="email" class="input" type="email" autocomplete="email" required></label>
      <label class="field"><span class="label">Password</span><PasswordInput v-model="password" minlength="8" autocomplete="new-password" required /><span class="hint">Minimal 8 karakter, berisi huruf dan angka.</span></label>
      <p v-if="error" class="hint hint-error" role="alert">{{ error }}</p>
      <button class="btn btn-primary btn-lg" :disabled="busy">{{ busy ? 'Membuat akun…' : 'Daftar' }}</button>
      <p class="hint text-center">Sudah punya akun? <NuxtLink to="/login" class="text-accent-text font-semibold">Masuk</NuxtLink></p>
    </form>
  </AuthCard>
</template>
