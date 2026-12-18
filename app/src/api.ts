/**
 * The one way the app talks to the server.
 *
 * Every write carries the CSRF token the server last handed out. If the server says the
 * token is stale (a 403 with `csrf_failed`), the client fetches a fresh one and retries the
 * request once, so a phone that slept overnight does not surface a confusing error.
 */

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
};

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

let csrfToken: string | null = null;

async function send<T>(method: Method, path: string, body?: unknown, retried = false): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
  }
  if (method !== 'GET' && csrfToken !== null) {
    headers['X-CSRF-Token'] = csrfToken;
  }

  let response: Response;
  try {
    response = await fetch(`/api/${path}`, {
      method,
      headers,
      credentials: 'same-origin',
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
  } catch {
    throw new ApiError(0, 'Could not reach the server. Check your connection and try again.', {});
  }

  const data = await readJson(response);
  if (typeof data.csrf === 'string') {
    csrfToken = data.csrf;
  }

  if (response.ok) {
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

export function getSession(): Promise<SessionState> {
  return send<SessionState>('GET', 'session');
}

export function signIn(email: string, password: string, remember: boolean): Promise<SessionState> {
  return send<SessionState>('POST', 'session', { email, password, remember });
}

export function signOut(): Promise<SessionState> {
  return send<SessionState>('DELETE', 'session');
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
  | 'text';

export type Option = { value: string | number; label: string };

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
};

export type Limitations = { areas: string[]; note: string };
export type Answer = string | number | (string | number)[] | Limitations;
export type Answers = Partial<Record<string, Answer>>;

export type QuizExercise = { slug: string; name: string; aliases: string[]; equipment: string[] };

export type QuizState = {
  answers: Answers;
  /** Required questions still unanswered, in order. */
  missing: string[];
  complete: boolean;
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
