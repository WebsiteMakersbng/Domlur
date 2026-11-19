import { api } from './client';

export interface OccupancyReport {
  total_listings: number;
  active_leases: number;
  occupancy_rate: number;
}

export interface MaintenanceReport {
  total: number;
  by_status: Record<string, number>;
  by_category: Record<string, number>;
  by_urgency: Record<string, number>;
}

export interface PropertyPerformanceRow {
  id: number;
  title: string;
  status: string;
  views: number;
  leads_count: number;
  applications_count: number;
  reviews_count: number;
}

export const pmReportsApi = {
  occupancy: () => api.get<OccupancyReport>('/pm/reports/occupancy'),
  maintenance: () => api.get<MaintenanceReport>('/pm/reports/maintenance'),
  propertyPerformance: () => api.get<PropertyPerformanceRow[]>('/pm/reports/property-performance'),
};
