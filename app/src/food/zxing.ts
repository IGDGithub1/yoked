import { BarcodeDetector, prepareZXingModule } from 'barcode-detector/ponyfill';
import wasm from 'zxing-wasm/reader/zxing_reader.wasm?url';

/**
 * A barcode reader for browsers without one built in (Safari on the iPhone): ZXing, compiled to
 * WebAssembly, behind the same BarcodeDetector the browsers have. Scanner.tsx imports this only
 * when it is needed, so nobody else downloads it.
 *
 * The .wasm file is part of the build, served from /assets/ like the rest, never from a CDN; the
 * service worker keeps it after its first use. It must be the version barcode-detector was built
 * against: vite.config.ts stops the build if the two packages disagree.
 */
export async function loadReader(): Promise<typeof BarcodeDetector> {
  await prepareZXingModule({
    overrides: { locateFile: (path: string, prefix: string) => (path.endsWith('.wasm') ? wasm : prefix + path) },
    fireImmediately: true,
  });
  return BarcodeDetector;
}
