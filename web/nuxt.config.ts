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
  routeRules: { '/app/**': { ssr: false } },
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
        { rel: 'preconnect', href: 'https://fonts.googleapis.com' },
        { rel: 'preconnect', href: 'https://fonts.gstatic.com', crossorigin: '' },
        { rel: 'stylesheet', href: 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&family=Montserrat:wght@800&family=Archivo+Black&family=Inter:wght@500&display=swap' },
      ],
    },
  },
})
