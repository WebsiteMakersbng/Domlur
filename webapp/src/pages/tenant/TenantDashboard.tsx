import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { leasesApi, rentPaymentsApi, tenantProfileApi } from '@/api/leases';
import { maintenanceTicketsApi } from '@/api/maintenanceTickets';
import { announcementsApi } from '@/api/announcements';
import { reviewsApi } from '@/api/reviews';
import { formatRupees } from '@/lib/format';
import { payWithRazorpay } from '@/lib/razorpay';
import { ApiException } from '@/api/client';
import { useAuth } from '@/auth/AuthContext';
import { LeaseSignaturePanel } from '@/components/LeaseSignaturePanel';
import { OnboardingChecklist } from '@/components/OnboardingChecklist';

const KYC_LABELS: Record<string, string> = {
  pending: 'Under review',
  verified: 'Verified',
  rejected: 'Rejected',
};

const API_BASE = import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000/api/v1';
const TOKEN_KEY = 'flatxhub_token';

/** Fetched fresh on every click, never cached in component state — the document
 *  itself lives only on the private disk, compressed at upload time. */
async function viewKycDocument() {
  const token = localStorage.getItem(TOKEN_KEY);
  const res = await fetch(`${API_BASE}${tenantProfileApi.kycDocumentUrl()}`, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!res.ok) throw new Error('Could not load the document.');
  const blob = await res.blob();
  window.open(URL.createObjectURL(blob), '_blank');
}

