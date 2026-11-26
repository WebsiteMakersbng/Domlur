import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { marketplaceAdminApi } from '@/api/marketplaceAdmin';
import { useAuth } from '@/auth/AuthContext';
import { BTN_GHOST, BTN_ORANGE, BTN_PRIMARY, Card, Field, INPUT, Notice, ReasonForm, StatusBadge } from '@/components/marketplace/ui';
import { ageLabel, errText, fmtDate } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';

const STATUSES = ['submitted', 'verified', 'suspended', 'rejected', 'draft', ''] as const;

function VendorPanel({ id, onClose }: { id: number; onClose: () => void }) {
  const qc = useQueryClient();
  const { user } = useAuth();
  const perms = user?.permissions ?? [];
  const detail = useQuery({ queryKey: ['mk-admin', 'vendor', id], queryFn: () => marketplaceAdminApi.vendor(id) });
  const canSeeBilling = perms.includes('marketplace.billing.view');
  const ent = useQuery({ queryKey: ['mk-admin', 'vendor', id, 'ent'], queryFn: () => marketplaceAdminApi.entitlements(id), enabled: canSeeBilling });

  const [mode, setMode] = useState<'reject' | 'suspend' | 'rejectProfile' | 'edit' | 'delete' | 'revoke' | null>(null);
  const [revoking, setRevoking] = useState<number | null>(null);
  const [edit, setEdit] = useState<{ name: string; description: string; reason: string } | null>(null);
  const [msg, setMsg] = useState<{ tone: 'green' | 'red'; text: string } | null>(null);
  const [grant, setGrant] = useState({ days: '30', listing_limit: '5', banner_limit: '1', reason: '' });

  const refresh = () => qc.invalidateQueries({ queryKey: ['mk-admin'] });
  const done = (text: string) => { setMsg({ tone: 'green', text }); setMode(null); refresh(); };
  const fail = (e: unknown) => setMsg({ tone: 'red', text: errText(e) });

  const verify = useMutation({ mutationFn: () => marketplaceAdminApi.verify(id), onSuccess: () => done('Business verified.'), onError: fail });
  const reject = useMutation({ mutationFn: (r: string) => marketplaceAdminApi.reject(id, r), onSuccess: () => done('Business rejected.'), onError: fail });
  const approveProfile = useMutation({ mutationFn: () => marketplaceAdminApi.approveProfile(id), onSuccess: () => done('Profile change approved.'), onError: fail });
  const rejectProfile = useMutation({ mutationFn: (r: string) => marketplaceAdminApi.rejectProfile(id, r), onSuccess: () => done('Profile change rejected.'), onError: fail });
  const suspend = useMutation({ mutationFn: (r: string) => marketplaceAdminApi.suspend(id, r), onSuccess: () => done('Business suspended.'), onError: fail });
  const reinstate = useMutation({ mutationFn: () => marketplaceAdminApi.reinstate(id), onSuccess: () => done('Business reinstated.'), onError: fail });
  const preview = useQuery({ queryKey: ['mk-admin', 'vendor', id, 'preview'], queryFn: () => marketplaceAdminApi.suspensionPreview(id), enabled: mode === 'suspend' });
  const editM = useMutation({
    mutationFn: () => marketplaceAdminApi.editVendor(id, { name: edit!.name.trim(), description: edit!.description, reason: edit!.reason.trim() }),
    onSuccess: () => { setEdit(null); done('Business details updated.'); }, onError: fail,
  });
  const deleteM = useMutation({
    mutationFn: (r: string) => marketplaceAdminApi.deleteVendor(id, r),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['mk-admin'] }); onClose(); }, onError: fail,
  });
  const revokeM = useMutation({
    mutationFn: ({ eid, r }: { eid: number; r: string }) => marketplaceAdminApi.revokeAccess(id, eid, r),
    onSuccess: () => { setRevoking(null); done('Access switched off.'); }, onError: fail,
  });
  const grantM = useMutation({
    mutationFn: () => marketplaceAdminApi.grant(id, { reason: grant.reason.trim(), days: Number(grant.days), listing_limit: Number(grant.listing_limit), banner_limit: Number(grant.banner_limit) }),
    onSuccess: () => { setGrant((g) => ({ ...g, reason: '' })); done('Access granted.'); }, onError: fail,
  });

  if (detail.isLoading) return <SkeletonGrid count={1} />;
  if (detail.error || !detail.data) return <ErrorState error={detail.error} onRetry={() => detail.refetch()} />;
  const { vendor: v, plan, can, listing_counts: lc, banner_counts: bc, profile_flags: profileFlags = [] } = detail.data;

  return (
    <div className="mt-3 space-y-4 rounded-xl border border-brand-navy/20 bg-brand-surface p-5">
      <div className="flex items-start justify-between gap-3">
        <div><h2 className="text-lg font-bold text-brand-ink">{v.name}</h2><p className="text-xs text-brand-muted">{v.category?.name} · {v.locality?.name}</p></div>
        <button onClick={onClose} className={BTN_GHOST}>Close</button>
      </div>
      {msg && <Notice tone={msg.tone}>{msg.text}</Notice>}

      <dl className="grid gap-4 sm:grid-cols-3 text-sm">
        <div><dt className="text-xs font-bold text-brand-muted">Status</dt><dd className="mt-1"><StatusBadge status={v.status} /></dd></div>
        <div><dt className="text-xs font-bold text-brand-muted">Plan</dt><dd className="mt-1"><StatusBadge status={plan.state} />{plan.expires_at && <span className="ml-2 text-xs text-brand-muted">{plan.state === 'active' ? 'until' : 'ended'} {fmtDate(plan.expires_at)}</span>}</dd></div>
        <div><dt className="text-xs font-bold text-brand-muted">Content</dt><dd className="mt-1 text-brand-charcoal">{lc.published ?? 0} live · {lc.pending ?? 0} pending · {bc.approved ?? 0} banner(s)</dd></div>
      </dl>
      {v.description && <p className="text-sm text-brand-charcoal-soft">{v.description}</p>}
      {v.status_reason && <Notice tone="amber" title="Last reason">{v.status_reason}</Notice>}

      {can.review && v.pending_profile && (
        <Notice tone="amber" title="Name or description change waiting for review">
          <p className="text-sm">The public still sees the approved text.</p>
          {v.pending_profile.name !== undefined && <p className="mt-1 text-sm"><strong>New name:</strong> {v.pending_profile.name}</p>}
          {v.pending_profile.description !== undefined && <p className="mt-1 text-sm"><strong>New description:</strong> {v.pending_profile.description || '(cleared)'}</p>}
          {profileFlags.length > 0 && <p className="mt-1 text-sm font-semibold text-red-700">Looks like it contains: {profileFlags.map((f) => f.replace('_', ' ')).join(', ')}</p>}
          <div className="mt-3 flex flex-wrap gap-2">
            <button onClick={() => approveProfile.mutate()} disabled={approveProfile.isPending} className={BTN_PRIMARY}>Approve change</button>
            <button onClick={() => setMode(mode === 'rejectProfile' ? null : 'rejectProfile')} className={BTN_GHOST}>Reject…</button>
          </div>
        </Notice>
      )}
      {mode === 'rejectProfile' && <ReasonForm label="Why is this change being rejected?" confirm="Reject change" busy={rejectProfile.isPending} onSubmit={(r) => rejectProfile.mutate(r)} onCancel={() => setMode(null)} />}

      {v.contact !== undefined && (
        <div className="rounded-lg bg-brand-canvas p-3 text-sm">
          <p className="text-xs font-bold text-brand-muted">Private contact (visible to verification staff only)</p>
          <p className="text-brand-ink">{v.contact?.phone ?? '—'} · {v.contact?.email ?? '—'} · consent {v.contact?.consent_at ? 'given' : 'missing'}</p>
        </div>
      )}

      <div className="flex flex-wrap gap-2">
        {can.review && v.status === 'submitted' && <button onClick={() => verify.mutate()} disabled={verify.isPending} className={BTN_PRIMARY}>Verify</button>}
        {can.review && v.status === 'submitted' && <button onClick={() => setMode(mode === 'reject' ? null : 'reject')} className={BTN_GHOST}>Reject…</button>}
        {can.suspend && v.status === 'verified' && <button onClick={() => setMode(mode === 'suspend' ? null : 'suspend')} className={BTN_GHOST}>Suspend…</button>}
        {can.suspend && v.status === 'suspended' && <button onClick={() => reinstate.mutate()} disabled={reinstate.isPending} className={BTN_PRIMARY}>Reinstate</button>}
        {can.review && <button onClick={() => { setMode(mode === 'edit' ? null : 'edit'); setEdit({ name: v.name, description: v.description ?? '', reason: '' }); }} className={BTN_GHOST}>Edit details…</button>}
        {can.suspend && (v.status === 'draft' || v.status === 'rejected' || v.status === 'submitted') && <button onClick={() => setMode(mode === 'delete' ? null : 'delete')} className={BTN_GHOST}>Delete…</button>}
        {!can.review && !can.suspend && <span className="text-xs text-brand-muted">Read-only: your role cannot verify or suspend.</span>}
      </div>

      {mode === 'edit' && edit && (
        <form onSubmit={(e) => { e.preventDefault(); setMsg(null); editM.mutate(); }} className="space-y-3 rounded-lg border border-brand-hairline bg-brand-canvas p-3">
          <Field label="Business name" htmlFor={`e-name-${id}`}><input id={`e-name-${id}`} value={edit.name} onChange={(e) => setEdit({ ...edit, name: e.target.value })} className={INPUT} maxLength={120} /></Field>
          <Field label="Description" htmlFor={`e-desc-${id}`}><textarea id={`e-desc-${id}`} rows={3} value={edit.description} onChange={(e) => setEdit({ ...edit, description: e.target.value })} className={INPUT} maxLength={2000} /></Field>
          <Field label="Reason for the change" htmlFor={`e-reason-${id}`} hint="Shown to the vendor and kept in the audit log."><input id={`e-reason-${id}`} value={edit.reason} onChange={(e) => setEdit({ ...edit, reason: e.target.value })} className={INPUT} /></Field>
          <div className="flex gap-2">
            <button disabled={editM.isPending || edit.name.trim().length < 2 || edit.reason.trim().length < 5} className={BTN_PRIMARY}>Save changes</button>
            <button type="button" onClick={() => setMode(null)} className={BTN_GHOST}>Cancel</button>
          </div>
        </form>
      )}
      {mode === 'delete' && <ReasonForm label="Why is this business being deleted? (Only businesses with no listings, banners or payments can be deleted.)" confirm="Delete business" busy={deleteM.isPending} onSubmit={(r) => deleteM.mutate(r)} onCancel={() => setMode(null)} />}
      {mode === 'reject' && <ReasonForm label="Why is this business being rejected?" confirm="Reject business" busy={reject.isPending} onSubmit={(r) => reject.mutate(r)} onCancel={() => setMode(null)} />}
      {mode === 'suspend' && (
        <div>
          {preview.data && <Notice tone="amber" title="Effect of suspending now">{preview.data.live_listings_hidden} live listing(s) and {preview.data.live_banners_hidden} running banner(s) will be hidden immediately. {preview.data.effect}</Notice>}
          <ReasonForm label="Why is this business being suspended?" confirm="Suspend business" busy={suspend.isPending} onSubmit={(r) => suspend.mutate(r)} onCancel={() => setMode(null)} />
        </div>
      )}

      {canSeeBilling && (
        <Card title="Plan access (billing)">
          {ent.data && ent.data.history.length > 0 && (
            <ul className="mb-4 space-y-1 text-xs text-brand-charcoal">
              {ent.data.history.map((h) => (
                <li key={h.id}>
                  {fmtDate(h.starts_at)} → {fmtDate(h.ends_at)} · {h.listing_limit} services / {h.banner_limit} banner · {h.source}{h.status !== 'active' ? ` (${h.status})` : ''}{h.granted_by ? ` by ${h.granted_by}` : ''}{h.reason ? ` — ${h.reason}` : ''}
                  {can.grant && h.status === 'active' && h.source !== 'purchase' && new Date(h.ends_at) > new Date() && (
                    <button onClick={() => setRevoking(revoking === h.id ? null : h.id)} className="ml-2 font-semibold text-brand-danger underline">Switch off…</button>
                  )}
                  {revoking === h.id && <ReasonForm label="Why is this access being switched off?" confirm="Switch off access" busy={revokeM.isPending} onSubmit={(r) => revokeM.mutate({ eid: h.id, r })} onCancel={() => setRevoking(null)} />}
                </li>
              ))}
            </ul>
          )}
          {can.grant ? (
            <form onSubmit={(e) => { e.preventDefault(); setMsg(null); grantM.mutate(); }} className="space-y-3">
              <p className="text-xs text-brand-muted">A manual grant needs a written reason and is audited. A grant made while a plan is running starts when it ends; a window that overlaps an existing one is refused.</p>
              <div className="grid gap-3 sm:grid-cols-3">
                <Field label="Days" htmlFor={`g-days-${id}`}><input id={`g-days-${id}`} type="number" min={1} max={366} value={grant.days} onChange={(e) => setGrant({ ...grant, days: e.target.value })} className={INPUT} /></Field>
                <Field label="Live services" htmlFor={`g-l-${id}`}><input id={`g-l-${id}`} type="number" min={0} max={1000} value={grant.listing_limit} onChange={(e) => setGrant({ ...grant, listing_limit: e.target.value })} className={INPUT} /></Field>
                <Field label="Live banners" htmlFor={`g-b-${id}`}><input id={`g-b-${id}`} type="number" min={0} max={50} value={grant.banner_limit} onChange={(e) => setGrant({ ...grant, banner_limit: e.target.value })} className={INPUT} /></Field>
              </div>
              <Field label="Reason" htmlFor={`g-r-${id}`}><input id={`g-r-${id}`} value={grant.reason} onChange={(e) => setGrant({ ...grant, reason: e.target.value })} className={INPUT} placeholder="e.g. Sandbox plan for pilot vendor" /></Field>
              <button disabled={grantM.isPending || grant.reason.trim().length < 5} className={BTN_ORANGE}>Grant access</button>
            </form>
          ) : <p className="text-xs text-brand-muted">Read-only: your role cannot grant access.</p>}
        </Card>
      )}
    </div>
  );
}

