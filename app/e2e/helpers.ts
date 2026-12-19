import { expect, type Page } from '@playwright/test';

/** What the offline tests share. tests/e2e/setup.php makes the people they sign in as. */

export const PASSWORD = 'offline test passphrase';
export const WAITING = /saved on this phone/;

export async function signIn(page: Page, email: string) {
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password').fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Hi, ');
}

/**
 * Open the app with a signal, as someone would before going to the gym: signed in, the service
 * worker in charge of the page, and the program and gym data kept on the phone.
 */
export async function openOnline(page: Page, email: string) {
  await page.goto('/');
  await signIn(page, email);
  await page.evaluate(() => navigator.serviceWorker.ready.then(() => undefined));
  await page.reload();
  await expect(page.locator('.today-title')).toBeVisible();
  await page.waitForFunction(() => navigator.serviceWorker.controller !== null);
  await page.waitForLoadState('networkidle');
}
