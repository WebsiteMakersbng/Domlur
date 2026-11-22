import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { contactApi } from '@/api/marketplace';
import { billingApi } from '@/api/billing';
import { ApiException } from '@/api/client';
import { useAuth } from '@/auth/AuthContext';
import { BTN_ORANGE, Notice } from '@/components/marketplace/ui';
import { errText, fmtDate } from '@/lib/marketplaceFormat';
import type { RevealedContact } from '@/types/marketplace';

const code = (e: unknown) => (e instanceof ApiException ? e.code : null);

/**
 * Private business contact, protected by the customer pass. Nothing contact-related is fetched for a signed-out visitor,
 * opening the page never spends an unlock (only the Reveal button does), and the revealed contact is kept in memory only.
 */
export function ContactReveal({ slug, listingPath }: { slug: string; listingPath: string }) {
  const { isAuthenticated } = useAuth();
  const qc = useQueryClient();
  const passHref = `/pass?return=${encodeURIComponent(listingPath)}`;

  // Free re-open of a contact already unlocked this period. 409 not_revealed / 402 plan_required just mean "locked".
  const reopened = useQuery({
    queryKey: ['marketplace', 'contact', slug],
    queryFn: () => contactApi.reopen(slug),
    enabled: isAuthenticated,
    retry: false,
    gcTime: 0,
    staleTime: 0,
  });
  const pass = useQuery({ queryKey: ['pass'], queryFn: billingApi.customer, enabled: isAuthenticated, retry: false });

  const reveal = useMutation({
    mutationFn: () => contactApi.reveal(slug),
    onSuccess: (c) => {
      qc.setQueryData<RevealedContact>(['marketplace', 'contact', slug], c);
      void qc.invalidateQueries({ queryKey: ['pass'] });
    },
  });

  const wrap = (children: React.ReactNode) => (
    <section aria-label="Business contact" className="mt-6 rounded-xl border border-brand-hairline bg-brand-navy-soft p-4 text-sm text-brand-charcoal">{children}</section>
  );

  if (!isAuthenticated) {
    return wrap(
      <>
        <p className="font-bold text-brand-ink">Business contact</p>
        <p className="mt-1">Sign in and get a contact pass to see this business's phone and email.</p>
        <Link to="/login" state={{ from: listingPath }} className={`${BTN_ORANGE} mt-3 inline-block`}>Sign in to reveal contact</Link>
      </>
    );
  }

  const contact = reveal.data ?? reopened.data;
  if (contact) {
    return wrap(
      <div data-testid="revealed-contact">
        <p className="font-bold text-brand-ink">{contact.business.name}</p>
        <dl className="mt-2 space-y-1">
          {contact.contact.phone && <div><dt className="inline font-bold">Phone: </dt><dd className="inline"><a className="text-brand-navy underline" href={`tel:${contact.contact.phone}`}>{contact.contact.phone}</a></dd></div>}
          {contact.contact.email && <div><dt className="inline font-bold">Email: </dt><dd className="inline"><a className="text-brand-navy underline" href={`mailto:${contact.contact.email}`}>{contact.contact.email}</a></dd></div>}
        </dl>
        <p className="mt-2 text-xs text-brand-muted" data-testid="reveal-usage">{contact.quota.used} of {contact.quota.limit} unlocks used this period{contact.quota.charged ? '' : ' · reopening this contact is free'}.</p>
      </div>
    );
  }

  if (reopened.isLoading) return wrap(<p aria-busy="true">Checking your pass…</p>);

  const err = reveal.error ?? null;
  const noPass = code(reopened.error) === 'plan_required' || code(err) === 'plan_required';
  const exhausted = code(err) === 'reveal_quota_exceeded';
  const access = pass.data?.access;

  if (noPass) {
    return wrap(
      <>
        <p className="font-bold text-brand-ink">Contact pass needed</p>
        <p className="mt-1">{access?.state === 'expired' ? `Your pass ended ${fmtDate(access.expires_at)}. Renew it to reveal contacts again, including ones you unlocked before.` : 'Get a pass to reveal this business\'s phone and email. Browsing stays free.'}</p>
        <Link to={passHref} className={`${BTN_ORANGE} mt-3 inline-block`}>{access?.state === 'expired' ? 'Renew pass' : 'Get contact pass'}</Link>
      </>
    );
  }

  if (code(reopened.error) === 'listing_not_found' || code(err) === 'listing_not_found') {
    return wrap(<Notice tone="amber" title="Contact unavailable">This listing is no longer available.</Notice>);
  }
  if (code(err) === 'contact_unavailable') {
    return wrap(<Notice tone="amber" title="No contact details">This business has not provided contact details to show. You were not charged.</Notice>);
  }

  const remaining = access?.reveals.remaining;
  return wrap(
    <>
      <p className="font-bold text-brand-ink">Business contact</p>
      {exhausted ? (
        <div className="mt-2 space-y-2">
          <Notice tone="amber" title="No unlocks left this period">
            You have used all {access?.reveals.limit ?? 10} unlocks{access?.expires_at ? ` (period ends ${fmtDate(access.expires_at)})` : ''}. Contacts you already unlocked stay free to reopen. Renewing adds 30 days after your current expiry, with a fresh allowance from then.
          </Notice>
          <Link to={passHref} className={`${BTN_ORANGE} inline-block`}>Renew pass</Link>
        </div>
      ) : (
        <>
          <p className="mt-1">Uses one of your unlocks{remaining !== undefined ? ` (${remaining} left this period)` : ''}. Opening it again later is free.</p>
          <button type="button" className={`${BTN_ORANGE} mt-3`} disabled={reveal.isPending} onClick={() => reveal.mutate()}>{reveal.isPending ? 'Revealing…' : 'Reveal contact'}</button>
          {err && <div className="mt-3"><Notice tone="red">{errText(err)}</Notice></div>}
        </>
      )}
    </>
  );
}
