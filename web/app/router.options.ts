import type { RouterConfig } from '@nuxt/schema'

/**
 * Link dengan hash (mis. /app/settings#ai) baru menggulir setelah elemennya ter-render,
 * karena halaman app memuat datanya di sisi klien. Tanpa ini Vue Router memberi warning
 * dan halaman tetap di atas.
 */
export default <RouterConfig>{
  scrollBehavior(to, _from, saved) {
    if (saved) return saved
    if (!to.hash) return { top: 0 }
    return new Promise((resolve) => {
      let tries = 0
      const find = () => {
        const el = document.getElementById(decodeURIComponent(to.hash.slice(1)))
        if (el) return resolve({ el, top: 120, behavior: 'smooth' })
        if (++tries > 30) return resolve({ top: 0 })
        setTimeout(find, 50)
      }
      find()
    })
  },
}
