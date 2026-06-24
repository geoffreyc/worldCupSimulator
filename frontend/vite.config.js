import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// In Docker the dev server proxies /api to the nginx service; on the host
// set VITE_API_PROXY=http://localhost:8080 instead.
export default defineConfig({
  plugins: [react()],
  server: {
    host: true,
    port: 5173,
    proxy: {
      '/api': {
        target: process.env.VITE_API_PROXY || 'http://nginx',
        changeOrigin: true,
      },
    },
  },
})
