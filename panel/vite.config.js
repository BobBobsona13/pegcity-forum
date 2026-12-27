import { readFileSync } from 'node:fs';
import { defineConfig } from 'vite';
import tailwind from '@tailwindcss/vite';

// what others wrote goes along with their notice
const notice = { name: 'notice', generateBundle() { this.emitFile({ type: 'asset', fileName: 'LICENSES.txt', source: ['react', 'react-dom', 'scheduler', 'tailwindcss'].map((p) => `${p} ${JSON.parse(readFileSync(`node_modules/${p}/package.json`)).version}\n\n${readFileSync(`node_modules/${p}/LICENSE`, 'utf8').trim()}\n`).join('\n\n') }); } };

// One script and one style with fixed names. The engine adds the time of the file, so browsers notice a new one.
export default defineConfig({
  plugins: [tailwind(), notice],
  base: './',
  publicDir: false,
  oxc: { jsx: { runtime: 'automatic' } },
  build: {
    outDir: '../engine/assets/hall', emptyOutDir: true, target: 'es2022', modulePreload: false, assetsInlineLimit: 0, cssCodeSplit: false,
    rolldownOptions: { input: 'src/main.jsx', output: { format: 'iife', entryFileNames: 'hall.js', assetFileNames: 'hall[extname]' } },
  },
});
