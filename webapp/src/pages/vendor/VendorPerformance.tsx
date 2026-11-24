import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { vendorApi } from '@/api/vendor';
import { useVendor } from './vendorContext';
import { BTN_GHOST, Card, INPUT, Notice, StatusBadge } from '@/components/marketplace/ui';
import { EmptyState, ErrorState, SkeletonGrid } from '@/components/directory/states';
import { fmtDate } from '@/lib/marketplaceFormat';

const iso = (d: Date) => d.toISOString().slice(0, 10);
const daysAgo = (n: number) => { const d = new Date(); d.setUTCDate(d.getUTCDate() - n); return iso(d); };
const PRESETS = [{ label: 'Last 7 days', days: 6 }, { label: 'Last 30 days', days: 29 }, { label: 'Last 90 days', days: 89 }];

/**
 * Aggregate counts only. "Contact reveals" are customers who unlocked this business's contact; they are NOT calls or bookings.
 * Views are counted from the day tracking began; earlier days show "not recorded", never a misleading zero.
 */
export function VendorPerformance() {
  const vendor = useVendor();
  const [range, setRange] = useState({ from: daysAgo(29), to: iso(new Date()) });
  const valid = range.from <= range.to;
  const { data, isLoading, error, refetch, isFetching } = useQuery({
    queryKey: ['vendor', vendor.id, 'performance', range.from, range.to],
    queryFn: () => vendorApi.performance(vendor.id, range),
    enabled: valid,
    placeholderData: (prev) => prev,
  });
  const today = iso(new Date());

  return (
    <div className="space-y-5">
      <div>
        <h2 className="text-xl font-bold text-brand-ink">Performance</h2>
        <p className="text-sm text-brand-muted">How often your listings are viewed and how many customers unlocked your contact. Totals only: we never show who they are.</p>
      </div>

      <Card>
        <div className="flex flex-wrap items-end gap-3">
          {PRESETS.map((p) => (
            <button key={p.days} type="button" onClick={() => setRange({ from: daysAgo(p.days), to: today })} className={BTN_GHOST}
              aria-pressed={range.from === daysAgo(p.days) && range.to === today}>{p.label}</button>
          ))}
          <label className="text-xs font-bold text-brand-charcoal">From
            <input type="date" value={range.from} max={range.to} onChange={(e) => setRange((r) => ({ ...r, from: e.target.value }))} className={`${INPUT} mt-1`} />
          </label>
          <label className="text-xs font-bold text-brand-charcoal">To
            <input type="date" value={range.to} min={range.from} max={today} onChange={(e) => setRange((r) => ({ ...r, to: e.target.value }))} className={`${INPUT} mt-1`} />
          </label>
        </div>
        {!valid && <p role="alert" className="mt-2 text-sm text-red-700">The start date must be on or before the end date.</p>}
      </Card>

      {isLoading ? <SkeletonGrid count={3} /> : error && !data ? <ErrorState error={error} onRetry={() => refetch()} /> : data ? (
        <div className={isFetching ? 'space-y-5 opacity-70' : 'space-y-5'} aria-busy={isFetching}>
          {data.views_tracking.range_fully_untracked ? (
            <Notice tone="navy" title="Views were not recorded for these dates">
              We started counting listing views on {fmtDate(data.views_tracking.started_on)}. Contact reveals are available for earlier dates.
            </Notice>
          ) : data.views_tracking.range_has_untracked_days ? (
            <Notice tone="navy" title="Some days in this range were not recorded">
              Listing views are counted from {fmtDate(data.views_tracking.started_on)}. Earlier days in this range show "not recorded" and are left out of the total.
            </Notice>
          ) : null}

          <div className="grid gap-4 sm:grid-cols-2">
            <Card>
              <p className="text-xs font-bold text-brand-muted">Listing views</p>
              <p className="mt-1 text-3xl font-extrabold text-brand-ink" data-testid="total-views">{data.views_tracking.range_fully_untracked ? 'Not recorded' : data.totals.views}</p>
              <p className="mt-1 text-xs text-brand-muted">{data.notes.views}</p>
            </Card>
            <Card>
              <p className="text-xs font-bold text-brand-muted">Contact reveals</p>
              <p className="mt-1 text-3xl font-extrabold text-brand-ink" data-testid="total-reveals">{data.totals.contact_reveals}</p>
              <p className="mt-1 text-xs text-brand-muted">{data.notes.contact_reveals}</p>
            </Card>
          </div>

          <Card title="By listing">
            {data.by_listing.length === 0 ? (
              <EmptyState title="No live listings yet" hint="Publish a service to start seeing views and contact reveals." />
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <caption className="sr-only">Listing views and contact reveals per listing, {data.range.from} to {data.range.to}</caption>
                  <thead><tr className="border-b border-brand-hairline text-xs text-brand-muted">
                    <th scope="col" className="py-2 pr-3">Listing</th><th scope="col" className="py-2 pr-3">Status</th>
                    <th scope="col" className="py-2 pr-3 text-right">Views</th><th scope="col" className="py-2 text-right">Contact reveals</th>
                  </tr></thead>
                  <tbody>
                    {data.by_listing.map((l) => (
                      <tr key={l.id} className="border-b border-brand-hairline last:border-0">
                        <th scope="row" className="py-2 pr-3 font-semibold text-brand-ink">{l.title}</th>
                        <td className="py-2 pr-3"><StatusBadge status={l.status} /></td>
                        <td className="py-2 pr-3 text-right tabular-nums">{data.views_tracking.range_fully_untracked ? '—' : l.views}</td>
                        <td className="py-2 text-right tabular-nums">{l.contact_reveals}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>

          <Card title="By day">
            {/* tabIndex/role make the scroll container reachable by keyboard, so a keyboard user can scroll the day list. */}
            <div className="max-h-72 overflow-auto" tabIndex={0} role="region" aria-label="Daily listing views and contact reveals">
              <table className="w-full text-left text-sm">
                <thead><tr className="border-b border-brand-hairline text-xs text-brand-muted">
                  <th scope="col" className="py-2 pr-3">Date</th><th scope="col" className="py-2 pr-3 text-right">Views</th><th scope="col" className="py-2 text-right">Contact reveals</th>
                </tr></thead>
                <tbody>
                  {[...data.by_day].reverse().map((d) => (
                    <tr key={d.date} className="border-b border-brand-hairline last:border-0">
                      <th scope="row" className="py-1.5 pr-3 font-normal text-brand-charcoal">{fmtDate(d.date)}</th>
                      <td className="py-1.5 pr-3 text-right tabular-nums">{d.views === null ? <span className="text-brand-muted">not recorded</span> : d.views}</td>
                      <td className="py-1.5 text-right tabular-nums">{d.contact_reveals}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </Card>
        </div>
      ) : null}
    </div>
  );
}
