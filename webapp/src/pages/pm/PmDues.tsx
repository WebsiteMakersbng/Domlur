import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { pmDuesApi, rentReceiptApi, type DuesPaymentRow } from '@/api/pmDues';
import { listingsApi } from '@/api/listings';
import { formatRupees } from '@/lib/format';

const STATUS_COLORS: Record<DuesPaymentRow['status'], string> = {
  paid: 'bg-brand-success/10 text-brand-success',
  due: 'bg-brand-canvas text-brand-muted',
  overdue: 'bg-brand-danger/10 text-brand-danger',
};

function StatCard({
  label,
  value,
  onClick,
  active,
}: {
  label: string;
  value: string | number;
  onClick?: () => void;
  active?: boolean;
}) {
  const Tag = onClick ? 'button' : 'div';
  return (
    <Tag
      onClick={onClick}
      className={`rounded-2xl border p-5 text-left ${
        active
          ? 'border-brand-amber bg-brand-amber-soft'
          : onClick
            ? 'border-brand-hairline bg-brand-surface hover:border-brand-amber'
            : 'border-brand-hairline bg-brand-surface'
      }`}
    >
      <p className="text-sm text-brand-muted">{label}</p>
      <p className="mt-1 text-2xl font-extrabold text-brand-ink">{value}</p>
    </Tag>
  );
}

