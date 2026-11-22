import { ApiException } from '@/api/client';

/** Turns an ApiException (incl. field-level validation errors) into one readable line. */
export function errText(err: unknown): string {
  if (err instanceof ApiException) {
    const fields = (err.data as { error?: { fields?: Record<string, string[]> } } | undefined)?.error?.fields;
    const first = fields && Object.values(fields)[0]?.[0];
    return first ?? err.message;
  }
  return 'Something went wrong. Please try again.';
}

export function fmtDate(iso: string | null | undefined): string {
  if (!iso) return '—';
  return new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}

export function ageLabel(hours: number | null | undefined): string {
  if (hours == null) return '—';
  if (hours < 1) return 'just now';
  if (hours < 48) return `${hours}h waiting`;
  return `${Math.floor(hours / 24)}d waiting`;
}

export const FLAG_TEXT: Record<string, string> = {
  phone_number: 'looks like a phone number',
  email_address: 'looks like an email address',
  messaging_link: 'links to a messaging service',
  external_link: 'contains a link',
};
