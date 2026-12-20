/**
 * The one way the app talks to the server.
 *
 * Every write carries the CSRF token the server last handed out. If the server says the
 * token is stale (a 403 with `csrf_failed`), the client fetches a fresh one and retries the
 * request once, so a phone that slept overnight does not surface a confusing error.
 *
 * Every good answer to a GET is kept on the phone (storage.ts). With no signal, a GET answers
 * with that copy instead, so the app opens and the gym works; `savedAt()` tells the two apart.
 * Copies belong to the account signed in when they were fetched, and signing out forgets them.
 */

import { forget, get, write } from './storage';

export type User = {
  id: number;
  email: string;
  display_name: string;
  units: 'imperial' | 'metric';
  timezone: string;
  status: 'active' | 'disabled';
  created_at: string;
};

export type SessionState = {
  user: User | null;
  csrf: string;
  /** The preview, on dev only: null (or absent) elsewhere. */
  qa?: Qa | null;
  /** Whether the profile is filled in; null when signed out, absent from servers before it. */
  profile?: { complete: boolean } | null;
};

export type Qa = { demo: boolean; can_leave: boolean };
export type DemoStage = 'week1' | 'week2' | 'finished';

export class ApiError extends Error {
  readonly status: number;
  readonly body: Record<string, unknown>;

  constructor(status: number, message: string, body: Record<string, unknown>) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.body = body;
  }
}

type Method = 'GET' | 'POST' | 'PUT' | 'DELETE';

/** A weak signal is no signal: after this long a GET answers from the phone's copy. */
const GET_TIMEOUT_MS = 8_000;
/** Sending the gym's changes again is harmless, so a slow send is given up and retried later. */
const SYNC_TIMEOUT_MS = 20_000;
const OFFLINE = 'Could not reach the server. Check your connection and try again.';

let csrfToken: string | null = null;
/** The account signed in, as the server last said. Copies on the phone are kept per account. */
let account: number | null = null;
/** Answers that came from the phone's copy, with when that copy was fetched. */
const copies = new WeakMap<object, number>();

type Copy = { key: string; value: Record<string, unknown>; at: number };

function copyKey(path: string): string | null {
  if (path === 'session') {
    return 'session';
  }
  return account === null ? null : `u${account}:${path}`;
}

/** When `data` is the phone's copy rather than a fresh answer: when the copy was fetched (ms). */
export function savedAt(data: object): number | null {
  return copies.get(data) ?? null;
}

/** The account the app is signed in to, as far as the phone knows. */
export function signedInAccount(): number | null {
  return account;
}

