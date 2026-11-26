import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { listingReportsApi } from '@/api/listingReports';
import { BTN_GHOST, BTN_PRIMARY, Notice, StatusBadge } from '@/components/marketplace/ui';
import { errText } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';

const TABS = ['open', 'resolved', 'dismissed'] as const;

/** Visitor "Report this ad" flags on property listings. Handling a report never changes the listing itself. */
export function AdminListingReports() {
  const qc = useQueryClient();
  const [tab, setTab] = useState<(typeof TABS)[number]>('open');
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);
  const list = useQuery({ queryKey: ['admin', 'listing-reports', tab], queryFn: () => listingReportsApi.adminList(tab) });
  const act = useMutation({
    mutationFn: ({ id, outcome }: { id: number; outcome: 'resolved' | 'dismissed' }) => listingReportsApi.adminHandle(id, outcome),
    onSuccess: (_d, v) => { setMsg({ tone: 'green', text: v.outcome === 'resolved' ? 'Report resolved.' : 'Report dismissed.' }); void qc.invalidateQueries({ queryKey: ['admin', 'listing-reports'] }); },
    onError: (e) => setMsg({ tone: 'red', text: errText(e) }),
  });

  return (
    <div>
      <h2 className="mb-1 text-xl font-bold text-brand-ink">Reported Ads</h2>
      <p className="mb-4 text-sm text-brand-muted">Property listings visitors flagged with “Report this ad”. To take a listing down, change its status under Listings.</p>
      <div role="tablist" aria-label="Report status" className="mb-4 flex gap-2">
        {TABS.map((t) => <button key={t} role="tab" aria-selected={tab === t} onClick={() => { setTab(t); setMsg(null); }}
          className={`${BTN_GHOST} ${tab === t ? 'ring-2 ring-brand-navy' : ''} capitalize`}>{t}</button>)}
      </div>
      {msg && <div className="mb-4"><Notice tone={msg.tone}>{msg.text}</Notice></div>}
      {list.isLoading ? <SkeletonGrid count={3} /> : list.error ? <ErrorState error={list.error} onRetry={() => list.refetch()} />
        : (list.data ?? []).length === 0 ? <EmptyState title={`No ${tab} reports`} hint="Reports from visitors show up here." /> : (
          <ul className="space-y-3">
            {list.data!.map((r) => (
              <li key={r.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div className="min-w-0">
                    {r.listing ? <Link to={`/listings/${r.listing.id}`} className="font-bold text-brand-ink hover:underline">{r.listing.title}</Link> : <p className="font-bold">Listing removed</p>}
                    <p className="text-xs text-brand-muted">Ad ID {r.listing?.id} · reported by {r.reporter ?? 'a visitor'}{r.created_at ? ` · ${new Date(r.created_at).toLocaleString()}` : ''} · listing is {r.listing?.status}</p>
                  </div>
                  <StatusBadge status={r.status === 'open' ? 'pending' : r.status === 'resolved' ? 'verified' : 'rejected'} label={r.reason} />
                </div>
                {r.details && <p className="mt-2 whitespace-pre-line text-sm text-brand-charcoal-soft">{r.details}</p>}
                {r.status === 'open' && <div className="mt-3 flex gap-2">
                  <button disabled={act.isPending} onClick={() => act.mutate({ id: r.id, outcome: 'resolved' })} className={BTN_PRIMARY}>Resolve</button>
                  <button disabled={act.isPending} onClick={() => act.mutate({ id: r.id, outcome: 'dismissed' })} className={BTN_GHOST}>Dismiss</button>
                </div>}
              </li>
            ))}
          </ul>
        )}
    </div>
  );
}
