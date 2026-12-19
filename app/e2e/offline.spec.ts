import { expect, test, type BrowserContext, type Page } from '@playwright/test';

/**
 * Gym mode with no signal (docs/specs/02-gym-mode.md, "Never losing a set" and "Testing"): log
 * sets offline, reload, come back online, and every set reaches the server exactly once. The
 * same with two tabs open, and with a sign-in that expired while offline.
 *
 * tests/e2e/setup.php makes the people below, each with the fixture program started this week.
 */

const PASSWORD = 'offline test passphrase';
const WAITING = /saved on this phone/;

async function signIn(page: Page, email: string) {
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password').fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Hi, ');
}

/**
 * Open the app with a signal, as someone would before going to the gym: signed in, the service
 * worker in charge of the page, and the program and gym data kept on the phone.
 */
async function openOnline(page: Page, email: string) {
  await page.goto('/');
  await signIn(page, email);
  await page.evaluate(() => navigator.serviceWorker.ready.then(() => undefined));
  await page.reload();
  await expect(page.locator('.today-title')).toBeVisible();
  await page.waitForFunction(() => navigator.serviceWorker.controller !== null);
  await page.waitForLoadState('networkidle');
}

/** Start the first session on offer: today's, or else the week's first training session. */
async function startWorkout(page: Page): Promise<string> {
  await page.locator('.today a:has-text("Start"), .sessions a.session-link:has(.code)').first().click();
  await page.getByText('Start workout').click();
  await expect(page.locator('.gym-header')).toBeVisible();
  return workoutId(page);
}

function workoutId(page: Page): string {
  const id = /#\/workout\/([0-9a-f-]{36})/.exec(page.url())?.[1];
  expect(id, page.url()).toBeTruthy();
  return id as string;
}

/** Log the next set from the numbers filled in; `weight` for a first set with no history. */
async function logSet(page: Page, weight?: string) {
  if (weight !== undefined) {
    await page.locator('.stepper input').first().fill(weight);
  }
  await page.getByRole('button', { name: /^Log set \d+$/ }).click();
}

async function serverSets(context: BrowserContext, id: string): Promise<string[]> {
  const response = await context.request.get(`/api/workouts/${id}`);
  expect(response.status()).toBe(200);
  const { workout } = (await response.json()) as { workout: { sets: { id: string }[] } };
  return workout.sets.map((s) => s.id);
}

function once(ids: string[]): void {
  expect(new Set(ids).size).toBe(ids.length);
}

test('sets logged with no signal survive a reload and reach the server once', async ({ page, context }) => {
  await openOnline(page, 'offline@example.com');
  await context.setOffline(true);

  const id = await startWorkout(page);
  await logSet(page);
  await logSet(page);
  await expect(page.getByText('2 sets saved on this phone')).toBeVisible();

  // The app opens again with no signal, at the same workout, with both sets.
  await page.reload();
  await expect(page.locator('.gym-header')).toBeVisible();
  await expect(page.getByText('2 sets saved on this phone')).toBeVisible();
  await logSet(page, '60');
  await expect(page.getByText('3 sets saved on this phone')).toBeVisible();

  await context.setOffline(false);
  await expect(page.getByText(WAITING)).toBeHidden({ timeout: 15_000 });
  const sets = await serverSets(context, id);
  expect(sets).toHaveLength(3);
  once(sets);

  // And again: nothing is sent twice.
  await page.reload();
  await expect(page.locator('.gym-header')).toBeVisible();
  expect(await serverSets(context, id)).toHaveLength(3);
});

test('two tabs share what waits, and every set is sent once', async ({ context }) => {
  const a = await context.newPage();
  await openOnline(a, 'tabs@example.com');
  const b = await context.newPage();
  await b.goto('/');
  await expect(b.locator('.today-title')).toBeVisible();
  await context.setOffline(true);

  const id = await startWorkout(a);
  await logSet(a);
  await logSet(a);

  // The other tab sees the workout, logs a set of its own, and the first tab sees it too.
  await b.goto(`/#/workout/${id}`);
  await expect(b.locator('.gym-header')).toBeVisible();
  await logSet(b, '60');
  await expect(a.getByRole('button', { name: 'Log set 2' })).toBeVisible();
  await logSet(a);
  await expect(a.getByText('4 sets saved on this phone')).toBeVisible();

  await context.setOffline(false);
  await expect(a.getByText(WAITING)).toBeHidden({ timeout: 15_000 });
  await expect(b.getByText(WAITING)).toBeHidden({ timeout: 15_000 });
  const sets = await serverSets(context, id);
  expect(sets).toHaveLength(4);
  once(sets);
});

test('with the sign-in expired, sets wait for their own account', async ({ page, context }) => {
  await openOnline(page, 'expired@example.com');
  await context.setOffline(true);
  const id = await startWorkout(page);
  await logSet(page);
  await logSet(page);

  // The sign-in ends while away from a signal.
  await context.clearCookies();
  await context.setOffline(false);
  await expect(page.getByText('2 sets saved on this phone. Sign in again to send them.')).toBeVisible({ timeout: 15_000 });

  // Someone else signs in on this phone: the sets are not theirs, and are not sent as theirs.
  await page.getByRole('button', { name: 'Sign in' }).click();
  await signIn(page, 'other@example.com');
  await expect(page.getByText(WAITING)).toBeHidden();
  const gym = (await (await context.request.get('/api/gym')).json()) as { open: unknown[] };
  expect(gym.open).toHaveLength(0);
  // Signing out is on the You tab.
  await page.getByRole('link', { name: 'You' }).click();
  await page.getByRole('button', { name: 'Sign out' }).click();

  // Back as the account that made them: they are sent.
  await signIn(page, 'expired@example.com');
  await expect(page.getByText(WAITING)).toBeHidden({ timeout: 15_000 });
  const sets = await serverSets(context, id);
  expect(sets).toHaveLength(2);
  once(sets);
});
