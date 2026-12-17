import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Never use the developer's .env, configured API, or already-running dev server.
export default defineConfig({
  plugins: [react()],
  envDir: false,
  server: {
    host: '127.0.0.1',
    port: 18080,
    strictPort: true,
    proxy: process.env.BM_API_DIR ? { '/api': 'http://127.0.0.1:18081' } : {},
  },
});
