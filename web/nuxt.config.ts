import tailwindcss from '@tailwindcss/vite'

export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: false },
  css: ['~/assets/css/main.css'],
  vite: { plugins: [tailwindcss()] },
  runtimeConfig: {
    public: { apiBase: process.env.NUXT_PUBLIC_API_BASE || 'http://localhost:8000/api' },
  },
  // Landing di-render server (SEO); dashboard & editor SPA.
  routeRules: {
    '/app/**': { ssr: false },
    // Header keamanan untuk semua halaman: cegah clickjacking, MIME sniffing, dan kebocoran URL lewat Referer.
    '/**': { headers: {
      'X-Frame-Options': 'DENY',
      'X-Content-Type-Options': 'nosniff',
      'Referrer-Policy': 'strict-origin-when-cross-origin',
      'Permissions-Policy': 'camera=(), geolocation=(), payment=()',
    } },
  },
  app: {
    head: {
      htmlAttrs: { lang: 'id', 'data-theme': 'dark' },
      title: 'Quicklip: video panjang jadi YouTube Shorts',
      meta: [
        { name: 'description', content: 'Upload podcast atau webinar, Quicklip memilih momen terbaik, memotong 9:16, memberi caption, dan publish ke YouTube Shorts.' },
        { name: 'theme-color', content: '#0B0E14' },
        { name: 'viewport', content: 'width=device-width, initial-scale=1, viewport-fit=cover' },
        { name: 'apple-mobile-web-app-capable', content: 'yes' },
        { name: 'mobile-web-app-capable', content: 'yes' },
        { name: 'apple-mobile-web-app-status-bar-style', content: 'black-translucent' },
      ],
      link: [
        { rel: 'icon', type: 'image/svg+xml', href: '/favicon.svg' },
        { rel: 'icon', href: '/favicon.ico', sizes: '48x48' },
        { rel: 'apple-touch-icon', href: '/apple-touch-icon.png' },
        { rel: 'manifest', href: '/site.webmanifest' },
        { rel: 'preconnect', href: 'https://fonts.googleapis.com' },
        { rel: 'preconnect', href: 'https://fonts.gstatic.com', crossorigin: '' },
        { rel: 'stylesheet', href: 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&family=Montserrat:wght@800&family=Archivo+Black&family=Inter:wght@500&display=swap' },
      ],
    },
  },
})
