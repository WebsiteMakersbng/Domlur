import { api } from './client';

export interface PropertyApplication {
  id: number;
  listing_id: number;
  listing_title: string | null;
  applicant_id: number;
  applicant_name: string | null;
  applicant_phone: string | null;
  status: 'applied' | 'under_review' | 'shortlisted' | 'kyc_pending' | 'approved' | 'rejected' | 'withdrawn';
  lease_id: number | null;
  created_at: string;
}

export const propertyApplicationsApi = {
  list: () => api.get<PropertyApplication[]>('/property-applications'),
  get: (id: number) => api.get<PropertyApplication>(`/property-applications/${id}`),
  apply: (listingId: number) => api.post<PropertyApplication>('/property-applications', { listing_id: listingId }),
  updateStatus: (id: number, status: PropertyApplication['status']) =>
    api.put<PropertyApplication>(`/property-applications/${id}/status`, { status }),
  withdraw: (id: number) => api.post<PropertyApplication>(`/property-applications/${id}/withdraw`),
};
