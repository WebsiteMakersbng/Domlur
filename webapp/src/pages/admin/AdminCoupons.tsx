import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '@/api/admin';
import { ApiException } from '@/api/client';

export function AdminCoupons() {
  const queryClient = useQueryClient();
  const [form, setForm] = useState({ code: '', type: 'percentage', value: '', usage_limit: '' });
  const [error, setError] = useState<string | null>(null);

  const { data, isLoading } = useQuery({ queryKey: ['admin-coupons'], queryFn: adminApi.coupons });

  const create = useMutation({
    mutationFn: () =>
      adminApi.createCoupon({
        code: form.code,
        type: form.type,
        value: Number(form.value),
        usage_limit: form.usage_limit ? Number(form.usage_limit) : undefined,
      }),
    onSuccess: () => {
      setForm({ code: '', type: 'percentage', value: '', usage_limit: '' });
      queryClient.invalidateQueries({ queryKey: ['admin-coupons'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const toggleStatus = useMutation({
    mutationFn: ({ id, status }: { id: number; status: 'active' | 'inactive' }) => adminApi.updateCoupon(id, { status }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin-coupons'] }),
  });

  const remove = useMutation({
    mutationFn: (id: number) => adminApi.deleteCoupon(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['admin-coupons'] }),
  });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Coupons</h2>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError(null);
          create.mutate();
        }}
        className="mb-6 flex flex-wrap gap-2 rounded-2xl border border-brand-hairline bg-brand-surface p-5"
      >
        {error && <p className="w-full rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
        <input
          required
          placeholder="Code"
          value={form.code}
          onChange={(e) => setForm((f) => ({ ...f, code: e.target.value.toUpperCase() }))}
          className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
        />
        <select value={form.type} onChange={(e) => setForm((f) => ({ ...f, type: e.target.value }))} className="rounded-lg border border-brand-hairline px-3 py-2 text-sm">
          <option value="percentage">Percentage</option>
          <option value="fixed">Fixed</option>
        </select>
        <input
          required
          type="number"
          placeholder="Value"
          value={form.value}
          onChange={(e) => setForm((f) => ({ ...f, value: e.target.value }))}
          className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
        />
        <input
          type="number"
          placeholder="Usage limit"
          value={form.usage_limit}
          onChange={(e) => setForm((f) => ({ ...f, usage_limit: e.target.value }))}
          className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
        />
        <button disabled={create.isPending} className="rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white disabled:opacity-50">
          Create
        </button>
      </form>

      {isLoading && <p className="text-brand-muted">Loading…</p>}
      <div className="space-y-2">
        {data?.map((c) => (
          <div key={c.id} className="flex items-center justify-between rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div>
              <p className="font-mono font-semibold text-brand-ink">{c.code}</p>
              <p className="text-sm text-brand-muted">
                {c.type === 'percentage' ? `${c.value}% off` : `₹${c.value} off`}
                {c.usage_limit ? ` · limit ${c.usage_limit}` : ''}
              </p>
            </div>
            <div className="flex items-center gap-2">
              <button
                onClick={() => toggleStatus.mutate({ id: c.id, status: c.status === 'active' ? 'inactive' : 'active' })}
                className={`rounded-full px-3 py-1 text-xs font-bold ${c.status === 'active' ? 'bg-brand-success/10 text-brand-success' : 'bg-brand-canvas text-brand-muted'}`}
              >
                {c.status}
              </button>
              <button onClick={() => remove.mutate(c.id)} className="text-sm font-semibold text-brand-danger hover:underline">
                Delete
              </button>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
