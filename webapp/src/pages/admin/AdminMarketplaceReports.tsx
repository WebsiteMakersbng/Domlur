import { useId, useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { marketplaceAdminApi } from '@/api/marketplaceAdmin';
import { useAuth } from '@/auth/AuthContext';
import { BTN_GHOST, BTN_PRIMARY, INPUT, Notice, StatusBadge } from '@/components/marketplace/ui';
import { ageLabel, errText } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import type { StaffReport } from '@/types/marketplace';

const TABS = ['open', 'resolved', 'dismissed'] as const;

function NoteForm({ confirm, busy, onSubmit, onCancel }: { confirm: string; busy: boolean; onSubmit: (note: string) => void; onCancel: () => void }) {
  const [note, setNote] = useState('');
  const id = useId();
  const valid = note.trim().length >= 5;
  return (
    <form onSubmit={(e) => { e.preventDefault(); if (valid) onSubmit(note.trim()); }} className="mt-3 space-y-2 rounded-lg border border-brand-hairline bg-brand-canvas p-3">
      <label htmlFor={id} className="block text-xs font-bold text-brand-charcoal">Note for the record</label>
      <textarea id={id} value={note} onChange={(e) => setNote(e.target.value)} rows={2} className={INPUT} placeholder="At least 5 characters. Kept in the audit log; the reporter and vendor do not see it" />
      <div className="flex gap-2">
        <button type="submit" disabled={!valid || busy} className={BTN_PRIMARY}>{confirm}</button>
        <button type="button" onClick={onCancel} className={BTN_GHOST}>Cancel</button>
      </div>
    </form>
  );
}

export function AdminMarketplaceReports() {
  const qc = useQueryClient();
  const { user } = useAuth();
  const canStop = (user?.permissions ?? []).includes('marketplace.content.stop');
  const [tab, setTab] = useState<(typeof TABS)[number]>('open');
  const list = useQuery({ queryKey: ['mk-admin', 'reports', tab], queryFn: () => marketplaceAdminApi.reports(tab) });
  const [acting, setActing] = useState<{ id: number; kind: 'resolve' | 'dismiss' } | null>(null);
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);

  const done = (text: string) => { setMsg({ tone: 'green', text }); setActing(null); qc.invalidateQueries({ queryKey: ['mk-admin', 'reports'] }); };
  const fail = (e: unknown) => setMsg({ tone: 'red', text: errText(e) });
  const act = useMutation({
    mutationFn: ({ r, kind, note }: { r: StaffReport; kind: 'resolve' | 'dismiss'; note: string }) =>
      kind === 'resolve' ? marketplaceAdminApi.resolveReport(r.id, note) : marketplaceAdminApi.dismissReport(r.id, note),
    onSuccess: (_d, v) => done(v.kind === 'resolve' ? 'Report resolved.' : 'Report dismissed.'), onError: fail,
  });

  return (
    <div>
      <h2 className="mb-1 text-xl font-bold text-brand-ink">Marketplace Reports</h2>
      <p className="mb-4 text-sm text-brand-muted">Customer reports about listings, oldest first. Resolving or dismissing a report does not change the listing; taking a listing down is done from Listing Review by staff who hold that permission.</p>

      <div role="tablist" aria-label="Report status" className="mb-4 flex gap-2">
        {TABS.map((t) => (
          <button key={t} role="tab" aria-selected={tab === t} onClick={() => { setTab(t); setMsg(null); setActing(null); }}
            className={`${BTN_GHOST} ${tab === t ? 'ring-2 ring-brand-navy' : ''} capitalize`}>{t}</button>
        ))}
      </div>
      {msg && <div className="mb-4"><Notice tone={msg.tone}>{msg.text}</Notice></div>}

      {list.isLoading ? <SkeletonGrid count={3} /> : list.error ? <ErrorState error={list.error} onRetry={() => list.refetch()} /> : (list.data ?? []).length === 0 ? (
        <EmptyState title={tab === 'open' ? 'No open reports' : `No ${tab} reports`} hint="Reports from customers show up here." />
      ) : (
        <ul className="space-y-3">
          {list.data!.map((r) => (
            <li key={r.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <p className="font-bold text-brand-ink">{r.listing?.title ?? 'Listing removed'}</p>
                  <p className="text-xs text-brand-muted">
                    {r.listing?.category} · {r.listing?.vendor?.name} · reported by {r.reporter?.name ?? 'a customer'} · {ageLabel(r.age_hours)}
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  <StatusBadge status={r.status === 'open' ? 'pending' : r.status === 'resolved' ? 'verified' : 'rejected'} label={r.reason} />
                  {r.listing && r.listing.open_reports > 1 && <StatusBadge status="suspended" label={`${r.listing.open_reports} open reports`} />}
                </div>
              </div>
              {r.details && <p className="mt-2 whitespace-pre-line text-sm text-brand-charcoal-soft">{r.details}</p>}
              <p className="mt-2 text-xs text-brand-muted">
                Listing is currently <strong>{r.listing?.status}</strong>
                {r.listing && r.listing.status === 'published' && canStop && <> · <Link to="/admin/listing-review" className="font-bold text-brand-navy underline">open Listing Review</Link> to take it down</>}.
              </p>
              {r.status !== 'open' && <p className="mt-2 text-xs text-brand-muted">Note: {r.resolution_note}</p>}
              {r.status === 'open' && (
                <>
                  <div className="mt-3 flex flex-wrap gap-2">
                    <button onClick={() => { setMsg(null); setActing(acting?.id === r.id && acting.kind === 'resolve' ? null : { id: r.id, kind: 'resolve' }); }} className={BTN_PRIMARY}>Resolve…</button>
                    <button onClick={() => { setMsg(null); setActing(acting?.id === r.id && acting.kind === 'dismiss' ? null : { id: r.id, kind: 'dismiss' }); }} className={BTN_GHOST}>Dismiss…</button>
                  </div>
                  {acting?.id === r.id && (
                    <NoteForm confirm={acting.kind === 'resolve' ? 'Resolve' : 'Dismiss'} busy={act.isPending} onCancel={() => setActing(null)}
                      onSubmit={(note) => act.mutate({ r, kind: acting.kind, note })} />
                  )}
                </>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
