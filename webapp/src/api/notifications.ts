import { api } from './client';

export interface AppNotification {
  id: number;
  title: string;
  message: string;
  type: string;
  is_read: boolean;
  created_at: string;
}

export const notificationsApi = {
  list: () => api.get<AppNotification[]>('/notifications'),
  markRead: (id: number) => api.post<{ is_read: boolean }>(`/notifications/${id}/read`),
};
