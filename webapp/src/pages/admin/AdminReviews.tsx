import { useQuery } from '@tanstack/react-query';
import { adminApi } from '@/api/admin';
import { BrandName } from '@/components/BrandName';

/** Read-only oversight — approving/rejecting belongs to the PM the review is about (PmReviews.tsx),
 *  not admin, since it's their own listing/technician/reputation being reviewed. */
export function AdminReviews() {
  const { data, isLoading } = useQuery({ queryKey: ['admin-pending-reviews'], queryFn: adminApi.pendingReviews });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Pending reviews</h2>
      <p className="mb-4 text-sm text-brand-muted">
        Read-only — the property manager the review is about approves or rejects it from their own
        portal.
      </p>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">Nothing pending review.</p>}
      <div className="space-y-3">
        {data?.map((r) => (
          <div key={r.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-sm font-semibold capitalize text-brand-ink">
                  {r.review_type.replaceAll('_', ' ')} — {r.listing_title ?? r.reviewee_name ?? <BrandName />}
                </p>
                <p className="text-xs text-brand-muted">by {r.author_name}</p>
              </div>
              <span className="text-brand-amber-dark">{'★'.repeat(r.overall_rating)}</span>
            </div>
            {r.body && <p className="mt-2 text-sm text-brand-charcoal-soft">{r.body}</p>}
          </div>
        ))}
      </div>
    </div>
  );
}
