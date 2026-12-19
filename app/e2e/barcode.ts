import { writeFileSync } from 'node:fs';

/**
 * A camera that films a barcode: an EAN-13 drawn into a still video, in the YUV4MPEG2 format
 * Chromium's fake camera plays (--use-file-for-fake-video-capture). The scanner tests point the
 * app at it, so the barcode reader runs on a real picture.
 */

const L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
const R = L.map((code) => [...code].map((bit) => (bit === '1' ? '0' : '1')).join(''));
const G = R.map((code) => [...code].reverse().join(''));
/** Which of the left six digits use G rather than L, by the first digit. */
const PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLG', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

/** The 95 modules of an EAN-13, 1 for a bar. */
export function ean13(code: string): string {
  if (!/^\d{13}$/.test(code)) {
    throw new Error(`An EAN-13 has 13 digits: ${code}`);
  }
  const digits = [...code].map(Number);
  const check = (10 - (digits.slice(0, 12).reduce((sum, d, i) => sum + d * (i % 2 === 0 ? 1 : 3), 0) % 10)) % 10;
  if (check !== digits[12]) {
    throw new Error(`${code} ends in ${digits[12]}, but its check digit is ${check}`);
  }
  const parity = PARITY[digits[0] as number] as string;
  const left = digits.slice(1, 7).map((d, i) => ((parity[i] === 'G' ? G : L)[d] as string)).join('');
  const right = digits.slice(7).map((d) => R[d] as string).join('');
  return `101${left}01010${right}101`;
}

/** Writes a short still video of the barcode, black on white, to `file`. */
export function writeBarcodeVideo(file: string, code: string): void {
  const width = 640;
  const height = 480;
  const module = 4;
  const bars = ean13(code);
  const left = Math.floor((width - bars.length * module) / 2);
  const luma = Buffer.alloc(width * height, 235);
  for (let y = 140; y < 340; y++) {
    for (let i = 0; i < bars.length; i++) {
      if (bars[i] === '1') {
        luma.fill(16, y * width + left + i * module, y * width + left + (i + 1) * module);
      }
    }
  }
  // No colour: both chroma planes at their middle value.
  const chroma = Buffer.alloc((width / 2) * (height / 2) * 2, 128);
  const frame = Buffer.concat([Buffer.from('FRAME\n'), luma, chroma]);
  const header = Buffer.from(`YUV4MPEG2 W${width} H${height} F10:1 Ip A1:1 C420jpeg\n`);
  writeFileSync(file, Buffer.concat([header, ...Array.from({ length: 10 }, () => frame)]));
}
