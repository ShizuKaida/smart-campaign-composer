import { fileURLToPath, URL } from 'node:url'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'

// Inside compose the backend is reachable as http://nginx; running Vite on the host would use localhost:8080.
const apiProxyTarget = process.env.API_PROXY_TARGET ?? 'http://localhost:8080'

// https://vite.dev/config/
export default defineConfig({
  plugins: [
    vue(),
    vueDevTools(),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    // File change events do not reach the container through a Windows bind mount.
    watch: { usePolling: true },
    // The browser sees the frontend and the API on one origin, which Sanctum's SPA mode needs (D-61).
    proxy: {
      '/api': apiProxyTarget,
      '/sanctum': apiProxyTarget,
      '/health': apiProxyTarget,
    },
  },
})
