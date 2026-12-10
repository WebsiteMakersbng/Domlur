import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Lock, Store, Unlock, UserCheck } from 'lucide-react';
import { Notice } from '@/components/marketplace/ui';
import { errText, fmtDate } from '@/lib/marketplaceFormat';
import type { ContactUnlock } from './useContactUnlock';

const UNLOCK =
  'mt-3 flex w-full flex-col items-center rounded-xl bg-brand-amber px-4 py-2.5 text-center text-sm font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy';

/** The button face: the action, plus the step it takes right now (sign in, get a pass, reveal). */
function UnlockLabel({ action, step }: { action: string; step: string }) {
  return (
    <>
      <span className="inline-flex items-center gap-1.5"><Unlock size={16} aria-hidden /> {action}</span>
      <span className="text-xs font-semibold text-white/90">{step}</span>
    </>
  );
}

/**
 * The business (or HR / hiring contact for jobs) behind a listing, locked until the customer reveals it with their
 * contact pass. The public listing payload carries no business name (see CatalogPresenter), so the locked card shows a
 * generic icon and blurred PLACEHOLDER text: nothing real is in the page until the reveal response arrives.
 */
export function OwnerCard({ unlock, isJob = false }: { unlock: ContactUnlock; isJob?: boolean }) {
  const { contact } = unlock;
  const unlockAction = isJob ? 'Unlock HR name and number' : 'Unlock owner name and number';

  const shell = (body: ReactNode) => (
    <section aria-label={isJob ? 'HR contact' : 'Business contact'} className="rounded-2xl border border-brand-hairline bg-brand-surface p-4 text-sm text-brand-charcoal shadow-sm">
      {contact ? (
        <div className="flex items-center gap-3">
          <span aria-hidden className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-brand-navy text-lg font-extrabold text-white">
            {contact.business.name.trim().charAt(0).toUpperCase() || '?'}
          </span>
          <p className="min-w-0 font-bold text-brand-ink">{isJob ? 'HR / Hiring contact' : 'Business owner'}</p>
        </div>
      ) : (
        <div className="flex items-center gap-3">
          <span aria-hidden className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-brand-navy-soft text-brand-navy">
            {isJob ? <UserCheck size={22} /> : <Store size={22} />}
          </span>
          <div className="min-w-0 flex-1">
            <div aria-hidden className="select-none blur-[5px]">
              <p className="font-bold text-brand-ink">{isJob ? 'HR / Recruiter' : 'Business name'}</p>
              <p className="text-brand-charcoal-soft">+91 98XXX XXXXX</p>
            </div>
            <p className="sr-only">{isJob ? 'HR name and number are locked' : 'Name and number are locked'}</p>
          </div>
          <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-brand-amber-soft px-2.5 py-1 text-xs font-bold text-brand-amber-dark">
            <Lock size={12} aria-hidden /> Premium
          </span>
        </div>
      )}
      <div className="mt-3">{body}</div>
    </section>
  );

  if (!unlock.isAuthenticated) {
    return shell(
      <>
        <p>{isJob
          ? 'Sign in and get a contact pass to see the HR contact name, number and email.'
          : "Sign in and get a contact pass to see this business's name, phone and email."}</p>
        <Link to="/login" state={unlock.loginState} className={UNLOCK}>
          <UnlockLabel action={unlockAction} step={isJob ? 'Sign in to reveal HR contact' : 'Sign in to reveal contact'} />
        </Link>
      </>
    );
  }

  if (contact) {
    return shell(
      <div data-testid="revealed-contact">
        <p className="text-base font-bold text-brand-ink">{contact.business.name}</p>
        <dl className="mt-2 space-y-1">
          {contact.contact.phone && <div><dt className="inline font-bold">{isJob ? 'HR Phone: ' : 'Phone: '}</dt><dd className="inline"><a className="text-brand-navy underline" href={`tel:${contact.contact.phone}`}>{contact.contact.phone}</a></dd></div>}
          {contact.contact.email && <div><dt className="inline font-bold">{isJob ? 'HR Email: ' : 'Email: '}</dt><dd className="inline break-all"><a className="text-brand-navy underline" href={`mailto:${contact.contact.email}`}>{contact.contact.email}</a></dd></div>}
        </dl>
        <p className="mt-2 text-xs text-brand-muted" data-testid="reveal-usage">{contact.quota.used} of {contact.quota.limit} unlocks used this period{contact.quota.charged ? '' : ' · reopening this contact is free'}.</p>
      </div>
    );
  }

  if (unlock.checking) return shell(<p aria-busy="true">Checking your pass…</p>);

  const { access } = unlock;
  if (unlock.noPass) {
    return shell(
      <>
        <p className="font-bold text-brand-ink">{isJob ? 'HR contact pass needed' : 'Contact pass needed'}</p>
        <p className="mt-1">{unlock.expired
          ? `Your pass ended ${fmtDate(access?.expires_at)}. Renew it to reveal ${isJob ? 'HR contacts' : 'contacts'} again, including ones you unlocked before.`
          : isJob
            ? 'Get a pass to reveal the HR name, phone number and email. Applying for jobs stays free.'
            : "Get a pass to reveal this business's name, phone and email. Browsing stays free."}</p>
        <Link to={unlock.passHref} className={UNLOCK}>
          <UnlockLabel action={unlockAction} step={unlock.expired ? 'Renew pass' : 'Get contact pass'} />
        </Link>
      </>
    );
  }

  if (unlock.gone) return shell(<Notice tone="amber" title="Contact unavailable">This listing is no longer available.</Notice>);
  if (unlock.unavailable) {
    return shell(
      <Notice tone="amber" title={isJob ? 'No HR contact details' : 'No contact details'}>
        {isJob
          ? 'This employer has not provided HR contact details to show. Use Apply for job instead — you were not charged.'
          : 'This business has not provided contact details to show. You were not charged.'}
      </Notice>
    );
  }

  if (unlock.exhausted) {
    return shell(
      <div className="space-y-2">
        <Notice tone="amber" title="No unlocks left this period">
          You have used all {access?.reveals.limit ?? 10} unlocks{access?.expires_at ? ` (period ends ${fmtDate(access.expires_at)})` : ''}. Contacts you already unlocked stay free to reopen. Renewing adds 30 days after your current expiry, with a fresh allowance from then.
        </Notice>
        <Link to={unlock.passHref} className={UNLOCK}><UnlockLabel action={unlockAction} step="Renew pass" /></Link>
      </div>
    );
  }

  const remaining = access?.reveals.remaining;
  return shell(
    <>
      <p>Uses one of your unlocks{remaining !== undefined ? ` (${remaining} left this period)` : ''}. Opening it again later is free.</p>
      <button type="button" className={UNLOCK} disabled={unlock.revealing} onClick={() => void unlock.reveal()}>
        <UnlockLabel action={unlockAction} step={unlock.revealing ? 'Revealing…' : isJob ? 'Reveal HR contact' : 'Reveal contact'} />
      </button>
      {unlock.error && <div className="mt-3"><Notice tone="red">{errText(unlock.error)}</Notice></div>}
    </>
  );
}
