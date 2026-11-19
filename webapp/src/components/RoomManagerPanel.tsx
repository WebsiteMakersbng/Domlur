import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { roomsApi } from '@/api/rooms';
import { ApiException } from '@/api/client';
import type { PgSharingOption } from '@/types/models';

const EMPTY_ROOM_FORM = { name: '', rent: '', deposit: '', notes: '', pg_sharing_option_id: '' };

export function RoomManagerPanel({
  listingId,
  listingType,
  pgSharingOptions,
}: {
  listingId: number;
  listingType: string;
  pgSharingOptions: PgSharingOption[];
}) {
  const queryClient = useQueryClient();
  const queryKey = ['rooms', listingId];
  const [error, setError] = useState<string | null>(null);
  const [form, setForm] = useState(EMPTY_ROOM_FORM);

  const { data: rooms, isLoading } = useQuery({ queryKey, queryFn: () => roomsApi.list(listingId) });

  function invalidateAfterRoomChange() {
    queryClient.invalidateQueries({ queryKey });
    // A room create/delete can change the listing's canonical rent (syncRentFromRooms())
    // and its is_rented/is_listed state — refresh the listings list too.
    queryClient.invalidateQueries({ queryKey: ['pm-listings'] });
  }

  const create = useMutation({
    mutationFn: () =>
      roomsApi.create(listingId, {
        name: form.name,
        rent: Number(form.rent),
        deposit: form.deposit ? Number(form.deposit) : undefined,
        notes: form.notes || undefined,
        pg_sharing_option_id: form.pg_sharing_option_id ? Number(form.pg_sharing_option_id) : undefined,
      }),
    onSuccess: () => {
      invalidateAfterRoomChange();
      setForm(EMPTY_ROOM_FORM);
      setError(null);
    },
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Could not add the room.'),
  });

  const remove = useMutation({
    mutationFn: (roomId: number) => roomsApi.remove(roomId),
    onSuccess: invalidateAfterRoomChange,
    onError: (err) => setError(err instanceof ApiException ? err.message : 'Could not remove the room.'),
  });

  return (
    <div className="rounded-xl border border-brand-hairline bg-brand-surface p-4">
      <h4 className="mb-3 text-sm font-bold text-brand-ink">Rooms</h4>
      {error && <p className="mb-2 rounded-lg bg-brand-danger/10 p-2 text-xs text-brand-danger">{error}</p>}

      {isLoading && <p className="text-xs text-brand-muted">Loading…</p>}
      {rooms?.length === 0 && <p className="text-xs text-brand-muted">No rooms added yet — add one below.</p>}
      <ul className="space-y-1.5">
        {rooms?.map((room) => (
          <li key={room.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-brand-canvas px-3 py-2 text-xs">
            <div>
              <span className="font-semibold text-brand-ink">{room.name}</span>
              <span className="text-brand-muted"> — ₹{room.rent.toLocaleString('en-IN')}/month</span>
              {room.tenant && (
                <span className="ml-2 text-brand-muted">
                  · {room.tenant.name ?? 'Tenant'} ({room.tenant.phone ?? '—'})
                </span>
              )}
            </div>
            <div className="flex items-center gap-2">
              <span
                className={`rounded-full px-2 py-0.5 font-bold ${
                  room.is_available ? 'bg-brand-success/10 text-brand-success' : 'bg-brand-amber-soft text-brand-amber-dark'
                }`}
              >
                {room.is_available ? 'Available' : 'Rented'}
              </span>
              <button
                onClick={() => remove.mutate(room.id)}
                disabled={!room.is_available || remove.isPending}
                title={!room.is_available ? 'End the lease before removing this room' : undefined}
                className="font-semibold text-brand-danger hover:underline disabled:cursor-not-allowed disabled:opacity-30 disabled:no-underline"
              >
                Remove
              </button>
            </div>
          </li>
        ))}
      </ul>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          create.mutate();
        }}
        className="mt-3 flex flex-wrap items-end gap-2 border-t border-brand-hairline pt-3"
      >
        <input
          required
          placeholder="Room name"
          value={form.name}
          onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
          className="min-w-0 flex-1 rounded-lg border border-brand-hairline px-2 py-1.5 text-xs"
        />
        <input
          required
          type="number"
          min={1}
          placeholder="Rent"
          value={form.rent}
          onChange={(e) => setForm((f) => ({ ...f, rent: e.target.value }))}
          className="w-24 rounded-lg border border-brand-hairline px-2 py-1.5 text-xs"
        />
        <input
          type="number"
          min={0}
          placeholder="Deposit"
          value={form.deposit}
          onChange={(e) => setForm((f) => ({ ...f, deposit: e.target.value }))}
          className="w-24 rounded-lg border border-brand-hairline px-2 py-1.5 text-xs"
        />
        {listingType === 'pg' && pgSharingOptions.length > 0 && (
          <select
            value={form.pg_sharing_option_id}
            onChange={(e) => setForm((f) => ({ ...f, pg_sharing_option_id: e.target.value }))}
            className="rounded-lg border border-brand-hairline px-2 py-1.5 text-xs"
          >
            <option value="">No sharing tier</option>
            {pgSharingOptions.map((opt) => (
              <option key={opt.id} value={opt.id}>
                {opt.sharing === 1 ? 'Private' : `${opt.sharing} Sharing`}
              </option>
            ))}
          </select>
        )}
        <button
          disabled={create.isPending}
          className="rounded-lg bg-brand-amber px-3 py-1.5 text-xs font-bold text-white disabled:opacity-50"
        >
          + Add room
        </button>
      </form>
      <p className="mt-2 text-[11px] text-brand-muted">No limit on the number of rooms.</p>
    </div>
  );
}
