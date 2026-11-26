import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { authApi } from '@/api/auth';
import { ApiException } from '@/api/client';
import { PasswordInput } from '@/components/PasswordInput';
import { firstFieldError } from '@/lib/apiErrors';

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
        <Link to="/login" className="mt-4 inline-block font-semibold text-brand-navy hover:underline">Go to log in</Link>
      </div>
    );
  }

  if (done) {
    return (
      <div className="mx-auto max-w-md px-4 py-16 text-center">
        <h1 className="text-xl font-bold text-brand-ink">Password updated</h1>
        <p className="mt-2 text-brand-muted">You can log in with your new password now. For your safety, every device that was signed in has been signed out.</p>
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
    if (password !== passwordConfirmation) {
      setError('The two passwords do not match.');
      return;
    }
    setBusy(true);
    try {
      await authApi.resetPassword(token, email, password, passwordConfirmation);
      setDone(true);
    } catch (err) {
      setError(err instanceof ApiException ? (firstFieldError(err) ?? err.message) : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="mx-auto max-w-md px-4 py-16">
      <h1 className="text-center text-2xl font-extrabold text-brand-ink">Set a new password</h1>
      <p className="mt-2 text-center text-brand-muted">for {email}</p>

      {error && (
        <p role="alert" className="mt-4 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">
          {error}
          {error.includes('invalid or has expired') && <> <Link to="/login" className="font-semibold underline">Request a new link</Link>.</>}
        </p>
      )}

      <form onSubmit={handleSubmit} className="mt-8 space-y-3">
        <PasswordInput
          required
          minLength={8}
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          aria-label="New password"
          autoComplete="new-password"
          placeholder="New password (min. 8 characters)"
          className="w-full rounded-lg border border-brand-hairline px-4 py-3"
        />
        <p className="text-xs text-brand-muted">At least 8 characters, with uppercase, lowercase, and a number.</p>
        <PasswordInput
          required
          value={passwordConfirmation}
          onChange={(e) => setPasswordConfirmation(e.target.value)}
          aria-label="Confirm new password"
          autoComplete="new-password"
          placeholder="Confirm new password"
          className="w-full rounded-lg border border-brand-hairline px-4 py-3"
        />
        <button
          disabled={busy}
          className="w-full rounded-xl bg-brand-amber py-3 font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50"
        >
          {busy ? 'Updating…' : 'Update password'}
        </button>
      </form>
    </div>
  );
}
