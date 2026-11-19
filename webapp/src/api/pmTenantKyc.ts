import { api } from './client';

export interface PendingKyc {
  id: number;
  tenant_id: number | null;
  tenant_name: string | null;
  tenant_phone: string | null;
  kyc_status: 'pending' | 'verified' | 'rejected';
  kyc_rejection_reason: string | null;
  has_document: boolean;
  document_endpoint: string | null;
  submitted_at: string;
}

export const pmTenantKycApi = {
  pending: () => api.get<PendingKyc[]>('/pm/tenant-kyc/pending'),
  review: (tenantProfileId: number, status: 'verified' | 'rejected', rejectionReason?: string) =>
    api.put<{ id: number; kyc_status: string }>(`/pm/tenant-kyc/${tenantProfileId}/review`, {
      kyc_status: status,
      kyc_rejection_reason: rejectionReason,
    }),
  documentUrl: (tenantProfileId: number) => `/pm/tenant-kyc/${tenantProfileId}/document`,
};
