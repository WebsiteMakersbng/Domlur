import { api } from './client';

export interface ReportReason { code: string; label: string }
export interface AdminListingReport {
  id: number;
  reason_code: string;
  reason: string;
  details: string | null;
  status: 'open' | 'resolved' | 'dismissed';
  created_at: string | null;
  listing: { id: number; title: string; status: string } | null;
  reporter: string | null;
}

export const listingReportsApi = {
  reasons: () => api.get<ReportReason[]>('/listing-report-reasons'),
  report: (listingId: number, reason_code: string, details?: string) =>
    api.post<{ id: number; status: string }>(`/listings/${listingId}/report`, { reason_code, details: details || undefined }),
  adminList: (status: 'open' | 'resolved' | 'dismissed') => api.get<AdminListingReport[]>('/admin/listing-reports', { status }),
  adminHandle: (id: number, outcome: 'resolved' | 'dismissed') => api.post<{ id: number; status: string }>(`/admin/listing-reports/${id}`, { outcome }),
};
