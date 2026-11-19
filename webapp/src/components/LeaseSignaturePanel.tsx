import { useState } from 'react';

export function LeaseSignaturePanel({
  pmSigned,
  tenantSigned,
  mySigned,
  onSign,
  isPending,
  error,
  disabledReason,
}: {
  pmSigned: boolean;
  tenantSigned: boolean;
  mySigned: boolean;
  onSign: (signedName: string) => void;
  isPending: boolean;
  error?: string | null;
  /** When set, signing is blocked (e.g. KYC not yet verified) and this explains why instead of showing the form. */
  disabledReason?: string | null;
}) {
  const [signedName, setSignedName] = useState('');
  const [agree, setAgree] = useState(false);

  return (
    <div className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
      <h4 className="mb-2 text-sm font-bold text-brand-ink">Lease signatures</h4>
      <div className="mb-3 flex gap-4 text-sm">
        <span className={pmSigned ? 'text-brand-success' : 'text-brand-muted'}>{pmSigned ? '✓' : '○'} Property manager</span>
        <span className={tenantSigned ? 'text-brand-success' : 'text-brand-muted'}>{tenantSigned ? '✓' : '○'} Tenant</span>
      </div>

      {mySigned ? (
        <p className="text-sm text-brand-success">You've signed this lease.</p>
      ) : disabledReason ? (
        <p className="text-sm text-brand-muted">{disabledReason}</p>
      ) : (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            onSign(signedName);
          }}
          className="space-y-2"
        >
          {error && <p className="rounded-lg bg-brand-danger/10 p-2 text-xs text-brand-danger">{error}</p>}
          <input
            required
            placeholder="Type your full legal name"
            value={signedName}
            onChange={(e) => setSignedName(e.target.value)}
            className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <label className="flex items-center gap-2 text-xs text-brand-charcoal-soft">
            <input required type="checkbox" checked={agree} onChange={(e) => setAgree(e.target.checked)} />
            I agree that typing my name above constitutes my signature on this lease.
          </label>
          <button
            disabled={isPending || !agree}
            className="rounded-lg bg-brand-charcoal px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
          >
            Sign this lease
          </button>
        </form>
      )}
    </div>
  );
}
