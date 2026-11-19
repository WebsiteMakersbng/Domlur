import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { meApi } from '@/api/me';
import { useAuth } from '@/auth/AuthContext';

const NOTIFICATION_TYPES: { key: string; label: string }[] = [
  { key: 'application_status', label: 'Application updates' },
  { key: 'lease', label: 'Lease updates' },
  { key: 'visit', label: 'Visit requests and confirmations' },
  { key: 'maintenance', label: 'Maintenance updates' },
  { key: 'announcement', label: 'Announcements from my PM' },
  { key: 'kyc', label: 'KYC updates' },
];

export function Profile() {
  const { user: authUser } = useAuth();
  const queryClient = useQueryClient();
  const { data: user } = useQuery({ queryKey: ['me'], queryFn: meApi.show, initialData: authUser ?? undefined });
  const [name, setName] = useState(user?.name ?? '');
  const [email, setEmail] = useState(user?.email ?? '');
  const [saved, setSaved] = useState(false);
  const [prefsSaved, setPrefsSaved] = useState(false);

  const update = useMutation({
    mutationFn: () => meApi.update({ name, email: email || null }),
    onSuccess: () => {
      setSaved(true);
      queryClient.invalidateQueries({ queryKey: ['me'] });
    },
  });

  const updatePrefs = useMutation({
    mutationFn: (preferences: Record<string, boolean>) => meApi.updateNotificationPreferences(preferences),
    onSuccess: () => {
      setPrefsSaved(true);
      queryClient.invalidateQueries({ queryKey: ['me'] });
    },
  });

  function togglePreference(key: string) {
    setPrefsSaved(false);
    const current = user?.notification_preferences ?? {};
    const isOn = current[key] ?? true;
    updatePrefs.mutate({ ...current, [key]: !isOn });
  }

  if (!user) return null;

  return (
    <div className="mx-auto max-w-md px-4 py-8">
      <h1 className="mb-1 text-2xl font-extrabold text-brand-ink">My profile</h1>
      <p className="mb-6 text-sm text-brand-muted">Account #{user.id}</p>

      <div className="mb-6 rounded-xl border border-brand-hairline bg-brand-surface p-4">
        <p className="text-sm text-brand-muted">Phone</p>
        <p className="font-semibold text-brand-ink">{user.phone ?? 'Not linked'}</p>
        <p className="mt-2 text-sm text-brand-muted">Roles</p>
        <p className="font-semibold capitalize text-brand-ink">{user.roles.join(', ').replaceAll('_', ' ')}</p>
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setSaved(false);
          update.mutate();
        }}
        className="space-y-3"
      >
        <label className="block">
          <span className="mb-1 block text-sm font-semibold text-brand-charcoal-soft">Name</span>
          <input
            value={name}
            onChange={(e) => setName(e.target.value)}
            className="w-full rounded-lg border border-brand-hairline px-3 py-2"
          />
        </label>
        <label className="block">
          <span className="mb-1 block text-sm font-semibold text-brand-charcoal-soft">Email</span>
          <input
            type="email"
            value={email ?? ''}
            onChange={(e) => setEmail(e.target.value)}
            className="w-full rounded-lg border border-brand-hairline px-3 py-2"
          />
        </label>
        <button
          disabled={update.isPending}
          className="rounded-xl bg-brand-amber px-6 py-2.5 font-bold text-white hover:bg-brand-amber-dark disabled:opacity-50"
        >
          Save changes
        </button>
        {saved && <p className="text-sm text-brand-success">Saved.</p>}
      </form>

      <div className="mt-8 rounded-xl border border-brand-hairline bg-brand-surface p-4">
        <h2 className="mb-3 font-bold text-brand-ink">Notifications</h2>
        <div className="space-y-2">
          {NOTIFICATION_TYPES.map((t) => {
            const isOn = user.notification_preferences?.[t.key] ?? true;
            return (
              <label key={t.key} className="flex items-center justify-between text-sm text-brand-charcoal-soft">
                {t.label}
                <input
                  type="checkbox"
                  checked={isOn}
                  onChange={() => togglePreference(t.key)}
                  className="accent-brand-amber"
                />
              </label>
            );
          })}
        </div>
        {prefsSaved && <p className="mt-2 text-sm text-brand-success">Saved.</p>}
      </div>
    </div>
  );
}
