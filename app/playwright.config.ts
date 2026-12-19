import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { defineConfig } from '@playwright/test';

/**
 * The offline tests (e2e/): the built app against PHP's own web server and a database of its
 * own, made fresh by tests/e2e/setup.php. Build the app first: `npm run build`.
 */
const port = 8091;
const config = join(tmpdir(), 'yoked-e2e-config.php');

export default defineConfig({
  testDir: './e2e',
  timeout: 60_000,
  workers: 1,
  reporter: process.env.CI ? 'github' : 'list',
  use: {
    baseURL: `http://127.0.0.1:${port}`,
    viewport: { width: 390, height: 844 },
    trace: 'off',
  },
  webServer: {
    command: `php ../tests/e2e/setup.php ${config} && php -S 127.0.0.1:${port} ../bin/dev-router.php 2>/dev/null`,
    url: `http://127.0.0.1:${port}/api/health`,
    env: { YOKED_CONFIG: config },
    reuseExistingServer: false,
    timeout: 60_000,
  },
});
