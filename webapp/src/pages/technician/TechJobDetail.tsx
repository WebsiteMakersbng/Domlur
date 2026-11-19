import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { techJobsApi } from '@/api/techJobs';
import { ApiException } from '@/api/client';

const NEXT_STATUS: Record<string, { value: string; label: string }[]> = {
  accepted: [{ value: 'in_progress', label: 'Start work' }],
  in_progress: [
    { value: 'waiting_parts', label: 'Waiting on parts' },
    { value: 'completed', label: 'Mark completed' },
  ],
  waiting_parts: [{ value: 'in_progress', label: 'Resume work' }],
};

export function TechJobDetail() {
  const { id } = useParams();
  const queryClient = useQueryClient();
  const [notes, setNotes] = useState('');
  const [error, setError] = useState<string | null>(null);

  const { data: tickets } = useQuery({ queryKey: ['tech-maintenance-tickets'], queryFn: techJobsApi.list });
  const ticket = tickets?.find((t) => t.id === Number(id));

  const accept = useMutation({
    mutationFn: () => techJobsApi.accept(Number(id)),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['tech-maintenance-tickets'] }),
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const updateStatus = useMutation({
    mutationFn: (status: string) => techJobsApi.update(Number(id), { status }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['tech-maintenance-tickets'] }),
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const saveNotes = useMutation({
    mutationFn: () => techJobsApi.update(Number(id), { technician_notes: notes }),
    onSuccess: () => {
      setNotes('');
      queryClient.invalidateQueries({ queryKey: ['tech-maintenance-tickets'] });
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const uploadPhoto = useMutation({
    mutationFn: (file: File) => {
      const fd = new FormData();
      fd.append('photo', file);
      return techJobsApi.addPhoto(Number(id), fd);
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['tech-maintenance-tickets'] }),
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  if (!ticket) return <div className="mx-auto max-w-2xl px-4 py-8 text-brand-muted">Loading…</div>;

  return (
    <div className="mx-auto max-w-2xl px-4 py-8">
      <Link to="/tech" className="text-sm text-brand-muted hover:underline">
        &larr; My jobs
      </Link>
      <h1 className="mt-2 text-2xl font-extrabold capitalize text-brand-ink">{ticket.category}</h1>
      <p className="text-brand-muted">{ticket.listing_title} · Tenant: {ticket.tenant_name}</p>
      <p className="mt-4 text-brand-charcoal-soft">{ticket.description}</p>
      <p className="mt-2 text-sm font-semibold uppercase text-brand-amber-dark">Urgency: {ticket.urgency}</p>

      {error && <p className="mt-4 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}

      <div className="mt-6 rounded-2xl border border-brand-hairline bg-brand-surface p-5">
        <p className="mb-3 font-bold text-brand-ink">Status: <span className="capitalize">{ticket.status.replaceAll('_', ' ')}</span></p>

        {ticket.status === 'assigned' && (
          <button onClick={() => accept.mutate()} disabled={accept.isPending} className="rounded-lg bg-brand-amber px-4 py-2 text-sm font-bold text-white disabled:opacity-50">
            Accept job
          </button>
        )}

        {NEXT_STATUS[ticket.status] && (
          <div className="flex gap-2">
            {NEXT_STATUS[ticket.status].map((opt) => (
              <button
                key={opt.value}
                onClick={() => updateStatus.mutate(opt.value)}
                disabled={updateStatus.isPending}
                className="rounded-lg border border-brand-hairline px-4 py-2 text-sm font-semibold hover:bg-brand-canvas disabled:opacity-50"
              >
                {opt.label}
              </button>
            ))}
          </div>
        )}

        {['accepted', 'in_progress', 'waiting_parts'].includes(ticket.status) && (
          <div className="mt-4 space-y-2">
            <textarea
              placeholder="Add a note for this job…"
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              rows={2}
              className="w-full rounded-lg border border-brand-hairline px-3 py-2 text-sm"
            />
            <button
              disabled={!notes.trim() || saveNotes.isPending}
              onClick={() => saveNotes.mutate()}
              className="rounded-lg border border-brand-hairline px-4 py-1.5 text-sm font-semibold hover:bg-brand-canvas disabled:opacity-50"
            >
              Save note
            </button>

            <div>
              <label className="mb-1 block text-sm font-semibold text-brand-charcoal-soft">Upload work-proof photo</label>
              <input
                type="file"
                accept="image/*"
                onChange={(e) => e.target.files?.[0] && uploadPhoto.mutate(e.target.files[0])}
                className="text-sm"
              />
            </div>
          </div>
        )}

        {ticket.technician_notes && (
          <p className="mt-4 rounded-lg bg-brand-canvas p-3 text-sm text-brand-charcoal-soft">{ticket.technician_notes}</p>
        )}

        {ticket.photos && ticket.photos.length > 0 && (
          <div className="mt-4 flex gap-2">
            {ticket.photos.map((p, i) => (
              <img key={`${p}-${i}`} src={p} alt="Work proof" className="h-20 w-20 rounded-lg object-cover" />
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
