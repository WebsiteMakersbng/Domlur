import { useQuery } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import { useVendor } from './vendorContext';
import { Card, Notice, StatusBadge } from '@/components/marketplace/ui';
import { fmtDate } from '@/lib/marketplaceFormat';
import { ErrorState, SkeletonGrid } from '@/components/directory/states';

export function VendorBilling() {
  const vendor = useVendor();
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ['vendor', vendor.id, 'detail'], queryFn: () => vendorApi.show(vendor.id) });

  if (isLoading) return <SkeletonGrid count={2} />;
  if (error || !data) return <ErrorState error={error} onRetry={() => refetch()} />;
  const { plan } = data;

  return (
    <div className="space-y-5">
      <Card title="Your plan" action={<StatusBadge status={plan.state} />}>
        {plan.state === 'active' && (
          <dl className="grid gap-4 sm:grid-cols-3">
            <div><dt className="text-xs font-bold text-brand-muted">Started</dt><dd className="text-sm font-semibold text-brand-ink">{fmtDate(plan.starts_at)}</dd></div>
            <div><dt className="text-xs font-bold text-brand-muted">Expires</dt><dd className="text-sm font-semibold text-brand-ink">{fmtDate(plan.expires_at)} <span className="font-normal text-brand-muted">({plan.days_left} days left)</span></dd></div>
            <div><dt className="text-xs font-bold text-brand-muted">Includes</dt><dd className="text-sm font-semibold text-brand-ink">{plan.limits.listings} live services · {plan.limits.banners} banner</dd></div>
          </dl>
        )}
        {plan.state === 'expired' && <Notice tone="amber" title="Plan expired">Ended {fmtDate(plan.expires_at)}. Your approved services are paused, not deleted. Renewing restores eligible services within your plan limits.</Notice>}
        {plan.state === 'unpaid' && <Notice tone="amber" title="No plan yet">You can prepare drafts and manage your profile. Publishing services and banners needs an active plan.</Notice>}
        {plan.state === 'scheduled' && <Notice tone="navy" title="Plan scheduled">Your plan starts {fmtDate(plan.starts_at)}.</Notice>}
        {plan.has_renewed && <p className="mt-3 text-xs text-brand-muted">This business has renewed before.</p>}
      </Card>

      <Card title="Renew or start a plan">
        <p className="text-sm text-brand-charcoal">Online payment is not available yet. To start or renew a plan, contact support and we will activate it for you.</p>
        <div className="mt-3 flex flex-wrap items-center gap-3">
          <button type="button" disabled aria-disabled="true" className="cursor-not-allowed rounded-lg bg-brand-hairline px-4 py-2 text-sm font-bold text-brand-muted">Pay online (coming soon)</button>
          <a href="mailto:hello@domlur.com?subject=Plan%20request" className="text-sm font-semibold text-brand-navy hover:underline">Email support to renew</a>
        </div>
      </Card>
    </div>
  );
}
