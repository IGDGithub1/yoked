import { useSyncExternalStore } from 'react';
import {
  ApiError,
  getGym,
  savedAt,
  sync,
  type Change,
  type DayWorkout,
  type Gym,
  type LastTime,
  type LoggedSet,
  type Program,
  type SetValues,
  type Workout,
} from '../api';
import { all, write } from '../storage';
import { uuid } from './rules';

/**
 * The gym's state on the phone: the data from GET /api/gym, the workouts changed here, and the
 * queue of changes still to send (docs/specs/02-gym-mode.md, "Never losing a set").
 *
 * Every change is applied here first, so the screen never waits, and written to the phone's
 * storage with the workout it changed. It is then sent, oldest first, from what storage holds.
 * Sending one again changes nothing on the server, so a failed send is simply retried: every 30
 * seconds, when the connection comes back, with the next change, and when the app opens.
 *
 * Storage writes finish a moment after the tap, and a reload in that moment would lose the
 * change. So each change is first journalled to localStorage, which is written at once, and
 * leaves the journal once storage has it. Opening the app moves anything left there into storage.
 *
 * What waits belongs to one account and is only ever sent for it; the server checks too. Other
 * tabs are told when something changes and read storage again. Sending holds a lock, so two tabs
 * do not send the same changes at once (it would be harmless, only wasteful).
 *
 * The food log's changes wait in the same queue (enqueue(), from food/store.ts): one queue, sent
 * in the order things were done, whatever they were.
 */

/**
 * A change waiting to be sent. Keys sort in the order the changes were made. `workout` is the
 * workout it changes, or what else it is about (FOOD for the food log).
 */
export type Waiting = { key: string; user: number; change: Change; workout: string };

/** What a food log change is about, in place of a workout. */
export const FOOD = 'food';
/** A change the server refused, kept to show on its workout with the reason. */
export type Refused = Waiting & { error: string };
/** A workout as kept on the phone, with when it was last changed here (ms). */
type Kept = { id: string; user: number; workout: Workout; changed: number };

export type GymState = {
  /** The account this is for; null until open(). */
  owner: number | null;
  /** Whether what the phone kept for the account has been read. */
  ready: boolean;
  gym: Gym | null;
  loadError: string | null;
  /** Workouts started or changed on this phone, by id. They win over the server's copy. */
  workouts: Record<string, Workout>;
  queue: Waiting[];
  refused: Refused[];
  /** Since when sending has been failing (ms), or null. */
  failingSince: number | null;
  /** The server says someone else, or no one, is signed in: the changes wait for a sign-in. */
  needsSignIn: boolean;
};

const RETRY_MS = 30_000;
const BATCH = 200;
const KEEP_REFUSED = 50;

function blank(owner: number | null): GymState {
  return { owner, ready: false, gym: null, loadError: null, workouts: {}, queue: [], refused: [], failingSince: null, needsSignIn: false };
}

let state: GymState = blank(null);
const listeners = new Set<() => void>();
/** When each workout was last changed on this phone (ms). */
let changed: Record<string, number> = {};
/** Keys of waiting changes known to be in storage. The rest are being written, or could not be. */
const stored = new Set<string>();
let opened: Promise<void> = Promise.resolve();
let sending = false;
/** Asked to send while sending: go again straight after (the connection may just be back). */
let again = false;
let retry = 0;
let loading: Promise<void> | null = null;
let lastKeyTime = 0;
let sequence = 0;
const tab = Math.random().toString(36).slice(2, 8);
const channel = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel('yoked-gym');

function set(next: Partial<GymState>) {
  state = { ...state, ...next };
  listeners.forEach((l) => l());
}

/** Be told of every change to the state; returns how to stop. */
export function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

export function useGym(): GymState {
  return useSyncExternalStore(subscribe, () => state);
}

export function current(): GymState {
  return state;
}

/**
 * Start working for an account: read what the phone kept for it, then send what waits. Safe to
 * call again; signing in again as the same account sends what waited.
 */
