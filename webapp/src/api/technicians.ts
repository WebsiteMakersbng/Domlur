import { api } from './client';

export interface Technician {
  id: number;
  name: string | null;
  phone: string | null;
  type: string | null;
  status: 'active' | 'disabled';
  jobs_completed_count: number;
  average_rating: number | null;
}

export interface CreateTechnicianInput {
  name: string;
  phone: string;
  email: string;
  password: string;
  password_confirmation: string;
  type: string;
}

export const techniciansApi = {
  list: () => api.get<Technician[]>('/technicians'),
  types: () => api.get<string[]>('/technicians/types'),
  create: (input: CreateTechnicianInput) => api.post<Technician>('/technicians', input),
  updateStatus: (id: number, status: 'active' | 'disabled') =>
    api.put<Technician>(`/technicians/${id}/status`, { status }),
};
