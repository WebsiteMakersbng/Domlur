import { api } from './client';

export interface MaintenanceTicket {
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

export const maintenanceTicketsApi = {
  list: () => api.get<MaintenanceTicket[]>('/maintenance-tickets'),
  create: (input: { category: string; description: string; urgency?: string }) =>
    api.post<MaintenanceTicket>('/maintenance-tickets', input),
  assign: (id: number, technicianId: number) =>
    api.post<MaintenanceTicket>(`/maintenance-tickets/${id}/assign`, { technician_id: technicianId }),
  accept: (id: number) => api.post<MaintenanceTicket>(`/maintenance-tickets/${id}/accept`),
  update: (id: number, input: { status?: string; technician_notes?: string }) =>
    api.put<MaintenanceTicket>(`/maintenance-tickets/${id}`, input),
  addPhoto: (id: number, form: FormData) => api.post<{ id: number; path: string }>(`/maintenance-tickets/${id}/photos`, form),
};
