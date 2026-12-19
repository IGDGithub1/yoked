import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { defineConfig, type Plugin } from 'vite';
import react from '@vitejs/plugin-react';

// `npm run dev` serves the app on :5173 and forwards /api to the PHP dev server
// (`php -S 127.0.0.1:8080 bin/dev-router.php` from the repo root).
export default defineConfig({
  plugins: [react(), webManifest(), sameZxing()],
  build: {
    outDir: 'dist',
    emptyOutDir: true,
    assetsDir: 'assets',
  },
  server: {
    proxy: {
      '/api': 'http://127.0.0.1:8080',
    },
  },
});

/**
 * The iPhone's barcode reader (src/food/zxing.ts) is barcode-detector's code with zxing-wasm's
 * .wasm file, which the build serves itself. barcode-detector carries its own copy of the code
 * that loads the .wasm, made for one version of it: a different version fails on the phone, so
 * the build stops instead. Upgrade both together.
 */
function sameZxing(): Plugin {
  const version = (path: string) => JSON.parse(readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8'));
  return {
    name: 'yoked-same-zxing',
    buildStart() {
      const wanted = version('./node_modules/barcode-detector/package.json').dependencies['zxing-wasm'];
      const installed = version('./node_modules/zxing-wasm/package.json').version;
      if (wanted !== installed) {
        this.error(`barcode-detector wants zxing-wasm ${wanted}, but ${installed} is installed. Install zxing-wasm@${wanted} --save-exact.`);
      }
    },
  };
}

/**
 * Writes /manifest.webmanifest, which Android and desktop browsers read to add Yoked to a home
 * screen or install it, and links it from index.html.
 *
 * The icons it lists get content-hashed names, like the rest of the build: the host caches
 * images for a year, so a changed icon must have a new URL. The manifest itself keeps a fixed
 * name, as browsers expect; .htaccess marks .webmanifest as never cached.
 */
function webManifest(): Plugin {
  const icons = [
    { file: 'icon-192.png', sizes: '192x192', purpose: 'any' },
    { file: 'icon-512.png', sizes: '512x512', purpose: 'any' },
    { file: 'icon-maskable-512.png', sizes: '512x512', purpose: 'maskable' },
  ].map((icon) => {
    const source = readFileSync(fileURLToPath(new URL(`./src/icons/${icon.file}`, import.meta.url)));
    const hash = createHash('sha256').update(source).digest('hex').slice(0, 8);
    return { ...icon, source, fileName: `assets/${icon.file.replace(/\.png$/, '')}-${hash}.png` };
  });

  const manifest = {
    id: '/',
    name: 'Yoked',
    short_name: 'Yoked',
    start_url: '/',
    scope: '/',
    display: 'standalone',
    background_color: '#f6f4ff',
    theme_color: '#f6f4ff',
    icons: icons.map((icon) => ({
      src: `/${icon.fileName}`,
      sizes: icon.sizes,
      type: 'image/png',
      purpose: icon.purpose,
    })),
  };

  return {
    name: 'yoked-web-manifest',
    apply: 'build',
    transformIndexHtml: () => [
      { tag: 'link', attrs: { rel: 'manifest', href: '/manifest.webmanifest' }, injectTo: 'head' },
    ],
    generateBundle() {
      for (const icon of icons) {
        this.emitFile({ type: 'asset', fileName: icon.fileName, source: icon.source });
      }
      this.emitFile({
        type: 'asset',
        fileName: 'manifest.webmanifest',
        source: `${JSON.stringify(manifest, null, 2)}\n`,
      });
    },
  };
}