export function open(user: number): Promise<void> {
  if (state.owner === user) {
    if (state.needsSignIn) {
      set({ needsSignIn: false, failingSince: null });
      void flush();
    }
    return opened;
  }
  reset(user);
  opened = restore(user).then(() => {
    if (state.owner === user) {
      set({ ready: true });
      void flush();
    }
  });
  return opened;
}

/** Signing out: forget the account in memory. What waits stays on the phone for its next sign-in. */
export function close() {
  reset(null);
  opened = Promise.resolve();
}

function reset(owner: number | null) {
  window.clearTimeout(retry);
  changed = {};
  stored.clear();
  loading = null;
  state = blank(owner);
  listeners.forEach((l) => l());
}

// The journal: one localStorage entry per change on its way into storage.

/** A change, and the workout it changed (none for the food log's changes). */
type Entry = { item: Waiting; kept?: Kept };
const JOURNAL = 'yoked.journal.';

function journal(entry: Entry): string {
  const name = `${JOURNAL}${entry.item.user}.${entry.item.key}`;
  try {
    localStorage.setItem(name, JSON.stringify(entry));
  } catch {
    // Full, or private browsing: storage alone has to do.
  }
  return name;
}

function unjournal(names: string[]) {
  try {
    names.forEach((name) => localStorage.removeItem(name));
  } catch {
    // Moved into storage again next time: harmless.
  }
}

function journalled(user: number): Map<string, Entry> {
  const entries = new Map<string, Entry>();
  try {
    const prefix = `${JOURNAL}${user}.`;
    for (let i = 0; i < localStorage.length; i++) {
      const name = localStorage.key(i);
      const text = name?.startsWith(prefix) ? localStorage.getItem(name) : null;
      if (name && text) {
        entries.set(name, JSON.parse(text) as Entry);
      }
    }
  } catch {
    // Nothing readable: nothing to move.
  }
  return entries;
}

/**
 * Read what storage holds for the account into memory, with anything left in the journal moved
 * into storage first. Changes this tab is still writing stay; ones another tab has sent go.
 */
async function restore(user: number): Promise<void> {
  const [stored0, kept0, refused] = await Promise.all([
    all<Waiting>('queue', user),
    all<Kept>('workouts', user),
    all<Refused>('refused', user),
  ]);
  if (state.owner !== user) {
    return;
  }
  const left = journalled(user);
  const queue = [...stored0];
  const kept = [...kept0];
  let moved = true;
  if (left.size > 0) {
    const have = new Set(queue.map((w) => w.key));
    const items = [...left.values()].map((e) => e.item).filter((w) => !have.has(w.key));
    const newest = new Map(kept.map((k) => [k.id, k]));
    for (const { kept: k } of left.values()) {
      if (k && (newest.get(k.id)?.changed ?? -1) < k.changed) {
        newest.set(k.id, k);
      }
    }
    const workouts = [...newest.values()].filter((k) => !kept.includes(k));
    moved = await write({ store: 'queue', put: items }, { store: 'workouts', put: workouts });
    if (moved) {
      unjournal([...left.keys()]);
    }
    queue.push(...items);
    kept.splice(0, kept.length, ...newest.values());
  }
  const keys = new Set(queue.map((w) => w.key));
  const writing = state.queue.filter((w) => !stored.has(w.key) && !keys.has(w.key));
  stored.clear();
  (moved ? queue : stored0).forEach((w) => stored.add(w.key));
  for (const w of queue) {
    lastKeyTime = Math.max(lastKeyTime, keyTime(w.key));
  }

  const workouts = { ...state.workouts };
  for (const k of kept) {
    if ((changed[k.id] ?? 0) <= k.changed) {
      workouts[k.id] = k.workout;
      changed[k.id] = k.changed;
    }
  }
  const seen = new Set(state.refused.map((r) => r.key));
  set({
    queue: [...queue, ...writing].sort(byKey),
    workouts,
    refused: [...state.refused, ...refused.filter((r) => !seen.has(r.key))].sort(byKey).slice(-KEEP_REFUSED),
  });
}

