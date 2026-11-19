import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { pmReportsApi } from '@/api/pmReports';
import { pmLeasesApi } from '@/api/pmLeases';

type SortKey = 'views' | 'leads_count' | 'applications_count' | 'reviews_count';

export function PmReports() {
  const [sortKey, setSortKey] = useState<SortKey>('views');
  const { data: occupancy } = useQuery({ queryKey: ['pm-report-occupancy'], queryFn: pmReportsApi.occupancy });
  const { data: maintenance } = useQuery({ queryKey: ['pm-report-maintenance'], queryFn: pmReportsApi.maintenance });
  const { data: performance } = useQuery({ queryKey: ['pm-report-performance'], queryFn: pmReportsApi.propertyPerformance });
  const { data: leases } = useQuery({ queryKey: ['pm-leases'], queryFn: pmLeasesApi.list });

  const sortedPerformance = useMemo(
    () => (performance ? [...performance].sort((a, b) => b[sortKey] - a[sortKey]) : []),
    [performance, sortKey]
  );

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Reports</h2>

      <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <p className="text-sm text-brand-muted">Total listings</p>
          <p className="mt-1 text-3xl font-extrabold text-brand-ink">{occupancy?.total_listings ?? '—'}</p>
        </div>
        <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <p className="text-sm text-brand-muted">Active leases</p>
          <p className="mt-1 text-3xl font-extrabold text-brand-ink">{occupancy?.active_leases ?? '—'}</p>
        </div>
        <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <p className="text-sm text-brand-muted">Occupancy rate</p>
          <p className="mt-1 text-3xl font-extrabold text-brand-ink">{occupancy?.occupancy_rate ?? '—'}%</p>
        </div>
      </div>

      <div className="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
        <section className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <h3 className="mb-3 font-bold text-brand-ink">Tenants</h3>
          {leases?.length === 0 && <p className="text-sm text-brand-muted">No tenants yet.</p>}
          <div className="max-h-72 space-y-2 overflow-y-auto">
            {leases?.map((l) => (
              <div key={l.id} className="flex items-center justify-between text-sm">
                <div>
                  <p className="font-semibold text-brand-ink">{l.tenant_name}</p>
                  <p className="text-xs text-brand-muted">{l.listing_title}</p>
                </div>
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-bold capitalize ${
                    l.status === 'active' ? 'bg-brand-success/10 text-brand-success' : 'bg-brand-canvas text-brand-muted'
                  }`}
                >
                  {l.status}
                </span>
              </div>
            ))}
          </div>
        </section>

        <section className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <h3 className="mb-3 font-bold text-brand-ink">Maintenance</h3>
          <p className="mb-3 text-sm text-brand-muted">{maintenance?.total ?? 0} tickets total</p>
          <div className="grid grid-cols-3 gap-3 text-xs">
            {(['by_status', 'by_category', 'by_urgency'] as const).map((group) => (
              <div key={group}>
                <p className="mb-1 font-bold uppercase tracking-wide text-brand-muted">{group.replace('by_', '')}</p>
                {maintenance &&
                  Object.entries(maintenance[group]).map(([k, v]) => (
                    <div key={k} className="flex justify-between text-brand-charcoal-soft">
                      <span className="capitalize">{k.replaceAll('_', ' ')}</span>
                      <span className="font-semibold text-brand-ink">{v}</span>
                    </div>
                  ))}
              </div>
            ))}
          </div>
        </section>
      </div>

      <section className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
        <div className="mb-3 flex items-center justify-between">
          <h3 className="font-bold text-brand-ink">Property performance</h3>
          <select
            value={sortKey}
            onChange={(e) => setSortKey(e.target.value as SortKey)}
            className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm"
          >
            <option value="views">Sort by views</option>
            <option value="leads_count">Sort by leads</option>
            <option value="applications_count">Sort by applications</option>
            <option value="reviews_count">Sort by reviews</option>
          </select>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-brand-hairline text-left text-brand-muted">
                <th className="px-2 py-2 font-semibold">Listing</th>
                <th className="px-2 py-2 font-semibold">Status</th>
                <th className="px-2 py-2 font-semibold">Views</th>
                <th className="px-2 py-2 font-semibold">Leads</th>
                <th className="px-2 py-2 font-semibold">Applications</th>
                <th className="px-2 py-2 font-semibold">Reviews</th>
              </tr>
            </thead>
            <tbody>
              {sortedPerformance.map((row) => (
                <tr key={row.id} className="border-b border-brand-hairline last:border-0">
                  <td className="px-2 py-2 font-semibold text-brand-ink">{row.title}</td>
                  <td className="px-2 py-2 capitalize text-brand-muted">{row.status}</td>
                  <td className="px-2 py-2">{row.views}</td>
                  <td className="px-2 py-2">{row.leads_count}</td>
                  <td className="px-2 py-2">{row.applications_count}</td>
                  <td className="px-2 py-2">{row.reviews_count}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {sortedPerformance.length === 0 && <p className="py-4 text-brand-muted">No listings yet.</p>}
        </div>
      </section>
    </div>
  );
}
