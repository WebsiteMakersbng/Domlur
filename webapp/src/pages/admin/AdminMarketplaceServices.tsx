import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { marketplaceAdminApi } from '@/api/marketplaceAdmin';
import { marketplaceApi } from '@/api/marketplace';
import { useAuth } from '@/auth/AuthContext';
import { BTN_GHOST, BTN_PRIMARY, Field, FlagList, INPUT, Notice, ReasonForm, StatusBadge } from '@/components/marketplace/ui';
import { errText, fmtDate } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';

const STATUSES = ['', 'pending', 'published', 'rejected', 'archived', 'paused', 'draft'] as const;

type Mode = 'changes' | 'stop' | 'delete' | 'edit' | null;

function ServicePanel({ id, onClose }: { id: number; onClose: () => void }) {
  const qc = useQueryClient();
  const { user } = useAuth();
  const perms = user?.permissions ?? [];
  const canReview = perms.includes('marketplace.content.review');
  const canStop = perms.includes('marketplace.content.stop');
  const detail = useQuery({ queryKey: ['mk-admin', 'service', id], queryFn: () => marketplaceAdminApi.listing(id) });
  const [mode, setMode] = useState<Mode>(null);
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);
  const [edit, setEdit] = useState({ title: '', summary: '', description: '', reason: '' });

  const done = (text: string) => { setMsg({ tone: 'green', text }); setMode(null); qc.invalidateQueries({ queryKey: ['mk-admin'] }); };
  const fail = (e: unknown) => setMsg({ tone: 'red', text: errText(e) });

  const publish = useMutation({ mutationFn: () => marketplaceAdminApi.publishListing(id), onSuccess: () => done('Published. It is now visible to the public.'), onError: fail });
  const changes = useMutation({ mutationFn: (r: string) => marketplaceAdminApi.requestListingChanges(id, r), onSuccess: () => done('Changes requested. The vendor can see your note.'), onError: fail });
  const stop = useMutation({ mutationFn: (r: string) => marketplaceAdminApi.stopListing(id, r), onSuccess: () => done('Unpublished. The vendor can see the reason.'), onError: fail });
  const del = useMutation({ mutationFn: (r: string) => marketplaceAdminApi.deleteListing(id, r), onSuccess: () => { qc.invalidateQueries({ queryKey: ['mk-admin'] }); onClose(); }, onError: fail });
  const save = useMutation({
    mutationFn: () => marketplaceAdminApi.editListing(id, { title: edit.title.trim(), summary: edit.summary, description: edit.description, reason: edit.reason.trim() }),
    onSuccess: () => done('Saved.'), onError: fail,
  });

  if (detail.isLoading) return <SkeletonGrid count={1} />;
  if (detail.error || !detail.data) return <ErrorState error={detail.error} onRetry={() => detail.refetch()} />;
  const l = detail.data;
  const live = l.status === 'published';
  const canPublish = !live && ['pending', 'rejected', 'archived'].includes(l.status);

  return (
    <div className="mt-3 space-y-4 rounded-xl border border-brand-navy/20 bg-brand-surface p-5">
      <div className="flex items-start justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-brand-ink">{l.title}</h2>
          <p className="text-xs text-brand-muted">{l.category?.name} · {l.locality ?? 'No locality'} · {l.vendor?.name}</p>
        </div>
        <button onClick={onClose} className={BTN_GHOST}>Close</button>
      </div>
      {msg && <Notice tone={msg.tone}>{msg.text}</Notice>}
      <div className="flex items-center gap-2"><StatusBadge status={l.status} />{l.vendor && <StatusBadge status={l.vendor.plan_state} label={`plan: ${l.vendor.plan_state}`} />}</div>
      {l.summary && <p className="text-sm text-brand-charcoal-soft">{l.summary}</p>}
      {l.description && <p className="whitespace-pre-line text-sm text-brand-charcoal">{l.description}</p>}
      <FlagList flags={l.flags} />
      {l.review_reason && <Notice tone="amber" title="Last note to the vendor">{l.review_reason}</Notice>}
      {live && l.public_url && <p className="text-sm"><a href={l.public_url} target="_blank" rel="noreferrer" className="font-semibold text-brand-navy underline">View on the public site</a></p>}

      <div className="flex flex-wrap gap-2">
        {canReview && canPublish && <button onClick={() => { setMsg(null); publish.mutate(); }} disabled={publish.isPending} className={BTN_PRIMARY}>{l.status === 'pending' ? 'Approve and publish' : 'Publish'}</button>}
        {canReview && l.status === 'pending' && <button onClick={() => setMode(mode === 'changes' ? null : 'changes')} className={BTN_GHOST}>Request changes…</button>}
        {canReview && <button onClick={() => { setMode(mode === 'edit' ? null : 'edit'); setEdit({ title: l.title, summary: l.summary ?? '', description: l.description ?? '', reason: '' }); }} className={BTN_GHOST}>Edit…</button>}
        {canStop && live && <button onClick={() => setMode(mode === 'stop' ? null : 'stop')} className={BTN_GHOST}>Unpublish…</button>}
        {canStop && !live && <button onClick={() => setMode(mode === 'delete' ? null : 'delete')} className={BTN_GHOST}>Delete…</button>}
      </div>
      {mode === 'changes' && <ReasonForm label="What should the vendor change?" confirm="Send request" tone="primary" busy={changes.isPending} onSubmit={(r) => changes.mutate(r)} onCancel={() => setMode(null)} />}
      {mode === 'stop' && <ReasonForm label="Why is this service being unpublished?" confirm="Unpublish" busy={stop.isPending} onSubmit={(r) => stop.mutate(r)} onCancel={() => setMode(null)} />}
      {mode === 'delete' && <ReasonForm label="Why is this service being deleted? This cannot be undone." confirm="Delete service" busy={del.isPending} onSubmit={(r) => del.mutate(r)} onCancel={() => setMode(null)} />}
      {mode === 'edit' && (
        <form onSubmit={(e) => { e.preventDefault(); setMsg(null); save.mutate(); }} className="space-y-3 rounded-lg border border-brand-hairline bg-brand-canvas p-3">
          {live && <p className="text-xs text-brand-muted">This service is live, so your edit shows publicly straight away.</p>}
          <Field label="Title" htmlFor={`s-title-${id}`}><input id={`s-title-${id}`} value={edit.title} onChange={(e) => setEdit({ ...edit, title: e.target.value })} className={INPUT} maxLength={160} /></Field>
          <Field label="Summary" htmlFor={`s-sum-${id}`}><input id={`s-sum-${id}`} value={edit.summary} onChange={(e) => setEdit({ ...edit, summary: e.target.value })} className={INPUT} maxLength={300} /></Field>
          <Field label="Description" htmlFor={`s-desc-${id}`}><textarea id={`s-desc-${id}`} rows={4} value={edit.description} onChange={(e) => setEdit({ ...edit, description: e.target.value })} className={INPUT} maxLength={5000} /></Field>
          <Field label="Reason for the edit" htmlFor={`s-reason-${id}`} hint="Shown to the vendor and kept in the audit log."><input id={`s-reason-${id}`} value={edit.reason} onChange={(e) => setEdit({ ...edit, reason: e.target.value })} className={INPUT} /></Field>
          <div className="flex gap-2">
            <button disabled={save.isPending || edit.title.trim().length < 3 || edit.reason.trim().length < 5} className={BTN_PRIMARY}>Save</button>
            <button type="button" onClick={() => setMode(null)} className={BTN_GHOST}>Cancel</button>
          </div>
        </form>
      )}
    </div>
  );
}

