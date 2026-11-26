import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { marketplaceAdminApi } from '@/api/marketplaceAdmin';
import { BTN_GHOST, INPUT, StatusBadge } from '@/components/marketplace/ui';
import { fmtDate } from '@/lib/marketplaceFormat';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';

const STATUSES = ['', 'created', 'pending', 'paid', 'failed'] as const;

export function AdminMarketplaceOrders() {
  const [status, setStatus] = useState('');
  const [audience, setAudience] = useState('');
  const [q, setQ] = useState('');
  const [term, setTerm] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState<string | null>(null);
  const list = useQuery({
    queryKey: ['mk-admin', 'orders', status, audience, term, from, to, page],
    queryFn: () => marketplaceAdminApi.orders({ status, audience, q: term, from, to: to && from && to < from ? from : to, page }),
  });
  const rows = list.data?.rows ?? [];
  const meta = list.data?.meta;
  const reset = () => { setPage(1); setOpen(null); };

  return (
    <div>
      <h2 className="mb-1 text-xl font-bold text-brand-ink">Subscriptions and payments</h2>
      <p className="mb-4 text-sm text-brand-muted">Every plan purchase (sandbox). Grant or switch off access manually from the vendor page.</p>
      <form onSubmit={(e) => { e.preventDefault(); setTerm(q.trim()); reset(); }} role="search" className="mb-4 flex flex-wrap items-end gap-2">
        <input value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search orders" placeholder="Order id, vendor or payer" className={`${INPUT} !w-56`} />
        <select aria-label="Status" value={status} onChange={(e) => { setStatus(e.target.value); reset(); }} className="rounded-lg border border-brand-hairline bg-brand-surface px-2 py-2 text-sm">
          {STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'any status' : s}</option>)}
        </select>
        <select aria-label="Audience" value={audience} onChange={(e) => { setAudience(e.target.value); reset(); }} className="rounded-lg border border-brand-hairline bg-brand-surface px-2 py-2 text-sm">
          <option value="">vendors and customers</option><option value="vendor">vendors</option><option value="customer">customers</option>
        </select>
        <label className="text-xs font-bold text-brand-charcoal">From <input type="date" value={from} onChange={(e) => { setFrom(e.target.value); reset(); }} className="ml-1 rounded-lg border border-brand-hairline bg-brand-surface px-2 py-1.5 text-sm font-normal" /></label>
        <label className="text-xs font-bold text-brand-charcoal">To <input type="date" value={to} min={from || undefined} onChange={(e) => { setTo(e.target.value); reset(); }} className="ml-1 rounded-lg border border-brand-hairline bg-brand-surface px-2 py-1.5 text-sm font-normal" /></label>
        <button className={BTN_GHOST}>Search</button>
      </form>
      {list.isLoading ? <SkeletonGrid count={3} /> : list.error ? <ErrorState error={list.error} onRetry={() => list.refetch()} /> : rows.length === 0 ? (
        <EmptyState title="No orders match" hint="Try clearing a filter." />
      ) : (
        <ul className="space-y-3">
          {rows.map((o) => (
            <li key={o.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0">
                  <p className="font-bold text-brand-ink">{o.amount} · {o.plan}</p>
                  <p className="text-xs text-brand-muted">{o.vendor?.name ?? 'Customer pass'} · {o.payer?.name ?? '—'} · {fmtDate(o.created_at)}</p>
                </div>
                <div className="flex items-center gap-2">
                  <StatusBadge status={o.status === 'paid' ? 'active' : o.status === 'failed' ? 'rejected' : 'pending'} label={o.status} />
                  {o.status === 'paid' && <StatusBadge status={o.access_granted ? 'active' : 'pending'} label={o.access_granted ? 'access granted' : 'access not granted'} />}
                  <button onClick={() => setOpen(open === o.id ? null : o.id)} aria-expanded={open === o.id} className={BTN_GHOST}>{open === o.id ? 'Hide' : 'Details'}</button>
                </div>
              </div>
              {open === o.id && (
                <div className="mt-3 space-y-2 text-xs text-brand-charcoal">
                  <p>Order {o.id} · provider ref {o.provider_order_id ?? '—'} · payment {o.provider_payment_id ?? '—'}{o.failure_code ? ` · failure ${o.failure_code}` : ''}{o.paid_at ? ` · paid ${fmtDate(o.paid_at)}` : ''}</p>
                  {o.events.length === 0 ? <p>No payment events recorded.</p> : (
                    <ul className="list-disc pl-5">{o.events.map((e) => <li key={e.event_id}>{e.type} · {e.status}{e.outcome ? ` (${e.outcome})` : ''} · {fmtDate(e.received_at)}</li>)}</ul>
                  )}
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      {meta && meta.total_pages > 1 && (
        <div className="mt-4 flex items-center justify-between text-sm text-brand-charcoal">
          <button disabled={page <= 1} onClick={() => setPage(page - 1)} className={BTN_GHOST}>Previous</button>
          <span>Page {meta.page} of {meta.total_pages} · {meta.total} orders</span>
          <button disabled={page >= meta.total_pages} onClick={() => setPage(page + 1)} className={BTN_GHOST}>Next</button>
        </div>
      )}
    </div>
  );
}
