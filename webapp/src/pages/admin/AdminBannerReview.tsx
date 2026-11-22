import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { marketplaceAdminApi } from '@/api/marketplaceAdmin';
import { useAuth } from '@/auth/AuthContext';
import { AuthedImage } from '@/components/AuthedImage';
import { BTN_DANGER, BTN_GHOST, BTN_PRIMARY, FlagList, Notice, ReasonForm, StatusBadge } from '@/components/marketplace/ui';
import { ageLabel, errText, fmtDate } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';

export function AdminBannerReview() {
  const qc = useQueryClient();
  const { user } = useAuth();
  const canStop = (user?.permissions ?? []).includes('marketplace.content.stop');
  const [status, setStatus] = useState<'pending' | 'approved'>('pending');
  const queue = useQuery({ queryKey: ['mk-admin', 'banner-queue', status], queryFn: () => marketplaceAdminApi.bannerQueue(status) });
  const [mode, setMode] = useState<{ id: number; kind: 'reject' | 'stop' } | null>(null);
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);

  const done = (text: string) => { setMsg({ tone: 'green', text }); setMode(null); qc.invalidateQueries({ queryKey: ['mk-admin'] }); };
  const fail = (e: unknown) => setMsg({ tone: 'red', text: errText(e) });
  const approve = useMutation({ mutationFn: (id: number) => marketplaceAdminApi.approveBanner(id), onSuccess: () => done('Banner approved.'), onError: fail });
  const reject = useMutation({ mutationFn: ({ id, reason }: { id: number; reason: string }) => marketplaceAdminApi.rejectBanner(id, reason), onSuccess: () => done('Banner rejected.'), onError: fail });
  const stop = useMutation({ mutationFn: ({ id, reason }: { id: number; reason: string }) => marketplaceAdminApi.stopBanner(id, reason), onSuccess: () => done('Campaign stopped.'), onError: fail });

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div><h2 className="text-xl font-bold text-brand-ink">Banner review</h2>
          <p className="text-sm text-brand-muted">Check the creative, alt text and link. Chat and messaging links are not allowed.</p></div>
        <label className="flex items-center gap-2 text-sm text-brand-charcoal">Show
          <select value={status} onChange={(e) => setStatus(e.target.value as 'pending' | 'approved')} className="rounded-lg border border-brand-hairline bg-brand-surface px-2 py-1.5 text-sm">
            <option value="pending">Waiting for review</option><option value="approved">Approved / running</option>
          </select>
        </label>
      </div>
      {msg && <div className="mb-4"><Notice tone={msg.tone}>{msg.text}</Notice></div>}

      {queue.isLoading ? <SkeletonGrid count={2} /> : queue.error ? <ErrorState error={queue.error} onRetry={() => queue.refetch()} /> : (queue.data ?? []).length === 0 ? (
        <EmptyState title={status === 'pending' ? 'No banners waiting' : 'No approved banners'} />
      ) : (
        <ul className="space-y-3">
          {queue.data!.map((b) => (
            <li key={b.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
              <AuthedImage path={b.image_url} alt={b.alt_text} className="mb-3 h-20 w-full rounded-lg border border-brand-hairline object-contain" />
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <p className="font-bold text-brand-ink">{b.title}</p>
                  <p className="text-xs text-brand-muted">{b.vendor?.name} · {fmtDate(b.starts_at)} → {fmtDate(b.ends_at)} · {ageLabel(b.age_hours)}</p>
                  <p className="mt-1 break-all text-xs text-brand-charcoal-soft">Link: {b.target_url}</p>
                  <p className="text-xs text-brand-charcoal-soft">Alt text: “{b.alt_text}”</p>
                </div>
                <div className="flex items-center gap-2"><StatusBadge status={b.status} />{b.vendor && <StatusBadge status={b.vendor.plan_state} label={`plan: ${b.vendor.plan_state}`} />}</div>
              </div>
              <FlagList flags={b.flags} />
              {b.slot_conflicts.length > 0 && <div className="mt-2"><Notice tone="amber" title="Placement conflict">Banner #{b.slot_conflicts.join(', #')} already holds this placement for part of this schedule. Stop it or ask the vendor to change dates before approving.</Notice></div>}
              <div className="mt-3 flex flex-wrap gap-2">
                {b.status === 'pending' && <button onClick={() => { setMsg(null); approve.mutate(b.id); }} disabled={approve.isPending} className={BTN_PRIMARY}>Approve</button>}
                {b.status === 'pending' && <button onClick={() => setMode(mode?.id === b.id && mode.kind === 'reject' ? null : { id: b.id, kind: 'reject' })} className={BTN_GHOST}>Reject…</button>}
                {canStop && <button onClick={() => setMode(mode?.id === b.id && mode.kind === 'stop' ? null : { id: b.id, kind: 'stop' })} className={BTN_DANGER}>Stop campaign…</button>}
              </div>
              {mode?.id === b.id && mode.kind === 'reject' && <ReasonForm label="What should the vendor change?" confirm="Reject banner" busy={reject.isPending} onSubmit={(reason) => reject.mutate({ id: b.id, reason })} onCancel={() => setMode(null)} />}
              {mode?.id === b.id && mode.kind === 'stop' && <ReasonForm label="Why is this campaign being stopped?" confirm="Stop campaign" busy={stop.isPending} onSubmit={(reason) => stop.mutate({ id: b.id, reason })} onCancel={() => setMode(null)} />}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