channel?.addEventListener('message', (event: MessageEvent<{ user?: number }>) => {
  if (state.owner !== null && event.data.user === state.owner) {
    void restore(state.owner);
  }
});

/**
 * Fetch the gym data. With no signal it is the phone's copy. A workout keeps this phone's copy
 * while it has changes to send, or when it changed here after the gym data was fetched.
 */
export function load(): Promise<void> {
  const user = state.owner;
  loading ??= opened
    .then(() => getGym())
    .then(async (gym) => {
      if (state.owner !== user) {
        return;
      }
      const copy = savedAt(gym);
      const fetched = copy ?? Date.now();
      const pending = pendingWorkouts();
      const workouts: Record<string, Workout> = {};
      for (const w of gym.open) {
        workouts[w.id] = w;
      }
      for (const [id, mine] of Object.entries(state.workouts)) {
        if (pending.has(id) || (changed[id] ?? 0) > fetched) {
          workouts[id] = mine;
        }
      }
      set({ gym, workouts, loadError: null });
      // Fresh from the server: the phone no longer needs its own copy of what has been sent.
      if (copy === null && user !== null) {
        const old = (await all<Kept>('workouts', user)).filter((k) => !pendingWorkouts().has(k.id) && (changed[k.id] ?? 0) <= fetched);
        if (old.length > 0) {
          old.forEach((k) => delete changed[k.id]);
          await write({ store: 'workouts', remove: old.map((k) => k.id) });
        }
      }
    })
    .catch((e: unknown) => set({ loadError: e instanceof Error ? e.message : 'Something went wrong.' }))
    .finally(() => {
      loading = null;
    });
  return loading;
}

/** Keep a workout fetched from the server, so it can be changed here (a past workout's log). */
export function adopt(workout: Workout) {
  if (!pendingWorkouts().has(workout.id)) {
    set({ workouts: { ...state.workouts, [workout.id]: workout } });
  }
}

export function workout(id: string): Workout | undefined {
  return state.workouts[id];
}

/** The workout for a session in a week: this phone's copy if it has one, otherwise the server's. */
export function dayWorkout(program: Program, sessionId: number, week: number): DayWorkout | null {
  const mine = Object.values(state.workouts)
    .filter((w) => w.program_id === program.id && w.session_id === sessionId && w.week === week)
    .sort((a, b) => (a.status === 'open' ? 1 : 0) - (b.status === 'open' ? 1 : 0))
    .pop();
  if (mine) {
    return {
      id: mine.id,
      status: mine.status,
      done_on: mine.done_on,
      started_at: mine.started_at,
      finished_at: mine.finished_at,
      sets: mine.sets.length,
    };
  }
  return program.weeks[week - 1]?.days.find((d) => d.session_id === sessionId)?.workout ?? null;
}

/**
 * "Last time" for a slot: the server's, unless a newer workout on this phone (one not sent yet,
 * or sent since the gym data was fetched) did it.
 */
export function lastTime(gym: Gym, workoutId: string, slotId: number): LastTime | undefined {
  let found = gym.last[String(slotId)];
  for (const w of Object.values(state.workouts)) {
    if (w.id === workoutId) {
      continue;
    }
    const sets = w.sets.filter((s) => s.slot_id === slotId).sort((a, b) => a.set - b.set);
    if (sets.length === 0) {
      continue;
    }
    const newer =
      !found || w.done_on > found.date || (w.done_on === found.date && (w.id === found.workout || found.source === 'exercise'));
    if (newer) {
      found = { workout: w.id, date: w.done_on, slot_id: slotId, sets, source: 'slot' };
    }
  }
  return found;
}

/** Sets of an exercise in this phone's other workouts, for "best yet" before they reach the server. */
export function setsOnPhone(gym: Gym, slug: string, except: string): SetValues[] {
  const slots = new Set(
    (gym.program?.sessions ?? []).flatMap((s) => s.slots.filter((slot) => slot.exercise.slug === slug).map((slot) => slot.id)),
  );
  return Object.values(state.workouts)
    .filter((w) => w.id !== except)
    .flatMap((w) => w.sets.filter((s) => slots.has(s.slot_id)));
}

