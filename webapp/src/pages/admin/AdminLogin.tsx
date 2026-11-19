import { useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { sendPhoneOtp, verifyPhoneOtp } from '@/lib/msg91';
import { authApi } from '@/api/auth';
import { useAuth } from '@/auth/AuthContext';
import { ApiException } from '@/api/client';
import { ROLES } from '@/types/models';

const inputCls = 'w-full rounded-lg border border-brand-hairline px-4 py-3';
const btnCls = 'w-full rounded-xl bg-brand-amber py-3 font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50';

/** Admin-panel-only phone OTP login (MSG91). Only existing super_admin/moderator numbers are accepted. */
export function AdminLogin() {
  const { loginWithToken, hasRole, isAuthenticated } = useAuth();
  const navigate = useNavigate();
  const [step, setStep] = useState<'phone' | 'otp'>('phone');
  const [phone, setPhone] = useState('');
  const [otp, setOtp] = useState('');
  const [reqId, setReqId] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  if (isAuthenticated && hasRole(ROLES.SUPER_ADMIN, ROLES.MODERATOR)) {
    return <Navigate to="/admin/pm-applications" replace />;
  }

  async function handleSend(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      const digits = phone.replace(/\D/g, '');
      setReqId(await sendPhoneOtp(digits.length === 10 ? `91${digits}` : digits));
      setStep('otp');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Could not send the code. Check the number and try again.');
    } finally {
      setBusy(false);
    }
  }

  async function handleVerify(e: React.FormEvent) {
    e.preventDefault();
    if (!reqId) return;
    setError(null);
    setBusy(true);
    try {
      const accessToken = await verifyPhoneOtp(otp, reqId);
      const result = await authApi.verifyAdminOtp(accessToken);
      loginWithToken(result.token, result.user);
      navigate('/admin/pm-applications', { replace: true });
    } catch (err) {
      setError(err instanceof ApiException ? err.message : err instanceof Error ? err.message : 'That code is incorrect or expired.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="mx-auto max-w-md px-4 py-16">
      <h1 className="text-center text-2xl font-extrabold text-brand-ink">Admin sign-in</h1>
      <p className="mt-2 text-center text-brand-muted">Enter your registered admin mobile number to receive an OTP.</p>
      <div className="mt-8">
        {error && <p className="mb-4 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
        {step === 'phone' ? (
          <form onSubmit={handleSend} className="space-y-3">
            <input required value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="10-digit mobile number" className={inputCls} />
            <button disabled={busy} className={btnCls}>Send OTP</button>
          </form>
        ) : (
          <form onSubmit={handleVerify} className="space-y-3">
            <input required value={otp} onChange={(e) => setOtp(e.target.value)} placeholder="Enter the code" className={inputCls} />
            <button disabled={busy} className={btnCls}>Verify &amp; sign in</button>
            <button type="button" onClick={() => { setError(null); setStep('phone'); }} className="w-full text-sm font-semibold text-brand-muted hover:underline">
              Change number
            </button>
          </form>
        )}
      </div>
    </div>
  );
}
