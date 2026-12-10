import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Briefcase, CalendarCheck, HandCoins } from 'lucide-react';
import { vendorApi } from '@/api/vendor';
import { useVendor } from './vendorContext';
import { BTN_GHOST, BTN_PRIMARY, Card, INPUT, Notice, StatusBadge } from '@/components/marketplace/ui';
import { errText, fmtDate } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import type { EnquiryStatus, VendorEnquiry } from '@/types/marketplace';

const TABS: { value: EnquiryStatus | 'all'; label: string }[] = [
  { value: 'new', label: 'New' },
  { value: 'accepted', label: 'Accepted' },
  { value: 'declined', label: 'Declined' },
  { value: 'all', label: 'All' },
];
const SLOT: Record<string, string> = { morning: 'Morning (9am to 12pm)', afternoon: 'Afternoon (12pm to 4pm)', evening: 'Evening (4pm to 7pm)' };
const STATUS_LABEL: Record<EnquiryStatus, string> = { new: 'New', accepted: 'Accepted', declined: 'Declined', closed: 'Closed' };

/** Site visit requests, offers and job applications from customers. Replies go back to the customer as a notification. */
export function VendorEnquiries() {
  const vendor = useVendor();
  const [tab, setTab] = useState<EnquiryStatus | 'all'>('new');
  const [page, setPage] = useState(1);
  const list = useQuery({
    queryKey: ['vendor', vendor.id, 'enquiries', tab, page],
    queryFn: () => vendorApi.enquiries(vendor.id, { status: tab, page }),
  });
  const newCount = list.data?.meta.new_count;

  return (
    <div className="space-y-4">
      <div>
        <h1 className="text-2xl font-extrabold text-brand-ink">Enquiries</h1>
        <p className="mt-1 text-sm text-brand-muted">Site visit requests, offers and job applications from customers. Accept or decline, with an optional reply. Customers never see your contact details through this; they unlock those with a contact pass.</p>
      </div>
      <div role="tablist" aria-label="Filter enquiries" className="flex flex-wrap gap-2">
        {TABS.map((t) => (
          <button key={t.value} type="button" role="tab" aria-selected={tab === t.value} onClick={() => { setTab(t.value); setPage(1); }}
            className={`rounded-full border px-4 py-1.5 text-sm font-semibold ${tab === t.value ? 'border-brand-navy bg-brand-navy text-white' : 'border-brand-hairline bg-brand-surface text-brand-ink hover:bg-brand-canvas'}`}>
            {t.label}{t.value === 'new' && newCount ? ` (${newCount})` : ''}
          </button>
        ))}
      </div>
      {list.isLoading ? <SkeletonGrid count={2} />
        : list.error ? <ErrorState error={list.error} onRetry={() => list.refetch()} />
        : (list.data?.data ?? []).length === 0 ? (
          <EmptyState title={tab === 'new' ? 'No new enquiries' : 'Nothing here yet'} hint="When customers book a site visit, make an offer, or apply for a job on one of your listings, it appears here." />
        ) : (
          <>
            <ul className="space-y-3">
              {list.data!.data.map((e) => <EnquiryRow key={e.id} vendorId={vendor.id} enquiry={e} />)}
            </ul>
            {list.data!.meta.total_pages > 1 && (
              <div className="flex items-center justify-between">
                <button type="button" className={BTN_GHOST} disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>Previous</button>
                <span className="text-sm text-brand-muted">Page {page} of {list.data!.meta.total_pages}</span>
                <button type="button" className={BTN_GHOST} disabled={page >= list.data!.meta.total_pages} onClick={() => setPage((p) => p + 1)}>Next</button>
              </div>
            )}
          </>
        )}
    </div>
  );
}

