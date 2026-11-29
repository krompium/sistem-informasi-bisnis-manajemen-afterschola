import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// SPA di http://localhost:5173 (lihat FRONTEND_URL di .env Laravel).
export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    port: Number(process.env.PORT) || 5173,
    strictPort: false,
  },
  // `npm test`: pemeriksaan render komponen (jsdom), bukan test end-to-end.
  test: {
    environment: 'jsdom',
    testTimeout: 15000,
    include: ['tests/**/*.test.js'],
  },
})
