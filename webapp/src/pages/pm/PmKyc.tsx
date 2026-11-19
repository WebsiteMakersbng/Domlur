import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { pmTenantKycApi } from '@/api/pmTenantKyc';
import type { PendingKyc } from '@/api/pmTenantKyc';
import { ApiException } from '@/api/client';

const API_BASE = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api/v1';
const TOKEN_KEY = 'flatxhub_token';

/** The document lives on the private disk — a plain <a href> can't carry the bearer
 *  token, so fetch it as a blob and open that in a new tab for viewing. */
async function viewDocument(tenantProfileId: number) {
  const token = localStorage.getItem(TOKEN_KEY);
  const res = await fetch(`${API_BASE}${pmTenantKycApi.documentUrl(tenantProfileId)}`, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!res.ok) throw new Error('Could not load the document.');
  const blob = await res.blob();
  window.open(URL.createObjectURL(blob), '_blank');
}

const STATUS_STYLES: Record<PendingKyc['kyc_status'], string> = {
  pending: 'bg-brand-canvas text-brand-muted',
  verified: 'bg-brand-success/10 text-brand-success',
  rejected: 'bg-brand-danger/10 text-brand-danger',
};

const STATUS_LABELS: Record<PendingKyc['kyc_status'], string> = {
  pending: 'Pending review',
  verified: 'Verified',
  rejected: 'Rejected',
};

export function PmKyc() {
  const queryClient = useQueryClient();
  const { data, isLoading } = useQuery({ queryKey: ['pm-tenant-kyc-pending'], queryFn: pmTenantKycApi.pending });
  const [rejectingId, setRejectingId] = useState<number | null>(null);
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);

  const review = useMutation({
    mutationFn: ({ id, status, rejectionReason }: { id: number; status: 'verified' | 'rejected'; rejectionReason?: string }) =>
      pmTenantKycApi.review(id, status, rejectionReason),
    onSuccess: () => {
      setRejectingId(null);
      setReason('');
      queryClient.invalidateQueries({ queryKey: ['pm-tenant-kyc-pending'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">KYC verification</h2>
      <p className="mb-4 text-sm text-brand-muted">
        Every tenant who's submitted an Aadhar card, whatever the outcome — verify a pending one before
        treating them as fully onboarded.
      </p>
      {error && <p className="mb-3 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">No KYC submissions yet.</p>}

      <div className="space-y-3">
        {data?.map((k) => (
          <div key={k.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex items-center justify-between">
              <div>
                <div className="flex items-center gap-2">
                  <p className="font-semibold text-brand-ink">
                    {k.tenant_name} {k.tenant_id && <span className="font-normal text-brand-muted">(#{k.tenant_id})</span>}
                  </p>
                  <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${STATUS_STYLES[k.kyc_status]}`}>
                    {STATUS_LABELS[k.kyc_status]}
                  </span>
                </div>
                <p className="text-sm text-brand-muted">
                  {k.tenant_phone} · Submitted {new Date(k.submitted_at).toLocaleDateString()}
                </p>
                {k.kyc_status === 'rejected' && k.kyc_rejection_reason && (
                  <p className="mt-1 text-sm text-brand-danger">{k.kyc_rejection_reason}</p>
                )}
              </div>
              <div className="flex items-center gap-2">
                <button
                  onClick={() => viewDocument(k.id).catch(() => setError('Could not load the document.'))}
                  className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm font-semibold hover:bg-brand-canvas"
                >
                  View Aadhar
                </button>
                {k.kyc_status === 'pending' && (
                  <>
                    <button
                      onClick={() => {
                        setError(null);
                        review.mutate({ id: k.id, status: 'verified' });
                      }}
                      disabled={review.isPending}
                      className="rounded-lg bg-brand-success/10 px-3 py-1.5 text-sm font-bold text-brand-success disabled:opacity-50"
                    >
                      Verify
                    </button>
                    <button
                      onClick={() => {
                        setError(null);
                        setRejectingId(rejectingId === k.id ? null : k.id);
                      }}
                      className="rounded-lg border border-brand-danger/30 px-3 py-1.5 text-sm font-semibold text-brand-danger hover:bg-brand-danger/5"
                    >
                      Reject
                    </button>
                  </>
                )}
              </div>
            </div>

            {rejectingId === k.id && (
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  review.mutate({ id: k.id, status: 'rejected', rejectionReason: reason });
                }}
                className="mt-3 flex gap-2 border-t border-brand-hairline pt-3"
              >
                <input
                  required
                  placeholder="Reason for rejection (e.g. blurry photo, mismatched name)"
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
                  className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                />
                <button
                  disabled={review.isPending}
                  className="rounded-lg bg-brand-danger px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                >
                  Send back
                </button>
              </form>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
