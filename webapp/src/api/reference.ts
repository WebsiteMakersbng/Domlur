import { api } from './client';
import type { Amenity, City, Locality } from '@/types/models';

export const referenceApi = {
  cities: () => api.get<City[]>('/cities'),
  localities: (cityId?: number, q?: string) => api.get<Locality[]>('/localities', { city_id: cityId, q }),
  amenities: () => api.get<Amenity[]>('/amenities'),
};
