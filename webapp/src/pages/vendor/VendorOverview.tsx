import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import { useVendor } from './vendorContext';
import { Card, Notice, StatusBadge } from '@/components/marketplace/ui';
import { fmtDate } from '@/lib/marketplaceFormat';
import { ErrorState, SkeletonGrid } from '@/components/directory/states';

function Meter({ label, used, limit }: { label: string; used: number; limit: number }) {
  const pct = limit > 0 ? Math.min(100, Math.round((used / limit) * 100)) : 0;
  return (
    <div>
      <div className="flex justify-between text-sm"><span className="font-semibold text-brand-ink">{label}</span><span className="text-brand-muted">{used} of {limit} live</span></div>
      <div role="progressbar" aria-label={`${label} used`} aria-valuemin={0} aria-valuemax={limit} aria-valuenow={used} className="mt-1 h-2 overflow-hidden rounded-full bg-brand-hairline">
        <div className="h-full rounded-full bg-brand-navy" style={{ width: `${pct}%` }} />
      </div>
    </div>
  );
}

export function VendorOverview() {
  const vendor = useVendor();
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ['vendor', vendor.id, 'detail'], queryFn: () => vendorApi.show(vendor.id) });

  if (isLoading) return <SkeletonGrid count={3} />;
  if (error || !data) return <ErrorState error={error} onRetry={() => refetch()} />;

  const { vendor: v, plan, listing_counts: lc } = data;
  const steps = [
    { done: !!v.contact && (!!v.contact.phone || !!v.contact.email), label: 'Complete your profile', to: '/vendor/profile' },
    { done: v.status !== 'draft' && v.status !== 'rejected', label: 'Submit for verification', to: '/vendor/profile' },
    { done: v.status === 'verified' || v.status === 'suspended', label: 'Get verified by our team', to: '/vendor/profile' },
    { done: plan.state === 'active', label: 'Activate a plan', to: '/vendor/billing' },
    { done: (lc.published ?? 0) > 0, label: 'Publish your first service', to: '/vendor/services' },
  ];
  const next = steps.find((s) => !s.done);

  return (
    <div className="space-y-5">
      {v.status === 'suspended' && <Notice tone="red" title="This business is suspended">{v.status_reason ?? 'Contact support.'} Your public content is hidden and the portal is read-only.</Notice>}
      {v.status === 'rejected' && <Notice tone="red" title="Verification was not approved">{v.status_reason} Update your profile and submit again.</Notice>}
      {v.status === 'draft' && <Notice tone="navy" title="Finish setting up">Complete your business profile and submit it for verification. Your services stay private until then.</Notice>}
      {(lc.rejected ?? 0) > 0 && <Notice tone="red" title={`${lc.rejected} service${lc.rejected === 1 ? '' : 's'} need${lc.rejected === 1 ? 's' : ''} changes`}>A reviewer left a note. <Link to="/vendor/services" className="font-semibold underline">Open My Services</Link> to fix and resubmit.</Notice>}
      {v.status === 'submitted' && <Notice tone="amber" title="Waiting for verification">Our team is reviewing your business. You can keep preparing drafts meanwhile.</Notice>}
      {v.status === 'verified' && plan.state === 'expired' && <Notice tone="amber" title="Your plan has expired">Your approved services are paused (hidden from the public) and will return when the plan is renewed. Drafts and receipts stay available.</Notice>}
      {v.status === 'verified' && plan.state === 'unpaid' && <Notice tone="amber" title="No active plan yet">You can prepare drafts, but publishing needs an active plan. See Billing.</Notice>}

      <div className="grid gap-4 sm:grid-cols-3">
        <Card><p className="text-xs font-bold text-brand-muted">Verification</p><p className="mt-1"><StatusBadge status={v.status} /></p></Card>
        <Card><p className="text-xs font-bold text-brand-muted">Plan</p><p className="mt-1"><StatusBadge status={plan.state} />{plan.has_renewed && <span className="ml-2 text-xs text-brand-muted">renewed</span>}</p>
          {plan.expires_at && <p className="mt-1 text-xs text-brand-muted">{plan.state === 'active' ? `Expires ${fmtDate(plan.expires_at)} (${plan.days_left} days left)` : `Ended ${fmtDate(plan.expires_at)}`}</p>}</Card>
        <Card><p className="text-xs font-bold text-brand-muted">Services</p><p className="mt-1 text-2xl font-extrabold text-brand-ink">{lc.published ?? 0}<span className="text-sm font-semibold text-brand-muted"> live</span></p>
          <p className="text-xs text-brand-muted">{lc.pending ?? 0} in review · {lc.draft ?? 0} drafts{(lc.rejected ?? 0) > 0 ? ` · ${lc.rejected} need changes` : ''}{(lc.paused ?? 0) > 0 ? ` · ${lc.paused} paused` : ''}</p></Card>
      </div>

      {plan.state === 'active' && (
        <Card title="Plan usage">
          <div className="space-y-4">
            <Meter label="Live services" used={plan.usage.listings} limit={plan.limits.listings} />
            <Meter label="Live banner" used={plan.usage.banners} limit={plan.limits.banners} />
          </div>
          <p className="mt-3 text-xs text-brand-muted">Drafts do not use a slot. Services waiting for review count toward the limit when you submit them, so you cannot queue more than your plan can publish.</p>
        </Card>
      )}

      <Card title="Getting started">
        <ol className="space-y-2">
          {steps.map((s, i) => (
            <li key={s.label} className="flex items-center gap-3 text-sm">
              <span aria-hidden className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold ${s.done ? 'bg-brand-success text-white' : 'bg-brand-hairline text-brand-charcoal-soft'}`}>{s.done ? '✓' : i + 1}</span>
              <Link to={s.to} className={`${s.done ? 'text-brand-muted line-through' : 'font-semibold text-brand-navy hover:underline'}`}>{s.label}</Link>
              <span className="sr-only">{s.done ? '(done)' : '(to do)'}</span>
            </li>
          ))}
        </ol>
        {next && <p className="mt-3 text-sm text-brand-charcoal">Next: <Link to={next.to} className="font-bold text-brand-navy hover:underline">{next.label}</Link></p>}
      </Card>
    </div>
  );
}
