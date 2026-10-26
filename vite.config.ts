import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { wp_scripts } from '@kucrut/vite-for-wp/plugins';
import path from 'path';

// Admin app (React). The storefront runtime has its own config: vite.frontend.config.ts.
export default defineConfig(async () => ({
  plugins: [react(), await wp_scripts()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, 'assets/src/admin'),
    },
  },
  base: './',
  build: {
    outDir: 'assets/dist/admin',
    emptyOutDir: true,
    manifest: 'manifest.json',
    sourcemap: false,
    rollupOptions: {
      input: path.resolve(__dirname, 'assets/src/admin/main.tsx'),
    },
  },
}));
