import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// API_TARGET permite apontar para outra API (ex.: a de teste na 8081)
const api = { '/api': { target: process.env.API_TARGET ?? 'http://localhost:8080', changeOrigin: true } }

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: { port: 5173, proxy: api },
  preview: { port: 4173, proxy: api },
  build: { target: 'es2020', cssCodeSplit: false, assetsInlineLimit: 2048 },
  test: { environment: 'jsdom' },
} as Parameters<typeof defineConfig>[0])
