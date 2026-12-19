import { useSyncExternalStore } from 'react';
import {
  getFoodDay,
  getUsuals,
  savedAt,
  type Change,
  type Food,
  type FoodDay,
  type FoodEntry,
  type FoodSource,
  type FoodUnit,
  type Meal,
  type Targets,
  type Usual,
} from '../api';
import { message } from '../lib';
import { current as gym, enqueue, subscribe, type Waiting } from '../gym/store';
import { uuid } from '../gym/rules';
import { emptyDay, foodKey, usualsWithStars, withChanges } from './numbers';

/**
 * The food log on the phone (docs/specs/food-tracking.md, "Without signal").
 *
 * Each day and the usuals are fetched from the server; with no signal they are the phone's copy
 * (api.ts). Every change (a food added, changed or removed, a star, a weight) goes on the gym's
 * queue (gym/store.ts), which keeps it on the phone and sends it in order. The screens show the
 * server's day with the phone's changes applied on top: those still waiting, and those sent
 * since the day was fetched. Once sent, the day is fetched again.
 */

type Fetched<T> = { value: T; /** When the fetch began, or when the phone's copy was made (ms). */ fetched: number };
/** A food change seen waiting on this phone, and when it left the queue (ms), if it has. */
type Tracked = { key: string; change: Change; gone: number | null };

export type FoodState = {
  owner: number | null;
  days: Record<string, Fetched<FoodDay>>;
  /** Days that could not be fetched, with why. */
  failed: Record<string, string>;
  usuals: Fetched<Usual[]> | null;
  tracked: Tracked[];
  /** The person's today, as the server last said; the phone's own until then. */
  today: string;
  /** The last targets the server gave, for a day the phone has no copy of. */
  targets: Targets | null;
  /** When a weight last reached the server (ms): the targets follow it. */
  weightSent: number;
};

/** Changes sent this long ago are forgotten; the days fetched since have them. */
const KEEP_SENT_MS = 60 * 60 * 1000;

