import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Builds into ../app so the PHP site serves it at /app/ with no build step
// on Hostinger. base './' keeps asset paths relative, so it also works
// when the site lives in a subfolder.
export default defineConfig({
  plugins: [react()],
  base: './',
  build: {
    outDir: '../app',
    emptyOutDir: true,
    target: 'es2019',
  },
  server: {
    // `npm run dev` talks to a local `php -S 127.0.0.1:8000` of the repo root
    proxy: { '/api': 'http://127.0.0.1:8000' },
  },
});
