import { useState } from 'react';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { authApi } from '@/api/auth';
import { useAuth } from '@/auth/AuthContext';
import { ApiException } from '@/api/client';
import { firstFieldError } from '@/lib/apiErrors';
import { BrandName } from '@/components/BrandName';
import { ROLES, type User } from '@/types/models';
import { PasswordInput } from '@/components/PasswordInput';

/**
 * Only kicks in when there's no specific page the user was trying to reach
 * (from === '/', the default) — a deep link always wins over this. Otherwise
 * everyone lands on the generic consumer homepage regardless of role. No
 * technician branch here — a technician is never authenticated through this
 * login at all; it has its own separate login/table/context (TechAuthContext).
 */
function homeFor(user: User): string {
  if (user.roles.includes(ROLES.SUPER_ADMIN) || user.roles.includes(ROLES.MODERATOR)) return '/admin/pm-applications';
  if (user.roles.includes(ROLES.PROPERTY_MANAGER)) return '/pm';
  if (user.roles.includes(ROLES.TENANT)) return '/tenant';
  return '/';
}

// Email + password only. Phone/OTP (MSG91) and Google sign-in are intentionally
// not offered for now — the API's /auth/register and /auth/login need no
// verification step, so signing up is just name + email + password.
type Step = 'login' | 'signup' | 'forgot-password' | 'forgot-sent';

const INPUT = 'w-full rounded-lg border border-brand-hairline px-4 py-3 focus:border-brand-navy focus:outline-none';
const PRIMARY = 'w-full rounded-xl bg-brand-amber py-3 font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50';

export function Login() {
  const { loginWithToken, isAuthenticated, user: authUser } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const from = (location.state as { from?: string } | null)?.from ?? '/';

  const [step, setStep] = useState<Step>('login');
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  function goTo(next: Step) {
    setError(null);
    setStep(next);
  }

  function finish(result: { token: string; user: User }) {
    loginWithToken(result.token, result.user);
    navigate(from === '/' ? homeFor(result.user) : from, { replace: true });
  }

  async function run(action: () => Promise<void>) {
    setError(null);
    setBusy(true);
    try {
      await action();
    } catch (err) {
      setError(err instanceof ApiException ? (firstFieldError(err) ?? err.message) : 'Something went wrong. Please try again.');
    } finally {
      setBusy(false);
    }
  }

  const handleLogin = (e: React.FormEvent) => {
    e.preventDefault();
    return run(async () => finish(await authApi.login(email, password)));
  };

  const handleSignup = (e: React.FormEvent) => {
    e.preventDefault();
    if (password !== passwordConfirmation) {
      setError('The two passwords do not match.');
      return;
    }
    return run(async () => finish(await authApi.register(name, email, password, passwordConfirmation)));
  };

  const handleForgot = (e: React.FormEvent) => {
    e.preventDefault();
    return run(async () => {
      await authApi.forgotPassword(email);
      setStep('forgot-sent');
    });
  };

  if (isAuthenticated) {
    // Same role-based landing as finish(): the auth state flips before finish()'s navigate() runs.
    return <Navigate to={from === '/' && authUser ? homeFor(authUser) : from} replace />;
  }

  const showTabs = step === 'login' || step === 'signup';

  return (
    <div className="mx-auto max-w-md px-4 py-16">
      <h1 className="text-center text-2xl font-extrabold text-brand-ink">
        {step === 'signup' ? 'Create your account on ' : 'Log in to '}
        <BrandName />
      </h1>
      <p className="mt-2 text-center text-brand-muted">Browsing is always free — sign in only when you're ready to act.</p>

      <div className="mt-8 rounded-2xl border border-brand-hairline bg-brand-surface p-6 shadow-sm">
        {showTabs && (
          <div className="mb-5 grid grid-cols-2 rounded-xl bg-brand-canvas p-1 text-sm font-semibold">
            {(['login', 'signup'] as const).map((s) => (
              <button
                key={s}
                type="button"
                onClick={() => goTo(s)}
                className={`rounded-lg py-2 transition ${
                  step === s ? 'bg-brand-surface text-brand-navy shadow-sm' : 'text-brand-muted hover:text-brand-charcoal'
                }`}
              >
                {s === 'login' ? 'Log in' : 'Create account'}
              </button>
            ))}
          </div>
        )}

        {error && <p role="alert" className="mb-4 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}

        {step === 'login' && (
          <form onSubmit={handleLogin} className="space-y-3">
            <input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} aria-label="Email address" autoComplete="email" placeholder="Email address" className={INPUT} />
            <PasswordInput required value={password} onChange={(e) => setPassword(e.target.value)} aria-label="Password" autoComplete="current-password" placeholder="Password" className={INPUT} />
            <button disabled={busy} className={PRIMARY}>
              {busy ? 'Logging in…' : 'Log in'}
            </button>
            <button type="button" onClick={() => goTo('forgot-password')} className="w-full text-center text-sm font-semibold text-brand-navy hover:underline">
              Forgot password?
            </button>
          </form>
        )}

        {step === 'signup' && (
          <form onSubmit={handleSignup} className="space-y-3">
            <input required value={name} onChange={(e) => setName(e.target.value)} aria-label="Full name" autoComplete="name" placeholder="Full name" className={INPUT} />
            <input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} aria-label="Email address" autoComplete="email" placeholder="Email address" className={INPUT} />
            <div>
              <PasswordInput
                required
               
                minLength={8}
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                aria-label="Password"
                autoComplete="new-password"
                placeholder="Password"
                className={INPUT}
              />
              <p className="mt-1 text-xs text-brand-muted">At least 8 characters, with uppercase, lowercase, and a number.</p>
            </div>
            <PasswordInput
              required
             
              value={passwordConfirmation}
              onChange={(e) => setPasswordConfirmation(e.target.value)}
              aria-label="Confirm password"
              autoComplete="new-password"
              placeholder="Confirm password"
              className={INPUT}
            />
            <button disabled={busy} className={PRIMARY}>
              {busy ? 'Creating account…' : 'Create account'}
            </button>
          </form>
        )}

        {step === 'forgot-password' && (
          <form onSubmit={handleForgot} className="space-y-3">
            <button type="button" onClick={() => goTo('login')} className="text-sm font-semibold text-brand-muted hover:text-brand-charcoal">
              &larr; Back
            </button>
            <p className="text-sm text-brand-charcoal-soft">We'll email you a link to reset your password.</p>
            <input required type="email" value={email} onChange={(e) => setEmail(e.target.value)} aria-label="Email address" autoComplete="email" placeholder="Email address" className={INPUT} />
            <button disabled={busy} className={PRIMARY}>
              {busy ? 'Sending…' : 'Send reset link'}
            </button>
          </form>
        )}

        {step === 'forgot-sent' && (
          <div className="text-center">
            <p className="text-brand-charcoal-soft">If an account exists for that email, a reset link is on its way.</p>
            <button onClick={() => goTo('login')} className="mt-4 font-semibold text-brand-navy hover:underline">
              Back to log in
            </button>
          </div>
        )}
      </div>
    </div>
  );
}
