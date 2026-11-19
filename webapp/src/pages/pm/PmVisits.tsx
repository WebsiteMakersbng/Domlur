import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { visitRequestsApi } from '@/api/visitRequests';

/** datetime-local inputs need "YYYY-MM-DDTHH:mm" in local time — toISOString() would shift to UTC. */
function toLocalInputValue(iso: string): string {
  const d = new Date(iso);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

export function PmVisits() {
  const queryClient = useQueryClient();
  const [scheduleAt, setScheduleAt] = useState<Record<number, string>>({});

  const { data, isLoading } = useQuery({ queryKey: ['visit-requests'], queryFn: visitRequestsApi.list });

  const schedule = useMutation({
    mutationFn: ({ id, when }: { id: number; when: string }) => visitRequestsApi.updateStatus(id, 'scheduled', when),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['visit-requests'] }),
  });

  const complete = useMutation({
    mutationFn: (id: number) => visitRequestsApi.updateStatus(id, 'completed'),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['visit-requests'] }),
  });

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Visit requests</h2>
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {data?.length === 0 && <p className="text-brand-muted">No visit requests yet.</p>}

      <div className="space-y-3">
        {data?.map((v) => (
          <div key={v.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex items-center justify-between">
              <div>
                <p className="font-semibold text-brand-ink">{v.listing_title}</p>
                <p className="text-sm text-brand-muted">Requested by {v.requester_name}</p>
                {v.preferred_at && (
                  <p className="mt-1 text-sm font-semibold text-brand-amber-dark">
                    Preferred: {new Date(v.preferred_at).toLocaleString()}
                  </p>
                )}
                {v.notes && <p className="mt-1 text-sm text-brand-charcoal-soft">{v.notes}</p>}
              </div>
              <span className="rounded-full bg-brand-canvas px-3 py-1 text-xs font-bold capitalize text-brand-charcoal-soft">{v.status}</span>
            </div>

            {v.status === 'requested' && (
              <div className="mt-3 flex items-center gap-2">
                <input
                  type="datetime-local"
                  value={scheduleAt[v.id] ?? (v.preferred_at ? toLocalInputValue(v.preferred_at) : '')}
                  onChange={(e) => setScheduleAt((s) => ({ ...s, [v.id]: e.target.value }))}
                  className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm"
                />
                <button
                  disabled={!(scheduleAt[v.id] || v.preferred_at) || schedule.isPending}
                  onClick={() =>
                    schedule.mutate({
                      id: v.id,
                      when: scheduleAt[v.id] ?? (v.preferred_at ? toLocalInputValue(v.preferred_at) : ''),
                    })
                  }
                  className="rounded-lg bg-brand-amber px-3 py-1.5 text-sm font-bold text-white disabled:opacity-50"
                >
                  Confirm time
                </button>
              </div>
            )}
            {v.status === 'scheduled' && (
              <button
                onClick={() => complete.mutate(v.id)}
                disabled={complete.isPending}
                className="mt-3 rounded-lg border border-brand-hairline px-3 py-1.5 text-sm font-semibold hover:bg-brand-canvas disabled:opacity-50"
              >
                Mark completed
              </button>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
