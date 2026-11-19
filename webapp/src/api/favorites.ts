import { api } from './client';
import type { Listing } from '@/types/models';

export const favoritesApi = {
  list: () => api.get<Listing[]>('/favorites'),
  add: (listingId: number) => api.post<{ is_favorite: boolean }>(`/favorites/${listingId}`),
  remove: (listingId: number) => api.delete<{ is_favorite: boolean }>(`/favorites/${listingId}`),
};
