import vue from '@vitejs/plugin-vue'
import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vitest/config'

// https://vite.dev/config/
export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    port: 5173,
    strictPort: false,
  },
  test: {
    environment: 'jsdom',
    include: ['src/**/*.{spec,test}.ts'],
    clearMocks: true,
    // MAKE-103: bawaan 5 detik terlampaui saat runner sibuk (test lulus bila dijalankan sendiri).
    testTimeout: 15_000,
    // CR-135: host shell yang memanggil API sendiri di-stub bawaan (lihat src/test/setup.ts).
    setupFiles: ['./src/test/setup.ts'],
  },
})
