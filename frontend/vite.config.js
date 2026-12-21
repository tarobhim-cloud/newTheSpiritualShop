import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Built files go into the PHP website. The relative base lets the site run in a subfolder too.
export default defineConfig({
  plugins: [react()],
  base: './',
  build: {
    outDir: '../website/assets/app',
    emptyOutDir: true,
    manifest: 'manifest.json',
    rollupOptions: { input: 'src/main.jsx', output: { entryFileNames: '[name]-[hash].js', chunkFileNames: '[name]-[hash].js', assetFileNames: '[name]-[hash][extname]' } },
  },
});