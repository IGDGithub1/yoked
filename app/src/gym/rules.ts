import type {
  Band,
  LastTime,
  LoggedSet,
  ProgramSession,
  ProgramSlot,
  ProgramWeek,
  SetKind,
  SetValues,
  Target,
  WeightMeans,
  WeightUnit,
} from '../api';
import { target } from '../lib';

/**
 * The rules of logging on the phone. The checks and "best yet" are copies of the server's
 * (src/Workouts/SetValues.php and Best.php): the two must agree, so a set the app accepts is
 * never refused, and the phone can mark a best with no signal.
 */

export const BANDS: Band[] = ['light', 'medium', 'heavy', 'extra_heavy'];
export const BAND_LABEL: Record<Band, string> = {
  light: 'Light',
  medium: 'Medium',
  heavy: 'Heavy',
  extra_heavy: 'Extra heavy',
};

const MAX_REPS = 100;
const MAX_HOLD_SECONDS = 600;
const MAX_CARDIO_SECONDS = 10800;
const MAX_METRES = 1000;
const MAX_WEIGHT: Record<WeightUnit, number> = { kg: 700, lb: 1500 };
const KG_PER_LB = 0.45359237;
const SAME_KG = 0.01;

/** What a set of this kind asks for. */
export function asks(kind: SetKind) {
  return {
    weight: kind === 'weight_reps' || kind === 'assist_weight' || kind === 'carry',
    band: kind === 'band_reps' || kind === 'assist_band',
    reps: ['weight_reps', 'band_reps', 'reps', 'assist_weight', 'assist_band'].includes(kind),
    seconds: kind === 'hold' || kind === 'cardio',
    metres: kind === 'carry',
  };
}

export function isTimed(kind: SetKind): boolean {
  return kind === 'hold' || kind === 'cardio';
}

export const EMPTY: SetValues = { weight: null, unit: null, band: null, reps: null, seconds: null, metres: null, rir: null };

/** The reason a set cannot be logged, in the server's words, or null when it can. */
export function problem(kind: SetKind, v: SetValues): string | null {
  const a = asks(kind);
  if (a.weight) {
    if (v.unit === null) {
      return 'Say whether the weight is in lb or kg.';
    }
    const max = MAX_WEIGHT[v.unit];
    if (v.weight === null || !Number.isFinite(v.weight) || v.weight < 0 || v.weight > max || Math.abs(Math.round(v.weight * 100) - v.weight * 100) > 1e-6) {
      return `Enter a weight from 0 to ${max} ${v.unit}, with at most two decimals.`;
    }
  }
  if (a.band && v.band === null) {
    return 'Choose the band: light, medium, heavy or extra heavy.';
  }
  if (a.reps && !whole(v.reps, 0, MAX_REPS)) {
    return `Enter the reps, from 0 to ${MAX_REPS}.`;
  }
  if (a.seconds && !whole(v.seconds, 1, kind === 'cardio' ? MAX_CARDIO_SECONDS : MAX_HOLD_SECONDS)) {
    return kind === 'cardio' ? 'Enter a time of up to 3 hours.' : 'Enter a time of up to 10 minutes.';
  }
  if (a.metres && !whole(v.metres, 1, MAX_METRES)) {
    return `Enter a distance from 1 to ${MAX_METRES} metres.`;
  }
  return null;
}

/** Only the fields this kind records, so the server never refuses a stray one. */
export function clean(kind: SetKind, v: SetValues): SetValues {
  const a = asks(kind);
  return {
    weight: a.weight ? v.weight : null,
    unit: a.weight ? v.unit : null,
    band: a.band ? v.band : null,
    reps: a.reps ? v.reps : null,
    seconds: a.seconds ? v.seconds : null,
    metres: a.metres ? v.metres : null,
    rir: a.reps ? v.rir : null,
  };
}

function whole(n: number | null, min: number, max: number): boolean {
  return n !== null && Number.isInteger(n) && n >= min && n <= max;
}

// Bests

function kilograms(v: SetValues): number | null {
  return v.weight === null || v.unit === null ? null : v.unit === 'lb' ? v.weight * KG_PER_LB : v.weight;
}

function rank(band: Band | null): number | null {
  return band === null ? null : BANDS.indexOf(band) + 1;
}

