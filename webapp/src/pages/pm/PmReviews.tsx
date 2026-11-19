import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { pmReviewsApi } from '@/api/pmReviews';
import { ApiException } from '@/api/client';
import { BrandName } from '@/components/BrandName';

export function PmReviews() {
  const queryClient = useQueryClient();
  const { data, isLoading } = useQuery({ queryKey: ['pm-pending-reviews'], queryFn: pmReviewsApi.pending });
  const [error, setError] = useState<string | null>(null);

  const moderate = useMutation({
    mutationFn: ({ id, status }: { id: number; status: 'approved' | 'rejected' }) =>
      pmReviewsApi.updateStatus(id, status),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['pm-pending-reviews'] }),
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Pending reviews</h2>
      <p className="mb-4 text-sm text-brand-muted">
        Reviews about your listings, your work as a property manager, or a technician you manage —
        approve to publish, or reject if it's off-base.
      </p>
      {error && <p className="mb-3 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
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
            <div className="mt-3 flex gap-2 border-t border-brand-hairline pt-3">
              <button
                onClick={() => {
                  setError(null);
                  moderate.mutate({ id: r.id, status: 'approved' });
                }}
                disabled={moderate.isPending}
                className="rounded-lg bg-brand-success/10 px-3 py-1.5 text-sm font-bold text-brand-success disabled:opacity-50"
              >
                Approve
              </button>
              <button
                onClick={() => {
                  setError(null);
                  moderate.mutate({ id: r.id, status: 'rejected' });
                }}
                disabled={moderate.isPending}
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
