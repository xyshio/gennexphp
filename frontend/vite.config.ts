import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import path from "node:path";

/**
 * Vite build config.
 *
 * `base: "./"` produces relative asset paths so the SPA works under
 * any subfolder on the host (e.g. https://domain.pl/gennex/).
 *
 * `server.proxy` forwards /api/*.php calls to the PHP dev server
 * started separately at :8788 so `npm run dev` hot-reloads React while
 * `php -S 127.0.0.1:8788 -t /work/gennexphp` serves the backend.
 */
export default defineConfig({
  base: "./",
  plugins: [react()],
  resolve: {
    alias: {
      "@": path.resolve(__dirname, "./src"),
    },
  },
  server: {
    port: 5173,
    proxy: {
      "/api": {
        target: "http://127.0.0.1:8788",
        changeOrigin: true,
      },
    },
  },
  build: {
    outDir: "dist",
    sourcemap: false,
    // Keep chunks reasonable for shared hosting (1 MB JS files cause
    // hosting-perso to occasionally time out on initial load).
    chunkSizeWarningLimit: 1500,
  },
});
