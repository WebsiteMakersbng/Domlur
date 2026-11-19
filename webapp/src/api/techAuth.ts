import { techApi } from './techClient';

export interface Technician {
  id: number;
  name: string;
  email: string;
  phone: string;
  type: string;
  status: 'active' | 'disabled';
  jobs_completed_count: number;
  average_rating: number | null;
}

export const techAuthApi = {
  login: (email: string, password: string) =>
    techApi.post<{ token: string; technician: Technician }>('/technician-auth/login', { email, password }),
  me: () => techApi.get<Technician>('/technician-auth/me'),
  logout: () => techApi.post('/technician-auth/logout'),
};
