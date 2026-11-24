import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { FLAG_TEXT } from '@/lib/marketplaceFormat';

export const INPUT =
  'w-full rounded-lg border border-brand-hairline bg-brand-surface px-3 py-2 text-sm focus:border-brand-navy focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30';
export const BTN_PRIMARY =
  'rounded-lg bg-brand-navy px-4 py-2 text-sm font-bold text-white hover:bg-brand-navy-dark disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';
export const BTN_ORANGE =
  'rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-brand-ink hover:brightness-95 disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-amber';
export const BTN_GHOST =
  'rounded-lg border border-brand-hairline bg-brand-surface px-3 py-1.5 text-sm font-semibold text-brand-charcoal hover:bg-brand-canvas disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';
export const BTN_DANGER =
  'rounded-lg border border-brand-danger/40 px-3 py-1.5 text-sm font-semibold text-brand-danger hover:bg-brand-danger/10 disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-danger';

const TONES: Record<string, string> = {
  green: 'bg-brand-success/10 text-emerald-800',
  amber: 'bg-brand-amber/15 text-orange-900',
  red: 'bg-brand-danger/10 text-brand-danger',
  navy: 'bg-brand-navy-soft text-brand-navy',
  grey: 'bg-brand-hairline text-brand-charcoal-soft',
};

const STATUS_TONE: Record<string, string> = {
  verified: 'green', published: 'green', approved: 'green', active: 'green',
  submitted: 'amber', pending: 'amber', scheduled: 'amber', expired: 'amber', paused: 'amber',
  rejected: 'red', suspended: 'red', stopped: 'red',
  draft: 'grey', unpaid: 'grey', archived: 'grey',
};

export function StatusBadge({ status, label }: { status: string; label?: string }) {
  return (
    <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold capitalize ${TONES[STATUS_TONE[status] ?? 'grey']}`}>
      {label ?? status}
    </span>
  );
}

export function Notice({ tone = 'navy', title, children }: { tone?: 'navy' | 'amber' | 'red' | 'green'; title?: string; children: ReactNode }) {
  const role = tone === 'red' ? 'alert' : 'status';
  return (
    <div role={role} className={`rounded-xl border p-4 text-sm ${tone === 'red' ? 'border-brand-danger/30 bg-brand-danger/5' : tone === 'amber' ? 'border-brand-amber/30 bg-brand-amber-soft' : tone === 'green' ? 'border-brand-success/30 bg-brand-success/5' : 'border-brand-navy/20 bg-brand-navy-soft'}`}>
      {title && <p className="font-bold text-brand-ink">{title}</p>}
      <div className="text-brand-charcoal">{children}</div>
    </div>
  );
}

export function Card({ title, action, children }: { title?: string; action?: ReactNode; children: ReactNode }) {
  return (
    <section className="rounded-xl border border-brand-hairline bg-brand-surface p-5">
      {(title || action) && (
        <div className="mb-3 flex items-center justify-between gap-3">
          {title && <h2 className="font-bold text-brand-ink">{title}</h2>}
          {action}
        </div>
      )}
      {children}
    </section>
  );
}

export function Field({ label, htmlFor, hint, children }: { label: string; htmlFor: string; hint?: string; children: ReactNode }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="mb-1 block text-xs font-bold text-brand-charcoal">{label}</label>
      {children}
      {hint && <p className="mt-1 text-xs text-brand-muted">{hint}</p>}
    </div>
  );
}


export function FlagList({ flags }: { flags?: string[] }) {
  if (!flags || flags.length === 0) return null;
  return (
    <p className="mt-1 text-xs font-semibold text-brand-danger">
      ⚠ Text {flags.map((f) => FLAG_TEXT[f] ?? f).join(', ')} — contact details are shared only through the platform.
    </p>
  );
}

/** A reason box + confirm, used for every reject / suspend / stop (the server requires a written reason). */
export function ReasonForm({ label, confirm, tone = 'danger', onSubmit, onCancel, busy }: {
  label: string; confirm: string; tone?: 'danger' | 'primary'; busy?: boolean;
  onSubmit: (reason: string) => void; onCancel: () => void;
}) {
  const [reason, setReason] = useState('');
  const valid = reason.trim().length >= 5;
  const id = useId();
  return (
    <form
      onSubmit={(e) => { e.preventDefault(); if (valid) onSubmit(reason.trim()); }}
      className="mt-3 space-y-2 rounded-lg border border-brand-hairline bg-brand-canvas p-3"
    >
      <label htmlFor={id} className="block text-xs font-bold text-brand-charcoal">{label}</label>
      <textarea id={id} value={reason} onChange={(e) => setReason(e.target.value)} rows={2} className={INPUT} placeholder="At least 5 characters — shown to the vendor and kept in the audit log" />
      <div className="flex gap-2">
        <button type="submit" disabled={!valid || busy} className={tone === 'danger' ? BTN_DANGER : BTN_PRIMARY}>{confirm}</button>
        <button type="button" onClick={onCancel} className={BTN_GHOST}>Cancel</button>
      </div>
    </form>
  );
}
