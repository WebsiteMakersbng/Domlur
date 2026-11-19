import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { pmLeasesApi } from '@/api/pmLeases';
import { listingTenantsApi } from '@/api/pmLeases';
import { listingsApi } from '@/api/listings';
import { roomsApi } from '@/api/rooms';
import { rentReceiptApi } from '@/api/pmDues';
import { formatRupees } from '@/lib/format';
import { ApiException } from '@/api/client';
import { DocumentList } from '@/components/DocumentList';
import { LeaseSignaturePanel } from '@/components/LeaseSignaturePanel';
import { useAuth } from '@/auth/AuthContext';

export function PmTenants() {
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const [showInvite, setShowInvite] = useState(false);
  const [expandedLease, setExpandedLease] = useState<number | null>(null);
  const [docsLease, setDocsLease] = useState<number | null>(null);
  const [renewLease, setRenewLease] = useState<number | null>(null);
  const [renewForm, setRenewForm] = useState({ rent_amount: '', deposit_amount: '' });
  const [depositLease, setDepositLease] = useState<number | null>(null);
  const [deductionForm, setDeductionForm] = useState({ reason: '', amount: '' });
  const [signLease, setSignLease] = useState<number | null>(null);
  const [signError, setSignError] = useState<string | null>(null);
  const [invite, setInvite] = useState({ listingId: '', name: '', phone: '', rent_amount: '', deposit_amount: '', room_id: '' });
  const [error, setError] = useState<string | null>(null);
  const [dueForm, setDueForm] = useState({ period_month: '', amount: '', due_date: '' });
  const [downloadingReceiptId, setDownloadingReceiptId] = useState<number | null>(null);

  const { data: leases, isLoading } = useQuery({ queryKey: ['pm-leases'], queryFn: pmLeasesApi.list });
  const { data: listings } = useQuery({ queryKey: ['pm-listings'], queryFn: () => listingsApi.mine() });
  const { data: payments } = useQuery({
    queryKey: ['lease-payments', expandedLease],
    queryFn: () => pmLeasesApi.payments(expandedLease!),
    enabled: expandedLease !== null,
  });

  const selectedListing = listings?.find((l) => String(l.id) === invite.listingId);
  const roomTracked = selectedListing?.type === 'building' || selectedListing?.type === 'pg';
  const { data: inviteListingRooms } = useQuery({
    queryKey: ['rooms', invite.listingId],
    queryFn: () => roomsApi.list(Number(invite.listingId)),
    enabled: !!invite.listingId && roomTracked,
  });
  const availableRooms = inviteListingRooms?.filter((r) => r.is_available) ?? [];

  async function handleDownloadReceipt(paymentId: number) {
    setDownloadingReceiptId(paymentId);
    setError(null);
    try {
      await rentReceiptApi.download(paymentId);
    } catch {
      setError('Could not download the receipt. Try again.');
    } finally {
      setDownloadingReceiptId(null);
    }
  }

  const inviteTenant = useMutation({
    mutationFn: () =>
      listingTenantsApi.invite(Number(invite.listingId), {
        name: invite.name,
        phone: invite.phone,
        rent_amount: invite.rent_amount ? Number(invite.rent_amount) : undefined,
        deposit_amount: invite.deposit_amount ? Number(invite.deposit_amount) : undefined,
        room_id: invite.room_id ? Number(invite.room_id) : undefined,
      }),
    onSuccess: () => {
      setShowInvite(false);
      setInvite({ listingId: '', name: '', phone: '', rent_amount: '', deposit_amount: '', room_id: '' });
      queryClient.invalidateQueries({ queryKey: ['pm-leases'] });
      queryClient.invalidateQueries({ queryKey: ['rooms', invite.listingId] });
      queryClient.invalidateQueries({ queryKey: ['pm-listings'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const markPaid = useMutation({
    mutationFn: (paymentId: number) => pmLeasesApi.markPaid(paymentId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['lease-payments', expandedLease] }),
  });

  const addDue = useMutation({
    mutationFn: (leaseId: number) =>
      pmLeasesApi.addPayment(leaseId, {
        amount: Number(dueForm.amount),
        period_month: dueForm.period_month,
        due_date: dueForm.due_date || undefined,
      }),
    onSuccess: () => {
      setDueForm({ period_month: '', amount: '', due_date: '' });
      queryClient.invalidateQueries({ queryKey: ['lease-payments', expandedLease] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Could not add the rent due entry.'),
  });

  const terminate = useMutation({
    mutationFn: (id: number) => pmLeasesApi.updateStatus(id, 'terminated'),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['pm-leases'] }),
  });

  const renew = useMutation({
    mutationFn: (id: number) =>
      pmLeasesApi.renew(id, {
        rent_amount: renewForm.rent_amount ? Number(renewForm.rent_amount) : undefined,
        deposit_amount: renewForm.deposit_amount ? Number(renewForm.deposit_amount) : undefined,
      }),
    onSuccess: () => {
      setRenewLease(null);
      setRenewForm({ rent_amount: '', deposit_amount: '' });
      queryClient.invalidateQueries({ queryKey: ['pm-leases'] });
    },
  });

  const addDeduction = useMutation({
    mutationFn: (id: number) => pmLeasesApi.addDepositDeduction(id, { reason: deductionForm.reason, amount: Number(deductionForm.amount) }),
    onSuccess: () => {
      setDeductionForm({ reason: '', amount: '' });
      queryClient.invalidateQueries({ queryKey: ['pm-leases'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Could not record the deduction.'),
  });

  const refundDeposit = useMutation({
    mutationFn: (id: number) => pmLeasesApi.refundDeposit(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['pm-leases'] }),
  });

  const sign = useMutation({
    mutationFn: ({ id, signedName }: { id: number; signedName: string }) => pmLeasesApi.sign(id, signedName),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['pm-leases'] }),
    onError: (err) => setSignError(err instanceof ApiException ? err.message : 'Could not record your signature.'),
  });

  return (
    <div>
      <div className="mb-4 flex items-center justify-between">
        <h2 className="text-lg font-bold text-brand-ink">Tenants</h2>
        <button
          onClick={() => setShowInvite((s) => !s)}
          className="rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white hover:bg-brand-amber-dark"
        >
          {showInvite ? 'Cancel' : '+ Onboard a walk-in tenant'}
        </button>
      </div>

      {showInvite && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setError(null);
            inviteTenant.mutate();
          }}
          className="mb-6 grid grid-cols-1 gap-3 rounded-2xl border border-brand-hairline bg-brand-surface p-5 sm:grid-cols-2"
        >
          <p className="text-xs text-brand-muted sm:col-span-2">
            For a tenant who didn't apply through the app. If they applied, approve their application
            from the Applications tab instead — that creates the lease automatically, tied to their
            own account.
          </p>
          {error && <p className="rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger sm:col-span-2">{error}</p>}
          <select
            required
            value={invite.listingId}
            onChange={(e) => setInvite((f) => ({ ...f, listingId: e.target.value, room_id: '' }))}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm sm:col-span-2"
          >
            <option value="">Select listing</option>
            {listings?.map((l) => (
              <option key={l.id} value={l.id}>
                {l.title}
              </option>
            ))}
          </select>
          {roomTracked && (
            <div className="sm:col-span-2">
              <select
                required
                value={invite.room_id}
                onChange={(e) => setInvite((f) => ({ ...f, room_id: e.target.value }))}
                className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
              >
                <option value="">Select an available room</option>
                {availableRooms.map((r) => (
                  <option key={r.id} value={r.id}>
                    {r.name} — {formatRupees(r.rent)}/month
                  </option>
                ))}
              </select>
              {availableRooms.length === 0 && (
                <p className="mt-1 text-xs text-brand-danger">No rooms are available on this listing right now.</p>
              )}
            </div>
          )}
          <input
            required
            placeholder="Tenant name"
            value={invite.name}
            onChange={(e) => setInvite((f) => ({ ...f, name: e.target.value }))}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <input
            required
            placeholder="Phone number"
            value={invite.phone}
            onChange={(e) => setInvite((f) => ({ ...f, phone: e.target.value }))}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <input
            type="number"
            placeholder="Rent amount (defaults to listing rent)"
            value={invite.rent_amount}
            onChange={(e) => setInvite((f) => ({ ...f, rent_amount: e.target.value }))}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <input
            type="number"
            placeholder="Deposit amount"
            value={invite.deposit_amount}
            onChange={(e) => setInvite((f) => ({ ...f, deposit_amount: e.target.value }))}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <button
            disabled={inviteTenant.isPending}
            className="rounded-lg bg-brand-charcoal py-2.5 text-sm font-bold text-white disabled:opacity-50 sm:col-span-2"
          >
            Create lease
          </button>
        </form>
      )}

      {isLoading && <p className="text-brand-muted">Loading…</p>}
      <div className="space-y-3">
        {leases?.map((lease) => (
          <div key={lease.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex items-center justify-between">
              <div>
                <p className="font-semibold text-brand-ink">
                  {lease.tenant_name} {lease.tenant_id && <span className="font-normal text-brand-muted">(#{lease.tenant_id})</span>}
                </p>
                <p className="text-sm text-brand-muted">
                  {lease.listing_title}
                  {lease.room_name ? ` · ${lease.room_name}` : ''} · {formatRupees(lease.rent_amount)}/month ·{' '}
                  {lease.tenant_phone}
                </p>
                {lease.renewal_requested_at && lease.status === 'active' && (
                  <p className="mt-1 text-xs font-semibold text-brand-amber-dark">Renewal requested</p>
                )}
              </div>
              <div className="flex items-center gap-2">
                <span
                  className={`rounded-full px-3 py-1 text-xs font-bold capitalize ${
                    lease.status === 'active' ? 'bg-brand-success/10 text-brand-success' : 'bg-brand-canvas text-brand-muted'
                  }`}
                >
                  {lease.status}
                </span>
                <button
                  onClick={() => setExpandedLease(expandedLease === lease.id ? null : lease.id)}
                  className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas"
                >
                  {expandedLease === lease.id ? 'Hide ledger' : 'View ledger'}
                </button>
                <button
                  onClick={() => setDocsLease(docsLease === lease.id ? null : lease.id)}
                  className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas"
                >
                  Documents
                </button>
                <button
                  onClick={() => setDepositLease(depositLease === lease.id ? null : lease.id)}
                  className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm hover:bg-brand-canvas"
                >
                  Deposit
                </button>
                <button
                  onClick={() => {
                    setSignError(null);
                    setSignLease(signLease === lease.id ? null : lease.id);
                  }}
                  className={`rounded-lg border px-3 py-1.5 text-sm ${
                    lease.pm_signed && lease.tenant_signed
                      ? 'border-brand-success/30 text-brand-success hover:bg-brand-success/5'
                      : 'border-brand-hairline hover:bg-brand-canvas'
                  }`}
                >
                  {lease.pm_signed && lease.tenant_signed ? '✓ Signed' : 'Sign lease'}
                </button>
                {lease.status === 'active' && (
                  <button
                    onClick={() => {
                      setRenewLease(renewLease === lease.id ? null : lease.id);
                      setRenewForm({ rent_amount: String(lease.rent_amount), deposit_amount: String(lease.deposit_amount ?? '') });
                    }}
                    className="rounded-lg bg-brand-amber px-3 py-1.5 text-sm font-bold text-white"
                  >
                    Renew
                  </button>
                )}
                {lease.status === 'active' && (
                  <button
                    onClick={() => terminate.mutate(lease.id)}
                    className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm text-brand-danger hover:bg-brand-danger/5"
                  >
                    Terminate
                  </button>
                )}
              </div>
            </div>

            {expandedLease === lease.id && (
              <div className="mt-3 space-y-1.5 border-t border-brand-hairline pt-3">
                {payments?.length === 0 && <p className="text-sm text-brand-muted">No payments recorded.</p>}
                {payments?.map((p) => (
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
                      <div className="flex items-center gap-2">
                        <span className="rounded-full bg-brand-success/10 px-2 py-0.5 text-xs font-bold text-brand-success">paid</span>
                        <button
                          onClick={() => handleDownloadReceipt(p.id)}
                          disabled={downloadingReceiptId === p.id}
                          className="text-xs font-semibold text-brand-amber-dark hover:underline disabled:opacity-50"
                        >
                          {downloadingReceiptId === p.id ? 'Downloading…' : 'Receipt'}
                        </button>
                      </div>
                    ) : (
                      <div className="flex items-center gap-2">
                        {p.status === 'overdue' && (
                          <span className="rounded-full bg-brand-danger/10 px-2 py-0.5 text-xs font-bold text-brand-danger">overdue</span>
                        )}
                        <button
                          onClick={() => markPaid.mutate(p.id)}
                          className="rounded-full bg-brand-amber-soft px-2 py-0.5 text-xs font-bold text-brand-amber-dark"
                        >
                          Mark paid
                        </button>
                      </div>
                    )}
                  </div>
                ))}

                <form
                  onSubmit={(e) => {
                    e.preventDefault();
                    setError(null);
                    addDue.mutate(lease.id);
                  }}
                  className="flex flex-wrap items-end gap-2 border-t border-brand-hairline pt-2"
                >
                  <label className="block">
                    <span className="mb-1 block text-xs text-brand-muted">Month</span>
                    <input
                      required
                      type="month"
                      value={dueForm.period_month}
                      onChange={(e) => setDueForm((f) => ({ ...f, period_month: e.target.value }))}
                      className="rounded-lg border border-brand-hairline px-2 py-1.5 text-sm"
                    />
                  </label>
                  <label className="block">
                    <span className="mb-1 block text-xs text-brand-muted">Amount (₹)</span>
                    <input
                      required
                      type="number"
                      placeholder={String(lease.rent_amount)}
                      value={dueForm.amount}
                      onChange={(e) => setDueForm((f) => ({ ...f, amount: e.target.value }))}
                      className="w-28 rounded-lg border border-brand-hairline px-2 py-1.5 text-sm"
                    />
                  </label>
                  <label className="block">
                    <span className="mb-1 block text-xs text-brand-muted">Due date (optional)</span>
                    <input
                      type="date"
                      value={dueForm.due_date}
                      onChange={(e) => setDueForm((f) => ({ ...f, due_date: e.target.value }))}
                      className="rounded-lg border border-brand-hairline px-2 py-1.5 text-sm"
                    />
                  </label>
                  <button
                    disabled={addDue.isPending}
                    className="rounded-lg bg-brand-charcoal px-3 py-1.5 text-sm font-bold text-white disabled:opacity-50"
                  >
                    Add rent due
                  </button>
                </form>
              </div>
            )}

            {docsLease === lease.id && (
              <div className="mt-3 border-t border-brand-hairline pt-3">
                <DocumentList kind="lease" id={lease.id} />
              </div>
            )}

            {depositLease === lease.id && (
              <div className="mt-3 border-t border-brand-hairline pt-3">
                <div className="mb-2 flex items-center justify-between">
                  <p className="text-sm text-brand-charcoal-soft">
                    Deposit: {formatRupees(lease.deposit_amount ?? 0)} ·{' '}
                    <span
                      className={`font-semibold capitalize ${
                        lease.deposit_status === 'refunded'
                          ? 'text-brand-success'
                          : lease.deposit_status === 'partially_deducted'
                            ? 'text-brand-amber-dark'
                            : 'text-brand-muted'
                      }`}
                    >
                      {lease.deposit_status.replaceAll('_', ' ')}
                    </span>
                  </p>
                  {lease.deposit_status !== 'refunded' && (
                    <button
                      onClick={() => refundDeposit.mutate(lease.id)}
                      disabled={refundDeposit.isPending}
                      className="rounded-lg bg-brand-success/10 px-3 py-1.5 text-sm font-bold text-brand-success disabled:opacity-50"
                    >
                      Mark fully refunded
                    </button>
                  )}
                </div>

                {lease.deposit_deductions.length > 0 && (
                  <ul className="mb-2 space-y-1">
                    {lease.deposit_deductions.map((d, i) => (
                      <li key={i} className="flex items-center justify-between text-sm">
                        <span className="text-brand-charcoal-soft">{d.reason}</span>
                        <span className="font-semibold text-brand-danger">-{formatRupees(d.amount)}</span>
                      </li>
                    ))}
                  </ul>
                )}

                {lease.deposit_status !== 'refunded' && (
                  <form
                    onSubmit={(e) => {
                      e.preventDefault();
                      setError(null);
                      addDeduction.mutate(lease.id);
                    }}
                    className="flex flex-wrap gap-2"
                  >
                    <input
                      required
                      placeholder="Reason (e.g. wall damage)"
                      value={deductionForm.reason}
                      onChange={(e) => setDeductionForm((f) => ({ ...f, reason: e.target.value }))}
                      className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                    />
                    <input
                      required
                      type="number"
                      placeholder="Amount (₹)"
                      value={deductionForm.amount}
                      onChange={(e) => setDeductionForm((f) => ({ ...f, amount: e.target.value }))}
                      className="w-32 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                    />
                    <button
                      disabled={addDeduction.isPending}
                      className="rounded-lg bg-brand-charcoal px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                    >
                      Add deduction
                    </button>
                  </form>
                )}
              </div>
            )}

            {signLease === lease.id && (
              <div className="mt-3 border-t border-brand-hairline pt-3">
                <LeaseSignaturePanel
                  pmSigned={lease.pm_signed}
                  tenantSigned={lease.tenant_signed}
                  mySigned={lease.signatures.some((s) => s.user_id === user?.id)}
                  onSign={(signedName) => {
                    setSignError(null);
                    sign.mutate({ id: lease.id, signedName });
                  }}
                  isPending={sign.isPending}
                  error={signError}
                />
              </div>
            )}

            {renewLease === lease.id && (
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  renew.mutate(lease.id);
                }}
                className="mt-3 grid grid-cols-1 gap-2 border-t border-brand-hairline pt-3 sm:grid-cols-3"
              >
                <p className="text-xs text-brand-muted sm:col-span-3">
                  Ends this lease and starts a new one today. Adjust rent/deposit if revising.
                </p>
                <input
                  type="number"
                  placeholder="New rent (₹/month)"
                  value={renewForm.rent_amount}
                  onChange={(e) => setRenewForm((f) => ({ ...f, rent_amount: e.target.value }))}
                  className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                />
                <input
                  type="number"
                  placeholder="New deposit (₹)"
                  value={renewForm.deposit_amount}
                  onChange={(e) => setRenewForm((f) => ({ ...f, deposit_amount: e.target.value }))}
                  className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
                />
                <button
                  disabled={renew.isPending}
                  className="rounded-lg bg-brand-charcoal py-2 text-sm font-bold text-white disabled:opacity-50"
                >
                  Confirm renewal
                </button>
              </form>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
