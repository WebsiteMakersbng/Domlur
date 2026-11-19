import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { visitRequestsApi, type VisitRequest } from '@/api/visitRequests';

const STATUS_COLORS: Record<VisitRequest['status'], string> = {
  requested: 'bg-brand-canvas text-brand-charcoal-soft',
  scheduled: 'bg-brand-amber-soft text-brand-amber-dark',
  completed: 'bg-brand-success/10 text-brand-success',
  cancelled: 'bg-brand-canvas text-brand-muted',
};

export function Visits() {
  const queryClient = useQueryClient();
  const { data, isLoading } = useQuery({ queryKey: ['visit-requests'], queryFn: visitRequestsApi.list });

  const cancel = useMutation({
    mutationFn: (id: number) => visitRequestsApi.cancel(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['visit-requests'] }),
  });

  return (
    <div className="mx-auto max-w-3xl px-4 py-8">
      <h1 className="mb-6 text-2xl font-extrabold text-brand-ink">My visit requests</h1>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data && data.length === 0 && <p className="text-brand-muted">No visits requested yet.</p>}
      <div className="space-y-3">
        {data?.map((visit) => (
          <div key={visit.id} className="flex items-center justify-between rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div>
              <Link to={`/listings/${visit.listing_id}`} className="font-semibold text-brand-ink hover:underline">
                {visit.listing_title}
              </Link>
              <p className="text-xs text-brand-muted">
                {visit.scheduled_at ? `Scheduled for ${new Date(visit.scheduled_at).toLocaleString()}` : `Requested ${new Date(visit.requested_at).toLocaleDateString()}`}
              </p>
              {visit.notes && <p className="mt-1 text-sm text-brand-charcoal-soft">{visit.notes}</p>}
            </div>
            <div className="flex items-center gap-3">
              <span className={`rounded-full px-3 py-1 text-xs font-bold capitalize ${STATUS_COLORS[visit.status]}`}>
                {visit.status}
              </span>
              {(visit.status === 'requested' || visit.status === 'scheduled') && (
                <button
                  onClick={() => cancel.mutate(visit.id)}
                  disabled={cancel.isPending}
                  className="text-sm font-semibold text-brand-danger hover:underline disabled:opacity-50"
                >
                  Cancel
                </button>
              )}
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
