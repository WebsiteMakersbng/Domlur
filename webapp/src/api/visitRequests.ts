import { api } from './client';

export interface VisitRequest {
  id: number;
  listing_id: number;
  listing_title: string | null;
  requester_name: string | null;
  requested_at: string;
  preferred_at: string | null;
  scheduled_at: string | null;
  status: 'requested' | 'scheduled' | 'completed' | 'cancelled';
  notes: string | null;
}

export const visitRequestsApi = {
  list: () => api.get<VisitRequest[]>('/visit-requests'),
  create: (listingId: number, preferredAt?: string, notes?: string) =>
    api.post<VisitRequest>('/visit-requests', { listing_id: listingId, preferred_at: preferredAt || undefined, notes }),
  updateStatus: (id: number, status: VisitRequest['status'], scheduledAt?: string) =>
    api.put<VisitRequest>(`/visit-requests/${id}/status`, { status, scheduled_at: scheduledAt }),
  cancel: (id: number) => api.post<VisitRequest>(`/visit-requests/${id}/cancel`),
};
