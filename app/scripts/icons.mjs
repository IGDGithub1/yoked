// Writes the app icon files in src/icons/ from one drawing of the Yolk mark.
// Run after changing the drawing: `npm run icons`. The outputs are committed, so the build and
// the server never need this script or its renderer.
//
// Variants:
//   tile  rounded violet tile, transparent corners: browser tab, desktop install, in-app logo
//   full  violet to the edges: iOS (which rounds the corners itself) and Android's maskable
//         icon (which crops to a circle or squircle). The egg stays inside the central 80%
//         circle that Android guarantees to keep.
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Resvg } from '@resvg/resvg-js';

const out = join(dirname(fileURLToPath(import.meta.url)), '..', 'src', 'icons');

const violet = '#6D4AFF';
const white = '#FFFFFF';
const yellow = '#FFD43B';

// On a 100 x 100 grid.
const eggWhite =
  'M51 17C67 16 81 25 83 40C85 51 87 62 79 72C71 82 57 85 44 83C30 81 18 73 17 58C16 46 20 35 28 28C35 21 42 17 51 17Z';
const yolk = { cx: 48, cy: 51, r: 16 };
const highlight = 'M39.5 47A9.5 9.5 0 0 1 45 41.5';

function svg({ shape, detail, scale = 1 }) {
  const ground =
    shape === 'tile'
      ? `<rect width="100" height="100" rx="23" fill="${violet}"/>`
      : `<rect width="100" height="100" fill="${violet}"/>`;
  const egg = [
    `<path d="${eggWhite}" fill="${white}"/>`,
    `<circle cx="${yolk.cx}" cy="${yolk.cy}" r="${yolk.r}" fill="${yellow}"/>`,
    detail
      ? `<path d="${highlight}" fill="none" stroke="${white}" stroke-width="3" stroke-linecap="round" opacity="0.75"/>`
      : '',
  ].join('');
  const placed =
    scale === 1 ? egg : `<g transform="translate(50 50) scale(${scale}) translate(-50 -50)">${egg}</g>`;
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">${ground}${placed}</svg>\n`;
}

function png(source, size) {
  return new Resvg(source, { fitTo: { mode: 'width', value: size } }).render().asPng();
}

const tile = svg({ shape: 'tile', detail: true });
// Shown at 16 to 32 px: no highlight, which is under a pixel wide there, and a slightly bigger egg.
const favicon = svg({ shape: 'tile', detail: false, scale: 1.08 });
const full = svg({ shape: 'full', detail: true });

const files = {
  'icon.svg': tile,
  'favicon.svg': favicon,
  'favicon-32.png': png(favicon, 32),
  'apple-touch-icon.png': png(full, 180),
  'icon-192.png': png(tile, 192),
  'icon-512.png': png(tile, 512),
  'icon-maskable-512.png': png(full, 512),
};

mkdirSync(out, { recursive: true });
for (const [name, data] of Object.entries(files)) {
  writeFileSync(join(out, name), data);
  console.log(`wrote src/icons/${name}`);
}
