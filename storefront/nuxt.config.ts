const laravelProxyTarget = (process.env.NUXT_LARAVEL_PROXY_TARGET || 'http://127.0.0.1:8001').replace(/\/$/, '')

export default defineNuxtConfig({
  compatibilityDate: '2026-11-15',
  devtools: { enabled: false },
  modules: ['@nuxtjs/tailwindcss'],
  // @nuxtjs/tailwindcss v6 injects `tailwindcss/nesting` by default.
  // Tailwind CSS v4 no longer exports that plugin; disable the stale entry.
  postcss: {
    plugins: {
      'tailwindcss/nesting': false,
    },
  },
  css: ['~/assets/css/main.css'],
  runtimeConfig: {
    public: {
      // Same-origin URL: Nuxt proxies these requests to Laravel.
      apiBase: process.env.NUXT_PUBLIC_API_BASE || '/api/v1/storefront',
      gtmId: process.env.NUXT_PUBLIC_GTM_ID || '',
      ga4MeasurementId: process.env.NUXT_PUBLIC_GA4_MEASUREMENT_ID || '',
      googleAdsConversionId: process.env.NUXT_PUBLIC_GOOGLE_ADS_CONVERSION_ID || '',
      googleAdsPurchaseLabel: process.env.NUXT_PUBLIC_GOOGLE_ADS_PURCHASE_LABEL || '',
      metaPixelId: process.env.NUXT_PUBLIC_META_PIXEL_ID || '',
      reverbAppKey: process.env.NUXT_PUBLIC_REVERB_APP_KEY || '',
      reverbHost: process.env.NUXT_PUBLIC_REVERB_HOST || 'localhost',
      reverbPort: process.env.NUXT_PUBLIC_REVERB_PORT || '8080',
      reverbScheme: process.env.NUXT_PUBLIC_REVERB_SCHEME || 'http',
    },
  },
  app: {
    head: {
      htmlAttrs: { lang: 'en' },
      meta: [{ name: 'theme-color', content: '#123f32' }],
    },
  },
  // Local and production routing: Nuxt serves the storefront while Laravel
  // remains responsible for ERP, APIs, uploaded files and admin routes.
  routeRules: {
    '/api/**': { proxy: `${laravelProxyTarget}/api/**` },
    '/broadcasting/auth': { proxy: `${laravelProxyTarget}/broadcasting/auth` },
    '/backend': { proxy: `${laravelProxyTarget}/backend` },
    '/backend/**': { proxy: `${laravelProxyTarget}/backend/**` },
    '/build/**': { proxy: `${laravelProxyTarget}/build/**` },
    '/storage/**': { proxy: `${laravelProxyTarget}/storage/**` },
    '/robots.txt': { proxy: `${laravelProxyTarget}/robots.txt` },
    '/sitemap.xml': { proxy: `${laravelProxyTarget}/sitemap.xml` },
    '/products/**': { swr: 60 },
    '/categories/**': { swr: 60 },
  },
});
