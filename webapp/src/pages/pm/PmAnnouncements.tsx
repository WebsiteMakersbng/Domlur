import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { announcementsApi } from '@/api/announcements';
import { listingsApi } from '@/api/listings';
import { ApiException } from '@/api/client';

export function PmAnnouncements() {
  const queryClient = useQueryClient();
  const [form, setForm] = useState({ title: '', body: '', type: 'notice', listing_id: '' });
  const [error, setError] = useState<string | null>(null);

  const { data: announcements, isLoading } = useQuery({ queryKey: ['announcements'], queryFn: announcementsApi.list });
  const { data: listings } = useQuery({ queryKey: ['pm-listings'], queryFn: () => listingsApi.mine() });

  const create = useMutation({
    mutationFn: () =>
      announcementsApi.create({
        title: form.title,
        body: form.body,
        type: form.type,
        listing_id: form.listing_id ? Number(form.listing_id) : undefined,
      }),
    onSuccess: () => {
      setForm({ title: '', body: '', type: 'notice', listing_id: '' });
      queryClient.invalidateQueries({ queryKey: ['announcements'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const remove = useMutation({
    mutationFn: (id: number) => announcementsApi.remove(id),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['announcements'] }),
  });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Announcements</h2>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError(null);
          create.mutate();
        }}
        className="mb-6 grid grid-cols-1 gap-3 rounded-2xl border border-brand-hairline bg-brand-surface p-5 sm:grid-cols-2"
      >
        {error && <p className="rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger sm:col-span-2">{error}</p>}
        <input
          required
          placeholder="Title"
          value={form.title}
          onChange={(e) => setForm((f) => ({ ...f, title: e.target.value }))}
          className="rounded-lg border border-brand-hairline px-3 py-2 text-sm sm:col-span-2"
        />
        <select
          value={form.type}
          onChange={(e) => setForm((f) => ({ ...f, type: e.target.value }))}
          className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
        >
          <option value="notice">Notice</option>
          <option value="water_shutdown">Water shutdown</option>
          <option value="maintenance">Maintenance</option>
          <option value="community">Community</option>
          <option value="emergency">Emergency</option>
        </select>
        <select
          value={form.listing_id}
          onChange={(e) => setForm((f) => ({ ...f, listing_id: e.target.value }))}
          className="rounded-lg border border-brand-hairline px-3 py-2 text-sm"
        >
          <option value="">Broadcast to all tenants</option>
          {listings?.map((l) => (
            <option key={l.id} value={l.id}>
              {l.title}
            </option>
          ))}
        </select>
        <textarea
          required
          placeholder="Message"
          value={form.body}
          onChange={(e) => setForm((f) => ({ ...f, body: e.target.value }))}
          rows={3}
          className="rounded-lg border border-brand-hairline px-3 py-2 text-sm sm:col-span-2"
        />
        <button
          disabled={create.isPending}
          className="rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white disabled:opacity-50 sm:col-span-2"
        >
          Post announcement
        </button>
      </form>

      {isLoading && <p className="text-brand-muted">Loading…</p>}
      <div className="space-y-2">
        {announcements?.map((a) => (
          <div key={a.id} className="flex items-start justify-between rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div>
              <p className="font-semibold text-brand-ink">{a.title}</p>
              <p className="text-sm text-brand-charcoal-soft">{a.body}</p>
              <p className="mt-1 text-xs text-brand-muted">{a.listing_title ?? 'All tenants'}</p>
            </div>
            <button onClick={() => remove.mutate(a.id)} className="text-sm font-semibold text-brand-danger hover:underline">
              Delete
            </button>
          </div>
        ))}
      </div>
    </div>
  );
}
