import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { maintenanceTicketsApi } from '@/api/maintenanceTickets';
import { techniciansApi } from '@/api/technicians';
import { ApiException } from '@/api/client';

export function PmMaintenance() {
  const queryClient = useQueryClient();
  const [error, setError] = useState<string | null>(null);
  const [selectedTech, setSelectedTech] = useState<Record<number, string>>({});

  const { data: tickets, isLoading } = useQuery({ queryKey: ['maintenance-tickets'], queryFn: maintenanceTicketsApi.list });
  const { data: technicians } = useQuery({ queryKey: ['technicians'], queryFn: techniciansApi.list });

  const assign = useMutation({
    mutationFn: ({ ticketId, techId }: { ticketId: number; techId: number }) => maintenanceTicketsApi.assign(ticketId, techId),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['maintenance-tickets'] }),
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Something went wrong.'),
  });

  const activeTechnicians = technicians?.filter((t) => t.status === 'active') ?? [];

  return (
    <div>
      <h2 className="mb-4 text-lg font-bold text-brand-ink">Maintenance tickets</h2>
      {error && <p className="mb-3 rounded-lg bg-brand-danger/10 p-3 text-sm text-brand-danger">{error}</p>}
      {isLoading && <p className="text-brand-muted">Loading…</p>}
      {tickets?.length === 0 && <p className="text-brand-muted">No tickets raised yet.</p>}

      <div className="space-y-3">
        {tickets?.map((t) => (
          <div key={t.id} className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
            <div className="flex items-center justify-between">
              <div>
                <p className="font-semibold capitalize text-brand-ink">{t.category}</p>
                <p className="text-sm text-brand-muted">
                  {t.listing_title} · {t.tenant_name}
                  {t.tenant_id && ` (#${t.tenant_id})`}
                </p>
                <p className="mt-1 text-sm text-brand-charcoal-soft">{t.description}</p>
                {t.technician_notes && <p className="mt-1 text-xs text-brand-muted">Notes: {t.technician_notes}</p>}
              </div>
              <span className="rounded-full bg-brand-canvas px-3 py-1 text-xs font-bold capitalize text-brand-charcoal-soft">
                {t.status.replaceAll('_', ' ')}
              </span>
            </div>

            {t.photos && t.photos.length > 0 && (
              <div className="mt-3 flex flex-wrap gap-2">
                {t.photos.map((p, i) => (
                  <a key={`${p}-${i}`} href={p} target="_blank" rel="noreferrer">
                    <img src={p} alt="Work proof" className="h-16 w-16 rounded-lg object-cover" />
                  </a>
                ))}
              </div>
            )}

            {t.status === 'open' && (
              <div className="mt-3 flex items-center gap-2">
                <select
                  value={selectedTech[t.id] ?? ''}
                  onChange={(e) => setSelectedTech((s) => ({ ...s, [t.id]: e.target.value }))}
                  className="rounded-lg border border-brand-hairline px-3 py-1.5 text-sm"
                >
                  <option value="">Assign technician…</option>
                  {activeTechnicians.map((tech) => (
                    <option key={tech.id} value={tech.id}>
                      {tech.name}
                    </option>
                  ))}
                </select>
                <button
                  disabled={!selectedTech[t.id] || assign.isPending}
                  onClick={() => assign.mutate({ ticketId: t.id, techId: Number(selectedTech[t.id]) })}
                  className="rounded-lg bg-brand-amber px-3 py-1.5 text-sm font-bold text-white disabled:opacity-50"
                >
                  Assign
                </button>
              </div>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
