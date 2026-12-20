export default defineNuxtRouteMiddleware(async () => {
  const { token, user, load } = useSession()
  if (!token.value) return navigateTo('/login')
  if (!user.value) {
    try { await load() } catch { return navigateTo('/login') }
  }
})