export function PmDues() {
  const [listingId, setListingId] = useState<string>('');
  const [search, setSearch] = useState('');
  const [onlyWithDues, setOnlyWithDues] = useState(false);
  const [page, setPage] = useState(1);
  const [exporting, setExporting] = useState(false);
  const [downloadingId, setDownloadingId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const perPage = 20;

  const filters = {
    listing_id: listingId ? Number(listingId) : undefined,
    search: search || undefined,
    only_with_dues: onlyWithDues || undefined,
    page,
    per_page: perPage,
  };
  const { data: listings } = useQuery({ queryKey: ['pm-listings', false], queryFn: () => listingsApi.mine(false) });
  const { data, isLoading } = useQuery({
    queryKey: ['pm-dues-report', listingId, search, onlyWithDues, page],
    queryFn: () => pmDuesApi.report(filters),
  });
  const report = data?.data;
  const meta = data?.meta as { total_pages?: number; total?: number } | undefined;

  function toggleOnlyWithDues() {
    setOnlyWithDues((v) => !v);
    setPage(1);
  }

  async function handleExport() {
    setExporting(true);
    setError(null);
    try {
      await pmDuesApi.exportExcel(filters);
    } catch {
      setError('Could not export the report. Try again.');
    } finally {
      setExporting(false);
    }
  }

  async function handleReceipt(paymentId: number) {
    setDownloadingId(paymentId);
    setError(null);
    try {
      await rentReceiptApi.download(paymentId);
    } catch {
      setError('Could not download the receipt. Try again.');
    } finally {
      setDownloadingId(null);
    }
  }

  const summary = report?.summary;

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-lg font-bold text-brand-ink">Dues & collections</h2>
        <div className="flex flex-wrap items-center gap-2">
          <input
            placeholder="Search tenant, phone, or listing…"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            className="w-56 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <select
            value={listingId}
            onChange={(e) => {
              setListingId(e.target.value);
              setPage(1);
            }}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          >
            <option value="">All listings</option>
            {listings?.map((l) => (
              <option key={l.id} value={l.id}>
                {l.title}
              </option>
            ))}
          </select>
          <label className="flex items-center gap-1.5 rounded-lg border border-brand-hairline px-3 py-2 text-sm">
            <input type="checkbox" checked={onlyWithDues} onChange={toggleOnlyWithDues} />
            Only tenants with dues
          </label>
          <button
            onClick={handleExport}
            disabled={exporting}
            className="rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50"
          >
            {exporting ? 'Exporting…' : 'Export to Excel'}
          </button>
        </div>
      </div>

      {error && <p className="mb-3 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
      {isLoading && <p className="text-brand-muted">Loading…</p>}

      {summary && (
        <div className="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
          <StatCard label="Total listings" value={summary.total_listings} />
          <StatCard label="Total tenants" value={summary.total_tenants} />
          <StatCard label="Total units" value={summary.total_units} />
          <StatCard label="Occupied units" value={summary.occupied_units} />
          <StatCard label="Total rent roll" value={formatRupees(summary.total_rent_roll)} />
          <StatCard label="Collected this month" value={formatRupees(summary.total_collected_this_month)} />
          <StatCard label="Collected all-time" value={formatRupees(summary.total_collected_all_time)} />
          <StatCard
            label="Outstanding (click to find)"
            value={formatRupees(summary.total_outstanding)}
            onClick={toggleOnlyWithDues}
            active={onlyWithDues}
          />
          <StatCard
            label="Overdue amount (click to find)"
            value={formatRupees(summary.total_overdue)}
            onClick={toggleOnlyWithDues}
            active={onlyWithDues}
          />
          <StatCard
            label="Overdue tenants (click to find)"
            value={summary.overdue_tenant_count}
            onClick={toggleOnlyWithDues}
            active={onlyWithDues}
          />
          <StatCard label="Due within 7 days" value={formatRupees(summary.upcoming_dues_7d)} />
          <StatCard label="Due within 30 days" value={formatRupees(summary.upcoming_dues_30d)} />
        </div>
      )}

      <div className="space-y-6">
        {report?.listings.map((listing) => (
          <section key={listing.listing_id} className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
              <div>
                <h3 className="font-bold text-brand-ink">{listing.title}</h3>
                <p className="text-xs capitalize text-brand-muted">{listing.type}</p>
              </div>
              <p className="text-sm text-brand-muted">
                {listing.occupied_units} of {listing.total_units} units occupied ({listing.available_units} available)
              </p>
            </div>

            <div className="space-y-4">
              {listing.units.map((unit) => (
                <div key={unit.lease_id} className="rounded-xl border border-brand-hairline p-3">
                  <div className="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <div>
                      <span className="font-semibold text-brand-ink">{unit.tenant.name ?? 'Tenant'}</span>
                      {unit.room && <span className="text-brand-muted"> · {unit.room.name}</span>}
                      {unit.tenant.phone && <span className="text-brand-muted"> · {unit.tenant.phone}</span>}
                    </div>
                    <div className="flex items-center gap-3 text-xs text-brand-muted">
                      <span>Rent {formatRupees(unit.rent_amount)}/mo</span>
                      <span>Paid {formatRupees(unit.total_paid)}</span>
                      <span className={unit.total_due > 0 ? 'font-semibold text-brand-danger' : ''}>
                        Due {formatRupees(unit.total_due)}
                      </span>
                      {unit.overdue_count > 0 && (
                        <span className="rounded-full bg-brand-danger/10 px-2 py-0.5 font-bold text-brand-danger">
                          {unit.overdue_count} overdue
                        </span>
                      )}
                      {unit.next_due_date && <span>Next due {new Date(unit.next_due_date).toLocaleDateString()}</span>}
                    </div>
                  </div>

                  <div className="overflow-x-auto">
                    <table className="w-full text-xs">
                      <thead>
                        <tr className="border-b border-brand-hairline text-left text-brand-muted">
                          <th className="px-2 py-1.5 font-semibold">Period</th>
                          <th className="px-2 py-1.5 font-semibold">Due date</th>
                          <th className="px-2 py-1.5 font-semibold">Amount</th>
                          <th className="px-2 py-1.5 font-semibold">Status</th>
                          <th className="px-2 py-1.5 font-semibold">Paid on</th>
                          <th className="px-2 py-1.5 font-semibold">Method</th>
                          <th className="px-2 py-1.5 font-semibold"></th>
                        </tr>
                      </thead>
                      <tbody>
                        {unit.payments.map((p) => (
                          <tr key={p.id} className="border-b border-brand-hairline last:border-0">
                            <td className="px-2 py-1.5">{p.period_month}</td>
                            <td className="px-2 py-1.5">{p.due_date ? new Date(p.due_date).toLocaleDateString() : '—'}</td>
                            <td className="px-2 py-1.5">{formatRupees(p.amount)}</td>
                            <td className="px-2 py-1.5">
                              <span className={`rounded-full px-2 py-0.5 font-bold capitalize ${STATUS_COLORS[p.status]}`}>
                                {p.status}
                              </span>
                            </td>
                            <td className="px-2 py-1.5">{p.paid_at ? new Date(p.paid_at).toLocaleDateString() : '—'}</td>
                            <td className="px-2 py-1.5">{p.payment_method}</td>
                            <td className="px-2 py-1.5">
                              {p.status === 'paid' && (
                                <button
                                  onClick={() => handleReceipt(p.id)}
                                  disabled={downloadingId === p.id}
                                  className="font-semibold text-brand-amber-dark hover:underline disabled:opacity-50"
                                >
                                  {downloadingId === p.id ? 'Downloading…' : 'Receipt'}
                                </button>
                              )}
                            </td>
                          </tr>
                        ))}
                        {unit.payments.length === 0 && (
                          <tr>
                            <td colSpan={7} className="px-2 py-2 text-brand-muted">
                              No dues generated yet.
                            </td>
                          </tr>
                        )}
                      </tbody>
                    </table>
                  </div>
                </div>
              ))}
              {listing.units.length === 0 && <p className="text-sm text-brand-muted">No active tenants.</p>}
            </div>
          </section>
        ))}
        {report && report.listings.length === 0 && (
          <p className="text-brand-muted">
            {search || onlyWithDues ? 'No listings match this filter.' : 'No listings yet.'}
          </p>
        )}
      </div>

      {meta && (meta.total_pages ?? 1) > 1 && (
        <div className="mt-4 flex items-center justify-between text-sm">
          <span className="text-brand-muted">
            Page {page} of {meta.total_pages} ({meta.total} listings)
          </span>
          <div className="flex gap-2">
            <button
              onClick={() => setPage((p) => Math.max(1, p - 1))}
              disabled={page <= 1}
              className="rounded-lg border border-brand-hairline px-3 py-1.5 font-semibold hover:bg-brand-canvas disabled:cursor-not-allowed disabled:opacity-40"
            >
              Previous
            </button>
            <button
              onClick={() => setPage((p) => Math.min(meta.total_pages ?? p, p + 1))}
              disabled={page >= (meta.total_pages ?? 1)}
              className="rounded-lg border border-brand-hairline px-3 py-1.5 font-semibold hover:bg-brand-canvas disabled:cursor-not-allowed disabled:opacity-40"
            >
              Next
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
