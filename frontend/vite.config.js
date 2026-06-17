import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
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
  '192.168.120.40',
]

export default defineConfig({
  plugins: [vue()],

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
