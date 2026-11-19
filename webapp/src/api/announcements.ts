import { api } from './client';

export interface Announcement {
  id: number;
  listing_id: number | null;
  listing_title: string | null;
  title: string;
  body: string;
  type: 'notice' | 'water_shutdown' | 'maintenance' | 'community' | 'emergency';
  created_at: string;
}

export const announcementsApi = {
  list: () => api.get<Announcement[]>('/announcements'),
  create: (input: { title: string; body: string; type?: string; listing_id?: number }) =>
    api.post<Announcement>('/announcements', input),
  update: (id: number, input: { title?: string; body?: string; type?: string }) =>
    api.put<Announcement>(`/announcements/${id}`, input),
  remove: (id: number) => api.delete(`/announcements/${id}`),
};
