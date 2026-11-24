import { useId, useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import { reportApi } from '@/api/marketplace';
import { ApiException } from '@/api/client';
import { useAuth } from '@/auth/AuthContext';
import { BTN_DANGER, BTN_GHOST, INPUT, Notice } from '@/components/marketplace/ui';
import { errText } from '@/lib/marketplaceFormat';

/** "Report this listing". Signed-in only; reporting never changes or hides the listing: staff review it. */
export function ReportListing({ slug, listingPath }: { slug: string; listingPath: string }) {
  const { isAuthenticated } = useAuth();
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState('');
  const [details, setDetails] = useState('');
  const id = useId();

  const reasons = useQuery({ queryKey: ['marketplace', 'report-reasons'], queryFn: reportApi.reasons, enabled: open, staleTime: Infinity });
  const send = useMutation({ mutationFn: () => reportApi.report(slug, { reason_code: reason, details: details.trim() || undefined }) });

  const already = send.error instanceof ApiException && send.error.code === 'already_reported';
  const needsDetails = reason === 'other' && details.trim().length === 0;

  if (!isAuthenticated) {
    return (
      <p className="mt-6 text-xs text-brand-muted">
        See something wrong? <Link to="/login" state={{ from: listingPath }} className="font-bold text-brand-navy underline">Sign in to report this listing</Link>.
      </p>
    );
  }
  if (send.isSuccess) return <div className="mt-6"><Notice tone="green">Thanks, we will review this listing.</Notice></div>;
  if (already) return <div className="mt-6"><Notice tone="navy">You have already reported this listing. Our team will review it.</Notice></div>;

  if (!open) {
    return (
      <p className="mt-6 text-xs text-brand-muted">
        <button type="button" onClick={() => setOpen(true)} className="font-bold text-brand-navy underline">Report this listing</button>
      </p>
    );
  }

  return (
    <form
      aria-label="Report this listing"
      onSubmit={(e) => { e.preventDefault(); if (reason && !needsDetails) send.mutate(); }}
      className="mt-6 space-y-3 rounded-xl border border-brand-hairline bg-brand-surface p-4 text-sm"
    >
      <p className="font-bold text-brand-ink">Report this listing</p>
      <p className="text-xs text-brand-muted">Tell us what is wrong. Our team reviews every report; the listing stays up until they decide.</p>
      <div>
        <label htmlFor={`${id}-r`} className="block text-xs font-bold text-brand-charcoal">What is the problem?</label>
        <select id={`${id}-r`} value={reason} onChange={(e) => setReason(e.target.value)} className={INPUT}>
          <option value="">Choose a reason…</option>
          {(reasons.data ?? []).map((r) => <option key={r.code} value={r.code}>{r.label}</option>)}
        </select>
      </div>
      <div>
        <label htmlFor={`${id}-d`} className="block text-xs font-bold text-brand-charcoal">Details{reason === 'other' ? '' : ' (optional)'}</label>
        <textarea id={`${id}-d`} value={details} onChange={(e) => setDetails(e.target.value)} maxLength={1000} rows={3} className={INPUT} />
      </div>
      {send.error && !already && <Notice tone="red">{errText(send.error)}</Notice>}
      <div className="flex gap-2">
        <button type="submit" disabled={!reason || needsDetails || send.isPending} className={BTN_DANGER}>{send.isPending ? 'Sending…' : 'Send report'}</button>
        <button type="button" onClick={() => setOpen(false)} className={BTN_GHOST}>Cancel</button>
      </div>
    </form>
  );
}
