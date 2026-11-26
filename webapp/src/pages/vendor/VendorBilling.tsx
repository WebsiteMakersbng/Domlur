import { useCallback, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { billingApi } from '@/api/billing';
import { useVendor } from './vendorContext';
import { BTN_GHOST, BTN_ORANGE, Card, Notice, StatusBadge } from '@/components/marketplace/ui';
import { CheckoutPanel } from '@/components/marketplace/CheckoutPanel';
import { PlanChangeCard } from '@/components/marketplace/PlanChangeCard';
import { errText, fmtDate } from '@/lib/marketplaceFormat';
import { ErrorState, SkeletonGrid } from '@/components/directory/states';
import type { BillingOrder } from '@/types/marketplace';

const ORDER_LABEL: Record<string, { label: string; status: string }> = {
  paid: { label: 'Confirmed', status: 'active' },
  pending: { label: 'Pending', status: 'pending' },
  created: { label: 'Awaiting payment', status: 'pending' },
  failed: { label: 'Failed', status: 'rejected' },
};

function Meter({ label, used, limit }: { label: string; used: number; limit: number }) {
  const pct = Math.min(100, Math.round((used / Math.max(1, limit)) * 100));
  return (
    <div>
      <dt className="text-xs font-bold text-brand-muted">{label}</dt>
      <dd className="text-sm font-semibold text-brand-ink">
        {used} of {limit} used
        <div role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={limit} aria-valuenow={used} className="mt-1 h-2 overflow-hidden rounded-full bg-brand-hairline">
          <div className="h-full bg-brand-navy" style={{ width: `${pct}%` }} />
        </div>
      </dd>
    </div>
  );
}

export function VendorBilling() {
  const vendor = useVendor();
  const qc = useQueryClient();
  const [order, setOrder] = useState<BillingOrder | null>(null);
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ['vendor', vendor.id, 'billing'], queryFn: () => billingApi.vendor(vendor.id) });

  const refresh = useCallback(() => {
    void qc.invalidateQueries({ queryKey: ['vendor', vendor.id] });
  }, [qc, vendor.id]);
  const startInFlight = useRef(false); // guards a fast double-click that lands before the button re-renders disabled
  const [planCode, setPlanCode] = useState<string | null>(null);
  const start = useMutation({ mutationFn: () => billingApi.startVendorOrder(vendor.id, planCode ?? undefined), onSuccess: (o) => setOrder(o) });

  if (isLoading) return <SkeletonGrid count={2} />;
  if (error || !data) return <ErrorState error={error} onRetry={() => refetch()} />;
  const { plan: defaultPlan, plans, access, renewal, orders } = data;
  const plan = plans.find((p) => p.code === planCode) ?? defaultPlan;
  const isOwner = vendor.role === 'owner';
  const verified = vendor.status === 'verified';
  const suspended = vendor.status === 'suspended';
  const cta = access.state === 'active' ? 'Renew early (+30 days)' : access.state === 'expired' ? 'Renew plan' : 'Buy plan';
  const resumable = orders.find((o) => (o.status === 'created' || o.status === 'pending' || o.status === 'failed') && o.id !== order?.id);

  return (
    <div className="space-y-5">
      <Card title="Your plan" action={<StatusBadge status={access.state} />}>
        {access.state === 'active' && (
          <>
            <dl className="grid gap-4 sm:grid-cols-3">
              <div><dt className="text-xs font-bold text-brand-muted">Started</dt><dd className="text-sm font-semibold text-brand-ink">{fmtDate(access.starts_at)}</dd></div>
              <div><dt className="text-xs font-bold text-brand-muted">Expires</dt><dd className="text-sm font-semibold text-brand-ink" data-testid="plan-expiry">{fmtDate(access.expires_at)} <span className="font-normal text-brand-muted">({access.days_left} days left)</span></dd></div>
              <div><dt className="text-xs font-bold text-brand-muted">Includes</dt><dd className="text-sm font-semibold text-brand-ink">{access.limits.listings} live services · {access.limits.banners} banner</dd></div>
            </dl>
            <dl className="mt-4 grid gap-4 sm:grid-cols-2">
              <Meter label="Live services" used={access.usage.listings} limit={access.limits.listings} />
              <Meter label="Active banner" used={access.usage.banners} limit={access.limits.banners} />
            </dl>
          </>
        )}
        {access.state === 'expired' && <Notice tone="amber" title="Plan expired">Ended {fmtDate(access.expires_at)}. Your approved services are paused, not deleted. Renewing restores eligible services within your plan limits.</Notice>}
        {access.state === 'unpaid' && <Notice tone="amber" title="No plan yet">You can prepare drafts and manage your profile. Publishing services and banners needs an active plan.</Notice>}
        {access.state === 'scheduled' && <Notice tone="navy" title="Plan scheduled">Your plan starts {fmtDate(access.starts_at)}.</Notice>}
        {access.has_renewed && <p className="mt-3 text-xs text-brand-muted">This business has renewed before.</p>}
      </Card>

      <PlanChangeCard vendorId={vendor.id} isOwner={vendor.role === 'owner'} />

      <Card title="Renew or start a plan">
        {plan && plans.length > 1 && (
          <fieldset className="mb-3">
            <legend className="text-xs font-bold text-brand-charcoal">Choose a plan</legend>
            <div className="mt-1 flex flex-wrap gap-2">
              {plans.map((p) => (
                <label key={p.code} className={`cursor-pointer rounded-lg border px-3 py-2 text-sm ${plan.code === p.code ? 'border-brand-navy bg-brand-navy-soft' : 'border-brand-hairline'}`}>
                  <input type="radio" name="vendor-plan" className="mr-2" checked={plan.code === p.code} onChange={() => setPlanCode(p.code)} />
                  <span className="font-semibold">{p.name}</span> · {p.price} · {p.allowances.active_listings} services, {p.allowances.active_banners} banner{p.allowances.active_banners === 1 ? '' : 's'}
                </label>
              ))}
            </div>
            {access.state === 'active' && ((plan.allowances.active_listings ?? 0) < access.limits.listings || (plan.allowances.active_banners ?? 0) < access.limits.banners) && (
              <p className="mt-2 text-xs text-brand-muted">A smaller plan starts after your current one ends. You will be able to choose what stays live before then.</p>
            )}
          </fieldset>
        )}
        {plan ? (
          <p className="text-sm text-brand-charcoal">{plan.name}: <strong>{plan.price}</strong> for {plan.duration_days} days · {plan.allowances.active_listings} live services and {plan.allowances.active_banners} banner.</p>
        ) : (
          <Notice tone="navy">Plans are not on sale right now. Please check back later.</Notice>
        )}
        {plan && access.state === 'active' && renewal?.extends_existing_expiry && (
          <p className="mt-1 text-xs text-brand-muted">Renewing now adds {plan.duration_days} days after your current expiry: the new period would end {fmtDate(renewal.new_expires_at)}.</p>
        )}
        {!isOwner && <div className="mt-3"><Notice tone="navy">Only the business owner can buy or renew a plan.</Notice></div>}
        {isOwner && suspended && <div className="mt-3"><Notice tone="red" title="Business suspended">Plans cannot be bought while a business is suspended.</Notice></div>}
        {isOwner && !suspended && !verified && <div className="mt-3"><Notice tone="amber" title="Verification needed">Your business must be verified before you can buy a plan.</Notice></div>}
        {isOwner && verified && plan && (
          <div className="mt-3 flex flex-wrap items-center gap-3">
            <button type="button" className={BTN_ORANGE} disabled={start.isPending || (order !== null && order.status !== 'paid' && order.status !== 'failed')} onClick={() => { if (startInFlight.current) return; startInFlight.current = true; start.mutate(undefined, { onSettled: () => { startInFlight.current = false; } }); }}>{start.isPending ? 'Starting…' : cta}</button>
            {resumable && !order && <button type="button" className={BTN_GHOST} onClick={() => setOrder(resumable)}>Continue payment of {resumable.amount}</button>}
          </div>
        )}
        {start.error && <div className="mt-3"><Notice tone="red">{errText(start.error)}</Notice></div>}
      </Card>

      {order && (
        <CheckoutPanel key={order.id} order={order} fetchOrder={(id) => billingApi.vendorOrder(vendor.id, id)} onConfirmed={() => { void refetch(); refresh(); }} onStatus={setOrder} onChanged={() => void refetch()} />
      )}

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
