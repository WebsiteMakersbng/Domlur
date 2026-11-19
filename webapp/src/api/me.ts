import { api } from './client';
import type { User } from '@/types/models';

export const meApi = {
  show: () => api.get<User>('/me'),
  update: (input: { name?: string; email?: string | null }) => api.put<User>('/me', input),
  updateNotificationPreferences: (preferences: Record<string, boolean>) =>
    api.put<{ notification_preferences: Record<string, boolean> }>('/me/notification-preferences', { preferences }),
};