/** How many sets are waiting to be sent. */
export function setsWaiting(queue: Waiting[]): number {
  return new Set(queue.filter((w) => w.change.type === 'set').map((w) => w.change.id)).size;
}

/** How many foods eaten are waiting to be sent: added, changed or removed. */
export function foodsWaiting(queue: Waiting[]): number {
  return new Set(queue.filter((w) => w.change.type === 'food' || w.change.type === 'food_remove').map((w) => w.change.id)).size;
}

// Changes

function now(): string {
  return new Date().toISOString();
}

/**
 * A key for a new change, later than every earlier one even if the phone's clock goes back.
 * Fixed width, so keys sort as text.
 */
function nextKey(): string {
  lastKeyTime = Math.max(Date.now(), lastKeyTime);
  sequence = (sequence + 1) % 36 ** 4;
  return `${lastKeyTime.toString(36).padStart(9, '0')}-${sequence.toString(36).padStart(4, '0')}-${tab}`;
}

function keyTime(key: string): number {
  return parseInt(key.slice(0, 9), 36) || 0;
}

function byKey(a: { key: string }, b: { key: string }): number {
  return a.key < b.key ? -1 : a.key > b.key ? 1 : 0;
}

function put(workout: Workout, change: Change) {
  const user = state.owner;
  if (user === null) {
    return;
  }
  const at = Date.now();
  changed[workout.id] = at;
  wait(user, change, { id: workout.id, user, workout, changed: at }, { workouts: { ...state.workouts, [workout.id]: workout } });
}

/**
 * Queue a change that is not a workout's (the food log's): journalled, stored and sent like the
 * gym's. Returns its key, or null when no one is signed in.
 */
export function enqueue(change: Change): string | null {
  const user = state.owner;
  if (user === null) {
    return null;
  }
  return wait(user, change, undefined, {});
}

function wait(user: number, change: Change, kept: Kept | undefined, next: Partial<GymState>): string {
  const item: Waiting = { key: nextKey(), user, change, workout: kept?.id ?? FOOD };
  set({ ...next, queue: [...state.queue, item] });
  const name = journal(kept ? { item, kept } : { item });
  void write({ store: 'queue', put: [item] }, ...(kept ? [{ store: 'workouts' as const, put: [kept] }] : []))
    .then((ok) => {
      if (ok) {
        stored.add(item.key);
        unjournal([name]);
        channel?.postMessage({ user });
      }
    })
    .finally(() => void flush());
  return item.key;
}

export function start(program: Program, sessionId: number, week: number, date: string): string {
  // Ask the browser to keep the phone's storage rather than clear it when space runs low.
  void navigator.storage?.persist?.().catch(() => false);
  const id = uuid();
  const at = now();
  const session = program.sessions.find((s) => s.id === sessionId);
  put(
    {
      id,
      program_id: program.id,
      session_id: sessionId,
      session_name: session?.name ?? '',
      week,
      done_on: date,
      status: 'open',
      auto_finished: false,
      started_at: at,
      finished_at: null,
      note: null,
      sets: [],
    },
    { type: 'start', id, at, session_id: sessionId, week, date },
  );
  return id;
}

export function logSet(workoutId: string, slotId: number, number: number, values: SetValues, best: boolean): LoggedSet | null {
  const w = state.workouts[workoutId];
  if (!w) {
    return null;
  }
  const at = now();
  const logged: LoggedSet = { ...values, id: uuid(), workout: workoutId, slot_id: slotId, set: number, logged_at: at, best };
  put({ ...w, sets: [...w.sets, logged] }, { type: 'set', id: logged.id, at, workout: workoutId, slot_id: slotId, set: number, logged_at: at, ...values });
  return logged;
}

