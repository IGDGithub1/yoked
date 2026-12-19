import { useSyncExternalStore } from 'react';
import {
  ApiError,
  getGym,
  sync,
  type Change,
  type DayWorkout,
  type Gym,
  type LoggedSet,
  type Program,
  type SetValues,
  type Workout,
} from '../api';
import { uuid } from './rules';

/**
 * The gym's state on the phone: the data from GET /api/gym, the workouts changed here, and the
 * queue of changes still to send.
 *
 * Every change is applied here first, so the screen never waits for the server, then queued and
 * sent in order. Sending one again changes nothing on the server, so a failed send is simply
 * retried: every 30 seconds, when the connection comes back, and with the next change.
 *
 * For now this lives in memory. Batch 3 keeps it in the phone's storage, so it survives a reload
 * with no signal (docs/specs/02-gym-mode.md, "Never losing a set").
 */

export type GymState = {
  gym: Gym | null;
  loadError: string | null;
  /** Workouts started or changed on this phone, by id. They win over the server's copy. */
  workouts: Record<string, Workout>;
  queue: Change[];
  refused: { change: Change; error: string }[];
  /** Since when sending has been failing (ms), or null. */
  failingSince: number | null;
};

const RETRY_MS = 30_000;
const BATCH = 200;

let state: GymState = { gym: null, loadError: null, workouts: {}, queue: [], refused: [], failingSince: null };
const listeners = new Set<() => void>();
let sending = false;
let retry = 0;
let loading: Promise<void> | null = null;
/** The workout each removed set was in, while its removal waits to be sent. */
const removedFrom = new Map<string, string>();

function set(next: Partial<GymState>) {
  state = { ...state, ...next };
  listeners.forEach((l) => l());
}

export function useGym(): GymState {
  return useSyncExternalStore(
    (listener) => {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    () => state,
  );
}

export function current(): GymState {
  return state;
}

/** Fetch the gym data. Workouts with changes still to send keep their copy from this phone. */
export function load(): Promise<void> {
  loading ??= getGym()
    .then((gym) => {
      const pending = pendingWorkouts();
      const workouts: Record<string, Workout> = {};
      for (const w of gym.open) {
        workouts[w.id] = w;
      }
      for (const id of pending) {
        const mine = state.workouts[id];
        if (mine) {
          workouts[id] = mine;
        }
      }
      set({ gym, workouts, loadError: null });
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

// Changes

function now(): string {
  return new Date().toISOString();
}

function put(workout: Workout, change: Change) {
  set({ workouts: { ...state.workouts, [workout.id]: workout }, queue: [...state.queue, change] });
  void flush();
}

export function start(program: Program, sessionId: number, week: number, date: string): string {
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
  const changed: LoggedSet = { ...old, ...values, best };
  put(
    { ...w, sets: w.sets.map((s) => (s.id === setId ? changed : s)) },
    { type: 'set', id: setId, at: now(), workout: workoutId, slot_id: old.slot_id, set: old.set, logged_at: old.logged_at, ...values },
  );
}

export function removeSet(workoutId: string, setId: string) {
  const w = state.workouts[workoutId];
  if (!w) {
    return;
  }
  removedFrom.set(setId, workoutId);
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
  const ids = new Set<string>();
  for (const c of state.queue) {
    if (c.type === 'start' || c.type === 'finish') {
      ids.add(c.id);
    } else if (c.type === 'set') {
      ids.add(c.workout);
    } else {
      const owner = removedFrom.get(c.id);
      if (owner !== undefined) {
        ids.add(owner);
      }
    }
  }
  return ids;
}

/** Send what is waiting, in order. Safe to call at any time. */
export async function flush(): Promise<void> {
  if (sending || state.queue.length === 0) {
    return;
  }
  sending = true;
  window.clearTimeout(retry);
  try {
    while (state.queue.length > 0) {
      const batch = state.queue.slice(0, BATCH);
      const { results } = await sync(batch);
      const refused = batch.flatMap((change, i) =>
        results[i]?.status === 'refused' ? [{ change, error: results[i]?.error ?? 'That change was not saved.' }] : [],
      );
      set({ queue: state.queue.slice(batch.length), refused: [...state.refused, ...refused], failingSince: null });
    }
  } catch (e) {
    // Signed out (401): the changes wait for the next sign-in. Anything else: try again later.
    set({ failingSince: state.failingSince ?? Date.now() });
    if (!(e instanceof ApiError && e.status === 401)) {
      retry = window.setTimeout(() => void flush(), RETRY_MS);
    }
  } finally {
    sending = false;
  }
}

window.addEventListener('online', () => void flush());
