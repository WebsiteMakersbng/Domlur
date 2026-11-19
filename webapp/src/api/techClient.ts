import { ApiException } from './client';

/**
 * A fully separate API client for the technician section — its own token,
 * its own storage key. Deliberately does not import or share state with
 * client.ts's `api` object: a technician's session must never collide with
 * (or be cleared by) a PM/tenant/admin session in the same browser, and vice
 * versa. Only ApiException is shared, since it's just an error shape, not state.
 */
const API_BASE = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api/v1';
const TECH_TOKEN_KEY = 'flatxhub_tech_token';

interface Envelope<T> {
  ok: boolean;
  data?: T;
  message?: string;
  error?: { code: string; message: string };
}

function getTechToken(): string | null {
  return localStorage.getItem(TECH_TOKEN_KEY);
}

export function setTechToken(token: string | null) {
  if (token) localStorage.setItem(TECH_TOKEN_KEY, token);
  else localStorage.removeItem(TECH_TOKEN_KEY);
}

export function isTechSignedIn(): boolean {
  return getTechToken() !== null;
}

async function send<T>(path: string, init: RequestInit): Promise<T> {
  const token = getTechToken();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(init.body && !(init.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  };

  let res: Response;
  try {
    res = await fetch(`${API_BASE}${path}`, { ...init, headers });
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
    return body.data as T;
  }

  throw new ApiException(body?.error?.code ?? 'server_error', body?.error?.message ?? 'Something went wrong.', res.status, body);
}

export const techApi = {
  get: <T>(path: string) => send<T>(path, { method: 'GET' }),
  post: <T>(path: string, body?: unknown) =>
    send<T>(path, { method: 'POST', body: body instanceof FormData ? body : JSON.stringify(body ?? {}) }),
  put: <T>(path: string, body?: unknown) => send<T>(path, { method: 'PUT', body: JSON.stringify(body ?? {}) }),
};