export function editSet(workoutId: string, setId: string, values: SetValues, best: boolean) {
  const w = state.workouts[workoutId];
  const old = w?.sets.find((s) => s.id === setId);
  if (!w || !old) {
    return;
  }
  const edited: LoggedSet = { ...old, ...values, best };
  put(
    { ...w, sets: w.sets.map((s) => (s.id === setId ? edited : s)) },
    { type: 'set', id: setId, at: now(), workout: workoutId, slot_id: old.slot_id, set: old.set, logged_at: old.logged_at, ...values },
  );
}

export function removeSet(workoutId: string, setId: string) {
  const w = state.workouts[workoutId];
  if (!w) {
    return;
  }
  put({ ...w, sets: w.sets.filter((s) => s.id !== setId) }, { type: 'remove', id: setId, at: now() });
}

/** Finish a workout, or change the note of a finished one. */
export function finish(workoutId: string, note: string | null = null) {
  const w = state.workouts[workoutId];
  if (!w) {
    return;
  }
  const at = now();
  const trimmed = note?.trim() || null;
  put(
    { ...w, status: 'finished', auto_finished: false, finished_at: w.status === 'open' || w.auto_finished ? at : w.finished_at, note: trimmed },
    { type: 'finish', id: workoutId, at, note: trimmed },
  );
}

// Sending

function pendingWorkouts(): Set<string> {
  return new Set(state.queue.map((w) => w.workout));
}

/**
 * What to send: what storage holds, and anything this tab could not store. Starts go first, so
 * a set never arrives before its workout, whatever the phone's clock did.
 */
async function waiting(user: number): Promise<Waiting[]> {
  const kept = await all<Waiting>('queue', user);
  const keys = new Set(kept.map((w) => w.key));
  const list = [...kept, ...state.queue.filter((w) => !keys.has(w.key))].sort(byKey);
  return [...list.filter((w) => w.change.type === 'start'), ...list.filter((w) => w.change.type !== 'start')];
}

/** One tab at a time sends, where the browser can say so. */
function exclusive(work: () => Promise<void>): Promise<void> {
  return 'locks' in navigator ? navigator.locks.request('yoked-sync', work) : work();
}

/** Send what is waiting, in order. Safe to call at any time. */
export async function flush(): Promise<void> {
  const user = state.owner;
  if (user === null || state.needsSignIn) {
    return;
  }
  if (sending) {
    again = true;
    return;
  }
  sending = true;
  window.clearTimeout(retry);
  try {
    await exclusive(async () => {
      for (;;) {
        const list = await waiting(user);
        if (list.length === 0 || state.owner !== user) {
          return;
        }
        const batch = list.slice(0, BATCH);
        const { results } = await sync(
          batch.map((w) => w.change),
          user,
        );
        const refused: Refused[] = batch.flatMap((w, i) =>
          results[i]?.status === 'refused' ? [{ ...w, error: results[i]?.error ?? 'That change was not saved.' }] : [],
        );
        const sent = new Set(batch.map((w) => w.key));
        await write({ store: 'queue', remove: [...sent] }, { store: 'refused', put: refused });
        sent.forEach((k) => stored.delete(k));
        unjournal(batch.map((w) => `${JOURNAL}${user}.${w.key}`));
        if (state.owner !== user) {
          return;
        }
        set({
          queue: state.queue.filter((w) => !sent.has(w.key)),
          refused: [...state.refused, ...refused].slice(-KEEP_REFUSED),
          failingSince: null,
        });
        channel?.postMessage({ user });
      }
    });
  } catch (e) {
    if (state.owner === user) {
      // Signed out (401), or signed in as someone else (409): the changes wait for a sign-in to
      // their account. Anything else: try again later.
      const signIn = e instanceof ApiError && (e.status === 401 || e.status === 409);
      set({ failingSince: state.failingSince ?? Date.now(), needsSignIn: signIn });
      if (!signIn) {
        retry = window.setTimeout(() => void flush(), RETRY_MS);
      }
    }
  } finally {
    sending = false;
    if (again) {
      again = false;
      void flush();
    }
  }
}

window.addEventListener('online', () => void flush());