export function AdminMarketplaceVendors() {
  const [status, setStatus] = useState<string>('submitted');
  const [open, setOpen] = useState<number | null>(null);
  const [q, setQ] = useState('');
  const [term, setTerm] = useState('');
  const [page, setPage] = useState(1);
  const list = useQuery({
    queryKey: ['mk-admin', 'vendors', status, term, page],
    queryFn: () => marketplaceAdminApi.vendors({ status: status || undefined, q: term || undefined, page }),
  });
  const rows = list.data?.rows ?? [];
  const meta = list.data?.meta;

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-xl font-bold text-brand-ink">Marketplace vendors</h2>
        <form onSubmit={(e) => { e.preventDefault(); setTerm(q.trim()); setPage(1); setOpen(null); }} role="search" className="flex items-center gap-2">
          <input value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search vendors by name" placeholder="Search by name" className="rounded-lg border border-brand-hairline bg-brand-surface px-3 py-1.5 text-sm" />
          <button className={BTN_GHOST}>Search</button>
        </form>
        <label className="flex items-center gap-2 text-sm text-brand-charcoal">Show
          <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); setOpen(null); }} className="rounded-lg border border-brand-hairline bg-brand-surface px-2 py-1.5 text-sm">
            {STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'all' : s}</option>)}
          </select>
        </label>
      </div>

      {list.isLoading ? <SkeletonGrid count={3} /> : list.error ? <ErrorState error={list.error} onRetry={() => list.refetch()} /> : rows.length === 0 ? (
        <EmptyState title={term ? `No vendors match "${term}"` : status ? `No ${status} vendors` : 'No vendors yet'} hint="Oldest submissions appear first." />
      ) : (
        <ul className="space-y-3">
          {rows.map((v) => (
            <li key={v.id}>
              <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-hairline bg-brand-surface p-4">
                <div className="min-w-0">
                  <p className="font-bold text-brand-ink">{v.name}</p>
                  <p className="text-xs text-brand-muted">{v.category?.name} · {v.locality?.name} · {ageLabel(v.age_hours)}</p>
                  {v.next_action && <p className="mt-1 text-xs font-semibold text-brand-navy">Next: {v.next_action}</p>}
                </div>
                <div className="flex items-center gap-2">
                  <StatusBadge status={v.status} /><StatusBadge status={v.plan_state} label={`plan: ${v.plan_state}`} />
                  <button onClick={() => setOpen(open === v.id ? null : v.id)} aria-expanded={open === v.id} className={BTN_GHOST}>{open === v.id ? 'Hide' : 'Review'}</button>
                </div>
              </div>
              {open === v.id && <VendorPanel id={v.id} onClose={() => setOpen(null)} />}
            </li>
          ))}
        </ul>
      )}
      {meta && meta.last_page > 1 && (
        <div className="mt-4 flex items-center justify-between text-sm text-brand-charcoal">
          <button disabled={page <= 1} onClick={() => { setPage(page - 1); setOpen(null); }} className={BTN_GHOST}>Previous</button>
          <span>Page {meta.page} of {meta.last_page} · {meta.total} vendors</span>
          <button disabled={page >= meta.last_page} onClick={() => { setPage(page + 1); setOpen(null); }} className={BTN_GHOST}>Next</button>
        </div>
      )}
    </div>
  );
}
