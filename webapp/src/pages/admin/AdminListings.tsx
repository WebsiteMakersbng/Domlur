import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '@/api/admin';
import { PropertyPhoto } from '@/components/listing/PropertyPhoto';
import { formatRupees, isVideoUrl } from '@/lib/format';

const STATUS_COLORS: Record<string, string> = {
  pending: 'bg-brand-amber-soft text-brand-amber-dark',
  approved: 'bg-brand-success/10 text-brand-success',
  rejected: 'bg-brand-danger/10 text-brand-danger',
};

const TYPE_LABELS: Record<string, string> = {
  flat: 'Flat',
  room: 'Room',
  flatmate: 'Flatmate',
  pg: 'PG',
  building: 'Building',
};

const TYPE_COLORS: Record<string, string> = {
  flat: 'bg-brand-type-flat/10 text-brand-type-flat',
  flatmate: 'bg-brand-type-flatmate/10 text-brand-type-flatmate',
  room: 'bg-brand-type-room/10 text-brand-type-room',
  pg: 'bg-brand-type-pg/10 text-brand-type-pg',
  building: 'bg-brand-type-building/10 text-brand-type-building',
};

interface PmSummary {
  id: number;
  name: string;
  phone: string | null;
  total: number;
  pending: number;
  approved: number;
  rejected: number;
}

