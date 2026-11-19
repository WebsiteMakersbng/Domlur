import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { propertyApplicationsApi, type PropertyApplication } from '@/api/propertyApplications';

const STATUS_LABELS: Record<PropertyApplication['status'], string> = {
  applied: 'Applied',
  under_review: 'Under review',
  shortlisted: 'Shortlisted',
  kyc_pending: 'KYC pending',
  approved: 'Approved',
  rejected: 'Rejected',
  withdrawn: 'Withdrawn',
};

const STATUS_COLORS: Record<PropertyApplication['status'], string> = {
  applied: 'bg-brand-canvas text-brand-charcoal-soft',
  under_review: 'bg-brand-amber-soft text-brand-amber-dark',
  shortlisted: 'bg-brand-amber-soft text-brand-amber-dark',
  kyc_pending: 'bg-brand-amber-soft text-brand-amber-dark',
  approved: 'bg-brand-success/10 text-brand-success',
  rejected: 'bg-brand-danger/10 text-brand-danger',
  withdrawn: 'bg-brand-canvas text-brand-muted',
};

const TERMINAL: PropertyApplication['status'][] = ['approved', 'rejected', 'withdrawn'];

export function Applications() {
  const queryClient = useQueryClient();
  const { data, isLoading } = useQuery({ queryKey: ['property-applications'], queryFn: propertyApplicationsApi.list });

  const withdraw = useMutation({
    mutationFn: (id: number) => propertyApplicationsApi.withdraw(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['property-applications'] }),
  });

  return (
    <div className="mx-auto max-w-3xl px-4 py-8">
      <h1 className="mb-6 text-2xl font-extrabold text-brand-ink">My applications</h1>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data && data.length === 0 && <p className="text-brand-muted">You haven't applied to any listings yet.</p>}
      <div className="space-y-3">
        {data?.map((app) => (
          <div key={app.id} className="flex items-center justify-between rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div>
              <Link to={`/listings/${app.listing_id}`} className="font-semibold text-brand-ink hover:underline">
                {app.listing_title}
              </Link>
              <p className="text-xs text-brand-muted">Applied {new Date(app.created_at).toLocaleDateString()}</p>
            </div>
            <div className="flex items-center gap-3">
              <span className={`rounded-full px-3 py-1 text-xs font-bold ${STATUS_COLORS[app.status]}`}>
                {STATUS_LABELS[app.status]}
              </span>
              {!TERMINAL.includes(app.status) && (
                <button
                  onClick={() => withdraw.mutate(app.id)}
                  disabled={withdraw.isPending}
                  className="text-sm font-semibold text-brand-danger hover:underline disabled:opacity-50"
                >
                  Withdraw
                </button>
              )}
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
