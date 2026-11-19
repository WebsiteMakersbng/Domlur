import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useMutation } from '@tanstack/react-query';
import { pmApplicationsApi } from '@/api/pmApplications';
import { useAuth } from '@/auth/AuthContext';
import { ApiException } from '@/api/client';
import { BrandName } from '@/components/BrandName';

export function BecomePm() {
  const { isAuthenticated } = useAuth();
  const navigate = useNavigate();
  const [businessName, setBusinessName] = useState('');
  const [businessDetails, setBusinessDetails] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [submitted, setSubmitted] = useState(false);

  const mutation = useMutation({
    mutationFn: () => pmApplicationsApi.submit(businessName || undefined, businessDetails || undefined),
    onSuccess: () => setSubmitted(true),
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  if (!isAuthenticated) {
    return (
      <div className="mx-auto max-w-md px-4 py-16 text-center">
        <h1 className="text-xl font-bold text-brand-ink">Log in first</h1>
        <p className="mt-2 text-brand-muted">You'll need an account before applying to list properties.</p>
        <button
          onClick={() => navigate('/login', { state: { from: '/become-pm' } })}
          className="mt-4 rounded-xl bg-brand-amber px-6 py-2.5 font-bold text-white hover:bg-brand-amber-dark"
        >
          Log in
        </button>
      </div>
    );
  }

  if (submitted) {
    return (
      <div className="mx-auto max-w-md px-4 py-16 text-center">
        <h1 className="text-xl font-bold text-brand-ink">Application submitted</h1>
        <p className="mt-2 text-brand-muted">Our team will review it and you'll be able to list properties once approved.</p>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-md px-4 py-16">
      <h1 className="text-2xl font-extrabold text-brand-ink">
        List your properties on <BrandName />
      </h1>
      <p className="mt-2 text-brand-muted">Tell us a little about your business — approval usually takes 1-2 days.</p>

      {error && <p className="mt-4 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}

      <form
        onSubmit={(e) => {
          e.preventDefault();
          mutation.mutate();
        }}
        className="mt-6 space-y-3"
      >
        <input
          value={businessName}
          onChange={(e) => setBusinessName(e.target.value)}
          placeholder="Business / broker name (optional)"
          className="w-full rounded-lg border border-brand-hairline px-4 py-3"
        />
        <textarea
          value={businessDetails}
          onChange={(e) => setBusinessDetails(e.target.value)}
          placeholder="A bit about the properties you manage (optional)"
          rows={4}
          className="w-full rounded-lg border border-brand-hairline px-4 py-3"
        />
        <button
          disabled={mutation.isPending}
          className="w-full rounded-xl bg-brand-amber py-3 font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50"
        >
          Submit application
        </button>
      </form>
    </div>
  );
}
