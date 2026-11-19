import { api } from './client';

export interface RoomTenant {
  lease_id: number;
  tenant_profile_id: number;
  name: string | null;
  phone: string | null;
  lease_start: string;
  lease_end: string | null;
  rent_amount: number;
}

export interface RoomDuesSummary {
  total_due: number;
  overdue_count: number;
  next_due_date: string | null;
}

export interface Room {
  id: number;
  listing_id: number;
  name: string;
  rent: number;
  deposit: number | null;
  is_available: boolean;
  // Only present when the viewer is the owner/admin — a stranger never sees these.
  notes?: string;
  pg_sharing_option_id?: number | null;
  tenant?: RoomTenant | null;
  dues_summary?: RoomDuesSummary | null;
}

export const roomsApi = {
  list: (listingId: number) => api.get<Room[]>(`/listings/${listingId}/rooms`),
  create: (listingId: number, input: { name: string; rent: number; deposit?: number; notes?: string; pg_sharing_option_id?: number }) =>
    api.post<Room>(`/listings/${listingId}/rooms`, input),
  update: (roomId: number, input: Partial<{ name: string; rent: number; deposit: number | null; notes: string | null }>) =>
    api.put<Room>(`/rooms/${roomId}`, input),
  remove: (roomId: number) => api.delete<{ deleted: boolean }>(`/rooms/${roomId}`),
};
