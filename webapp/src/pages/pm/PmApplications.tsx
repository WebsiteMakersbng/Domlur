import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { propertyApplicationsApi, type PropertyApplication } from '@/api/propertyApplications';
import { ApiException } from '@/api/client';

const NEXT_STEPS: Partial<Record<PropertyApplication['status'], PropertyApplication['status'][]>> = {
  applied: ['under_review', 'rejected'],
  under_review: ['shortlisted', 'rejected'],
  shortlisted: ['approved', 'rejected'],
};

export function PmApplications() {
  const queryClient = useQueryClient();
  const { data, isLoading } = useQuery({ queryKey: ['property-applications'], queryFn: propertyApplicationsApi.list });
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const updateStatus = useMutation({
    mutationFn: ({ id, status }: { id: number; status: PropertyApplication['status'] }) =>
      propertyApplicationsApi.updateStatus(id, status),
    onSuccess: (app) => {
      queryClient.invalidateQueries({ queryKey: ['property-applications'] });
      setError(null);
      setNotice(
        app.status === 'approved'
          ? 'Lease created — this tenant can now sign in and see their tenancy, sign the lease, and raise maintenance tickets.'
          : null
      );
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Applications on your properties</h2>
      {notice && <p className="mb-3 rounded-lg bg-brand-success/10 p-3 text-sm text-brand-success">{notice}</p>}
      {error && <p className="mb-3 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">No applications yet.</p>}
      <div className="space-y-3">
        {data?.map((app) => (
          <div key={app.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex items-center justify-between">
              <div>
                <Link to={`/listings/${app.listing_id}`} className="font-semibold text-brand-ink hover:underline">
                  {app.listing_title}
                </Link>
                <p className="text-sm text-brand-muted">
                  {app.applicant_name} (#{app.applicant_id}) · {app.applicant_phone}
                </p>
              </div>
              <span className="rounded-full bg-brand-canvas px-3 py-1 text-xs font-bold capitalize text-brand-charcoal-soft">
                {app.status.replaceAll('_', ' ')}
              </span>
            </div>
            {app.status === 'approved' && app.lease_id && (
              <p className="mt-2 text-xs text-brand-muted">Lease created — see this tenant under the Tenants tab.</p>
            )}
            {NEXT_STEPS[app.status] && (
              <div className="mt-3 flex gap-2">
                {NEXT_STEPS[app.status]!.map((next) => (
                  <button
                    key={next}
                    onClick={() => {
                      setNotice(null);
                      setError(null);
                      updateStatus.mutate({ id: app.id, status: next });
                    }}
                    disabled={updateStatus.isPending}
                    className={`rounded-lg px-3 py-1.5 text-sm font-semibold capitalize disabled:opacity-50 ${
                      next === 'rejected'
                        ? 'border border-brand-danger/30 text-brand-danger hover:bg-brand-danger/5'
                        : 'bg-brand-amber text-white hover:bg-brand-amber-dark'
                    }`}
                  >
                    Move to {next.replaceAll('_', ' ')}
                  </button>
                ))}
              </div>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
