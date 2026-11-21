import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { authApi } from '@/api/auth';
import { ApiException } from '@/api/client';
import { PasswordInput } from '@/components/PasswordInput';

export function ResetPassword() {
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const token = searchParams.get('token') ?? '';
  const email = searchParams.get('email') ?? '';

  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);

  if (!token || !email) {
    return (
      <div className="mx-auto max-w-md px-4 py-16 text-center">
        <h1 className="text-xl font-bold text-brand-ink">This link isn't valid</h1>
        <p className="mt-2 text-brand-muted">Request a new password reset link from the login page.</p>
      </div>
    );
  }

  if (done) {
    return (
      <div className="mx-auto max-w-md px-4 py-16 text-center">
        <h1 className="text-xl font-bold text-brand-ink">Password updated</h1>
        <p className="mt-2 text-brand-muted">You can log in with your new password now.</p>
        <button
          onClick={() => navigate('/login')}
          className="mt-4 rounded-xl bg-brand-amber px-6 py-2.5 font-bold text-white hover:bg-brand-amber-dark"
        >
          Log in
        </button>
      </div>
    );
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      await authApi.resetPassword(token, email, password, passwordConfirmation);
      setDone(true);
    } catch (err) {
      setError(err instanceof ApiException ? err.message : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="mx-auto max-w-md px-4 py-16">
      <h1 className="text-center text-2xl font-extrabold text-brand-ink">Set a new password</h1>
      <p className="mt-2 text-center text-brand-muted">for {email}</p>

      {error && <p className="mt-4 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}

      <form onSubmit={handleSubmit} className="mt-8 space-y-3">
        <PasswordInput
          required
         
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          placeholder="New password (min. 8 characters)"
          className="w-full rounded-lg border border-brand-hairline px-4 py-3"
        />
        <PasswordInput
          required
         
          value={passwordConfirmation}
          onChange={(e) => setPasswordConfirmation(e.target.value)}
          placeholder="Confirm new password"
          className="w-full rounded-lg border border-brand-hairline px-4 py-3"
        />
        <button
          disabled={busy}
          className="w-full rounded-xl bg-brand-amber py-3 font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50"
        >
          Update password
        </button>
      </form>
    </div>
  );
}