export function AdminMarketplaceServices() {
  const [status, setStatus] = useState('pending');
  const [q, setQ] = useState('');
  const [term, setTerm] = useState('');
  const [category, setCategory] = useState('');
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState<number | null>(null);
  const list = useQuery({
    queryKey: ['mk-admin', 'services', status, term, category, page],
    queryFn: () => marketplaceAdminApi.listings({ status: status || undefined, q: term || undefined, category: category || undefined, page }),
  });
  const cats = useQuery({ queryKey: ['mk-admin', 'service-cats'], queryFn: marketplaceApi.categories, staleTime: 300_000 });
  const rows = list.data?.rows ?? [];
  const meta = list.data?.meta;

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-xl font-bold text-brand-ink">All services</h2>
        <div className="flex flex-wrap items-center gap-2">
          <form onSubmit={(e) => { e.preventDefault(); setTerm(q.trim()); setPage(1); setOpen(null); }} role="search" className="flex items-center gap-2">
            <input value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search services by title or vendor" placeholder="Title or vendor" className="rounded-lg border border-brand-hairline bg-brand-surface px-3 py-1.5 text-sm" />
            <button className={BTN_GHOST}>Search</button>
          </form>
          <select aria-label="Status" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); setOpen(null); }} className="rounded-lg border border-brand-hairline bg-brand-surface px-2 py-1.5 text-sm">
            {STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'any status' : s}</option>)}
          </select>
          <select aria-label="Category" value={category} onChange={(e) => { setCategory(e.target.value); setPage(1); setOpen(null); }} className="rounded-lg border border-brand-hairline bg-brand-surface px-2 py-1.5 text-sm">
            <option value="">all categories</option>
            {(cats.data ?? []).map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}
          </select>
        </div>
      </div>
      {list.isLoading ? <SkeletonGrid count={3} /> : list.error ? <ErrorState error={list.error} onRetry={() => list.refetch()} /> : rows.length === 0 ? (
        <EmptyState title="No services match" hint="Try another status, category or search." />
      ) : (
        <ul className="space-y-3">
          {rows.map((l) => (
            <li key={l.id}>
              <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-hairline bg-brand-surface p-4">
                <div className="min-w-0">
                  <p className="font-bold text-brand-ink">{l.title}</p>
                  <p className="text-xs text-brand-muted">{l.category} · {l.vendor?.name} · {l.published_at ? `live since ${fmtDate(l.published_at)}` : l.submitted_at ? `submitted ${fmtDate(l.submitted_at)}` : 'not submitted'}</p>
                </div>
                <div className="flex items-center gap-2">
                  <StatusBadge status={l.status} />
                  <button onClick={() => setOpen(open === l.id ? null : l.id)} aria-expanded={open === l.id} className={BTN_GHOST}>{open === l.id ? 'Hide' : 'Open'}</button>
                </div>
              </div>
              {open === l.id && <ServicePanel id={l.id} onClose={() => setOpen(null)} />}
            </li>
          ))}
        </ul>
      )}
      {meta && meta.last_page > 1 && (
        <div className="mt-4 flex items-center justify-between text-sm text-brand-charcoal">
          <button disabled={page <= 1} onClick={() => { setPage(page - 1); setOpen(null); }} className={BTN_GHOST}>Previous</button>
          <span>Page {meta.page} of {meta.last_page} · {meta.total} services</span>
          <button disabled={page >= meta.last_page} onClick={() => { setPage(page + 1); setOpen(null); }} className={BTN_GHOST}>Next</button>
        </div>
      )}
    </div>
  );
}

