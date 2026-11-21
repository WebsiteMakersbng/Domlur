import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { techniciansApi } from '@/api/technicians';
import { ApiException } from '@/api/client';
import { PasswordInput } from '@/components/PasswordInput';

const TYPE_LABELS: Record<string, string> = {
  plumber: 'Plumber',
  electrician: 'Electrician',
  carpenter: 'Carpenter',
  appliance_repair: 'Appliance repair',
  painter: 'Painter',
  pest_control: 'Pest control',
  cleaning: 'Cleaning',
  hvac: 'HVAC',
  general_maintenance: 'General maintenance',
  other: 'Other',
};

const EMPTY_FORM = { name: '', phone: '', email: '', password: '', password_confirmation: '', type: 'general_maintenance' };

export function PmTechnicians() {
  const queryClient = useQueryClient();
  const [form, setForm] = useState(EMPTY_FORM);
  const [error, setError] = useState<string | null>(null);

  const { data, isLoading } = useQuery({ queryKey: ['technicians'], queryFn: techniciansApi.list });
  const { data: types } = useQuery({ queryKey: ['technician-types'], queryFn: techniciansApi.types });

  const create = useMutation({
    mutationFn: () => techniciansApi.create(form),
    onSuccess: () => {
      setForm(EMPTY_FORM);
      queryClient.invalidateQueries({ queryKey: ['technicians'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const toggleStatus = useMutation({
    mutationFn: ({ id, status }: { id: number; status: 'active' | 'disabled' }) => techniciansApi.updateStatus(id, status),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['technicians'] }),
  });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Technicians</h2>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError(null);
          create.mutate();
        }}
        className="mb-6 rounded-2xl border border-brand-hairline bg-brand-surface p-5"
      >
        <p className="mb-3 text-sm text-brand-muted">
          Creates a real login for them — they'll sign in with this email and password directly.
        </p>
        {error && <p className="mb-3 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
        <div className="flex flex-wrap gap-2">
          <input
            required
            placeholder="Technician name"
            value={form.name}
            onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
            className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <input
            required
            placeholder="Phone number"
            value={form.phone}
            onChange={(e) => setForm((f) => ({ ...f, phone: e.target.value }))}
            className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <select
            required
            value={form.type}
            onChange={(e) => setForm((f) => ({ ...f, type: e.target.value }))}
            className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          >
            {(types ?? Object.keys(TYPE_LABELS)).map((t) => (
              <option key={t} value={t}>
                {TYPE_LABELS[t] ?? t}
              </option>
            ))}
          </select>
        </div>
        <div className="mt-2 flex flex-wrap gap-2">
          <input
            required
            type="email"
            placeholder="Email address"
            value={form.email}
            onChange={(e) => setForm((f) => ({ ...f, email: e.target.value }))}
            className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <PasswordInput
            required
           
            placeholder="Password (min 8, mixed case + number)"
            value={form.password}
            onChange={(e) => setForm((f) => ({ ...f, password: e.target.value }))}
            className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
          <PasswordInput
            required
           
            placeholder="Confirm password"
            value={form.password_confirmation}
            onChange={(e) => setForm((f) => ({ ...f, password_confirmation: e.target.value }))}
            className="flex-1 rounded-lg border border-brand-hairline px-3 py-2 text-sm"
          />
        </div>
        <button
          disabled={create.isPending}
          className="mt-3 rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
        >
          Add technician
        </button>
      </form>

      {isLoading && <p className="text-brand-muted">Loading…</p>}
      <div className="space-y-2">
        {data?.map((t) => (
          <div key={t.id} className="flex items-center justify-between rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div>
              <p className="font-semibold text-brand-ink">
                {t.name} <span className="font-normal text-brand-muted">(#{t.id})</span>
              </p>
              <p className="text-sm text-brand-muted">
                {t.phone}
                {t.type && ` · ${TYPE_LABELS[t.type] ?? t.type}`}
              </p>
              <p className="mt-1 text-xs text-brand-muted">
                {t.jobs_completed_count} job{t.jobs_completed_count === 1 ? '' : 's'} completed
                {t.average_rating !== null && <> · {t.average_rating.toFixed(1)} ★ avg rating</>}
              </p>
            </div>
            <button
              onClick={() => toggleStatus.mutate({ id: t.id, status: t.status === 'active' ? 'disabled' : 'active' })}
              className={`rounded-full px-3 py-1 text-xs font-bold ${
                t.status === 'active' ? 'bg-brand-success/10 text-brand-success' : 'bg-brand-canvas text-brand-muted'
              }`}
            >
              {t.status}
            </button>
          </div>
        ))}
      </div>
    </div>
  );
}
