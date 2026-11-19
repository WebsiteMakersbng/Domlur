import { api } from './client';

export interface UserGrowthWeek {
  week: string;
  count: number;
}

export interface PmPerformanceRow {
  id: number;
  name: string;
  active_listings_count: number;
  average_rating: number | null;
  review_count: number;
}

export const adminReportsApi = {
  userGrowth: () => api.get<UserGrowthWeek[]>('/admin/reports/user-growth'),
  pmPerformance: () => api.get<PmPerformanceRow[]>('/admin/reports/pm-performance'),
};
