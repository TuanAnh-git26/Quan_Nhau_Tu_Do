import { VitePWA } from 'vite-plugin-pwa'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

// Đặt VITE_DEV_HOST=0.0.0.0 trong frontend/.env để tablet/POS trong LAN truy cập được.
const devHost = process.env.VITE_DEV_HOST || '127.0.0.1'

export default defineConfig({
  plugins: [
    vue(),
    VitePWA({ registerType: 'prompt', manifest: { name: 'Quán Nhậu Tự Do', short_name: 'Tự Do', theme_color: '#065f46' }, workbox: { globPatterns: ['**/*.{js,css,html,woff2,webmanifest}'], navigateFallbackDenylist: [/^\/(api|login|sanctum)/] } }),
    tailwindcss(),
  ],

  server: {
    host: devHost,
    port: 5173,
    strictPort: true,

    proxy: {
      '/live': { target: 'ws://127.0.0.1:8787', ws: true },
      '/api': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },

      '/login': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },

      '/sanctum': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
    },
  },
})
