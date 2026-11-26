import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { leadsApi } from '@/api/leads';
import { enquiryApi } from '@/api/marketplace';
import { MARKETPLACE_ENABLED } from '@/lib/flags';
import { fmtDate } from '@/lib/marketplaceFormat';
import type { Enquiry } from '@/types/marketplace';

export function Interested() {
  const { data, isLoading } = useQuery({ queryKey: ['leads', 'mine'], queryFn: leadsApi.mine });

  return (
    <div className="mx-auto max-w-2xl px-4 py-8">
      <h1 className="mb-6 text-2xl font-extrabold text-brand-ink">Properties I'm interested in</h1>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">You haven't expressed interest in any listings yet.</p>}
      <div className="space-y-3">
        {data?.map((lead) => (
          <div key={lead.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex items-center justify-between">
              <Link to={`/listings/${lead.listing_id}`} className="font-semibold text-brand-ink hover:underline">
                {lead.listing_title}
              </Link>
              <span className="text-xs text-brand-muted">{new Date(lead.created_at).toLocaleDateString()}</span>
            </div>
            {lead.message && <p className="mt-1 text-sm text-brand-charcoal-soft">{lead.message}</p>}
          </div>
        ))}
      </div>
      {MARKETPLACE_ENABLED && <MyRequests />}
    </div>
  );
}

const SLOT: Record<string, string> = { morning: 'morning', afternoon: 'afternoon', evening: 'evening' };
const STATUS: Record<Enquiry['status'], { label: string; tone: string }> = {
  new: { label: 'Waiting for reply', tone: 'bg-brand-amber-soft text-brand-amber-dark' },
  accepted: { label: 'Accepted', tone: 'bg-brand-success/10 text-brand-success' },
  declined: { label: 'Declined', tone: 'bg-brand-danger/10 text-brand-danger' },
  closed: { label: 'Done', tone: 'bg-brand-canvas text-brand-muted' },
};

/** Site visit requests and offers sent to businesses, with their replies. */
function MyRequests() {
  const { data, isLoading, isError } = useQuery({ queryKey: ['marketplace', 'enquiries', 'mine'], queryFn: enquiryApi.mine });
  return (
    <section id="requests" aria-labelledby="requests-h" className="mt-10 scroll-mt-40">
      <h2 id="requests-h" className="mb-4 text-xl font-extrabold text-brand-ink">My visit requests and offers</h2>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {isError && <p className="text-brand-danger">We could not load your requests. Please refresh the page.</p>}
      {data?.length === 0 && <p className="text-brand-muted">No requests yet. Use "Book site visit" or "Offer" on a listing.</p>}
      <ul className="space-y-3">
        {data?.map((e) => (
          <li key={e.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="font-semibold text-brand-ink">
                {e.kind === 'visit' ? 'Site visit' : 'Offer'}
                {e.listing && <> for <Link to={`/directory/${e.listing.category_slug ?? ''}/${e.listing.slug}`} className="hover:underline">{e.listing.title}</Link></>}
              </p>
              <span className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${STATUS[e.status].tone}`}>{STATUS[e.status].label}</span>
            </div>
            <p className="mt-1 text-sm text-brand-charcoal-soft">
              {e.kind === 'visit' ? `${fmtDate(e.preferred_date)}${e.time_slot ? `, ${SLOT[e.time_slot]}` : ''}` : `₹${(e.offer_amount ?? 0).toLocaleString('en-IN')}`} · sent {fmtDate(e.created_at)}
            </p>
            {e.vendor_reply && <p className="mt-2 rounded-lg bg-brand-canvas p-3 text-sm text-brand-charcoal"><span className="font-semibold">Business reply:</span> {e.vendor_reply}</p>}
          </li>
        ))}
      </ul>
    </section>
  );
}
