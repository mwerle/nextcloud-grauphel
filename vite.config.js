import { defineConfig } from 'vite';
import { resolve } from 'path';

const entries = [
  { entry: 'src/editor.js', name: 'GrauphelCM6', fileName: 'grauphel-cm6.js' },
  { entry: 'src/grauphel.js', name: 'GrauphelUI', fileName: 'grauphel.js' },
  { entry: 'src/loader.js', name: 'GrauphelLoader', fileName: 'loader.js' },
];

const target = process.env.VITE_ENTRY
  ? entries.filter(e => e.fileName === process.env.VITE_ENTRY)
  : entries;

export default defineConfig({
  build: {
    outDir: 'js',
    emptyOutDir: false,
    lib: {
      entry: resolve(__dirname, target[0].entry),
      name: target[0].name,
      formats: ['iife'],
      fileName: () => target[0].fileName,
    },
  },
});
