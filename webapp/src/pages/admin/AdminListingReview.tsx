import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { marketplaceAdminApi } from '@/api/marketplaceAdmin';
import { BTN_GHOST, BTN_PRIMARY, FlagList, Notice, ReasonForm, StatusBadge } from '@/components/marketplace/ui';
import { ageLabel, errText } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import type { QueueItem } from '@/types/marketplace';

export function AdminListingReview() {
  const qc = useQueryClient();
  const queue = useQuery({ queryKey: ['mk-admin', 'listing-queue'], queryFn: marketplaceAdminApi.listingQueue });
  const [rejecting, setRejecting] = useState<string | null>(null); // "kind:id"
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);

  const key = (i: QueueItem) => `${i.kind}:${i.id}`;
  const done = (text: string) => { setMsg({ tone: 'green', text }); setRejecting(null); qc.invalidateQueries({ queryKey: ['mk-admin'] }); };
  const fail = (e: unknown) => setMsg({ tone: 'red', text: errText(e) });

  const approve = useMutation({
    mutationFn: (i: QueueItem) => (i.kind === 'listing' ? marketplaceAdminApi.approveListing(i.id) : marketplaceAdminApi.approveRevision(i.id)),
    onSuccess: () => done('Approved.'), onError: fail,
  });
  const reject = useMutation({
    mutationFn: ({ i, reason }: { i: QueueItem; reason: string }) => (i.kind === 'listing' ? marketplaceAdminApi.rejectListing(i.id, reason) : marketplaceAdminApi.rejectRevision(i.id, reason)),
    onSuccess: () => done('Rejected — the vendor can see your reason.'), onError: fail,
  });

  return (
    <div>
      <h2 className="mb-1 text-xl font-bold text-brand-ink">Listing review</h2>
      <p className="mb-4 text-sm text-brand-muted">Oldest first. Check titles, summaries and descriptions for phone numbers, emails and links before approving.</p>
      {msg && <div className="mb-4"><Notice tone={msg.tone}>{msg.text}</Notice></div>}

      {queue.isLoading ? <SkeletonGrid count={3} /> : queue.error ? <ErrorState error={queue.error} onRetry={() => queue.refetch()} /> : (queue.data ?? []).length === 0 ? (
        <EmptyState title="Nothing waiting for review" hint="New submissions and changes to live listings show up here." />
      ) : (
        <ul className="space-y-3">
          {queue.data!.map((i) => (
            <li key={key(i)} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <p className="font-bold text-brand-ink">{i.title}</p>
                  <p className="text-xs text-brand-muted">{i.category} · {i.vendor?.name} · {ageLabel(i.age_hours)}</p>
                </div>
                <div className="flex items-center gap-2">
                  <StatusBadge status={i.kind === 'revision' ? 'pending' : 'submitted'} label={i.kind === 'revision' ? 'change to live listing' : 'new listing'} />
                  {i.vendor && <StatusBadge status={i.vendor.plan_state} label={`plan: ${i.vendor.plan_state}`} />}
                </div>
              </div>
              {i.summary && <p className="mt-2 text-sm text-brand-charcoal-soft">{i.summary}</p>}
              <FlagList flags={i.flags} />
              <div className="mt-3 flex flex-wrap gap-2">
                <button onClick={() => { setMsg(null); approve.mutate(i); }} disabled={approve.isPending} className={BTN_PRIMARY}>Approve</button>
                <button onClick={() => setRejecting(rejecting === key(i) ? null : key(i))} className={BTN_GHOST}>Reject…</button>
              </div>
              {rejecting === key(i) && <ReasonForm label="What should the vendor change?" confirm="Reject" busy={reject.isPending} onSubmit={(reason) => reject.mutate({ i, reason })} onCancel={() => setRejecting(null)} />}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
