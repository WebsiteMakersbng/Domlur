import { useState } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { techAuthApi } from '@/api/techAuth';
import { useTechAuth } from '@/auth/TechAuthContext';
import { ApiException } from '@/api/client';
import { BrandName } from '@/components/BrandName';
import { PasswordInput } from '@/components/PasswordInput';

/**
 * A technician account only ever gets a real email+password login
 * (PmTechnicians.tsx creates it that way) against its own table, via its own
 * /technician-auth/login endpoint — never touches users, roles, or the
 * consumer-facing /auth/login at all.
 */
export function TechLogin() {
  const { loginWithToken, isAuthenticated } = useTechAuth();
  const navigate = useNavigate();

  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  if (isAuthenticated) {
    return <Navigate to="/tech" replace />;
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      const result = await techAuthApi.login(email, password);
      loginWithToken(result.token, result.technician);
      navigate('/tech', { replace: true });
    } catch (err) {
      setError(err instanceof ApiException ? err.message : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-brand-canvas px-4">
      <div className="w-full max-w-sm">
        <h1 className="text-center text-2xl font-extrabold text-brand-ink">
          <BrandName /> <span className="text-brand-muted">Technician</span>
        </h1>
        <p className="mt-2 text-center text-sm text-brand-muted">Sign in with the email and password your property manager set up for you.</p>

        <form onSubmit={handleSubmit} className="mt-8 space-y-3 rounded-2xl border border-brand-hairline bg-brand-surface p-6">
          {error && <p className="rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
          <input
            required
            type="email"
            autoFocus
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="Email address"
            className="w-full rounded-lg border border-brand-hairline px-4 py-3 text-sm"
          />
          <PasswordInput
            required
           
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            placeholder="Password"
            className="w-full rounded-lg border border-brand-hairline px-4 py-3 text-sm"
          />
          <button
            disabled={busy}
            className="w-full rounded-xl bg-brand-amber py-3 font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50"
          >
            {busy ? 'Signing in…' : 'Log in'}
          </button>
        </form>
        <p className="mt-4 text-center text-xs text-brand-muted">
          Not a technician? <Link to="/login" className="font-semibold text-brand-amber-dark hover:underline">Go to the regular sign-in page</Link>.
        </p>
      </div>
    </div>
  );
}