export function TenantDashboard() {
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const [ticketForm, setTicketForm] = useState({ category: '', description: '', urgency: 'medium' });
  const [payingId, setPayingId] = useState<number | null>(null);
  const [payError, setPayError] = useState<string | null>(null);
  const [signError, setSignError] = useState<string | null>(null);
  const [kycFile, setKycFile] = useState<File | null>(null);
  const [kycError, setKycError] = useState<string | null>(null);
  const [ratingTicketId, setRatingTicketId] = useState<number | null>(null);
  const [ratingValue, setRatingValue] = useState(5);
  const [ratingBody, setRatingBody] = useState('');
  const [ratedTicketIds, setRatedTicketIds] = useState<Set<number>>(new Set());

  const { data: profile } = useQuery({ queryKey: ['tenant-profile'], queryFn: tenantProfileApi.get });
  const { data: leases } = useQuery({ queryKey: ['leases', 'mine'], queryFn: leasesApi.mine });
  const { data: tickets } = useQuery({ queryKey: ['maintenance-tickets'], queryFn: maintenanceTicketsApi.list });
  const { data: announcements } = useQuery({ queryKey: ['announcements'], queryFn: announcementsApi.list });

  const activeLease = leases?.find((l) => l.status === 'active');

  const raiseTicket = useMutation({
    mutationFn: () => maintenanceTicketsApi.create(ticketForm),
    onSuccess: () => {
      setTicketForm({ category: '', description: '', urgency: 'medium' });
      queryClient.invalidateQueries({ queryKey: ['maintenance-tickets'] });
    },
  });

  const rateTechnician = useMutation({
    mutationFn: ({ technicianId }: { ticketId: number; technicianId: number }) =>
      reviewsApi.create({
        review_type: 'technician',
        reviewee_user_id: technicianId,
        overall_rating: ratingValue,
        body: ratingBody || undefined,
      }),
    onSuccess: (_data, { ticketId }) => {
      setRatedTicketIds((prev) => new Set(prev).add(ticketId));
      setRatingTicketId(null);
      setRatingValue(5);
      setRatingBody('');
    },
  });

  async function handlePayNow(paymentId: number) {
    setPayError(null);
    setPayingId(paymentId);
    try {
      const order = await rentPaymentsApi.createRazorpayOrder(paymentId);
      await payWithRazorpay(order, user?.name ?? '', () => {
        setPayingId(null);
        // The webhook (not this callback) is what actually confirms payment —
        // refetch after a short delay to give it a moment to land.
        setTimeout(() => queryClient.invalidateQueries({ queryKey: ['tenant-profile'] }), 3000);
      });
    } catch (err) {
      setPayingId(null);
      setPayError(err instanceof ApiException ? err.message : 'Could not start the payment. Try again.');
    }
  }

  const requestRenewal = useMutation({
    mutationFn: (id: number) => leasesApi.requestRenewal(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['leases', 'mine'] }),
  });

  const signLease = useMutation({
    mutationFn: ({ id, signedName }: { id: number; signedName: string }) => leasesApi.sign(id, signedName),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['leases', 'mine'] }),
    onError: (err) => setSignError(err instanceof ApiException ? err.message : 'Could not record your signature.'),
  });

  const kycMutation = useMutation({
    mutationFn: (file: File) => {
      const form = new FormData();
      form.append('kyc_document', file);
      return tenantProfileApi.update(form);
    },
    onSuccess: () => {
      setKycFile(null);
      queryClient.invalidateQueries({ queryKey: ['tenant-profile'] });
    },
    onError: (err) => setKycError(err instanceof ApiException ? err.message : 'Could not upload your document.'),
  });

  return (
    <div className="mx-auto max-w-5xl px-4 py-8">
      <h1 className="mb-1 text-2xl font-extrabold text-brand-ink">My tenancy</h1>
      {user && <p className="mb-6 text-sm text-brand-muted">Account #{user.id}</p>}

      {activeLease && <OnboardingChecklist activeLease={activeLease} profile={profile} />}

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <h2 className="mb-3 font-bold text-brand-ink">Current lease</h2>
          {activeLease ? (
            <div>
              <p className="font-semibold text-brand-ink">{activeLease.listing_title}</p>
              <p className="text-sm text-brand-muted">
                {new Date(activeLease.start_date).toLocaleDateString()} –{' '}
                {activeLease.end_date ? new Date(activeLease.end_date).toLocaleDateString() : 'ongoing'}
              </p>
              <p className="mt-2 text-sm text-brand-charcoal-soft">Rent: {formatRupees(activeLease.rent_amount)}/month</p>
              <div className="mt-1 flex items-center gap-2 text-sm">
                <span className="text-brand-charcoal-soft">Deposit: {formatRupees(activeLease.deposit_amount ?? 0)}</span>
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-bold capitalize ${
                    activeLease.deposit_status === 'refunded'
                      ? 'bg-brand-success/10 text-brand-success'
                      : activeLease.deposit_status === 'partially_deducted'
                        ? 'bg-brand-amber-soft text-brand-amber-dark'
                        : 'bg-brand-canvas text-brand-muted'
                  }`}
                >
                  {activeLease.deposit_status.replaceAll('_', ' ')}
                </span>
              </div>
              {activeLease.deposit_deductions.length > 0 && (
                <ul className="mt-1 space-y-0.5">
                  {activeLease.deposit_deductions.map((d, i) => (
                    <li key={i} className="flex justify-between text-xs text-brand-muted">
                      <span>{d.reason}</span>
                      <span>-{formatRupees(d.amount)}</span>
                    </li>
                  ))}
                </ul>
              )}
              {activeLease.renewal_requested_at ? (
                <p className="mt-2 text-sm text-brand-amber-dark">Renewal requested</p>
              ) : (
                <button
                  onClick={() => requestRenewal.mutate(activeLease.id)}
                  className="mt-3 rounded-lg border border-brand-hairline px-3 py-1.5 text-sm font-semibold hover:bg-brand-canvas"
                >
                  Request renewal
                </button>
              )}

              <div id="lease-signature" className="mt-4 border-t border-brand-hairline pt-3">
                <LeaseSignaturePanel
                  pmSigned={activeLease.pm_signed}
                  tenantSigned={activeLease.tenant_signed}
                  mySigned={activeLease.signatures.some((s) => s.user_id === user?.id)}
                  onSign={(signedName) => {
                    setSignError(null);
                    signLease.mutate({ id: activeLease.id, signedName });
                  }}
                  isPending={signLease.isPending}
                  error={signError}
                  disabledReason={
                    profile?.kyc_status !== 'verified'
                      ? 'Complete KYC verification below before signing your lease.'
                      : null
                  }
                />
              </div>
            </div>
          ) : (
            <p className="text-brand-muted">No active lease.</p>
          )}

          {leases && leases.length > 1 && (
            <div className="mt-4 border-t border-brand-hairline pt-3">
              <p className="mb-2 text-sm font-semibold text-brand-charcoal-soft">Lease history</p>
              {leases.filter((l) => l.status !== 'active').map((l) => (
                <p key={l.id} className="text-xs text-brand-muted">
                  {l.listing_title} — {new Date(l.start_date).toLocaleDateString()} to{' '}
                  {l.end_date ? new Date(l.end_date).toLocaleDateString() : '—'} ({l.status})
                </p>
              ))}
            </div>
          )}
        </section>

        <section className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <h2 className="mb-3 font-bold text-brand-ink">Rent ledger</h2>
          {payError && <p className="mb-2 rounded-lg bg-brand-danger/10 p-2 text-xs text-brand-danger">{payError}</p>}
          {profile && profile.rent_payments.length === 0 && <p className="text-brand-muted">No payments recorded yet.</p>}
          <div className="max-h-64 space-y-2 overflow-y-auto">
            {profile?.rent_payments.map((p) => (
              <div key={p.id} className="flex items-center justify-between text-sm">
                <span className="text-brand-charcoal-soft">
                  {new Date(p.period_month).toLocaleDateString(undefined, { year: 'numeric', month: 'long' })}
                  {p.due_date && p.status !== 'paid' && (
                    <span className="ml-1 text-xs text-brand-muted">
                      (due {new Date(p.due_date).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })})
                    </span>
                  )}
                </span>
                <span className="font-semibold text-brand-ink">{formatRupees(p.amount)}</span>
                {p.status === 'paid' ? (
                  <span className="rounded-full bg-brand-success/10 px-2 py-0.5 text-xs font-bold text-brand-success">paid</span>
                ) : (
                  <div className="flex items-center gap-2">
                    <span className="rounded-full bg-brand-danger/10 px-2 py-0.5 text-xs font-bold text-brand-danger">{p.status}</span>
                    <button
                      onClick={() => handlePayNow(p.id)}
                      disabled={payingId === p.id}
                      className="rounded-full bg-brand-amber px-3 py-0.5 text-xs font-bold text-white disabled:opacity-50"
                    >
                      {payingId === p.id ? 'Opening…' : 'Pay now'}
                    </button>
                  </div>
                )}
              </div>
            ))}
          </div>
        </section>

        <section className="rounded-2xl border border-brand-hairline bg-brand-surface p-5 lg:col-span-2">
          <h2 className="mb-3 font-bold text-brand-ink">Maintenance tickets</h2>
          <form
            onSubmit={(e) => {
              e.preventDefault();
              raiseTicket.mutate();
            }}
            className="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-4"
          >
            <input
              required
              placeholder="Category (e.g. plumbing)"
              value={ticketForm.category}
              onChange={(e) => setTicketForm((f) => ({ ...f, category: e.target.value }))}
              className="rounded-lg border border-brand-hairline px-3 py-2 text-sm sm:col-span-1"
            />
            <input
              required
              placeholder="Describe the issue"
              value={ticketForm.description}
              onChange={(e) => setTicketForm((f) => ({ ...f, description: e.target.value }))}
              className="rounded-lg border border-brand-hairline px-3 py-2 text-sm sm:col-span-2"
            />
            <select
              value={ticketForm.urgency}
              onChange={(e) => setTicketForm((f) => ({ ...f, urgency: e.target.value }))}
              className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
            >
              <option value="low">Low</option>
              <option value="medium">Medium</option>
              <option value="high">High</option>
            </select>
            <button
              disabled={raiseTicket.isPending}
              className="rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white disabled:opacity-50 sm:col-span-4"
            >
              Raise ticket
            </button>
          </form>

          <div className="space-y-2">
            {tickets?.map((t) => (
              <div key={t.id} className="rounded-lg border border-brand-hairline p-3">
                <div className="flex items-center justify-between">
                  <span className="font-semibold text-brand-ink capitalize">{t.category}</span>
                  <span className="rounded-full bg-brand-canvas px-2 py-0.5 text-xs font-bold capitalize text-brand-charcoal-soft">
                    {t.status.replaceAll('_', ' ')}
                  </span>
                </div>
                <p className="text-sm text-brand-muted">{t.description}</p>
                {t.assignee_name && <p className="mt-1 text-xs text-brand-muted">Assigned to {t.assignee_name}</p>}

                {t.photos && t.photos.length > 0 && (
                  <div className="mt-2 flex flex-wrap gap-2">
                    {t.photos.map((p, i) => (
                      <a key={`${p}-${i}`} href={p} target="_blank" rel="noreferrer">
                        <img src={p} alt="Work proof" className="h-16 w-16 rounded-lg object-cover" />
                      </a>
                    ))}
                  </div>
                )}

                {t.status === 'closed' && t.assigned_technician_id && (
                  <div className="mt-2 border-t border-brand-hairline pt-2">
                    {ratedTicketIds.has(t.id) ? (
                      <p className="text-xs font-semibold text-brand-success">Thanks for rating {t.assignee_name}!</p>
                    ) : ratingTicketId === t.id ? (
                      <form
                        onSubmit={(e) => {
                          e.preventDefault();
                          rateTechnician.mutate({ ticketId: t.id, technicianId: t.assigned_technician_id! });
                        }}
                        className="space-y-2"
                      >
                        <select
                          value={ratingValue}
                          onChange={(e) => setRatingValue(Number(e.target.value))}
                          className="rounded-lg border border-brand-hairline px-2 py-1 text-sm"
                        >
                          {[5, 4, 3, 2, 1].map((n) => (
                            <option key={n} value={n}>
                              {'★'.repeat(n)} ({n})
                            </option>
                          ))}
                        </select>
                        <textarea
                          placeholder="How was the work? (optional)"
                          value={ratingBody}
                          onChange={(e) => setRatingBody(e.target.value)}
                          rows={2}
                          className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                        />
                        <div className="flex gap-2">
                          <button
                            disabled={rateTechnician.isPending}
                            className="rounded-lg bg-brand-amber px-3 py-1.5 text-xs font-bold text-white disabled:opacity-50"
                          >
                            Submit rating
                          </button>
                          <button
                            type="button"
                            onClick={() => setRatingTicketId(null)}
                            className="text-xs font-semibold text-brand-charcoal-soft hover:underline"
                          >
                            Cancel
                          </button>
                        </div>
                      </form>
                    ) : (
                      <button
                        onClick={() => setRatingTicketId(t.id)}
                        className="text-xs font-semibold text-brand-amber-dark hover:underline"
                      >
                        Rate {t.assignee_name ?? 'this technician'}
                      </button>
                    )}
                  </div>
                )}
              </div>
            ))}
          </div>
        </section>

        <section className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <h2 className="mb-3 font-bold text-brand-ink">Announcements</h2>
          {announcements?.length === 0 && <p className="text-brand-muted">Nothing from your property manager yet.</p>}
          <div className="space-y-2">
            {announcements?.map((a) => (
              <div
                key={a.id}
                className={`rounded-lg p-3 ${a.type === 'emergency' ? 'border border-brand-danger bg-brand-danger/5' : 'bg-brand-canvas'}`}
              >
                <div className="flex items-center gap-2">
                  {a.type === 'emergency' && (
                    <span className="rounded-full bg-brand-danger px-2 py-0.5 text-xs font-bold uppercase text-white">Emergency</span>
                  )}
                  <p className="font-semibold text-brand-ink">{a.title}</p>
                </div>
                <p className="text-sm text-brand-charcoal-soft">{a.body}</p>
              </div>
            ))}
          </div>
        </section>

        <section id="kyc-section" className="rounded-2xl border border-brand-hairline bg-brand-surface p-5">
          <h2 className="mb-3 font-bold text-brand-ink">KYC verification</h2>
          <div className="mb-3 flex items-center gap-2">
            <span
              className={`rounded-full px-3 py-1 text-xs font-bold ${
                profile?.kyc_status === 'verified'
                  ? 'bg-brand-success/10 text-brand-success'
                  : profile?.kyc_status === 'rejected'
                    ? 'bg-brand-danger/10 text-brand-danger'
                    : 'bg-brand-canvas text-brand-muted'
              }`}
            >
              {profile?.kyc_status ? KYC_LABELS[profile.kyc_status] : 'Not submitted'}
            </span>
            {profile?.has_kyc_document && (
              <button
                onClick={() => {
                  setKycError(null);
                  viewKycDocument().catch(() => setKycError('Could not load the document.'));
                }}
                className="text-xs font-semibold text-brand-charcoal-soft underline hover:text-brand-ink"
              >
                View your document
              </button>
            )}
          </div>
          {profile?.kyc_rejection_reason && <p className="mb-3 text-sm text-brand-danger">{profile.kyc_rejection_reason}</p>}
          {profile?.kyc_status === 'verified' && kycError && <p className="mb-3 text-sm text-brand-danger">{kycError}</p>}

          {profile?.kyc_status !== 'verified' && (
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setKycError(null);
                if (kycFile) kycMutation.mutate(kycFile);
              }}
              className="space-y-2"
            >
              <label className="block">
                <span className="mb-1 block text-xs font-semibold text-brand-charcoal-soft">
                  Upload a clear photo of your Aadhar card (front side)
                </span>
                <input
                  required
                  type="file"
                  accept="image/jpeg,image/png,.pdf"
                  onChange={(e) => setKycFile(e.target.files?.[0] ?? null)}
                  className="w-full text-sm"
                />
              </label>
              {kycError && <p className="text-sm text-brand-danger">{kycError}</p>}
              <button
                disabled={!kycFile || kycMutation.isPending}
                className="rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
              >
                {kycMutation.isPending ? 'Uploading…' : 'Submit for verification'}
              </button>
            </form>
          )}
        </section>
      </div>
    </div>
  );
}
