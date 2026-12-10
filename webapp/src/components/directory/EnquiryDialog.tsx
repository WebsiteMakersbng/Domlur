import { useEffect, useId, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { X } from 'lucide-react';
import { enquiryApi } from '@/api/marketplace';
import { ApiException } from '@/api/client';
import { BTN_GHOST, INPUT, Notice } from '@/components/marketplace/ui';
import { errText } from '@/lib/marketplaceFormat';
import type { Availability, EnquiryKind, ExperienceLevel, TimeSlot } from '@/types/marketplace';

/** Visit dates are Bengaluru calendar days, matching the API's check (today up to 60 days ahead). */
const ZONE = 'Asia/Kolkata';
const kolkataDay = (offsetDays = 0) =>
  new Intl.DateTimeFormat('en-CA', { timeZone: ZONE, year: 'numeric', month: '2-digit', day: '2-digit' })
    .format(new Date(Date.now() + offsetDays * 86_400_000));

const SLOTS: { value: TimeSlot; label: string; hint: string }[] = [
  { value: 'morning', label: 'Morning', hint: '9am to 12pm' },
  { value: 'afternoon', label: 'Afternoon', hint: '12pm to 4pm' },
  { value: 'evening', label: 'Evening', hint: '4pm to 7pm' },
];

const EXPERIENCE_LEVELS: ExperienceLevel[] = ['Fresher', 'Under 1 year', '1-3 years', '3-5 years', '5+ years'];
const AVAILABILITIES: Availability[] = ['Immediate', 'Within 15 days', 'Within 1 month', 'Flexible'];

const PRIMARY =
  'w-full rounded-xl bg-brand-amber py-2.5 text-sm font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';

/**
 * "Book site visit", "Make an offer", or "Apply for this job" as a native modal <dialog>: the rest of the page is
 * inert while it is open, Escape closes it, and it is labelled by its heading. The request goes to the business's
 * Enquiries inbox; no contact is exchanged.
 */
export function EnquiryDialog({ kind, slug, listingTitle, price, onClose }: {
  kind: EnquiryKind;
  slug: string;
  listingTitle: string;
  /** The listing's displayed price (or salary), for context on an offer/application. */
  price: { amount: string; unit: string } | null;
  onClose: () => void;
}) {
  const ref = useRef<HTMLDialogElement>(null);
  const id = useId();
  const qc = useQueryClient();
  const [date, setDate] = useState('');
  const [slot, setSlot] = useState<TimeSlot | ''>('');
  const [amount, setAmount] = useState('');
  const [experience, setExperience] = useState<ExperienceLevel | ''>('');
  const [availability, setAvailability] = useState<Availability | ''>('');
  const [note, setNote] = useState('');

  useEffect(() => {
    const d = ref.current;
    if (d && !d.open) d.showModal();
  }, []);

  const send = useMutation({
    mutationFn: () => enquiryApi.create(slug, kind === 'visit'
      ? { kind, preferred_date: date, time_slot: slot as TimeSlot, note: note.trim() || undefined }
      : kind === 'apply'
        ? { kind, experience: experience as ExperienceLevel, availability: availability as Availability, note: note.trim() || undefined }
        : { kind, offer_amount: Number(amount), note: note.trim() || undefined }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['marketplace', 'enquiries', 'mine'] }),
  });

  const min = kolkataDay(0);
  const max = kolkataDay(60);
  const amountOk = /^\d+$/.test(amount) && Number(amount) > 0 && Number(amount) <= 1_000_000_000;
  const dateOk = date !== '' && date >= min && date <= max;
  const ready = kind === 'visit' ? dateOk && slot !== ''
    : kind === 'apply' ? experience !== '' && availability !== ''
    : amountOk;
  const heading = kind === 'visit' ? 'Book a site visit' : kind === 'apply' ? 'Apply for this job' : 'Make an offer';
  const already = send.error instanceof ApiException && send.error.code === 'enquiry_already_open';
  const targetHash = kind === 'apply' ? '/interested#job-applications' : '/interested#requests';

  return (
    <dialog ref={ref} aria-labelledby={`${id}-h`} onClose={onClose}
      className="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl bg-brand-surface p-5 text-brand-ink shadow-xl backdrop:bg-slate-950/50">
      <div className="flex items-center justify-between gap-3">
        <h2 id={`${id}-h`} className="text-lg font-extrabold text-brand-ink">{heading}</h2>
        <button type="button" aria-label="Close" onClick={() => ref.current?.close()} className="rounded-lg p-1.5 hover:bg-brand-canvas"><X size={18} aria-hidden /></button>
      </div>
      <p className="mt-1 text-sm text-brand-muted">{listingTitle}</p>

      {send.isSuccess ? (
        <div className="mt-4 space-y-3">
          <Notice tone="green" title={kind === 'visit' ? 'Visit request sent' : kind === 'apply' ? 'Application sent' : 'Offer sent'}>
            {kind === 'apply'
              ? 'The hiring team will review your application and reply in your requests. We will also send you a notification.'
              : 'The business will reply in your requests. We will also send you a notification.'}
          </Notice>
          <div className="flex flex-wrap gap-2">
            <Link to={targetHash} className="rounded-lg bg-brand-navy px-4 py-2 text-sm font-bold text-white hover:bg-brand-navy-dark">
              {kind === 'apply' ? 'View my applications' : 'View my requests'}
            </Link>
            <button type="button" onClick={() => ref.current?.close()} className={BTN_GHOST}>Done</button>
          </div>
        </div>
      ) : (
        <form className="mt-4 space-y-4" onSubmit={(e) => { e.preventDefault(); if (ready && !send.isPending) send.mutate(); }}>
          {kind === 'visit' ? (
            <>
              <div>
                <label htmlFor={`${id}-d`} className="mb-1 block text-xs font-bold text-brand-charcoal">Preferred date</label>
                <input id={`${id}-d`} type="date" required min={min} max={max} value={date} onChange={(e) => setDate(e.target.value)} className={INPUT} aria-describedby={`${id}-dh`} />
                <p id={`${id}-dh`} className="mt-1 text-xs text-brand-muted">Any day from today up to 60 days ahead.</p>
              </div>
              <fieldset>
                <legend className="mb-1 text-xs font-bold text-brand-charcoal">Time of day</legend>
                <div className="grid grid-cols-3 gap-2">
                  {SLOTS.map((s) => (
                    <label key={s.value} className={`flex cursor-pointer flex-col items-center rounded-lg border px-2 py-2 text-center text-sm font-semibold has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-navy/40 ${slot === s.value ? 'border-brand-navy bg-brand-navy-soft text-brand-navy' : 'border-brand-hairline text-brand-charcoal hover:bg-brand-canvas'}`}>
                      <input type="radio" name={`${id}-slot`} value={s.value} checked={slot === s.value} onChange={() => setSlot(s.value)} className="sr-only" required />
                      {s.label}<span className="text-xs font-normal text-brand-muted">{s.hint}</span>
                    </label>
                  ))}
                </div>
              </fieldset>
            </>
          ) : kind === 'apply' ? (
            <>
              <fieldset>
                <legend className="mb-1.5 text-xs font-bold text-brand-charcoal">Your experience</legend>
                <div className="flex flex-wrap gap-2">
                  {EXPERIENCE_LEVELS.map((lvl) => (
                    <label key={lvl} className={`inline-flex min-h-9 cursor-pointer items-center rounded-full border px-3.5 py-1.5 text-sm font-semibold has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-navy/40 ${experience === lvl ? 'border-brand-navy bg-brand-navy text-white' : 'border-brand-hairline text-brand-charcoal hover:bg-brand-canvas'}`}>
                      <input type="radio" name={`${id}-exp`} value={lvl} checked={experience === lvl} onChange={() => setExperience(lvl)} className="sr-only" required />
                      {lvl}
                    </label>
                  ))}
                </div>
              </fieldset>
              <fieldset>
                <legend className="mb-1.5 text-xs font-bold text-brand-charcoal">When can you join?</legend>
                <div className="flex flex-wrap gap-2">
                  {AVAILABILITIES.map((av) => (
                    <label key={av} className={`inline-flex min-h-9 cursor-pointer items-center rounded-full border px-3.5 py-1.5 text-sm font-semibold has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-navy/40 ${availability === av ? 'border-brand-navy bg-brand-navy text-white' : 'border-brand-hairline text-brand-charcoal hover:bg-brand-canvas'}`}>
                      <input type="radio" name={`${id}-avail`} value={av} checked={availability === av} onChange={() => setAvailability(av)} className="sr-only" required />
                      {av}
                    </label>
                  ))}
                </div>
              </fieldset>
            </>
          ) : (
            <div>
              <label htmlFor={`${id}-a`} className="mb-1 block text-xs font-bold text-brand-charcoal">Your offer (₹)</label>
              <input id={`${id}-a`} type="number" inputMode="numeric" min={1} step={1} required value={amount} onChange={(e) => setAmount(e.target.value)}
                className={INPUT} aria-describedby={`${id}-ah`} aria-invalid={amount !== '' && !amountOk} />
              <p id={`${id}-ah`} className="mt-1 text-xs text-brand-muted">
                {price ? `Listed at ${price.amount}${price.unit ? ` ${price.unit}` : ''}. ` : ''}Whole rupees only.
              </p>
              {amount !== '' && !amountOk && <p role="alert" className="mt-1 text-xs font-semibold text-brand-danger">Enter a whole number of rupees above zero.</p>}
            </div>
          )}

          <div>
            <label htmlFor={`${id}-n`} className="mb-1 block text-xs font-bold text-brand-charcoal">
              {kind === 'apply' ? 'Skills & short note (optional)' : 'Note (optional)'}
            </label>
            <textarea id={`${id}-n`} rows={3} maxLength={500} value={note} onChange={(e) => setNote(e.target.value)}
              placeholder={kind === 'apply' ? 'Briefly share relevant work experience, skills, or shift preference.' : undefined}
              className={INPUT} aria-describedby={`${id}-nh`} />
            <p id={`${id}-nh`} className="mt-1 text-xs text-brand-muted">
              {kind === 'apply'
                ? `Please don't share phone numbers, emails or links. The hiring team replies to you here. ${note.length}/500`
                : `Please don't share phone numbers, emails or links. The business replies to you here. ${note.length}/500`}
            </p>
          </div>

          {send.error && (already
            ? <Notice tone="navy">{send.error.message} <Link to={targetHash} className="font-bold underline">{kind === 'apply' ? 'View my applications' : 'View my requests'}</Link></Notice>
            : <Notice tone="red">{errText(send.error)}</Notice>)}

          <button type="submit" disabled={!ready || send.isPending} className={PRIMARY}>
            {send.isPending ? 'Sending…' : kind === 'visit' ? 'Send visit request' : kind === 'apply' ? 'Submit application' : 'Send offer'}
          </button>
          <p className="text-center text-xs text-brand-muted">Free. Your contact details are not shared.</p>
        </form>
      )}
    </dialog>
  );
}
