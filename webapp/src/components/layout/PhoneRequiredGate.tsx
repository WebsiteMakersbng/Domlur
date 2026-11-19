import { useState } from 'react';
import { authApi } from '@/api/auth';
import { useAuth } from '@/auth/AuthContext';
import { ApiException } from '@/api/client';
import { firstFieldError } from '@/lib/apiErrors';

/** Blocks the app for a Google-signed-in user until they add a phone number — Google OAuth never gives us one. */
export function PhoneRequiredGate() {
  const { refresh } = useAuth();
  const [phone, setPhone] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      await authApi.updatePhone(phone.replace(/\D/g, ''));
      await refresh();
    } catch (err) {
      setError(err instanceof ApiException ? (firstFieldError(err) ?? err.message) : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-brand-charcoal/60 px-4">
      <div className="w-full max-w-sm rounded-2xl bg-brand-surface p-6 shadow-xl">
        <h2 className="text-lg font-bold text-brand-ink">Add your mobile number</h2>
        <p className="mt-2 text-sm text-brand-muted">
          Google sign-in doesn't share a phone number with us — we need one so property managers and technicians can reach you.
        </p>
        <form onSubmit={handleSubmit} className="mt-4 space-y-3">
          {error && <p className="rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
          <input
            required
            autoFocus
            inputMode="numeric"
            value={phone}
            onChange={(e) => setPhone(e.target.value)}
            placeholder="10-digit mobile number"
            className="w-full rounded-lg border border-brand-hairline px-4 py-3"
          />
          <button
            disabled={busy || phone.replace(/\D/g, '').length !== 10}
            className="w-full rounded-xl bg-brand-amber py-3 font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50"
          >
            Continue
          </button>
        </form>
      </div>
    </div>
  );
}
