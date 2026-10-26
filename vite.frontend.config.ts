import { defineConfig } from 'vite';
import path from 'path';

// Storefront runtime: one small IIFE + one stylesheet, no framework, no imports at runtime.
export default defineConfig({
  build: {
    outDir: 'assets/dist/frontend',
    emptyOutDir: true,
    sourcemap: false,
    // es2022 keeps class fields native; older targets emit helpers outside the IIFE (globals).
    target: 'es2022',
    lib: {
      entry: path.resolve(__dirname, 'assets/src/frontend/index.ts'),
      formats: ['iife'],
      name: 'wpmPcfFrontendBundle',
      fileName: () => 'wpm-pcf-frontend.js',
    },
    rollupOptions: {
      output: {
        assetFileNames: 'wpm-pcf-frontend[extname]',
      },
    },
  },
});
