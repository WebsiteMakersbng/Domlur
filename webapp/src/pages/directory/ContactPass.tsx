import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { billingApi } from '@/api/billing';
import { Card, BTN_ORANGE, BTN_GHOST, Notice, StatusBadge } from '@/components/marketplace/ui';
import { CheckoutPanel } from '@/components/marketplace/CheckoutPanel';
import { ErrorState, SkeletonGrid } from '@/components/directory/states';
import { errText, fmtDate } from '@/lib/marketplaceFormat';
import { safeReturnPath } from '@/lib/returnPath';
import type { BillingOrder } from '@/types/marketplace';

const ORDER_LABEL: Record<string, { label: string; status: string }> = {
  paid: { label: 'Confirmed', status: 'active' },
  pending: { label: 'Pending', status: 'pending' },
  created: { label: 'Awaiting payment', status: 'pending' },
  failed: { label: 'Failed', status: 'rejected' },
};

/** The customer's contact pass: plan, expiry, unlock usage, renewal and sandbox checkout. */
export function ContactPass() {
  const [params] = useSearchParams();
  const returnTo = safeReturnPath(params.get('return'));
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [order, setOrder] = useState<BillingOrder | null>(null);
  const [startedHere, setStartedHere] = useState(false);
  const [confirmed, setConfirmed] = useState(false);

  const { data, isLoading, error, refetch } = useQuery({ queryKey: ['pass'], queryFn: billingApi.customer });

  const startInFlight = useRef(false); // a fast double-click fires twice before React re-renders the disabled button
  const start = useMutation({
    mutationFn: () => billingApi.startCustomerOrder(),
    onSuccess: (o) => {
      setOrder(o);
      setStartedHere(true);
      setConfirmed(false);
    },
  });

  const onConfirmed = useCallback(() => {
    setConfirmed(true);
    void qc.invalidateQueries({ queryKey: ['pass'] });
    void qc.invalidateQueries({ queryKey: ['marketplace', 'contact'] });
  }, [qc]);

  // After a checkout STARTED FROM a listing is confirmed, take the customer back to that listing.
  useEffect(() => {
    if (!confirmed || !startedHere || !returnTo) return;
    const t = setTimeout(() => navigate(returnTo, { replace: true }), 1500);
    return () => clearTimeout(t);
  }, [confirmed, startedHere, returnTo, navigate]);

  if (isLoading) return <div className="mx-auto max-w-3xl px-4 py-8"><SkeletonGrid count={2} /></div>;
  if (error || !data) return <div className="mx-auto max-w-3xl px-4 py-8"><ErrorState error={error} onRetry={() => refetch()} /></div>;

  const { plan, access, renewal, orders } = data;
  const active = access.state === 'active';
  const pct = Math.min(100, Math.round((access.reveals.used / Math.max(1, access.reveals.limit)) * 100));
  const cta = active ? 'Renew early (+30 days)' : access.state === 'expired' ? 'Renew pass' : 'Get contact pass';
  const resumable = orders.find((o) => (o.status === 'created' || o.status === 'pending' || o.status === 'failed') && o.id !== order?.id);

  return (
    <div className="mx-auto max-w-3xl space-y-5 px-4 py-8">
      <div>
        <h1 className="text-2xl font-extrabold text-brand-ink">Contact pass</h1>
        <p className="mt-1 text-sm text-brand-muted">{plan ? `Reveal the contact details of up to ${plan.allowances.contact_reveals} different businesses every ${plan.duration_days} days. ` : ''}Reopening a contact you already unlocked is free.</p>
      </div>

      {returnTo && !confirmed && <Notice tone="navy">You will be taken back to the listing you came from once your payment is confirmed.</Notice>}

      <Card title="Your pass" action={<StatusBadge status={access.state} />}>
        {active ? (
          <dl className="grid gap-4 sm:grid-cols-3">
            <div><dt className="text-xs font-bold text-brand-muted">Started</dt><dd className="text-sm font-semibold text-brand-ink">{fmtDate(access.starts_at)}</dd></div>
            <div><dt className="text-xs font-bold text-brand-muted">Expires</dt><dd className="text-sm font-semibold text-brand-ink" data-testid="pass-expiry">{fmtDate(access.expires_at)} <span className="font-normal text-brand-muted">({access.days_left} days left)</span></dd></div>
            <div>
              <dt className="text-xs font-bold text-brand-muted">Unlocks used</dt>
              <dd className="text-sm font-semibold text-brand-ink" data-testid="pass-usage">
                {access.reveals.used} of {access.reveals.limit}
                <div role="progressbar" aria-label="Unlocks used" aria-valuemin={0} aria-valuemax={access.reveals.limit} aria-valuenow={access.reveals.used} className="mt-1 h-2 overflow-hidden rounded-full bg-brand-hairline">
                  <div className="h-full bg-brand-navy" style={{ width: `${pct}%` }} />
                </div>
              </dd>
            </div>
          </dl>
        ) : access.state === 'expired' ? (
          <Notice tone="amber" title="Pass expired">Your pass ended {fmtDate(access.expires_at)}. Contacts need an active pass, including ones you unlocked before.</Notice>
        ) : (
          <Notice tone="amber" title="No active pass">Get a pass to reveal business contact details. Browsing is always free.</Notice>
        )}
        {plan ? (
          <p className="mt-3 text-sm text-brand-charcoal">{plan.name}: <strong>{plan.price}</strong> for {plan.duration_days} days · {plan.allowances.contact_reveals} distinct unlocks.</p>
        ) : (
          <div className="mt-3"><Notice tone="navy">Passes are not on sale right now. Please check back later.</Notice></div>
        )}
        {plan && active && renewal?.extends_existing_expiry && (
          <p className="mt-1 text-xs text-brand-muted">Renewing now adds {plan.duration_days} days after your current expiry: your next period would run to {fmtDate(renewal.new_expires_at)}, with a fresh allowance starting {fmtDate(renewal.new_window_starts_at)}.</p>
        )}
        <div className="mt-4 flex flex-wrap items-center gap-3">
          {plan && <button type="button" className={BTN_ORANGE} disabled={start.isPending || (order !== null && order.status !== 'paid' && order.status !== 'failed')} onClick={() => { if (startInFlight.current) return; startInFlight.current = true; start.mutate(undefined, { onSettled: () => { startInFlight.current = false; } }); }}>{start.isPending ? 'Starting…' : cta}</button>}
          {resumable && !order && <button type="button" className={BTN_GHOST} onClick={() => { setOrder(resumable); setStartedHere(true); }}>Continue payment of {resumable.amount}</button>}
          {returnTo && <Link to={returnTo} className="text-sm font-semibold text-brand-navy hover:underline">Back to listing</Link>}
        </div>
        {start.error && <div className="mt-3"><Notice tone="red">{errText(start.error)}</Notice></div>}
      </Card>

      {order && <CheckoutPanel key={order.id} order={order} fetchOrder={billingApi.order} onConfirmed={onConfirmed} onStatus={setOrder} onChanged={() => void qc.invalidateQueries({ queryKey: ['pass'] })} />}
      {confirmed && startedHere && returnTo && <Notice tone="green" title="Taking you back">Returning to your listing…</Notice>}

      <Card title="Payment history">
        {orders.length === 0 ? <p className="text-sm text-brand-muted">No payments yet.</p> : (
          <ul className="divide-y divide-brand-hairline">
            {orders.map((o) => {
              const s = ORDER_LABEL[o.status] ?? ORDER_LABEL.created;
              return (
                <li key={o.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                  <span>{o.amount} · {fmtDate(o.paid_at ?? o.created_at)}</span>
                  <StatusBadge status={s.status} label={s.label} />
                </li>
              );
            })}
          </ul>
        )}
      </Card>
    </div>
  );
}
