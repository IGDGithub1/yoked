import { useEffect, useRef, useState } from 'react';
import { ApiError, type Program, type Target } from './api';

/** Helpers shared by the screens: routing, dates and formatting. */

export const DAY_NAMES = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

// Routing: the hash, split into parts. A new view starts at the top.

export function useRoute(): string[] {
  const [hash, setHash] = useState(() => window.location.hash);
  useEffect(() => {
    const changed = () => {
      setHash(window.location.hash);
      window.scrollTo(0, 0);
    };
    window.addEventListener('hashchange', changed);
    return () => window.removeEventListener('hashchange', changed);
  }, []);
  return hash
    .replace(/^#\/?/, '')
    .split('/')
    .filter((part) => part !== '')
    .map(decodeURIComponent);
}

export function useFocusOnMount() {
  const ref = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    ref.current?.focus();
  }, []);
  return ref;
}

export function weekNumber(part: string | undefined, program: Program | null): number {
  const n = Number(part);
  const count = program?.weeks.length ?? 4;
  return Number.isInteger(n) && n >= 1 && n <= count ? n : 1;
}

/** The week a started program is in today: 1 before it starts, the last one after it ends. */
export function currentWeek(program: Program, today: string): number {
  if (program.start_date === null) {
    return 1;
  }
  const days = Math.floor((parseDate(today).getTime() - parseDate(program.start_date).getTime()) / 86_400_000);
  return Math.min(Math.max(Math.floor(days / 7) + 1, 1), program.weeks.length || 1);
}

// Formatting

export function target(t: Target): string {
  const range = (format: (n: number) => string) =>
    t.min === t.max ? format(t.max) : `${format(t.min)}–${format(t.max)}`;
  switch (t.unit) {
    case 'reps':
      return range(String);
    case 'metres':
      return `${range(String)} m`;
    case 'seconds':
      // Long efforts read better in minutes.
      return t.min >= 120 && t.min % 60 === 0 && t.max % 60 === 0
        ? `${range((n) => String(n / 60))} min`
        : `${range(String)} s`;
  }
}

/**
 * "per side", "per leg" or "per arm", when the coach's note says the reps are counted that way.
 * The note itself is one tap away, so the target says it.
 */
export function perSide(note: string | null): string | null {
  const found = note?.match(/\b(?:per|for each|on each) (side|leg|arm)\b/i);
  return found?.[1] ? `per ${found[1].toLowerCase()}` : null;
}

/** The effort in plain words: "Stop 2 reps short", "Stop 1 rep short", or "All out" at 0. */
export function effortText(rir: number | null): string | null {
  if (rir === null) {
    return null;
  }
  return rir === 0 ? 'All out' : `Stop ${rir} rep${rir === 1 ? '' : 's'} short`;
}

export function duration(seconds: number): string {
  const nbsp = '\u00a0';
  if (seconds < 120) {
    return `${seconds}${nbsp}s`;
  }
  const minutes = Math.floor(seconds / 60);
  const rest = seconds % 60;
  if (rest === 0) {
    return `${minutes}${nbsp}min`;
  }
  return rest === 30 ? `${minutes}½${nbsp}min` : `${minutes}${nbsp}min ${rest}${nbsp}s`;
}

export function message(e: unknown): string {
  return e instanceof ApiError || e instanceof Error ? e.message : 'Something went wrong. Try again.';
}

// Dates are calendar days (YYYY-MM-DD) in the person's own time zone.

export function parseDate(iso: string): Date {
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y ?? 1970, (m ?? 1) - 1, d ?? 1);
}

export function isoDate(date: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function addDays(date: Date, days: number): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
}

export function mondayOf(date: Date): Date {
  return addDays(date, -((date.getDay() + 6) % 7));
}

export function longDate(date: Date): string {
  return date.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' });
}

export function weekRange(monday: string): string {
  const start = parseDate(monday);
  const end = addDays(start, 6);
  const format = (d: Date) => d.toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
  return `${format(start)} to ${format(end)}`;
}
