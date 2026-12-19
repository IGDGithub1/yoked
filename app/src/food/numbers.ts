import type { Change, Food, FoodDay, FoodEntry, FoodUnit, Meal, Numbers, Totals, Usual } from '../api';

/**
 * The food log's rules on the phone, the same as the server's (src/Food): how an amount scales a
 * food's numbers, a day's totals, which foods are the same food, and what a change does to a day.
 * The phone works these out itself so a food shows the moment it is added, signal or not.
 */

export const MEALS: Meal[] = ['breakfast', 'lunch', 'dinner', 'snacks'];

export const MEAL_LABEL: Record<Meal, string> = {
  breakfast: 'Breakfast',
  lunch: 'Lunch',
  dinner: 'Dinner',
  snacks: 'Snacks',
};

/** The server's limits on what was eaten (FoodChanges::MAX_SERVINGS, MAX_GRAMS_EATEN). */
export const MAX_SERVINGS = 100;
export const MAX_GRAMS = 10000;

const NUMBER_KEYS = ['calories', 'protein', 'carbs', 'fibre', 'fat'] as const;

function round1(n: number): number {
  return Math.round(n * 10) / 10;
}

/** A food's name or serving as the server keeps it: spaces tidied. */
export function tidy(text: string): string {
  return text.replace(/\s+/g, ' ').trim();
}

/** How many servings an amount is. */
export function servings(amount: number, unit: FoodUnit, food: Food): number {
  return unit === 'g' && food.serving_g !== null ? amount / food.serving_g : amount;
}

/** The numbers for an amount of a food, to a tenth. */
export function eaten(food: Food, amount: number, unit: FoodUnit): Numbers {
  const times = servings(amount, unit, food);
  const scale = (v: number | null) => (v === null ? null : round1(v * times));
  return {
    calories: round1(food.calories * times),
    protein: scale(food.protein),
    carbs: scale(food.carbs),
    fibre: scale(food.fibre),
    fat: scale(food.fat),
  };
}

export function totals(meals: Record<Meal, FoodEntry[]>): Totals {
  const sum: Totals = { calories: 0, protein: 0, carbs: 0, fibre: 0, fat: 0 };
  for (const meal of MEALS) {
    for (const entry of meals[meal]) {
      for (const key of NUMBER_KEYS) {
        sum[key] += entry.eaten[key] ?? 0;
      }
    }
  }
  for (const key of NUMBER_KEYS) {
    sum[key] = round1(sum[key]);
  }
  return sum;
}

/**
 * Which food this is: its name and serving, without regard to case, accents or spacing, as the
 * server matches favourites.
 */
export function foodKey(food: { name: string; serving: string }): string {
  const plain = (text: string) =>
    tidy(text)
      .normalize('NFD')
      .replace(/\p{Diacritic}/gu, '')
      .toLowerCase();
  return `${plain(food.name)}\u0000${plain(food.serving)}`;
}

export function emptyDay(date: string, today: string): FoodDay {
  return {
    date,
    meals: { breakfast: [], lunch: [], dinner: [], snacks: [] },
    totals: { calories: 0, protein: 0, carbs: 0, fibre: 0, fat: 0 },
    weight: null,
    targets: null,
    today,
  };
}

/**
 * A day with changes made on the phone applied, in the order they were made. Applying one the
 * server already has changes nothing, so a change can be applied while it is on its way.
 * `starred` says whether a food added here is a favourite.
 */
export function withChanges(day: FoodDay, changes: Change[], starred: (food: Food) => boolean): FoodDay {
  if (changes.length === 0) {
    return day;
  }
  const meals: Record<Meal, FoodEntry[]> = {
    breakfast: [...day.meals.breakfast],
    lunch: [...day.meals.lunch],
    dinner: [...day.meals.dinner],
    snacks: [...day.meals.snacks],
  };
  const find = (id: string): FoodEntry | undefined => MEALS.flatMap((m) => meals[m]).find((e) => e.id === id);
  const drop = (id: string) => {
    for (const m of MEALS) {
      meals[m] = meals[m].filter((e) => e.id !== id);
    }
  };
  const removed = new Set<string>();
  let weight = day.weight;
  for (const change of changes) {
    switch (change.type) {
      case 'food': {
        if (removed.has(change.id)) {
          break;
        }
        const old = find(change.id);
        if (change.date !== day.date) {
          // Moved to another day.
          drop(change.id);
          break;
        }
        const entry: FoodEntry = {
          id: change.id,
          meal: change.meal,
          food: change.food,
          amount: change.amount,
          unit: change.unit,
          eaten: eaten(change.food, change.amount, change.unit),
          source: change.source,
          reference: change.reference,
          favourite: old !== undefined && foodKey(old.food) === foodKey(change.food) ? old.favourite : starred(change.food),
        };
        if (old !== undefined && old.meal === change.meal) {
          meals[change.meal] = meals[change.meal].map((e) => (e.id === change.id ? entry : e));
        } else {
          drop(change.id);
          meals[change.meal] = [...meals[change.meal], entry];
        }
        break;
      }
      case 'food_remove':
        removed.add(change.id);
        drop(change.id);
        break;
      case 'favourite': {
        const key = foodKey(change.food);
        for (const m of MEALS) {
          meals[m] = meals[m].map((e) => (foodKey(e.food) === key ? { ...e, favourite: change.starred } : e));
        }
        break;
      }
      case 'weight':
        if (change.date === day.date) {
          weight = change.kg;
        }
        break;
      default:
        break;
    }
  }
  return { ...day, meals, weight, totals: totals(meals) };
}