/** Whether `earlier` matches or beats `set` on every count. */
export function covers(kind: SetKind, earlier: SetValues, set: SetValues): boolean {
  const atLeast = (a: number | null, b: number | null, slack = 0) => a !== null && b !== null && a >= b - slack;
  const atMost = (a: number | null, b: number | null, slack = 0) => a !== null && b !== null && a <= b + slack;
  switch (kind) {
    case 'weight_reps':
      return atLeast(kilograms(earlier), kilograms(set), SAME_KG) && atLeast(earlier.reps, set.reps);
    case 'band_reps':
      return atLeast(rank(earlier.band), rank(set.band)) && atLeast(earlier.reps, set.reps);
    case 'reps':
      return atLeast(earlier.reps, set.reps);
    case 'assist_weight':
      return atMost(kilograms(earlier), kilograms(set), SAME_KG) && atLeast(earlier.reps, set.reps);
    case 'assist_band':
      return atMost(rank(earlier.band), rank(set.band)) && atLeast(earlier.reps, set.reps);
    case 'hold':
      return atLeast(earlier.seconds, set.seconds);
    case 'carry':
      return atLeast(kilograms(earlier), kilograms(set), SAME_KG) && atLeast(earlier.metres, set.metres);
    case 'cardio':
      return true;
  }
}

/** A best: something to beat, and nothing earlier matches or beats it. Never a set of 0 reps. */
export function isBest(kind: SetKind, set: SetValues, earlier: SetValues[]): boolean {
  if (earlier.length === 0 || kind === 'cardio' || (asks(kind).reps && set.reps === 0)) {
    return false;
  }
  return !earlier.some((other) => covers(kind, other, set));
}

/** The sets nothing else covers. */
export function frontier(kind: SetKind, sets: SetValues[]): SetValues[] {
  if (kind === 'cardio') {
    return [];
  }
  return sets.filter(
    (set, i) => !sets.some((other, j) => i !== j && covers(kind, other, set) && (!covers(kind, set, other) || j < i)),
  );
}

// Units

/** A weight in the account's unit, rounded to 0.5 lb or 0.25 kg when it was logged in the other. */
export function inUnit(weight: number, from: WeightUnit, to: WeightUnit): number {
  if (from === to) {
    return weight;
  }
  return to === 'kg' ? Math.round((weight * KG_PER_LB) / 0.25) * 0.25 : Math.round(weight / KG_PER_LB / 0.5) * 0.5;
}

/** How far one press of a stepper moves the number. */
export function step(field: 'weight' | 'reps' | 'seconds' | 'metres', kind: SetKind, units: WeightUnit): number {
  switch (field) {
    case 'weight':
      return units === 'kg' ? 2.5 : 5;
    case 'reps':
      return 1;
    case 'seconds':
      return kind === 'cardio' ? 60 : 5;
    case 'metres':
      return 5;
  }
}

// Words

/** The label above the weight, saying what the number means. */
export function weightLabel(means: WeightMeans | null, units: WeightUnit): string {
  switch (means) {
    case 'total':
      return `Total, with bar (${units})`;
    case 'plates_added':
      return `Plates added (${units})`;
    case 'one_dumbbell':
      return `Per dumbbell (${units})`;
    case 'one_kettlebell':
      return `Per kettlebell (${units})`;
    case 'per_hand':
      return `Per hand (${units})`;
    case 'ball':
      return `Ball (${units})`;
    case 'help':
      return `Help (${units})`;
    default:
      return `Weight (${units})`;
  }
}

export function number(n: number): string {
  return String(Math.round(n * 100) / 100);
}

/** 45 → "45 s", 90 → "1:30", 1200 → "20:00". */
export function clock(seconds: number): string {
  if (seconds < 60) {
    return `${seconds} s`;
  }
  const m = Math.floor(seconds / 60);
  const s = seconds % 60;
  return `${m}:${String(s).padStart(2, '0')}`;
}

function weightText(v: SetValues, units: WeightUnit): string {
  return v.weight === null || v.unit === null ? '' : `${number(inUnit(v.weight, v.unit, units))} ${units}`;
}

/** One set in words: "55 lb × 10", "Heavy band × 12", "45 s". */
export function setText(kind: SetKind, v: SetValues, units: WeightUnit): string {
  switch (kind) {
    case 'weight_reps':
      return `${weightText(v, units)} × ${v.reps ?? 0}`;
    case 'band_reps':
      return `${BAND_LABEL[v.band ?? 'medium']} band × ${v.reps ?? 0}`;
    case 'reps':
      return `${v.reps ?? 0} reps`;
    case 'assist_weight':
      return `${weightText(v, units)} help × ${v.reps ?? 0}`;
    case 'assist_band':
      return `${BAND_LABEL[v.band ?? 'medium']} band help × ${v.reps ?? 0}`;
    case 'hold':
    case 'cardio':
      return clock(v.seconds ?? 0);
    case 'carry':
      return `${weightText(v, units)} × ${v.metres ?? 0} m`;
  }
}

