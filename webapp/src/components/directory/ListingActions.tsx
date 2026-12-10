import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Briefcase, CalendarCheck, HandCoins, Phone } from 'lucide-react';
import { EnquiryDialog } from './EnquiryDialog';
import type { ContactUnlock } from './useContactUnlock';
import type { EnquiryKind } from '@/types/marketplace';
import { ApiException } from '@/api/client';
import { errText } from '@/lib/marketplaceFormat';

const BASE = 'inline-flex min-h-12 items-center justify-center gap-2 rounded-xl px-4 text-sm font-bold disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';

/**
 * The listing's main actions: Book site visit / Make an offer (or Apply for job on job listings) send a request to the
 * business's Enquiries inbox (free, signed in); Call / Call HR dials once the contact is unlocked with the contact pass.
 * The number is never in the page before that: Call runs the same unlock flow as the owner/HR card first.
 */
export function ListingActions({ slug, title, price, unlock, isJob = false }: {
  slug: string;
  title: string;
  price: { amount: string; unit: string } | null;
  unlock: ContactUnlock;
  isJob?: boolean;
}) {
  const navigate = useNavigate();
  const [open, setOpen] = useState<EnquiryKind | null>(null);
  const phone = unlock.contact?.contact.phone ?? null;

  const ask = (kind: EnquiryKind) => {
    if (!unlock.isAuthenticated) { navigate('/login', { state: unlock.loginState }); return; }
    setOpen(kind);
  };
  const [callNote, setCallNote] = useState<{ tone: 'info' | 'warn'; text: string } | null>(null);
  const callLabel = isJob ? 'Call HR' : 'Call';
  const call = async () => {
    setCallNote(null);
    if (!unlock.isAuthenticated) { navigate('/login', { state: unlock.loginState }); return; }
    // No active pass (none yet, ended, or used up): go straight to the pass page instead of failing an unlock first.
    const passState = unlock.access?.state;
    if (unlock.noPass || unlock.exhausted || (passState && passState !== 'active')) { navigate(unlock.passHref); return; }
    try {
      const revealed = await unlock.revealOrThrow();
      const number = revealed.contact.phone;
      if (number) {
        setCallNote({
          tone: 'info',
          text: isJob
            ? `Calling HR at ${number}. On a computer, dial it from your phone.`
            : `Calling ${number}. On a computer, dial it from your phone.`,
        });
        window.location.href = `tel:${number}`;
      } else {
        setCallNote({
          tone: 'warn',
          text: revealed.contact.email
            ? (isJob ? `HR has not added a phone number. Email them at ${revealed.contact.email}.` : `This business has not added a phone number. Email them at ${revealed.contact.email}.`)
            : (isJob ? 'HR has not added a phone number yet.' : 'This business has not added a phone number yet.'),
        });
      }
    } catch (e) {
      const code = e instanceof ApiException ? e.code : null;
      if (code === 'plan_required' || code === 'reveal_quota_exceeded') { navigate(unlock.passHref); return; }
      setCallNote({ tone: 'warn', text: code === 'contact_unavailable'
        ? (isJob
          ? 'HR has not added a phone number yet. Use Apply for job to reach them. Your pass was not charged.'
          : 'This business has not added a phone number yet. Use Book site visit to reach them. Your pass was not charged.')
        : errText(e) });
    }
  };

  const callButton = phone ? (
    <a href={`tel:${phone}`}
      onClick={() => setCallNote({
        tone: 'info',
        text: isJob ? `Calling HR at ${phone}. On a computer, dial it from your phone.` : `Calling ${phone}. On a computer, dial it from your phone.`,
      })}
      className={`${BASE} bg-brand-navy text-white hover:bg-brand-navy-dark ${isJob ? 'w-full' : ''}`}><Phone size={18} aria-hidden /> {callLabel}</a>
  ) : (
    <button type="button" onClick={() => void call()} disabled={unlock.revealing}
      aria-describedby="call-locked-hint" className={`${BASE} bg-brand-navy text-white hover:bg-brand-navy-dark ${isJob ? 'w-full' : ''}`}>
      <Phone size={18} aria-hidden /> {unlock.revealing ? 'Unlocking…' : callLabel}
    </button>
  );

  return (
    <div className="space-y-2.5">
      {isJob ? (
        <>
          <button type="button" onClick={() => ask('apply')} className={`${BASE} w-full bg-brand-amber text-base text-white hover:bg-brand-amber-dark`}>
            <Briefcase size={19} aria-hidden /> Apply for job
          </button>
          {callButton}
        </>
      ) : (
        <>
          <button type="button" onClick={() => ask('visit')} className={`${BASE} w-full bg-brand-amber text-base text-white hover:bg-brand-amber-dark`}>
            <CalendarCheck size={19} aria-hidden /> Book site visit
          </button>
          <div className={`grid gap-2.5 ${price ? 'grid-cols-2' : 'grid-cols-1'}`}>
            {price && (
              <button type="button" onClick={() => ask('offer')} className={`${BASE} border border-brand-hairline bg-brand-surface text-brand-ink hover:bg-brand-canvas`}>
                <HandCoins size={18} aria-hidden /> Offer
              </button>
            )}
            {callButton}
          </div>
        </>
      )}
      {callNote ? (
        <p role="status" className={`rounded-lg px-3 py-2 text-center text-sm font-semibold ${callNote.tone === 'warn' ? 'bg-brand-amber-soft text-brand-amber-dark' : 'bg-brand-navy-soft text-brand-navy'}`}>{callNote.text}</p>
      ) : !phone && (
        <p id="call-locked-hint" className="text-center text-xs text-brand-muted">
          {isJob ? "Calling HR needs the recruiter's number, unlocked with a contact pass." : "Calling needs the business's number, unlocked with a contact pass."}
        </p>
      )}
      {open && <EnquiryDialog kind={open} slug={slug} listingTitle={title} price={price} onClose={() => setOpen(null)} />}
    </div>
  );
}