/** Usuals with stars changed on the phone: a new favourite joins them, an unstarred one leaves. */
export function usualsWithStars(usuals: Usual[], changes: Change[]): Usual[] {
  let list = usuals;
  for (const change of changes) {
    if (change.type !== 'favourite') {
      continue;
    }
    const key = foodKey(change.food);
    const found = list.find((u) => foodKey(u.food) === key);
    if (found) {
      list = list.map((u) => (u === found ? { ...u, favourite: change.starred } : u));
    } else if (change.starred) {
      list = [
        {
          food: change.food,
          amount: 1,
          unit: 'serving',
          reference: change.reference,
          favourite: true,
          times: 0,
          last_eaten: null,
          meals: { breakfast: 0, lunch: 0, dinner: 0, snacks: 0 },
        },
        ...list,
      ];
    }
  }
  // A favourite that was only ever starred, never eaten lately, goes with its star.
  return list.filter((u) => u.favourite || u.times > 0);
}

/**
 * Usuals for a meal: favourites first, then the rest, each with the foods eaten at this meal
 * first (most often first), then in the server's order (most eaten overall).
 */
export function usualsFor(usuals: Usual[], meal: Meal): Usual[] {
  const ranked = (list: Usual[], byName: boolean) =>
    list
      .map((u, i) => ({ u, i }))
      .sort((a, b) => b.u.meals[meal] - a.u.meals[meal] || (byName ? a.u.food.name.localeCompare(b.u.food.name) : a.i - b.i))
      .map(({ u }) => u);
  return [...ranked(usuals.filter((u) => u.favourite), true), ...ranked(usuals.filter((u) => !u.favourite), false)];
}

// Words and numbers

const FRACTIONS: [number, string][] = [
  [0.25, '¼'],
  [0.33, '⅓'],
  [0.5, '½'],
  [0.67, '⅔'],
  [0.75, '¾'],
];

/** 1.5 as "1½", 0.25 as "¼", 1.2 as "1.2". */
export function servingsText(n: number): string {
  const whole = Math.floor(n);
  const part = Math.round((n - whole) * 100) / 100;
  const fraction = FRACTIONS.find(([value]) => Math.abs(value - part) < 0.011);
  if (part === 0) {
    return String(whole);
  }
  if (fraction) {
    return `${whole === 0 ? '' : whole}${fraction[1]}`;
  }
  return n.toLocaleString(undefined, { maximumFractionDigits: 2 });
}

/** How much was eaten, in words: "1 cup", "1½ × 1 cup", "180 g". */
export function amountText(amount: number, unit: FoodUnit, food: Food): string {
  if (unit === 'g') {
    return `${grams(amount)} g`;
  }
  return amount === 1 ? food.serving : `${servingsText(amount)} × ${food.serving}`;
}

/** Calories as a whole number, with thousands marked: "1,640". */
export function kcal(n: number): string {
  return Math.round(n).toLocaleString();
}

/** Grams: whole above 10, else to a tenth. */
export function grams(n: number): string {
  return (n >= 10 ? Math.round(n) : round1(n)).toLocaleString();
}

/** "P 24 · C 30 · F 10", leaving out what is not known. */
export function macrosText(n: Numbers): string {
  return [
    n.protein === null ? null : `P ${grams(n.protein)}`,
    n.carbs === null ? null : `C ${grams(n.carbs)}`,
    n.fat === null ? null : `F ${grams(n.fat)}`,
  ]
    .filter((part) => part !== null)
    .join(' · ');
}

/**
 * The meal a new food most likely goes to. Today, by the clock; another day, the first main
 * meal with nothing in it, else snacks.
 */
export function likelyMeal(day: FoodDay, hour: number | null): Meal {
  if (hour !== null) {
    return hour < 11 ? 'breakfast' : hour < 16 ? 'lunch' : 'dinner';
  }
  return (['breakfast', 'lunch', 'dinner'] as const).find((m) => day.meals[m].length === 0) ?? 'snacks';
}

// What to type in search: an example that fits the meal, the same all day.

const EXAMPLES: Record<Meal, string[]> = {
  breakfast: [
    'three scrambled eggs and two slices of bacon',
    'a bowl of oatmeal with honey and a banana',
    'greek yogurt, blueberries and a spoon of granola',
    'two slices of toast with peanut butter',
    'a four-egg omelette with cheese and mushrooms',
  ],
  lunch: [
    'a chicken caesar wrap and an apple',
    '200 g leftover chilli with rice',
    'a tuna sandwich and a bag of chips',
    'a big salad with feta, olives and grilled chicken',
    'two slices of pepperoni pizza',
  ],
  dinner: [
    '8 oz sirloin, mashed potatoes and green beans',
    'a salmon fillet with roast vegetables',
    'a chicken curry with naan',
    'spaghetti bolognese, about two cups',
    'beef stir-fry with noodles',
  ],
  snacks: [
    'a handful of almonds',
    'a protein shake with milk',
    'hummus and carrot sticks',
    'an apple and some cheese',
    'two squares of dark chocolate',
    'a protein bar',
  ],
};

export function example(meal: Meal, date: string): string {
  const list = EXAMPLES[meal];
  let n = 0;
  for (const ch of date) {
    n += ch.charCodeAt(0);
  }
  return list[n % list.length] ?? list[0] ?? '';
}
