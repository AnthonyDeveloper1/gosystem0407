import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { VitePWA } from 'vite-plugin-pwa'
import { fileURLToPath, URL } from 'node:url'

const apiProxy = {
  '/api': {
    target: 'http://127.0.0.1:8000',
    changeOrigin: true,
  },
  '/storage': {
    target: 'http://127.0.0.1:8000',
    changeOrigin: true,
  },
}

const allowedHosts = [
  'gosystems.gofibra.pe',
  '.gofibra.pe',
  'localhost',
  '127.0.0.1',
  '192.168.120.4',
  '192.168.120.40',
]

export default defineConfig({
  plugins: [
    vue(),
    VitePWA({
      registerType: 'autoUpdate',
      injectRegister: 'auto',
      filename: 'gosystems-sw.js',
      manifest: false,
      devOptions: {
        enabled: true,
        navigateFallback: 'index.html',
      },
      workbox: {
        navigateFallback: '/index.html',
        globPatterns: ['**/*.{js,css,html,ico,png,svg,woff2}'],
        runtimeCaching: [
          {
            urlPattern: /^https:\/\/fonts\.googleapis\.com\/.*/i,
            handler: 'CacheFirst',
            options: {
              cacheName: 'google-fonts-cache',
              expiration: { maxEntries: 10, maxAgeSeconds: 60 * 60 * 24 * 365 },
            },
          },
          {
            urlPattern: /^https:\/\/fonts\.gstatic\.com\/.*/i,
            handler: 'CacheFirst',
            options: {
              cacheName: 'gstatic-fonts-cache',
              expiration: { maxEntries: 10, maxAgeSeconds: 60 * 60 * 24 * 365 },
            },
          },
          {
            urlPattern: /\/login$/,
            handler: 'NetworkFirst',
            options: {
              cacheName: 'login-page-cache',
              networkTimeoutSeconds: 5,
            },
          },
          {
            urlPattern: /\/api\/manifest\.webmanifest/,
            handler: 'NetworkFirst',
            options: {
              cacheName: 'pwa-manifest-cache',
              networkTimeoutSeconds: 5,
            },
          },
          {
            urlPattern: /\/api\/branding/,
            handler: 'NetworkFirst',
            options: {
              cacheName: 'api-branding-cache',
              networkTimeoutSeconds: 5,
            },
          },
          {
            urlPattern: /\/storage\/branding\/pwa-icons\//,
            handler: 'CacheFirst',
            options: {
              cacheName: 'pwa-icons-cache',
              expiration: { maxEntries: 20, maxAgeSeconds: 60 * 60 * 24 * 30 },
            },
          },
          {
            urlPattern: /\/storage\//,
            handler: 'CacheFirst',
            options: {
              cacheName: 'storage-cache',
              expiration: { maxEntries: 50, maxAgeSeconds: 60 * 60 * 24 * 30 },
            },
          },
        ],
      },
    }),
  ],

  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },

  // :3000 — build compilado (IP local + dominio Cloudflare, mismo código)
  preview: {
    host: '0.0.0.0',
    port: 3000,
    strictPort: true,
    allowedHosts,
    proxy: apiProxy,
  },

  // :3001 — desarrollo con recarga en caliente (solo red local)
  server: {
    host: '0.0.0.0',
    port: 3001,
    strictPort: true,
    allowedHosts,
    headers: {
      'Cache-Control': 'no-store',
    },
    hmr: {
      host: 'gosystems.gofibra.pe',
      protocol: 'wss',
      clientPort: 443,
    },
    proxy: apiProxy,
  },

  build: {
    target: 'esnext',
    rollupOptions: {
      output: {
        manualChunks: {
          vendor: ['vue', 'vue-router', 'pinia'],
          primevue: ['primevue'],
        },
      },
    },
  },
})
