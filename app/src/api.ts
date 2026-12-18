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
