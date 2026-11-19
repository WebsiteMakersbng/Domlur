import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { pmApplicationsApi } from '@/api/pmApplications';

export function AdminPmApplications() {
  const queryClient = useQueryClient();
  const { data, isLoading } = useQuery({ queryKey: ['admin-pm-applications'], queryFn: pmApplicationsApi.adminPending });

  const review = useMutation({
    mutationFn: ({ id, status }: { id: number; status: 'approved' | 'rejected' }) => pmApplicationsApi.adminReview(id, status),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin-pm-applications'] }),
  });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Pending PM applications</h2>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">No pending applications.</p>}
      <div className="space-y-3">
        {data?.map((app) => (
          <div key={app.id} className="flex items-start justify-between rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div>
              <p className="font-semibold text-brand-ink">{app.applicant_name}</p>
              {app.applicant_phone && <p className="text-sm text-brand-muted">{app.applicant_phone}</p>}
              {app.business_name && <p className="text-sm text-brand-charcoal-soft">{app.business_name}</p>}
              {app.business_details && <p className="mt-1 text-sm text-brand-muted">{app.business_details}</p>}
              <p className="mt-1 text-xs text-brand-muted">{new Date(app.created_at).toLocaleDateString()}</p>
            </div>
            <div className="flex gap-2">
              <button
                onClick={() => review.mutate({ id: app.id, status: 'approved' })}
                disabled={review.isPending}
                className="rounded-lg bg-brand-amber px-3 py-1.5 text-sm font-bold text-white disabled:opacity-50"
              >
                Approve
              </button>
              <button
                onClick={() => review.mutate({ id: app.id, status: 'rejected' })}
                disabled={review.isPending}
                className="rounded-lg border border-brand-danger/30 px-3 py-1.5 text-sm font-semibold text-brand-danger hover:bg-brand-danger/5 disabled:opacity-50"
              >
                Reject
              </button>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
