import { api } from './client';

export interface CreateLeadInput {
  listing_id: number;
  name?: string;
  phone?: string;
  message?: string;
  preferred_move_date?: string;
  occupancy?: string;
  source?: 'interest' | 'inquiry';
}

export interface Lead {
  id: number;
  listing_id: number;
  listing_title: string | null;
  user_id: number | null;
  name: string;
  phone: string | null;
  message: string | null;
  preferred_move_date: string | null;
  occupancy: string | null;
  source: 'interest' | 'inquiry';
  status: string;
  created_at: string;
}

export const leadsApi = {
  create: (input: CreateLeadInput) => api.post<{ id: number }>('/leads', input),
  list: () => api.get<Lead[]>('/leads'),
  mine: () => api.get<Lead[]>('/leads/mine'),
};
