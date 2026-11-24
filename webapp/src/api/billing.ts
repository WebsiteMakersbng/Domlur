import { api } from './client';
import type { BillingOrder, CustomerBilling, VendorBillingSummary } from '@/types/marketplace';

export type SandboxOutcome = 'pending' | 'failed' | 'paid';

/** Sandbox billing. A payment is only ever confirmed by the server after a verified provider event. */
export const billingApi = {
  customer: () => api.get<CustomerBilling>('/marketplace/billing/customer'),
  startCustomerOrder: () =>
    api.post<BillingOrder>('/marketplace/billing/customer/orders', {}),
  order: (id: string) => api.get<BillingOrder>(`/marketplace/billing/orders/${encodeURIComponent(id)}`),
  /** Only works while the server's sandbox simulator is enabled (otherwise 404). */
  simulate: (id: string, outcome: SandboxOutcome) =>
    api.post<{ result: { outcome: string }; order: BillingOrder }>(`/marketplace/billing/orders/${encodeURIComponent(id)}/sandbox-payment`, { outcome }),

  vendor: (vendorId: number) => api.get<VendorBillingSummary>(`/vendor/businesses/${vendorId}/billing`),
  startVendorOrder: (vendorId: number, plan?: string) => api.post<BillingOrder>(`/vendor/businesses/${vendorId}/billing/orders`, plan ? { plan } : {}),
  vendorOrder: (vendorId: number, id: string) => api.get<BillingOrder>(`/vendor/businesses/${vendorId}/billing/orders/${encodeURIComponent(id)}`),
};
