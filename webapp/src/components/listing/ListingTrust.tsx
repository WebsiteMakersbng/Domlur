import { useEffect, useId, useRef, useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { Flag, HandCoins, ShieldCheck, X } from 'lucide-react';
import { listingReportsApi } from '@/api/listingReports';
import { conversationsApi } from '@/api/conversations';
import { ApiException } from '@/api/client';
import { firstFieldError } from '@/lib/apiErrors';
import { formatRupees } from '@/lib/format';
import type { Listing } from '@/types/models';

const field = 'w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-brand-navy';
const errorText = (err: unknown) => (err instanceof ApiException ? firstFieldError(err) ?? err.message : 'Something went wrong. Please try again.');

/** Fixed advice shown on every listing, tailored for jobs vs property/marketplace listings. */
export function SafetyTips({ isJob = false }: { isJob?: boolean }) {
  return (
    <section aria-labelledby="safety-tips" className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
      <h2 id="safety-tips" className="flex items-center gap-2 font-bold text-brand-ink"><ShieldCheck size={18} aria-hidden className="text-brand-success" /> Stay safe</h2>
      <ul className="mt-2 list-disc space-y-1.5 pl-5 text-sm text-brand-charcoal-soft">
        {isJob ? (
          <>
            <li>Never pay a registration fee, training deposit, or placement charge for a job or interview.</li>
            <li>Verify the company name, role, and salary terms before sharing personal documents.</li>
            <li>Attend first interviews at a verified office or public location, and let someone know where you are going.</li>
            <li>We never ask for OTPs, bank details, or UPI PINs. Do not share them with anyone.</li>
            <li>Report a job listing if it asks for money or looks misleading, so our team can check it.</li>
          </>
        ) : (
          <>
            <li>Visit the property in person, ideally with a friend or family member.</li>
            <li>Never pay a token, deposit or advance before you have seen the place and checked who owns it.</li>
            <li>We never ask for OTPs, card numbers or UPI PINs. Do not share them with anyone.</li>
            <li>Ask for the rental agreement in writing and check the owner’s documents.</li>
            <li>Report a listing that looks wrong, so our team can check it.</li>
          </>
        )}
      </ul>
    </section>
  );
}

/** "Report this ad": a reason plus optional details, sent to the admin Reported Ads queue. Signed-in visitors only. */
export function ReportAd({ listingId, requireAuth }: { listingId: number; requireAuth: (action: () => void) => void }) {
  const dialog = useRef<HTMLDialogElement>(null);
  const titleId = useId();
  const [reason, setReason] = useState('');
  const [details, setDetails] = useState('');
  const [done, setDone] = useState<string | null>(null);
  const reasons = useQuery({ queryKey: ['listing-report-reasons'], queryFn: listingReportsApi.reasons, staleTime: Infinity });
  const send = useMutation({
    mutationFn: () => listingReportsApi.report(listingId, reason, details.trim()),
    onSuccess: () => { setDone('Thanks. Our team will review this listing.'); dialog.current?.close(); },
    onError: (err) => { if (err instanceof ApiException && err.status === 409) { setDone(err.message); dialog.current?.close(); } },
  });

  return (
    <>
      {done ? <p role="status" className="text-sm text-brand-charcoal-soft">{done}</p> : (
        <button type="button" onClick={() => requireAuth(() => dialog.current?.showModal())}
          className="inline-flex items-center gap-1.5 text-sm font-semibold text-brand-charcoal-soft hover:text-brand-ink hover:underline">
          <Flag size={15} aria-hidden /> Report this ad
        </button>
      )}
      <dialog ref={dialog} aria-labelledby={titleId} className="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl p-5 shadow-xl backdrop:bg-slate-950/50">
        <form onSubmit={(e) => { e.preventDefault(); if (reason) send.mutate(); }}>
          <div className="flex items-center justify-between gap-3">
            <h2 id={titleId} className="text-lg font-extrabold text-brand-ink">Report this ad</h2>
            <button type="button" aria-label="Close" onClick={() => dialog.current?.close()} className="rounded-lg p-1.5 hover:bg-brand-canvas"><X size={18} aria-hidden /></button>
          </div>
          <fieldset className="mt-3 space-y-1">
            <legend className="mb-1 text-sm text-brand-muted">What’s wrong with this listing?</legend>
            {(reasons.data ?? []).map((r) => (
              <label key={r.code} className="flex min-h-9 items-center gap-2 text-sm">
                <input type="radio" name="reason" value={r.code} checked={reason === r.code} onChange={() => setReason(r.code)} className="accent-brand-navy" /> {r.label}
              </label>
            ))}
          </fieldset>
          <label className="mt-3 block text-sm font-semibold text-brand-charcoal-soft">
            Details{reason === 'other' ? '' : ' (optional)'}
            <textarea value={details} onChange={(e) => setDetails(e.target.value)} required={reason === 'other'} maxLength={1000} rows={3} className={`mt-1 font-normal ${field}`} />
          </label>
          {send.error && !(send.error instanceof ApiException && send.error.status === 409) && <p role="alert" className="mt-2 text-sm text-brand-danger">{errorText(send.error)}</p>}
          <button disabled={!reason || send.isPending} className="mt-4 w-full rounded-xl bg-brand-navy py-2.5 text-sm font-bold text-white disabled:opacity-50">Send report</button>
        </form>
      </dialog>
    </>
  );
}

/** "Make an offer": proposes a monthly rent to the owner as an in-app message, so the negotiation stays in Messages. */
export function MakeOffer({ listing, requireAuth }: { listing: Listing; requireAuth: (action: () => void) => void }) {
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const [amount, setAmount] = useState('');
  const [note, setNote] = useState('');
  const offer = Number(amount);
  const send = useMutation({
    mutationFn: () => conversationsApi.start(listing.poster.id!, [
      `Offer for “${listing.title}” (Ad ID ${listing.id}): ${formatRupees(offer)} per month (listed at ${formatRupees(listing.rent)}).`,
      note.trim(),
    ].filter(Boolean).join('\n\n')),
    onSuccess: (conversation) => navigate(`/messages/${conversation.id}`),
  });

  if (!open) {
    return (
      <button type="button" onClick={() => requireAuth(() => setOpen(true))}
        className="flex w-full items-center justify-center gap-2 rounded-xl border border-brand-hairline py-2.5 text-sm font-bold text-brand-charcoal hover:bg-brand-canvas">
        <HandCoins size={16} aria-hidden /> Make an offer
      </button>
    );
  }
  return (
    <form onSubmit={(e) => { e.preventDefault(); if (offer > 0) send.mutate(); }} className="space-y-2 rounded-xl border border-brand-hairline p-3">
      <label className="block text-xs font-semibold text-brand-charcoal-soft">
        Your offer (₹ per month)
        <input autoFocus required type="number" inputMode="numeric" min={1} step={1} value={amount} onChange={(e) => setAmount(e.target.value)} placeholder={String(listing.rent)} className={`mt-1 ${field}`} />
      </label>
      <label className="block text-xs font-semibold text-brand-charcoal-soft">
        Note to the owner (optional)
        <textarea value={note} onChange={(e) => setNote(e.target.value)} rows={2} maxLength={500} className={`mt-1 font-normal ${field}`} placeholder="Move-in date, length of stay…" />
      </label>
      {send.error && <p role="alert" className="text-sm text-brand-danger">{errorText(send.error)}</p>}
      <div className="flex gap-2">
        <button disabled={!(offer > 0) || send.isPending} className="flex-1 rounded-xl bg-brand-navy py-2.5 text-sm font-bold text-white disabled:opacity-50">Send offer</button>
        <button type="button" onClick={() => setOpen(false)} className="rounded-xl border border-brand-hairline px-4 text-sm font-semibold text-brand-charcoal-soft hover:bg-brand-canvas">Cancel</button>
      </div>
    </form>
  );
}

const RECENT_KEY = 'domlur.recentListings';
function readRecent(): Listing[] {
  try {
    const data: unknown = JSON.parse(localStorage.getItem(RECENT_KEY) ?? '[]');
    return Array.isArray(data) ? (data as Listing[]).filter((item) => item && typeof item.id === 'number') : [];
  } catch { return []; }
}

/**
 * Remembers the listings this browser opened (newest first, eight at most) and returns the others for a
 * "Recently viewed" row. Stored only in this browser; prices shown are as they were when viewed.
 */
export function useRecentlyViewed(listing: Listing | undefined): Listing[] {
  const [others, setOthers] = useState<Listing[]>([]);
  useEffect(() => {
    if (!listing) return;
    const previous = readRecent().filter((item) => item.id !== listing.id);
    setOthers(previous.slice(0, 4));
    try { localStorage.setItem(RECENT_KEY, JSON.stringify([listing, ...previous].slice(0, 8))); }
    catch { /* Storage blocked: the row simply stays empty. */ }
  }, [listing]);
  return others;
}
