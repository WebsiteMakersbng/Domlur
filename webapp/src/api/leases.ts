import { api } from './client';

export type Checklist = Record<string, boolean>;

export interface DepositDeduction {
  reason: string;
  amount: number;
  created_at: string;
}

export interface LeaseSignatureRecord {
  user_id: number;
  signed_name: string;
  signed_at: string;
}

export interface Lease {
  id: number;
  listing_id: number;
  listing_title: string | null;
  start_date: string;
  end_date: string | null;
  rent_amount: number;
  deposit_amount: number | null;
  deposit_status: 'held' | 'partially_deducted' | 'refunded';
  deposit_deductions: DepositDeduction[];
  status: 'active' | 'expired' | 'terminated';
  renewal_requested_at: string | null;
  move_in_checklist: Checklist;
  move_out_checklist: Checklist;
  signatures: LeaseSignatureRecord[];
  pm_signed: boolean;
  tenant_signed: boolean;
}

export const leasesApi = {
  mine: () => api.get<Lease[]>('/me/leases'),
  requestRenewal: (id: number) => api.post<Lease>(`/leases/${id}/renewal-request`),
  sign: (id: number, signedName: string) => api.post<Lease>(`/leases/${id}/sign`, { signed_name: signedName, agree: true }),
};

export interface TenantProfile {
  occupation: string | null;
  budget_locality: string | null;
  kyc_status: 'pending' | 'verified' | 'rejected' | null;
  kyc_rejection_reason: string | null;
  has_kyc_document: boolean;
  lease_start: string | null;
  lease_expiry: string | null;
  emergency_contact: string | null;
  listing: { id: number; title: string; locality: string | null } | null;
  rent_payments: {
    id: number;
    period_month: string;
    due_date: string | null;
    amount: number;
    status: string;
    paid_at: string | null;
  }[];
}

export const tenantProfileApi = {
  get: () => api.get<TenantProfile>('/me/tenant-profile'),
  update: (form: FormData) => api.putForm<TenantProfile>('/me/tenant-profile', form),
  kycDocumentUrl: () => '/me/tenant-profile/kyc-document',
};

export interface RazorpayOrder {
  order_id: string;
  amount: number;
  currency: string;
  key_id: string;
}

export const rentPaymentsApi = {
  createRazorpayOrder: (rentPaymentId: number) => api.post<RazorpayOrder>(`/rent-payments/${rentPaymentId}/razorpay/order`),
};
