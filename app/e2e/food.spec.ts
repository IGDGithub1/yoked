import { expect, test, type APIRequestContext, type Page } from '@playwright/test';
import { openOnline, WAITING } from './helpers';

/**
 * The food log with no signal (docs/specs/food-tracking.md, "No signal"): food added offline is
 * on the day at once, survives a reload, and reaches the server exactly once; and the rings show
 * what the server adds up. Search and barcodes are answered here, in the browser: the tests
 * never reach Claude or Open Food Facts.
 *
 * tests/e2e/setup.php gives food@example.com a profile, and yesterday's porridge (150 kcal) and
 * chicken wrap (430 kcal) as usuals.
 */

test.use({ timezoneId: 'UTC' });

type Entry = { id: string; food: { name: string }; eaten: { calories: number } };
type Day = { meals: Record<string, Entry[]>; totals: { calories: number } };

async function serverDay(request: APIRequestContext): Promise<Day> {
  const response = await request.get('/api/food/day');
  expect(response.status()).toBe(200);
  return (await response.json()) as Day;
}

async function openFood(page: Page) {
  await page.getByRole('link', { name: 'Food' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Today' })).toBeVisible();
}

function ring(page: Page, name: string) {
  return page.locator(`.ring--${name} .ring-number`);
}

test('food added with no signal survives a reload and reaches the server once', async ({ page, context }) => {
  await openOnline(page, 'food@example.com');
  await openFood(page);
  // The day and the usuals, fetched with a signal, are kept on the phone.
  await expect(page.locator('.usual').first()).toBeVisible();
  await page.waitForLoadState('networkidle');
  await context.setOffline(true);

  await page.getByRole('radio', { name: 'Dinner' }).click();
  await page.locator('.usual', { hasText: 'Chicken wrap' }).click();
  await page.getByRole('radio', { name: 'Snacks' }).click();
  await page.locator('.usual', { hasText: 'Porridge oats' }).click();
  await expect(ring(page, 'calories')).toHaveText('580');
  await expect(page.getByText('2 foods saved on this phone')).toBeVisible();

  // The app opens again with no signal, on the same day, with both.
  await page.reload();
  await expect(page.getByRole('heading', { level: 1, name: 'Today' })).toBeVisible();
  await expect(ring(page, 'calories')).toHaveText('580');
  await expect(page.getByText('2 foods saved on this phone')).toBeVisible();
  await expect(page.getByRole('region', { name: 'Dinner' })).toContainText('Chicken wrap');

  await context.setOffline(false);
  await expect(page.getByText(WAITING)).toBeHidden({ timeout: 15_000 });
  const day = await serverDay(context.request);
  expect(day.meals.dinner?.map((e) => e.food.name)).toEqual(['Chicken wrap']);
  expect(day.meals.snacks?.map((e) => e.food.name)).toEqual(['Porridge oats']);
  expect(day.totals.calories).toBe(580);
  await expect(ring(page, 'calories')).toHaveText('580');

  // And again: nothing is sent twice.
  await page.reload();
  await expect(ring(page, 'calories')).toHaveText('580');
  expect((await serverDay(context.request)).totals.calories).toBe(580);
});

test('search and a typed barcode add to the day, and the rings show what the server adds up', async ({ page, context }) => {
  const EGGS = { name: 'Boiled eggs', serving: '2 large eggs', serving_g: 100, calories: 155, protein: 12.6, carbs: 1.1, fibre: 0, fat: 10.6 };
  const TOAST = { name: 'Wholemeal toast', serving: '1 slice', serving_g: 36, calories: 88, protein: 3.6, carbs: 15, fibre: 2.5, fat: 1.2 };
  const BAR = { name: 'Oat bar', serving: '1 bar', serving_g: 35, calories: 140, protein: 3, carbs: 20, fibre: 2, fat: 5 };
  const searched: string[] = [];
  const looked: string[] = [];
  await page.route('**/api/food/search', async (route) => {
    searched.push(String((route.request().postDataJSON() as { query?: string }).query));
    await route.fulfill({ json: { foods: [EGGS, TOAST] } });
  });
  await page.route('**/api/food/barcode/*', async (route) => {
    looked.push(new URL(route.request().url()).pathname.split('/').pop() ?? '');
    await route.fulfill({ json: { food: BAR, guess: false, reference: '5000000000017' } });
  });

  await openOnline(page, 'scan@example.com');
  await openFood(page);
  await page.getByRole('radio', { name: 'Breakfast' }).click();
  await page.getByRole('tab', { name: 'Search' }).click();
  await page.getByLabel('What did you eat?').fill('two boiled eggs and a slice of toast');
  await page.getByRole('button', { name: 'Search', exact: true }).click();
  await page.getByRole('button', { name: 'Add all' }).click();

  await page.getByRole('radio', { name: 'Snacks' }).click();
  await page.getByRole('tab', { name: 'Scan' }).click();
  await page.getByLabel('Barcode number').fill('5000000000017');
  await page.getByRole('button', { name: 'Look up' }).click();
  await page.locator('.found').getByRole('button', { name: 'Add', exact: true }).click();

  expect(searched).toEqual(['two boiled eggs and a slice of toast']);
  expect(looked).toEqual(['5000000000017']);
  await expect(page.getByText(WAITING)).toBeHidden({ timeout: 15_000 });
  const day = await serverDay(context.request);
  expect(day.meals.breakfast?.map((e) => e.food.name)).toEqual(['Boiled eggs', 'Wholemeal toast']);
  expect(day.meals.snacks?.map((e) => e.food.name)).toEqual(['Oat bar']);
  const sum = Object.values(day.meals)
    .flat()
    .reduce((kcal, e) => kcal + e.eaten.calories, 0);
  expect(day.totals.calories).toBe(sum);
  expect(sum).toBe(155 + 88 + 140);
  await expect(ring(page, 'calories')).toHaveText(String(sum));
});