/** Several sets in words, sharing the weight where they can: "50 lb × 10, 10, 9". */
export function setsText(kind: SetKind, sets: SetValues[], units: WeightUnit): string {
  if (sets.length === 0) {
    return '';
  }
  const first = sets[0]!;
  const same = (key: 'weight' | 'band') =>
    sets.every((s) => (key === 'weight' ? weightText(s, units) === weightText(first, units) : s.band === first.band));
  const reps = sets.map((s) => s.reps ?? 0).join(', ');
  switch (kind) {
    case 'weight_reps':
    case 'assist_weight':
      return same('weight') ? `${weightText(first, units)}${kind === 'assist_weight' ? ' help' : ''} × ${reps}` : list();
    case 'band_reps':
    case 'assist_band':
      return same('band') ? `${BAND_LABEL[first.band ?? 'medium']} band${kind === 'assist_band' ? ' help' : ''} × ${reps}` : list();
    case 'reps':
      return `${reps} reps`;
    default:
      return list();
  }
  function list() {
    return sets.map((s) => setText(kind, s, units)).join(', ');
  }
}

/** "3 × 8–10 reps", "45 s", "3 × 20:00". */
/** "3 × 8–12 reps", "2 × 6–8 reps per side", "20–30 min": the program screen's wording too. */
export function targetText(sets: number, t: Target, per: string | null = null): string {
  const what = (t.unit === 'reps' ? `${target(t)} reps` : target(t)) + (per ? ` ${per}` : '');
  return sets === 1 && t.unit !== 'reps' ? what : `${sets} × ${what}`;
}

/** One line after a set that falls outside the range. It changes nothing by itself. */
export function rangeHint(kind: SetKind, reps: number | null, t: Target): string | null {
  if (t.unit !== 'reps' || reps === null || !asks(kind).reps) {
    return null;
  }
  if (reps >= t.max + 2) {
    switch (kind) {
      case 'weight_reps':
        return 'That was light: add weight for the next set.';
      case 'band_reps':
        return 'That was light: try a heavier band for the next set.';
      case 'assist_weight':
      case 'assist_band':
        return 'That was light: take less help for the next set.';
      default:
        return null;
    }
  }
  if (reps < t.min) {
    switch (kind) {
      case 'weight_reps':
        return `Below the range: take a little off, or keep it and aim for ${t.min}.`;
      case 'band_reps':
        return `Below the range: try a lighter band, or keep it and aim for ${t.min}.`;
      case 'assist_weight':
      case 'assist_band':
        return `Below the range: take a little more help, or keep it and aim for ${t.min}.`;
      default:
        return `Below the range: aim for ${t.min} on the next set.`;
    }
  }
  return null;
}

// The session as a plan: each exercise with this week's sets, target and effort.

export type PlanItem = {
  slot: ProgramSlot;
  sets: number;
  target: Target;
  rir: number | null;
  /** The last set goes to failure. */
  allOut: boolean;
  /** Superset letter, and this exercise's place in it ("1 of 2"). */
  group: string | null;
  place: number;
  groupSize: number;
};

export function plan(session: ProgramSession, week: ProgramWeek | undefined): PlanItem[] {
  const targets = new Map((week?.targets ?? []).map((t) => [t.slot_id, t]));
  return session.slots.map((slot) => {
    const planned = targets.get(slot.id);
    const members = slot.superset === null ? [] : session.slots.filter((s) => s.superset === slot.superset);
    return {
      slot,
      sets: planned?.sets ?? slot.sets,
      target: planned ? { ...slot.target, min: planned.min, max: planned.max } : slot.target,
      rir: planned?.rir ?? null,
      allOut: planned?.all_out ?? false,
      group: slot.superset,
      place: members.findIndex((s) => s.id === slot.id) + 1,
      groupSize: members.length,
    };
  });
}

/** Sets logged per slot. */
export function counts(sets: LoggedSet[]): Map<number, number> {
  const out = new Map<number, number>();
  for (const s of sets) {
    out.set(s.slot_id, (out.get(s.slot_id) ?? 0) + 1);
  }
  return out;
}

