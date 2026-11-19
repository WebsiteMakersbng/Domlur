import { techApi } from './techClient';

export interface TechMaintenanceTicket {
  id: number;
  listing_id: number;
  listing_title: string | null;
  tenant_id: number | null;
  tenant_name: string | null;
  category: string;
  description: string;
  urgency: 'low' | 'medium' | 'high';
  status: 'open' | 'assigned' | 'accepted' | 'in_progress' | 'waiting_parts' | 'completed' | 'closed';
  assigned_technician_id: number | null;
  assignee_name: string | null;
  accepted_at: string | null;
  technician_notes: string | null;
  photos: string[] | null;
  created_at: string;
}

/** The technician's own view of maintenance-ticket actions — same underlying
 *  API endpoints as maintenanceTickets.ts, but through techClient's separate
 *  token so a technician session never touches the consumer/PM token. */
export const techJobsApi = {
  list: () => techApi.get<TechMaintenanceTicket[]>('/maintenance-tickets'),
  accept: (id: number) => techApi.post<TechMaintenanceTicket>(`/maintenance-tickets/${id}/accept`),
  update: (id: number, input: { status?: string; technician_notes?: string }) =>
    techApi.put<TechMaintenanceTicket>(`/maintenance-tickets/${id}`, input),
  addPhoto: (id: number, form: FormData) => techApi.post<{ id: number; path: string }>(`/maintenance-tickets/${id}/photos`, form),
};