async function send<T>(method: Method, path: string, body?: unknown, retried = false): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
  }
  if (method !== 'GET' && csrfToken !== null) {
    headers['X-CSRF-Token'] = csrfToken;
  }
  const key = method === 'GET' ? copyKey(path) : null;

  const limit = method === 'GET' ? GET_TIMEOUT_MS : path === 'sync' ? SYNC_TIMEOUT_MS : 0;
  const controller = new AbortController();
  const timer = limit > 0 ? window.setTimeout(() => controller.abort(), limit) : 0;
  let response: Response;
  let data: Record<string, unknown>;
  try {
    response = await fetch(`/api/${path}`, {
      method,
      headers,
      credentials: 'same-origin',
      signal: controller.signal,
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    data = await readJson(response);
  } catch {
    const copy = key === null ? undefined : await get<Copy>('cache', key);
    if (copy !== undefined) {
      copies.set(copy.value, copy.at);
      return copy.value as T;
    }
    throw new ApiError(0, OFFLINE, {});
  } finally {
    window.clearTimeout(timer);
  }

  if (typeof data.csrf === 'string') {
    csrfToken = data.csrf;
  }

  if (response.ok) {
    if (key !== null) {
      void write({ store: 'cache', put: [{ key, value: key === 'session' ? { ...data, csrf: '' } : data, at: Date.now() }] });
    }
    return data as T;
  }
  if (response.status === 403 && data.csrf_failed === true && !retried) {
    await getSession();
    return send<T>(method, path, body, true);
  }
  const message = typeof data.error === 'string' ? data.error : `Request failed (${response.status}).`;
  throw new ApiError(response.status, message, data);
}

async function readJson(response: Response): Promise<Record<string, unknown>> {
  const text = await response.text();
  if (text === '') {
    return {};
  }
  try {
    const parsed: unknown = JSON.parse(text);
    return typeof parsed === 'object' && parsed !== null ? (parsed as Record<string, unknown>) : {};
  } catch {
    return { error: 'The server sent a response the app could not read.' };
  }
}

/** Note who is signed in, and keep that on the phone for opening with no signal. */
function keep(state: SessionState): SessionState {
  account = state.user?.id ?? null;
  void write({ store: 'cache', put: [{ key: 'session', value: { ...state, csrf: '' }, at: Date.now() }] });
  return state;
}

export async function getSession(): Promise<SessionState> {
  const state = await send<SessionState>('GET', 'session');
  account = state.user?.id ?? null;
  return state;
}

export async function signIn(email: string, password: string, remember: boolean): Promise<SessionState> {
  return keep(await send<SessionState>('POST', 'session', { email, password, remember }));
}

/**
 * Sign out, and forget this account's copies on the phone, whether or not the server could be
 * reached. Changes the gym has not sent yet are kept: they wait for the next sign-in to the same
 * account.
 */
export async function signOut(): Promise<void> {
  const leaving = account;
  try {
    await send<SessionState>('DELETE', 'session');
  } finally {
    keep({ user: null, csrf: '' });
    if (leaving !== null) {
      await forget(`u${leaving}:`);
    }
  }
}

/** Dev only: make or reset the demo account at a stage, and switch to it. */
export async function openDemo(stage: DemoStage): Promise<SessionState> {
  return keep(await send<SessionState>('POST', 'qa/demo', { stage }));
}

/** Dev only: back to the account the demo was opened from. */
export async function leaveDemo(): Promise<SessionState> {
  return keep(await send<SessionState>('POST', 'qa/leave'));
}

export function updateAccount(changes: { timezone: string }): Promise<{ user: User }> {
  return send<{ user: User }>('PUT', 'account', changes);
}

// The training quiz. The questions come from the server, which also checks every answer.

export type QuestionType =
  | 'single'
  | 'number'
  | 'multi'
  | 'weekdays'
  | 'equipment'
  | 'limitations'
  | 'exercises'
  | 'text'
  // The profile's: a year, a height in cm, a weight in kg, and how macros are set.
  | 'year'
  | 'height'
  | 'weight'
  | 'macros';

/** `hint` is a one-line description, shown under the label. */
export type Option = { value: string | number; label: string; hint?: string };

export type Question = {
  id: string;
  type: QuestionType;
  title: string;
  help: string;
  required: boolean;
  options: Option[];
  max?: number;
  max_length?: number;
  /** Equipment only: the checklist's groups, and the starting list for each place to train. */
  groups?: { label: string; values: string[] }[];
  defaults?: Record<string, string[]>;
  /** Weekdays only: how strictly to keep to the days picked, and the rule to start from. */
  rules?: Option[];
  default_rule?: string;
  /** Year, height and weight: the range, in years, cm or kg. */
  min?: number;
  /** A target weight: the label for having none. */
  none_label?: string;
  /** How fast: percent of body weight a week, for each pace, losing and gaining. */
  rates?: Record<string, { lose: number; gain: number }>;
  /** Own macros: what each number may be. */
  limits?: Record<MacroKey, [number, number]>;
};

export type Limitations = { areas: string[]; note: string };
/** No days picked means any day works. */
export type TrainingDays = { days: string[]; rule: string };
export type MacroKey = 'calories' | 'protein' | 'carbs' | 'fat';
export type Macros = Record<MacroKey, number>;
export type MacrosAnswer = { style: string; own?: Partial<Macros> };
export type Answer = string | number | (string | number)[] | Limitations | TrainingDays | MacrosAnswer;
export type Answers = Partial<Record<string, Answer>>;

export type QuizExercise = { slug: string; name: string; aliases: string[]; equipment: string[] };

export type QuizState = {
  answers: Answers;
  /** Required questions still unanswered, in order. */
  missing: string[];
  complete: boolean;
  /** Questions not asked, given the other answers. */
  skipped?: string[];
};

export type Quiz = QuizState & {
  version: number;
  questions: Question[];
  exercises: QuizExercise[];
};

export function getQuiz(): Promise<Quiz> {
  return send<Quiz>('GET', 'quiz');
}

/** Save some answers. null clears one. A rejected save throws an ApiError with `fields`. */
export function saveQuiz(answers: Record<string, Answer | null>): Promise<QuizState> {
  return send<QuizState>('PUT', 'quiz', { answers });
}

// The profile: the same kind of questions, with targets worked out from the answers.

export type Targets = Macros & {
  style: string;
  /** What the person burns at rest and in a day, in kcal. */
  resting: number;
  daily: number;
  /** Expected change in weight a week at these calories, in kg: negative when losing. */
  kg_per_week: number;
};

export type ProfileState = QuizState & {
  skipped: string[];
  /** Null until the profile is complete. */
  targets: Targets | null;
};

export type Profile = ProfileState & {
  version: number;
  questions: Question[];
};

export function getProfile(): Promise<Profile> {
  return send<Profile>('GET', 'profile');
}

/** Save some answers. null clears one. Heights in cm, weights in kg. */
export function saveProfile(answers: Record<string, Answer | null>): Promise<Profile> {
  return send<Profile>('PUT', 'profile', { answers });
}

/** The message for one question from a rejected save, if there is one. */
export function fieldError(error: unknown, id: string): string | null {
  if (!(error instanceof ApiError)) {
    return null;
  }
  const fields = error.body.fields;
  if (typeof fields !== 'object' || fields === null) {
    return null;
  }
  const message = (fields as Record<string, unknown>)[id];
  return typeof message === 'string' ? message : null;
}

// Programs. Making one takes a minute or so: the server answers at once with a program that is
// generating, and the app polls until it is a draft or has failed.

export type Target = { unit: 'reps' | 'seconds' | 'metres'; min: number; max: number };

export type ProgramSlot = {
  id: number;
  position: number;
  exercise: { slug: string; name: string; category: string };
  sets: number;
  target: Target;
  /** Reps in reserve in the hardest week; each week's own figure is in its targets. */
  rir: number | null;
  rest_seconds: number;
  superset: string | null;
  note: string | null;
  reason: string;
};

export type ProgramSession = {
  id: number;
  code: string;
  /** Lifting (training) or cardio. */
  kind: 'training' | 'cardio';
  /** An easy cardio session on a free day, or the bonus session: offered, not counted on. */
  optional: boolean;
  /** The one week the session is in (the bonus, in the hardest week); null for every week. */
  only_week: number | null;
  name: string;
  focus: string;
  /** ISO day: 1 is Monday. */
  weekday: number;
  minutes: number;
  /**
   * The cardio machine to warm up on, picked by code from the person's equipment. Null for easy
   * cardio (it is its own warm-up) or when they have no machine (a brisk walk).
   */
  warm_up: { slug: string; name: string } | null;
  slots: ProgramSlot[];
};

export type ProgramWeek = {
  number: number;
  label: string;
  note: string;
  /** What the week means for cardio days. */
  cardio_note: string;
  deload: boolean;
  /** The Monday the week starts on, once the program has started. */
  starts_on: string | null;
  days: { session_id: number; date: string | null; workout: DayWorkout | null }[];
  /** Each slot this week: cardio days build towards the hardest week, so their targets change too. */
  targets: {
    slot_id: number;
    sets: number;
    min: number;
    max: number;
    rir: number | null;
    /** The last set goes to failure (machines and cables). Missing from copies kept before it existed. */
    all_out?: boolean;
  }[];
};

/** A session's workout in one week, as the program shows it. */
export type DayWorkout = {
  id: string;
  status: 'open' | 'finished';
  /** The calendar day it was done on, in the person's time zone. */
  done_on: string;
  started_at: string | null;
  finished_at: string | null;
  /** Sets logged. */
  sets: number;
};

export type Failure = { code: string; message: string; revision: boolean };

export type Program = {
  id: number;
  status: 'generating' | 'draft' | 'failed' | 'active' | 'archived';
  rationale: string | null;
  revises_id: number | null;
  revision_note: string | null;
  start_date: string | null;
  created_at: string;
  finished_at: string | null;
  started_at: string | null;
  answers: Answers;
  failure: Failure | null;
  sessions: ProgramSession[];
  weeks: ProgramWeek[];
};

export type CurrentProgram = { program: Program | null; failure: Failure | null };

export function getCurrentProgram(): Promise<CurrentProgram> {
  return send<CurrentProgram>('GET', 'programs/current');
}

export function getProgram(id: number): Promise<{ program: Program }> {
  return send<{ program: Program }>('GET', `programs/${id}`);
}

export function makeProgram(): Promise<{ program: Program }> {
  return send<{ program: Program }>('POST', 'programs');
}

export function reviseProgram(id: number, note: string): Promise<{ program: Program }> {
  return send<{ program: Program }>('POST', `programs/${id}/revise`, { note });
}

export function startProgram(id: number, week: 'this' | 'next'): Promise<{ program: Program }> {
  return send<{ program: Program }>('POST', `programs/${id}/start`, { week });
}

/** Run a program again once its four weeks are over: a copy, started on that Monday. */
export function repeatProgram(id: number, week: 'this' | 'next'): Promise<{ program: Program }> {
  return send<{ program: Program }>('POST', `programs/${id}/repeat`, { week });
}

export type Named = { value: string; label: string };

export type Exercise = {
  slug: string;
  name: string;
  category: string;
  pattern: string;
  level: string | null;
  load_type: string;
  programmable: boolean;
  equipment: Named[];
  primary_muscle: Named | null;
  secondary_muscles: Named[];
  cues: string[];
  instructions: string[];
  aliases: string[];
};

export function getExercise(slug: string): Promise<{ exercise: Exercise }> {
  return send<{ exercise: Exercise }>('GET', `exercises/${encodeURIComponent(slug)}`);
}

// Gym mode. Workouts and sets get their ids on the phone; changes are sent in order with
// POST /api/sync, and sending one again changes nothing.

/** What a set records, decided on the server from the exercise. */
export type SetKind = 'weight_reps' | 'band_reps' | 'reps' | 'assist_weight' | 'assist_band' | 'hold' | 'cardio' | 'carry';
/** What the weight means, for the words next to the number. */
export type WeightMeans = 'total' | 'plates_added' | 'one_dumbbell' | 'one_kettlebell' | 'per_hand' | 'ball' | 'help' | 'machine';
export type Band = 'light' | 'medium' | 'heavy' | 'extra_heavy';
export type WeightUnit = 'lb' | 'kg';

export type SetValues = {
  weight: number | null;
  unit: WeightUnit | null;
  band: Band | null;
  reps: number | null;
  seconds: number | null;
  metres: number | null;
  /** Reps left at the end of the set: 0 to 4, where 4 means 4 or more. */
  rir: number | null;
};

export type LoggedSet = SetValues & {
  id: string;
  workout: string;
  slot_id: number;
  /** The set's number within its exercise, from 1. */
  set: number;
  logged_at: string;
  /** Whether it was a best when it was logged. */
  best: boolean;
};

export type Workout = {
  id: string;
  program_id: number;
  session_id: number;
  session_name: string;
  week: number;
  done_on: string;
  status: 'open' | 'finished';
  /** Finished by the server, 4 hours after its last change. */
  auto_finished: boolean;
  started_at: string | null;
  finished_at: string | null;
  note: string | null;
  sets: LoggedSet[];
};

export type GymExercise = {
  slug: string;
  name: string;
  kind: SetKind;
  weight: WeightMeans | null;
  cues: string[];
  instructions: string[];
};

export type LastTime = {
  workout: string;
  date: string;
  slot_id: number;
  sets: SetValues[];
  /** From this slot, or from the same exercise elsewhere (another session or program). */
  source: 'slot' | 'exercise';
};

/** Everything the gym screens need. */
export type Gym = {
  today: string;
  units: WeightUnit;
  week: number | null;
  program: Program | null;
  /** By exercise slug. */
  exercises: Record<string, GymExercise>;
  /** By slot id. */
  last: Record<string, LastTime>;
  /** By exercise slug: the sets nothing else beats, to judge the next set against. */
  bests: Record<string, SetValues[]>;
  open: Workout[];
};

export type Change =
  | { type: 'start'; id: string; at: string; session_id: number; week: number; date: string }
  | ({ type: 'set'; id: string; at: string; workout: string; slot_id: number; set: number; logged_at: string } & SetValues)
  | { type: 'remove'; id: string; at: string }
  | { type: 'finish'; id: string; at: string; note?: string | null }
  // Food: the whole entry each time, the newest wins; a removed entry stays removed.
  | { type: 'food'; id: string; at: string; date: string; meal: Meal; food: Food; amount: number; unit: FoodUnit; source: FoodSource; reference: string | null }
  | { type: 'food_remove'; id: string; at: string }
  /** A food is its name and serving, so the star on any entry finds the same favourite. */
  | { type: 'favourite'; id: string; at: string; food: Food; starred: boolean; reference: string | null }
  /** The day's body weight, in kg: one a day. */
  | { type: 'weight'; id: string; at: string; date: string; kg: number };

export type ChangeResult = { id: string; status: 'saved' | 'refused'; error?: string };

export function getGym(): Promise<Gym> {
  return send<Gym>('GET', 'gym');
}

/**
 * Send changes made on this phone by `owner`. The server refuses them (409) if someone else is
 * signed in, so they are never saved to another account.
 */
export function sync(changes: Change[], owner: number): Promise<{ results: ChangeResult[] }> {
  return send<{ results: ChangeResult[] }>('POST', 'sync', { changes, account: owner });
}

export function getWorkout(id: string): Promise<{ workout: Workout }> {
  return send<{ workout: Workout }>('GET', `workouts/${encodeURIComponent(id)}`);
}

export type History = {
  exercise: { slug: string; name: string; kind: SetKind; weight: WeightMeans | null };
  /** The last five workouts with the exercise, newest first. */
  workouts: { id: string; date: string; session_name: string; sets: LoggedSet[] }[];
  best: SetValues | null;
};

export function getHistory(slug: string): Promise<History> {
  return send<History>('GET', `exercises/${encodeURIComponent(slug)}/history`);
}

// Food (docs/specs/food-tracking.md). Adding, changing and removing foods, stars and weights go
// through sync with the gym's changes, so they wait on the phone with no signal.

export type Meal = 'breakfast' | 'lunch' | 'dinner' | 'snacks';
/** An amount is a number of servings, or grams when the serving's weight is known. */
export type FoodUnit = 'serving' | 'g';
export type FoodSource = 'search' | 'barcode' | 'usual' | 'hand' | 'quick';

/** Calories are always known; the rest can be unknown (null) for a food added by hand. */
export type Numbers = { calories: number; protein: number | null; carbs: number | null; fibre: number | null; fat: number | null };
/** A food and its numbers for one serving. Carbs are total carbohydrate, fibre included. */
export type Food = Numbers & { name: string; serving: string; serving_g: number | null };

export type FoodEntry = {
  id: string;
  meal: Meal;
  food: Food;
  amount: number;
  unit: FoodUnit;
  /** The numbers for what was eaten. */
  eaten: Numbers;
  source: FoodSource;
  reference: string | null;
  favourite: boolean;
};

export type Totals = { calories: number; protein: number; carbs: number; fibre: number; fat: number };

export type FoodDay = {
  date: string;
  meals: Record<Meal, FoodEntry[]>;
  totals: Totals;
  /** The day's body weight in kg, if one was recorded. */
  weight: number | null;
  /** Null until the profile is done. */
  targets: Targets | null;
  /** The person's today, in their time zone. */
  today: string;
};

export type Usual = {
  food: Food;
  /** The amount last eaten (a favourite not eaten lately: one serving). */
  amount: number;
  unit: FoodUnit;
  reference: string | null;
  favourite: boolean;
  times: number;
  last_eaten: string | null;
  /** How many times it was eaten at each meal. */
  meals: Record<Meal, number>;
};

/** A day: today when no date is given. */
export function getFoodDay(date?: string): Promise<FoodDay> {
  return send<FoodDay>('GET', date === undefined ? 'food/day' : `food/day?date=${encodeURIComponent(date)}`);
}

export function getUsuals(): Promise<{ usuals: Usual[] }> {
  return send<{ usuals: Usual[] }>('GET', 'food/usuals');
}

/** What someone ate, in their own words: one food for each thing named. Needs a signal. */
export function searchFoods(query: string): Promise<{ foods: Food[] }> {
  return send<{ foods: Food[] }>('POST', 'food/search', { query });
}

/** The food for a barcode; `guess` when it was not in the barcode database. */
export function lookupBarcode(code: string): Promise<{ food: Food; guess: boolean; reference: string }> {
  return send<{ food: Food; guess: boolean; reference: string }>('GET', `food/barcode/${encodeURIComponent(code)}`);
}