function localToday(): string {
  const d = new Date();
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

function blank(owner: number | null): FoodState {
  return { owner, days: {}, failed: {}, usuals: null, tracked: [], today: localToday(), targets: null, weightSent: 0 };
}

let state: FoodState = blank(null);
const listeners = new Set<() => void>();
/** The newest request for each day, so an older answer arriving late is ignored. */
const asked: Record<string, number> = {};
let askedUsuals = 0;
let refreshing = 0;
/** The day on screen, fetched again when changes reach the server. */
let viewing: string | null = null;

function set(next: Partial<FoodState>) {
  state = { ...state, ...next };
  listeners.forEach((l) => l());
}

export function useFood(): FoodState {
  return useSyncExternalStore(
    (listener) => {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    () => state,
  );
}

function isFood(change: Change): boolean {
  return change.type === 'food' || change.type === 'food_remove' || change.type === 'favourite' || change.type === 'weight';
}

/** Follow the gym's queue: food changes that join it, and those that leave it (sent). */
function track() {
  const g = gym();
  if (g.owner !== state.owner) {
    state = blank(g.owner);
    listeners.forEach((l) => l());
  }
  const waiting = new Map<string, Waiting>();
  for (const w of g.queue) {
    if (isFood(w.change)) {
      waiting.set(w.key, w);
    }
  }
  const now = Date.now();
  let changed = false;
  let sent = false;
  let weight = false;
  const tracked: Tracked[] = [];
  for (const t of state.tracked) {
    if (t.gone === null && !waiting.has(t.key)) {
      tracked.push({ ...t, gone: now });
      changed = sent = true;
      weight ||= t.change.type === 'weight';
    } else if (t.gone !== null && now - t.gone > KEEP_SENT_MS) {
      changed = true;
    } else {
      tracked.push(t);
    }
  }
  const known = new Set(tracked.map((t) => t.key));
  for (const [key, w] of waiting) {
    if (!known.has(key)) {
      tracked.push({ key, change: w.change, gone: null });
      changed = true;
    }
  }
  if (!changed) {
    return;
  }
  tracked.sort((a, b) => (a.key < b.key ? -1 : a.key > b.key ? 1 : 0));
  set({ tracked, ...(weight ? { weightSent: now } : {}) });
  if (sent) {
    window.clearTimeout(refreshing);
    refreshing = window.setTimeout(refresh, 300);
  }
}

subscribe(track);
track();

/** Fetch again what is on screen, now the server has more of it. */
function refresh() {
  if (viewing !== null) {
    void loadDay(viewing);
  }
  void loadUsuals();
}

// Reading

export function loadDay(date: string): Promise<void> {
  viewing = date;
  const owner = state.owner;
  const ask = (asked[date] ?? 0) + 1;
  asked[date] = ask;
  const began = Date.now();
  return getFoodDay(date)
    .then((day) => {
      if (state.owner !== owner || asked[date] !== ask) {
        return;
      }
      const failed = { ...state.failed };
      delete failed[date];
      set({
        days: { ...state.days, [date]: { value: day, fetched: savedAt(day) ?? began } },
        failed,
        today: day.today,
        targets: day.targets ?? state.targets,
      });
    })
    .catch((e: unknown) => {
      if (state.owner === owner && asked[date] === ask) {
        set({ failed: { ...state.failed, [date]: message(e) } });
      }
    });
}

export function loadUsuals(): Promise<void> {
  const owner = state.owner;
  const ask = ++askedUsuals;
  const began = Date.now();
  return getUsuals()
    .then(({ usuals }) => {
      if (state.owner === owner && askedUsuals === ask) {
        set({ usuals: { value: usuals, fetched: savedAt(usuals) ?? began } });
      }
    })
    .catch(() => {
      // No signal and no copy: the usuals are empty until there is one.
    });
}

/** The usuals with the stars changed on this phone. */
export function usualsOf(s: FoodState): Usual[] {
  return s.usuals === null ? [] : usualsWithStars(s.usuals.value, changesSinceIn(s, s.usuals.fetched));
}

/** The phone's changes to show over something fetched at `fetched`. */
function changesSinceIn(s: FoodState, fetched: number): Change[] {
  return s.tracked.filter((t) => t.gone === null || t.gone >= fetched).map((t) => t.change);
}

/**
 * A day as it stands on this phone: the server's (or the phone's copy of it), with the changes
 * made here since. Null while it is first being fetched; a day the phone has never had starts
 * empty when it cannot be fetched.
 */
export function dayOf(s: FoodState, date: string): FoodDay | null {
  const loaded = s.days[date];
  if (loaded === undefined && s.failed[date] === undefined) {
    return null;
  }
  const base = loaded?.value ?? { ...emptyDay(date, s.today), targets: s.targets };
  const stars = new Map(usualsOf(s).map((u) => [foodKey(u.food), u.favourite]));
  return withChanges(base, changesSinceIn(s, loaded?.fetched ?? 0), (food) => stars.get(foodKey(food)) ?? false);
}

/** Changes the server refused for a day: the last one, with why. */
export function refusedFor(date: string, day: FoodDay | null): string | null {
  const ids = new Set(day === null ? [] : Object.values(day.meals).flat().map((e) => e.id));
  const refused = gym().refused.filter(
    (r) =>
      ((r.change.type === 'food' || r.change.type === 'weight') && r.change.date === date) ||
      (r.change.type === 'food_remove' && ids.has(r.change.id)),
  );
  return refused[refused.length - 1]?.error ?? null;
}

// Changes

function now(): string {
  return new Date().toISOString();
}

export type Adding = { date: string; meal: Meal; food: Food; amount: number; unit: FoodUnit; source: FoodSource; reference: string | null };

/** Log a food. Returns the new entry's id. */
export function addFood(a: Adding): string {
  const id = uuid();
  enqueue({ type: 'food', id, at: now(), ...a });
  return id;
}

/** Change how much was eaten, or the meal it was at. */
export function changeEntry(date: string, entry: FoodEntry, next: { amount?: number; unit?: FoodUnit; meal?: Meal }) {
  enqueue({
    type: 'food',
    id: entry.id,
    at: now(),
    date,
    meal: next.meal ?? entry.meal,
    food: entry.food,
    amount: next.amount ?? entry.amount,
    unit: next.unit ?? entry.unit,
    source: entry.source,
    reference: entry.reference,
  });
}

export function removeEntry(id: string) {
  enqueue({ type: 'food_remove', id, at: now() });
}

/** Star a food, or take its star away, wherever it was eaten. */
export function star(food: Food, reference: string | null, starred: boolean) {
  enqueue({ type: 'favourite', id: uuid(), at: now(), food, starred, reference });
}

export function setWeight(date: string, kg: number) {
  enqueue({ type: 'weight', id: uuid(), at: now(), date, kg });
}
