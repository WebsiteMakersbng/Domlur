import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { tenantProfileApi, type Lease, type TenantProfile } from '@/api/leases';
import { ApiException } from '@/api/client';

function ChecklistRow({ done, label, children }: { done: boolean; label: string; children?: React.ReactNode }) {
  return (
    <div className="border-b border-brand-hairline py-3 last:border-0">
      <div className="flex items-center gap-2">
        <span className={done ? 'text-brand-success' : 'text-brand-muted'}>{done ? '✓' : '○'}</span>
        <span className={`text-sm font-semibold ${done ? 'text-brand-muted line-through' : 'text-brand-ink'}`}>{label}</span>
      </div>
      {!done && children && <div className="mt-2 pl-6">{children}</div>}
    </div>
  );
}

export function OnboardingChecklist({ activeLease, profile }: { activeLease: Lease; profile: TenantProfile | undefined }) {
  const queryClient = useQueryClient();
  const [occupation, setOccupation] = useState('');
  const [emergencyContact, setEmergencyContact] = useState('');
  const [error, setError] = useState<string | null>(null);

  const profileDone = Boolean(profile?.occupation && profile?.emergency_contact);
  const kycDone = profile?.kyc_status === 'verified';
  const signDone = activeLease.tenant_signed;

  const saveProfile = useMutation({
    mutationFn: () => {
      const form = new FormData();
      form.append('occupation', occupation);
      form.append('emergency_contact', emergencyContact);
      return tenantProfileApi.update(form);
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['tenant-profile'] }),
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Could not save your details.'),
  });

  if (profileDone && kycDone && signDone) return null;

  return (
    <section className="mb-6 rounded-2xl border border-brand-hairline bg-brand-surface p-5">
      <h2 className="mb-1 font-bold text-brand-ink">Complete your onboarding</h2>
      <p className="mb-3 text-sm text-brand-muted">A few things left before you're fully set up.</p>

      <ChecklistRow done={profileDone} label="Add your profile details">
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setError(null);
            saveProfile.mutate();
          }}
          className="flex flex-wrap gap-2"
        >
          {error && <p className="w-full rounded-lg bg-brand-danger/10 p-2 text-xs text-brand-danger">{error}</p>}
          <input
            required
            placeholder="Occupation"
            value={occupation}
            onChange={(e) => setOccupation(e.target.value)}
            className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <input
            required
            placeholder="Emergency contact (name & phone)"
            value={emergencyContact}
            onChange={(e) => setEmergencyContact(e.target.value)}
            className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <button
            disabled={saveProfile.isPending}
            className="rounded-lg bg-brand-charcoal px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
          >
            Save
          </button>
        </form>
      </ChecklistRow>

      <ChecklistRow done={kycDone} label="Verify your KYC">
        <a href="#kyc-section" className="text-sm font-semibold text-brand-amber-dark hover:underline">
          Upload your Aadhar card below →
        </a>
      </ChecklistRow>

      <ChecklistRow done={signDone} label="Sign your lease">
        <a href="#lease-signature" className="text-sm font-semibold text-brand-amber-dark hover:underline">
          Sign it above →
        </a>
      </ChecklistRow>
    </section>
  );
}
