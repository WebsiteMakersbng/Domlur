import { api } from './client';
import type { Checklist, DepositDeduction, LeaseSignatureRecord } from './leases';

export interface PmLease {
  id: number;
  listing_id: number;
  listing_title: string | null;
  room_id: number | null;
  room_name: string | null;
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
  tenant_id: number | null;
  tenant_name: string | null;
  tenant_phone: string | null;
}

export interface RentPaymentRow {
  id: number;
  lease_id: number;
  period_month: string;
  due_date: string | null;
  amount: number;
  status: 'due' | 'paid' | 'overdue';
  paid_at: string | null;
}

export const pmLeasesApi = {
  list: () => api.get<PmLease[]>('/leases'),
  updateStatus: (id: number, status: 'expired' | 'terminated') => api.put<PmLease>(`/leases/${id}/status`, { status }),
  payments: (leaseId: number) => api.get<RentPaymentRow[]>(`/leases/${leaseId}/rent-payments`),
  addPayment: (leaseId: number, input: { amount: number; period_month: string; due_date?: string; status?: string }) =>
    api.post<RentPaymentRow>(`/leases/${leaseId}/rent-payments`, input),
  markPaid: (paymentId: number) => api.post<RentPaymentRow>(`/rent-payments/${paymentId}/mark-paid`),
  renew: (id: number, input?: { start_date?: string; end_date?: string; rent_amount?: number; deposit_amount?: number }) =>
    api.post<PmLease>(`/leases/${id}/renew`, input ?? {}),
  addDepositDeduction: (id: number, input: { reason: string; amount: number }) =>
    api.post<PmLease>(`/leases/${id}/deposit/deduction`, input),
  refundDeposit: (id: number) => api.post<PmLease>(`/leases/${id}/deposit/refund`),
  sign: (id: number, signedName: string) => api.post<PmLease>(`/leases/${id}/sign`, { signed_name: signedName, agree: true }),
};

export interface InviteTenantInput {
  name: string;
  phone: string;
  start_date?: string;
  end_date?: string;
  rent_amount?: number;
  deposit_amount?: number;
  emergency_contact?: string;
  room_id?: number;
}

export const listingTenantsApi = {
  invite: (listingId: number, input: InviteTenantInput) =>
    api.post<{ lease_id: number; user_id: number; name: string; phone: string; is_new_account: boolean }>(
      `/listings/${listingId}/tenants`,
      input
    ),
};