export function AdminListings() {
  const queryClient = useQueryClient();
  const [selectedPm, setSelectedPm] = useState<number | 'all' | null>(null);
  const [statusFilter, setStatusFilter] = useState('');
  const [typeFilter, setTypeFilter] = useState('');

  const { data: pms } = useQuery({ queryKey: ['admin-users', 'property_manager'], queryFn: () => adminApi.users('property_manager') });
  // Counts come from a cheap SQL aggregate, not by paging through every listing —
  // correct regardless of how many listings exist, unlike deriving them client-side
  // from a capped list (which under-counted every PM whose rows didn't fit the page).
  const { data: counts } = useQuery({ queryKey: ['admin-listing-counts'], queryFn: adminApi.listingCounts });

  const { data: rawDetailListings, isLoading: detailLoading } = useQuery({
    queryKey: ['admin-listings-detail', selectedPm, statusFilter],
    queryFn: () =>
      adminApi.allListings({
        owner_id: selectedPm && selectedPm !== 'all' ? selectedPm : undefined,
        status: statusFilter || undefined,
      }),
    enabled: selectedPm !== null,
  });

  const detailListings = useMemo(
    () => rawDetailListings?.filter((l) => !typeFilter || l.type === typeFilter),
    [rawDetailListings, typeFilter]
  );

  const review = useMutation({
    mutationFn: ({ id, status }: { id: number; status: 'approved' | 'rejected' }) => adminApi.updateListingStatus(id, status),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin-listings-detail'] });
      queryClient.invalidateQueries({ queryKey: ['admin-listing-counts'] });
    },
  });

  const grandTotal = useMemo(() => {
    const totals = { total: 0, pending: 0, approved: 0, rejected: 0 };
    counts?.forEach((c) => {
      totals.total += c.total;
      totals[c.status] += c.total;
    });
    return totals;
  }, [counts]);

  const pmSummaries = useMemo<PmSummary[]>(() => {
    if (!pms) return [];
    return pms.map((pm) => {
      const rows = counts?.filter((c) => c.owner_id === pm.id) ?? [];
      const byStatus = (status: string) => rows.find((r) => r.status === status)?.total ?? 0;
      return {
        id: pm.id,
        name: pm.name,
        phone: pm.phone,
        total: rows.reduce((sum, r) => sum + r.total, 0),
        pending: byStatus('pending'),
        approved: byStatus('approved'),
        rejected: byStatus('rejected'),
      };
    });
  }, [pms, counts]);

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Properties, by property manager</h2>

      <div className="mb-6 overflow-x-auto rounded-2xl border border-brand-hairline bg-brand-surface">
        <table className="w-full text-sm">
          <thead>
            <tr className="border-b border-brand-hairline text-left text-brand-muted">
              <th className="px-4 py-2 font-semibold">Property manager</th>
              <th className="px-4 py-2 font-semibold">Total</th>
              <th className="px-4 py-2 font-semibold">Pending</th>
              <th className="px-4 py-2 font-semibold">Approved</th>
              <th className="px-4 py-2 font-semibold">Rejected</th>
            </tr>
          </thead>
          <tbody>
            <tr
              onClick={() => setSelectedPm('all')}
              className={`cursor-pointer border-b border-brand-hairline hover:bg-brand-canvas ${selectedPm === 'all' ? 'bg-brand-canvas' : ''}`}
            >
              <td className="px-4 py-2 font-semibold text-brand-ink">All property managers</td>
              <td className="px-4 py-2 font-semibold text-brand-ink">{grandTotal.total}</td>
              <td className="px-4 py-2">{grandTotal.pending}</td>
              <td className="px-4 py-2">{grandTotal.approved}</td>
              <td className="px-4 py-2">{grandTotal.rejected}</td>
            </tr>
            {pmSummaries.map((pm) => (
              <tr
                key={pm.id}
                onClick={() => setSelectedPm(pm.id)}
                className={`cursor-pointer border-b border-brand-hairline last:border-0 hover:bg-brand-canvas ${selectedPm === pm.id ? 'bg-brand-canvas' : ''}`}
              >
                <td className="px-4 py-2">
                  <p className="font-semibold text-brand-ink">{pm.name}</p>
                  <p className="text-xs text-brand-muted">{pm.phone}</p>
                </td>
                <td className="px-4 py-2 font-semibold text-brand-ink">{pm.total}</td>
                <td className="px-4 py-2">{pm.pending}</td>
                <td className="px-4 py-2">{pm.approved}</td>
                <td className="px-4 py-2">{pm.rejected}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {selectedPm !== null && (
        <div>
          <div className="mb-3 flex items-center justify-between">
            <h3 className="font-bold text-brand-ink">
              {selectedPm === 'all' ? 'All properties' : pmSummaries.find((p) => p.id === selectedPm)?.name}
            </h3>
            <div className="flex items-center gap-2">
              <select value={typeFilter} onChange={(e) => setTypeFilter(e.target.value)} className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm">
                <option value="">All types</option>
                <option value="flat">Flat</option>
                <option value="room">Room</option>
                <option value="flatmate">Flatmate</option>
                <option value="pg">PG</option>
                <option value="building">Building</option>
              </select>
              <select aria-label="Filter by listing status" value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)} className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm">
                <option value="">All statuses</option>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
              </select>
            </div>
          </div>

          {detailLoading && <p className="text-brand-muted">Loading…</p>}
          <div className="space-y-2">
            {detailListings?.map((l) => (
              <div key={l.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
                <div className="flex items-center justify-between gap-3">
                  <div className="flex min-w-0 items-center gap-3">
                    {l.photo_preview && (isVideoUrl(l.photo_preview) ? (
                      <video src={l.photo_preview} aria-label={`Video for ${l.title}`} muted playsInline controls preload="none" className="h-16 w-20 shrink-0 rounded-lg object-cover" />
                    ) : (
                      <PropertyPhoto src={l.photo_preview} alt={`Photo for ${l.title}`} protectedPreview={l.status !== 'approved'} lazy className="h-16 w-20 shrink-0 rounded-lg object-cover" />
                    ))}
                    <div className="min-w-0">
                      <div className="flex items-center gap-2">
                        <span className={`rounded-md px-2 py-0.5 text-xs font-bold ${TYPE_COLORS[l.type] ?? ''}`}>
                          {TYPE_LABELS[l.type] ?? l.type}
                        </span>
                        <Link to={`/listings/${l.id}`} className="font-semibold text-brand-ink hover:underline">
                          {l.title}
                        </Link>
                      </div>
                      <p className="text-sm text-brand-muted">
                        {l.owner?.name} · {l.locality}, {l.city} · {formatRupees(l.rent)}/month
                        {l.bhk ? ` · ${l.bhk} BHK` : ''} · {l.photo_count} photo{l.photo_count === 1 ? '' : 's'} · {l.views} views
                      </p>
                      <p className="text-xs text-brand-muted">
                        Posted {l.posted_at ? new Date(l.posted_at).toLocaleDateString() : '—'}
                      </p>
                    </div>
                  </div>
                  <div className="flex items-center gap-2">
                    <span className={`rounded-full px-3 py-1 text-xs font-bold capitalize ${STATUS_COLORS[l.status]}`}>{l.status}</span>
                    {l.status === 'pending' && (
                      <>
                        <button
                          onClick={() => review.mutate({ id: l.id, status: 'approved' })}
                          disabled={review.isPending}
                          className="rounded-lg bg-brand-amber px-3 py-1.5 text-sm font-bold text-white disabled:opacity-50"
                        >
                          Approve
                        </button>
                        <button
                          onClick={() => review.mutate({ id: l.id, status: 'rejected' })}
                          disabled={review.isPending}
                          className="rounded-lg border border-brand-danger/30 px-3 py-1.5 text-sm font-semibold text-brand-danger hover:bg-brand-danger/5 disabled:opacity-50"
                        >
                          Reject
                        </button>
                      </>
                    )}
                  </div>
                </div>
              </div>
            ))}
            {detailListings?.length === 0 && !detailLoading && <p className="text-brand-muted">No properties match this filter.</p>}
          </div>
        </div>
      )}
    </div>
  );
}
