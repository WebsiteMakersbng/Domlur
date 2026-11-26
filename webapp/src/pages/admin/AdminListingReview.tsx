import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { marketplaceAdminApi } from '@/api/marketplaceAdmin';
import { AuthedImage } from '@/components/AuthedImage';
import { AuthedVideo } from '@/components/AuthedVideo';
import { AttributeValue } from '@/components/directory/AttributeValue';
import { BTN_GHOST, BTN_PRIMARY, FlagList, Notice, ReasonForm, StatusBadge } from '@/components/marketplace/ui';
import { ageLabel, errText } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import type { QueueItem } from '@/types/marketplace';

export function AdminListingReview() {
  const qc = useQueryClient();
  const queue = useQuery({ queryKey: ['mk-admin', 'listing-queue'], queryFn: marketplaceAdminApi.listingQueue });
  const [rejecting, setRejecting] = useState<string | null>(null); // "kind:id"
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);

  const [asking, setAsking] = useState<string | null>(null);
  const key = (i: QueueItem) => `${i.kind}:${i.id}`;
  const done = (text: string) => { setMsg({ tone: 'green', text }); setRejecting(null); setAsking(null); qc.invalidateQueries({ queryKey: ['mk-admin'] }); };
  const fail = (e: unknown) => setMsg({ tone: 'red', text: errText(e) });

  const requestChanges = useMutation({
    mutationFn: ({ i, reason }: { i: QueueItem; reason: string }) => marketplaceAdminApi.requestListingChanges(i.id, reason),
    onSuccess: () => done('Changes requested. The vendor can see your note.'), onError: fail,
  });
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
              {(i.locality || Boolean(i.attributes?.length)) && (
                <dl className="mt-2 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                  {i.locality && <div><dt className="text-xs text-brand-muted">Locality</dt><dd>{i.locality}</dd></div>}
                  {i.attributes?.map((attr) => (
                    <div key={attr.key}><dt className="text-xs text-brand-muted">{attr.label}</dt><dd><AttributeValue attr={attr} /></dd></div>
                  ))}
                </dl>
              )}
              {(i.photo_urls?.length ?? 0) > 1 ? (
                <div className="mt-3">
                  <p className="text-xs font-semibold text-brand-muted">{i.photo_urls!.length} photos (the first is the cover). Check each one for phone numbers or other contact details.</p>
                  <ul className="mt-1.5 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    {i.photo_urls!.map((url, n) => (
                      <li key={url} className="relative">
                        <AuthedImage path={url} alt={`${i.title}, photo ${n + 1}`} className="h-28 w-full rounded-lg bg-brand-canvas object-contain" />
                        {n === 0 && <span className="absolute left-1.5 top-1.5 rounded bg-brand-navy px-1.5 py-0.5 text-xs font-bold text-white">Cover</span>}
                      </li>
                    ))}
                  </ul>
                </div>
              ) : i.photo_url && <AuthedImage key={i.photo_url} path={i.photo_url} alt={i.title} className="mt-3 h-40 w-full max-w-sm rounded-lg bg-brand-canvas object-contain" />}
              {i.video_url && (
                <div className="mt-3 max-w-sm">
                  <p className="text-xs font-semibold text-brand-muted">Video: watch it for phone numbers or other contact details.</p>
                  <AuthedVideo key={i.video_url} path={i.video_url} label="Video" className="mt-1.5 aspect-video w-full rounded-lg" />
                </div>
              )}
              <FlagList flags={i.flags} />
              <div className="mt-3 flex flex-wrap gap-2">
                <button onClick={() => { setMsg(null); approve.mutate(i); }} disabled={approve.isPending} className={BTN_PRIMARY}>Approve</button>
                {i.kind === 'listing' && <button onClick={() => { setRejecting(null); setAsking(asking === key(i) ? null : key(i)); }} className={BTN_GHOST}>Request changes…</button>}
                <button onClick={() => { setAsking(null); setRejecting(rejecting === key(i) ? null : key(i)); }} className={BTN_GHOST}>Reject…</button>
              </div>
              {asking === key(i) && <ReasonForm label="What should the vendor change?" confirm="Send request" tone="primary" busy={requestChanges.isPending} onSubmit={(reason) => requestChanges.mutate({ i, reason })} onCancel={() => setAsking(null)} />}
              {rejecting === key(i) && <ReasonForm label="What should the vendor change?" confirm="Reject" busy={reject.isPending} onSubmit={(reason) => reject.mutate({ i, reason })} onCancel={() => setRejecting(null)} />}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
