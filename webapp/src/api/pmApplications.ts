import { api } from './client';

export interface PmApplicationSummary {
  id: number;
  applicant_name: string | null;
  applicant_phone: string | null;
  business_name: string | null;
  business_details: string | null;
  created_at: string;
}

export const pmApplicationsApi = {
  submit: (businessName?: string, businessDetails?: string) =>
    api.post<{ id: number }>('/pm-applications', { business_name: businessName, business_details: businessDetails }),
  adminPending: () => api.get<PmApplicationSummary[]>('/admin/pm-applications'),
  adminReview: (id: number, status: 'approved' | 'rejected') =>
    api.put<{ id: number; status: string }>(`/admin/pm-applications/${id}/review`, { status }),
};
