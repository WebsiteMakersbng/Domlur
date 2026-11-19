import type { ApiException } from '@/api/client';

/** Surfaces the first field-specific validation message (e.g. "The phone field is required.")
 *  instead of the generic "Please check the fields you submitted." */
export function firstFieldError(err: ApiException): string | null {
  const fields = (err.data as { error?: { fields?: Record<string, string[]> } } | undefined)?.error?.fields;
  const firstKey = fields && Object.keys(fields)[0];
  return firstKey ? fields[firstKey][0] : null;
}
