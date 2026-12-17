import path from 'node:path';
import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  // .env unique à la racine du dépôt (seules les clés VITE_* sont exposées)
  envDir: repoRoot,
});