/** Whether an exercise has all its planned sets (or was skipped). */
export function isDone(item: PlanItem, done: Map<number, number>, skipped: Set<number>): boolean {
  return skipped.has(item.slot.id) || (done.get(item.slot.id) ?? 0) >= item.sets;
}

/**
 * The exercise to show when the workout opens: the first not done. In a superset, the member
 * that is a round behind.
 */
export function firstUp(items: PlanItem[], done: Map<number, number>, skipped: Set<number>): number | null {
  const first = items.find((i) => !isDone(i, done, skipped));
  if (!first) {
    return null;
  }
  if (first.group === null) {
    return first.slot.id;
  }
  const open = items.filter((i) => i.group === first.group && !isDone(i, done, skipped));
  const fewest = Math.min(...open.map((i) => done.get(i.slot.id) ?? 0));
  return (open.find((i) => (done.get(i.slot.id) ?? 0) === fewest) ?? first).slot.id;
}

/**
 * Where to go after logging a set of `slotId`, and whether to rest first. A superset takes turns
 * with no rest between its exercises, and rests after each round. After an exercise's last set,
 * the next exercise not done, with the rest running.
 */
export function afterLog(
  items: PlanItem[],
  slotId: number,
  done: Map<number, number>,
  skipped: Set<number>,
): { next: number | null; rest: boolean } {
  const index = items.findIndex((i) => i.slot.id === slotId);
  const item = items[index];
  if (!item) {
    return { next: firstUp(items, done, skipped), rest: true };
  }
  const count = (i: PlanItem) => done.get(i.slot.id) ?? 0;
  if (item.group !== null) {
    const members = items.filter((i) => i.group === item.group);
    const round = count(item);
    const later = members.slice(members.indexOf(item) + 1);
    const turn = later.find((i) => count(i) < round && !isDone(i, done, skipped));
    if (turn) {
      return { next: turn.slot.id, rest: false };
    }
    const open = members.filter((i) => !isDone(i, done, skipped));
    if (open.length > 0) {
      const fewest = Math.min(...open.map(count));
      return { next: open.find((i) => count(i) === fewest)!.slot.id, rest: true };
    }
  } else if (!isDone(item, done, skipped)) {
    return { next: item.slot.id, rest: true };
  }
  // On to the next exercise not done, after this one, then from the top.
  const order = [...items.slice(index + 1), ...items.slice(0, index)];
  const next = order.find((i) => !isDone(i, done, skipped));
  if (!next) {
    return { next: null, rest: false };
  }
  return { next: firstUp([next, ...items.filter((i) => i.group !== null && i.group === next.group && i !== next)], done, skipped), rest: true };
}

/**
 * The numbers the next set starts from: the set just logged, otherwise last time, otherwise the
 * target with no weight.
 */
export function prefill(args: {
  kind: SetKind;
  units: WeightUnit;
  setNumber: number;
  earlier: LoggedSet[];
  last: LastTime | undefined;
  target: Target;
  rir: number | null;
  askRir: boolean;
}): SetValues {
  const { kind, units, setNumber, earlier, last, target, rir, askRir } = args;
  const a = asks(kind);
  const previous = earlier[earlier.length - 1];
  const before = last ? (last.sets[setNumber - 1] ?? last.sets[last.sets.length - 1]) : undefined;
  const from = previous ?? before;
  const weight = a.weight && from?.weight != null && from.unit !== null ? inUnit(from.weight, from.unit, units) : null;
  let reps: number | null = null;
  if (a.reps) {
    reps = previous?.reps ?? (last?.source === 'slot' ? before?.reps : null) ?? (target.unit === 'reps' ? target.max : 8);
  }
  return {
    weight,
    unit: a.weight ? units : null,
    band: a.band ? (from?.band ?? null) : null,
    reps,
    seconds: a.seconds ? (target.unit === 'seconds' ? target.max : 60) : null,
    metres: a.metres ? (target.unit === 'metres' ? target.max : 20) : null,
    rir: a.reps && askRir ? rir : null,
  };
}

/** An id for a workout or set, made on the phone. */
export function uuid(): string {
  if (typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  const b = crypto.getRandomValues(new Uint8Array(16));
  b[6] = (b[6]! & 0x0f) | 0x40;
  b[8] = (b[8]! & 0x3f) | 0x80;
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}
