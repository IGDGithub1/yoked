import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { writeBarcodeVideo } from './barcode';
import { openOnline } from './helpers';

/**
 * Scanning with the camera on a browser that has no barcode reader of its own, as on an
 * iPhone: Chromium on Linux has none either, so the app loads its own (src/food/zxing.ts). The
 * camera is Chromium's fake one, filming a barcode drawn by barcode.ts.
 */

const CODE = '4006381333931';
const video = join(tmpdir(), `yoked-e2e-barcode-${CODE}.y4m`);
writeBarcodeVideo(video, CODE);

test.use({
  timezoneId: 'UTC',
  permissions: ['camera'],
  launchOptions: {
    args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', `--use-file-for-fake-video-capture=${video}`],
  },
});

test('a barcode in front of the camera is read and looked up, with the reader served by Yoked', async ({ page, baseURL }) => {
  const BAR = { name: 'Highlighter', serving: '1 pen', serving_g: 10, calories: 0, protein: 0, carbs: 0, fibre: 0, fat: 0 };
  const looked: string[] = [];
  await page.route('**/api/food/barcode/*', async (route) => {
    looked.push(new URL(route.request().url()).pathname.split('/').pop() ?? '');
    await route.fulfill({ json: { food: BAR, guess: false, reference: CODE } });
  });
  const elsewhere: string[] = [];
  page.on('request', (request) => {
    const url = new URL(request.url());
    if (url.protocol.startsWith('http') && url.origin !== new URL(baseURL ?? '').origin) {
      elsewhere.push(request.url());
    }
  });

  await openOnline(page, 'scan@example.com');
  expect(await page.evaluate(() => 'BarcodeDetector' in window), 'this browser has a reader of its own').toBe(false);
  await page.getByRole('link', { name: 'Food' }).click();
  const wasm = page.waitForResponse(/\/assets\/zxing_reader-[\w-]+\.wasm$/);
  await page.getByRole('tab', { name: 'Scan' }).click();
  expect((await wasm).headers()['content-type']).toBe('application/wasm');

  await expect(page.locator('.found')).toContainText('Highlighter', { timeout: 20_000 });
  expect(looked).toEqual([CODE]);
  expect(elsewhere, 'nothing fetched from another site, such as a CDN').toEqual([]);
});
