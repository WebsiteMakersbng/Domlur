import { useQuery } from '@tanstack/react-query';
import { adminApi } from '@/api/admin';
import { adminReportsApi } from '@/api/adminReports';

/** No charting library — plain numbers, per the product plan's own scope for this section. */
export function AdminReports() {
  const { data: users } = useQuery({ queryKey: ['admin-users', ''], queryFn: () => adminApi.users() });
  const { data: pendingListings } = useQuery({ queryKey: ['admin-pending-listings'], queryFn: adminApi.pendingListings });
  const { data: pendingReviews } = useQuery({ queryKey: ['admin-pending-reviews'], queryFn: adminApi.pendingReviews });
  const { data: userGrowth } = useQuery({ queryKey: ['admin-report-user-growth'], queryFn: adminReportsApi.userGrowth });
  const { data: pmPerformance } = useQuery({ queryKey: ['admin-report-pm-performance'], queryFn: adminReportsApi.pmPerformance });

  const roleCounts = users?.reduce<Record<string, number>>((acc, u) => {
    u.roles.forEach((r) => (acc[r] = (acc[r] ?? 0) + 1));
    return acc;
  }, {});

  const maxWeekCount = Math.max(1, ...(userGrowth?.map((w) => w.count) ?? [1]));

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Reports</h2>

      <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <p className="text-sm text-brand-muted">Users by role</p>
          <ul className="mt-2 space-y-1 text-sm text-brand-charcoal-soft">
            {roleCounts &&
              Object.entries(roleCounts).map(([role, count]) => (
                <li key={role} className="flex justify-between capitalize">
                  <span>{role.replaceAll('_', ' ')}</span>
                  <span className="font-semibold text-brand-ink">{count}</span>
                </li>
              ))}
          </ul>
        </div>
        <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <p className="text-sm text-brand-muted">Listings pending moderation</p>
          <p className="mt-1 text-3xl font-extrabold text-brand-ink">{pendingListings?.length ?? 0}</p>
        </div>
        <div className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <p className="text-sm text-brand-muted">Reviews pending moderation</p>
          <p className="mt-1 text-3xl font-extrabold text-brand-ink">{pendingReviews?.length ?? 0}</p>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <section className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <h3 className="mb-3 font-bold text-brand-ink">User growth — last 12 weeks</h3>
          {userGrowth?.length === 0 && <p className="text-sm text-brand-muted">No signups yet.</p>}
          <div className="flex h-32 items-end gap-1">
            {userGrowth?.map((w) => (
              <div key={w.week} className="flex flex-1 flex-col items-center gap-1" title={`${w.week}: ${w.count}`}>
                <div
                  className="w-full rounded-t bg-brand-amber"
                  style={{ height: `${Math.max(4, (w.count / maxWeekCount) * 100)}%` }}
                />
                <span className="text-[10px] text-brand-muted">{w.count}</span>
              </div>
            ))}
          </div>
        </section>

        <section className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <h3 className="mb-3 font-bold text-brand-ink">PM performance</h3>
          {pmPerformance?.length === 0 && <p className="text-sm text-brand-muted">No property managers yet.</p>}
          <div className="max-h-72 space-y-2 overflow-y-auto">
            {pmPerformance?.map((pm) => (
              <div key={pm.id} className="flex items-center justify-between text-sm">
                <span className="font-semibold text-brand-ink">{pm.name}</span>
                <span className="text-brand-charcoal-soft">
                  {pm.active_listings_count} active
                  {pm.average_rating !== null && <> · {pm.average_rating.toFixed(1)} ★ ({pm.review_count})</>}
                </span>
              </div>
            ))}
          </div>
        </section>
      </div>
    </div>
  );
}
