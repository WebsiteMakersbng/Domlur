const API_BASE = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api/v1';
const TOKEN_KEY = 'flatxhub_token';

/** A failed API call, carrying the server's machine-readable code so callers can branch without parsing strings. */
export class ApiException extends Error {
  code: string;
  status?: number;
  data?: unknown;

  constructor(code: string, message: string, status?: number, data?: unknown) {
    super(message);
    this.code = code;
    this.status = status;
    this.data = data;
  }

  get isAuth() {
    return this.code === 'unauthenticated';
  }

  get isQuota() {
    return this.code === 'quota_exceeded';
  }
}

interface Envelope<T> {
  ok: boolean;
  data?: T;
  meta?: Record<string, unknown>;
  message?: string;
  error?: { code: string; message: string };
}

type Query = Record<string, string | number | boolean | string[] | number[] | null | undefined>;

function getToken(): string | null {
  return localStorage.getItem(TOKEN_KEY);
}

export function setToken(token: string | null) {
  if (token) localStorage.setItem(TOKEN_KEY, token);
  else localStorage.removeItem(TOKEN_KEY);
}

export function isSignedIn(): boolean {
  return getToken() !== null;
}

/** Drops null/empty params and flattens arrays to CSV, matching the API's input_list() expectation. */
function buildQueryString(query?: Query): string {
  if (!query) return '';
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (value === null || value === undefined) continue;
    if (Array.isArray(value)) {
      if (value.length === 0) continue;
      params.set(key, value.join(','));
    } else if (value === '') {
      continue;
    } else {
      params.set(key, String(value));
    }
  }
  const qs = params.toString();
  return qs ? `?${qs}` : '';
}

async function sendWithMeta<T>(
  path: string,
  init: RequestInit,
  query?: Query
): Promise<{ data: T; meta?: Record<string, unknown> }> {
  const token = getToken();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(init.body && !(init.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  };

  let res: Response;
  try {
    res = await fetch(`${API_BASE}${path}${buildQueryString(query)}`, { ...init, headers });
  } catch {
    throw new ApiException('network_error', 'Cannot reach the server. Check that the API is running.');
  }

  let body: Envelope<T> | null = null;
  try {
    body = await res.json();
  } catch {
    throw new ApiException('bad_response', `Unexpected response from the server (HTTP ${res.status}).`, res.status);
  }

  if (body?.ok) {
    return { data: body.data as T, meta: body.meta };
  }

  throw new ApiException(
    body?.error?.code ?? 'server_error',
    body?.error?.message ?? 'Something went wrong.',
    res.status,
    body
  );
}

async function send<T>(path: string, init: RequestInit, query?: Query): Promise<T> {
  return (await sendWithMeta<T>(path, init, query)).data;
}

/** Fetches a protected binary (e.g. a banner creative) with the login token — an <img> tag cannot send one. */
async function fetchBlob(path: string): Promise<Blob> {
  const token = getToken();
  let res: Response;
  try {
    res = await fetch(`${API_BASE}${path}`, { headers: token ? { Authorization: `Bearer ${token}` } : {} });
  } catch {
    throw new ApiException('network_error', 'Cannot reach the server. Check that the API is running.');
  }
  if (!res.ok) throw new ApiException('not_found', 'Image unavailable.', res.status);
  return res.blob();
}

/** Absolute URL for a public API path such as a sponsored banner image. */
export function apiUrl(path: string): string {
  return `${API_BASE}${path}`;
}

export const api = {
  blob: fetchBlob,
  get: <T>(path: string, query?: Query) => send<T>(path, { method: 'GET' }, query),
  getWithMeta: <T>(path: string, query?: Query) => sendWithMeta<T>(path, { method: 'GET' }, query),
  post: <T>(path: string, body?: unknown, query?: Query) =>
    send<T>(path, { method: 'POST', body: body instanceof FormData ? body : JSON.stringify(body ?? {}) }, query),
  put: <T>(path: string, body?: unknown) =>
    send<T>(path, { method: 'PUT', body: JSON.stringify(body ?? {}) }),
  // PHP never populates $_FILES for a raw PUT request, so a PUT route with a
  // file upload has to be spoofed as POST + `_method=PUT` — Laravel's
  // documented workaround for this PHP limitation.
  putForm: <T>(path: string, form: FormData) => {
    form.append('_method', 'PUT');
    return send<T>(path, { method: 'POST', body: form });
  },
  delete: <T>(path: string, query?: Query) => send<T>(path, { method: 'DELETE' }, query),
};