function EnquiryRow({ vendorId, enquiry: e }: { vendorId: number; enquiry: VendorEnquiry }) {
  const qc = useQueryClient();
  const [reply, setReply] = useState('');
  const respond = useMutation({
    mutationFn: (status: 'accepted' | 'declined' | 'closed') => vendorApi.respondEnquiry(vendorId, e.id, { status, reply: reply.trim() || undefined }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['vendor', vendorId, 'enquiries'] }),
  });
  const isVisit = e.kind === 'visit';
  const isApply = e.kind === 'apply';

  return (
    <li>
      <Card>
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0">
            <p className="flex items-center gap-2 font-bold text-brand-ink">
              {isVisit ? <CalendarCheck size={18} aria-hidden className="text-brand-amber" />
                : isApply ? <Briefcase size={18} aria-hidden className="text-brand-amber" />
                : <HandCoins size={18} aria-hidden className="text-brand-amber" />}
              {isVisit ? 'Site visit request' : isApply ? 'Job application' : 'Offer'} from {e.customer.first_name}
            </p>
            {e.listing && <p className="mt-0.5 truncate text-sm text-brand-muted">for <Link to={`/directory/${e.listing.category_slug ?? ''}/${e.listing.slug}`} className="font-semibold text-brand-navy underline">{e.listing.title}</Link></p>}
          </div>
          <StatusBadge status={e.status === 'new' ? 'pending' : e.status === 'accepted' ? 'active' : 'archived'} label={STATUS_LABEL[e.status]} />
        </div>
        <dl className="mt-3 grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-2">
          {isVisit ? (
            <>
              <div><dt className="inline font-semibold">Preferred date: </dt><dd className="inline">{fmtDate(e.preferred_date)}</dd></div>
              <div><dt className="inline font-semibold">Time: </dt><dd className="inline">{e.time_slot ? SLOT[e.time_slot] : 'Any time'}</dd></div>
            </>
          ) : isApply ? (
            <>
              <div><dt className="inline font-semibold">Experience: </dt><dd className="inline">{e.experience ?? '—'}</dd></div>
              <div><dt className="inline font-semibold">Availability: </dt><dd className="inline">{e.availability ?? '—'}</dd></div>
            </>
          ) : (
            <div><dt className="inline font-semibold">Offer: </dt><dd className="inline">₹{(e.offer_amount ?? 0).toLocaleString('en-IN')}</dd></div>
          )}
          <div><dt className="inline font-semibold">Received: </dt><dd className="inline">{fmtDate(e.created_at)}</dd></div>
        </dl>
        {e.note && <p className="mt-2 rounded-lg bg-brand-canvas p-3 text-sm text-brand-charcoal">“{e.note}”</p>}
        {e.vendor_reply && <p className="mt-2 text-sm text-brand-charcoal"><span className="font-semibold">Your reply:</span> {e.vendor_reply}</p>}
        {e.status === 'new' && (
          <div className="mt-3 space-y-2">
            <label htmlFor={`reply-${e.id}`} className="block text-xs font-bold text-brand-charcoal">Reply (optional)</label>
            <textarea id={`reply-${e.id}`} rows={2} maxLength={500} value={reply} onChange={(ev) => setReply(ev.target.value)} className={INPUT}
              placeholder={isVisit ? 'e.g. See you on Saturday morning. Ask for the caretaker at the gate.'
                : isApply ? 'e.g. Thanks for applying! Please come in for an interview on Saturday at 11am.'
                : 'e.g. Thanks, we can do this price if you move in this month.'} />
            <p className="text-xs text-brand-muted">No phone numbers, emails or links.</p>
            <div className="flex flex-wrap gap-2">
              <button type="button" className={BTN_PRIMARY} disabled={respond.isPending} onClick={() => respond.mutate('accepted')}>Accept</button>
              <button type="button" className={BTN_GHOST} disabled={respond.isPending} onClick={() => respond.mutate('declined')}>Decline</button>
            </div>
          </div>
        )}
        {e.status === 'accepted' && (
          <div className="mt-3"><button type="button" className={BTN_GHOST} disabled={respond.isPending} onClick={() => respond.mutate('closed')}>Mark as done</button></div>
        )}
        {respond.isError && <div className="mt-2"><Notice tone="red">{errText(respond.error)}</Notice></div>}
      </Card>
    </li>
  );
}
