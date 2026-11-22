/**
 * Where to send a customer after a confirmed checkout. Only an in-app directory listing path is accepted, so a crafted
 * link can never turn the checkout page into an open redirect.
 */
export function safeReturnPath(raw: string | null | undefined): string | null {
  if (!raw) return null;
  let path: string;
  try {
    path = decodeURIComponent(raw);
  } catch {
    return null;
  }
  if (!/^\/directory\/[a-z0-9-]+\/[a-z0-9-]+$/i.test(path)) return null;
  return path;
}
