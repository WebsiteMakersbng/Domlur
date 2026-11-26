import { api } from './client';
import type {
  BannerQueueItem,
  EntitlementRow,
  Plan,
  QueueItem,
  StaffReport,
  StaffVendorDetail,
  StaffVendorRow,
  Vendor,
} from '@/types/marketplace';

const A = '/admin/marketplace';

export interface PageMeta { total: number; page: number; per_page: number; last_page: number }

export interface AdminListingRow {
  id: number;
  title: string;
  status: string;
  category: string | null;
  locality: string | null;
  vendor: { id: number; name: string; status: string; plan_state: string } | null;
  review_reason: string | null;
  submitted_at: string | null;
  published_at: string | null;
}

export interface AdminListingDetail {
  id: number;
  title: string;
  summary: string | null;
  description: string | null;
  status: string;
  review_reason: string | null;
  category: { slug: string; name: string } | null;
  locality: string | null;
  vendor: { id: number; name: string; status: string; plan_state: string } | null;
  flags?: string[];
  public_url: string | null;
}

export interface AdminPlan {
  id: number;
  code: string;
  audience: 'customer' | 'vendor';
  name: string;
  duration_days: number;
  price_paise: number;
  price: string;
  is_active: boolean;
  orders_count: number;
  can_delete: boolean;
  allowances: { contact_reveals?: number | null; active_listings?: number | null; active_banners?: number | null };
}

export interface AdminPlanInput {
  code?: string;
  audience?: 'customer' | 'vendor';
  name?: string;
  duration_days?: number;
  price_paise?: number;
  is_active?: boolean;
  reveal_limit?: number;
  listing_limit?: number;
  banner_limit?: number;
}

export interface AdminOrder {
  id: string;
  audience: string;
  status: string;
  plan: string | null;
  amount: string;
  amount_paise: number;
  provider_order_id: string | null;
  provider_payment_id?: string | null;
  failure_code: string | null;
  paid_at: string | null;
  access_granted: boolean;
  created_at: string | null;
  payer: { id: number; name: string } | null;
  vendor: { id: number; name: string } | null;
  events: { event_id: string; type: string; status: string; outcome: string | null; received_at: string | null }[];
}

export const marketplaceAdminApi = {
  vendors: async (params: { status?: string; q?: string; page?: number } = {}) => {
    const { data, meta } = await api.getWithMeta<StaffVendorRow[]>(`${A}/vendors`, { ...params, per_page: 25 });
    return { rows: data, meta: meta as unknown as PageMeta };
  },
  editVendor: (id: number, body: { name?: string; description?: string; reason: string }) => api.put<Vendor>(`${A}/vendors/${id}`, body),
  deleteVendor: (id: number, reason: string) => api.delete<{ deleted: boolean }>(`${A}/vendors/${id}`, { reason }),
  vendor: (id: number) => api.get<StaffVendorDetail>(`${A}/vendors/${id}`),
  verify: (id: number) => api.post<Vendor>(`${A}/vendors/${id}/verify`),
  reject: (id: number, reason: string) => api.post<Vendor>(`${A}/vendors/${id}/reject`, { reason }),
  approveProfile: (id: number) => api.post<Vendor>(`${A}/vendors/${id}/profile/approve`),
  rejectProfile: (id: number, reason: string) => api.post<Vendor>(`${A}/vendors/${id}/profile/reject`, { reason }),
  suspensionPreview: (id: number) =>
    api.get<{ live_listings_hidden: number; live_banners_hidden: number; effect: string }>(`${A}/vendors/${id}/suspension-preview`),
  suspend: (id: number, reason: string) => api.post<Vendor>(`${A}/vendors/${id}/suspend`, { reason }),
  reinstate: (id: number) => api.post<Vendor>(`${A}/vendors/${id}/reinstate`),

  entitlements: (id: number) => api.get<{ plan: Plan; history: EntitlementRow[] }>(`${A}/vendors/${id}/entitlements`),
  grant: (id: number, body: { reason: string; days?: number; listing_limit?: number; banner_limit?: number }) =>
    api.post<{ entitlement: EntitlementRow; plan: Plan }>(`${A}/vendors/${id}/entitlements`, body),

  listings: async (params: { status?: string; q?: string; category?: string; vendor_id?: number; page?: number } = {}) => {
    const { data, meta } = await api.getWithMeta<AdminListingRow[]>(`${A}/listings`, { ...params, per_page: 25 });
    return { rows: data, meta: meta as unknown as PageMeta };
  },
  listing: (id: number) => api.get<AdminListingDetail>(`${A}/listings/${id}`),
  editListing: (id: number, body: { title?: string; summary?: string; description?: string; reason: string }) => api.put(`${A}/listings/${id}`, body),
  requestListingChanges: (id: number, reason: string) => api.post(`${A}/listings/${id}/request-changes`, { reason }),
  publishListing: (id: number) => api.post(`${A}/listings/${id}/publish`),
  stopListing: (id: number, reason: string) => api.post(`${A}/listings/${id}/stop`, { reason }),
  deleteListing: (id: number, reason: string) => api.delete(`${A}/listings/${id}`, { reason }),

  plans: () => api.get<AdminPlan[]>(`${A}/plans`),
  createPlan: (body: AdminPlanInput) => api.post<AdminPlan>(`${A}/plans`, body),
  updatePlan: (id: number, body: AdminPlanInput) => api.put<AdminPlan>(`${A}/plans/${id}`, body),
  deletePlan: (id: number) => api.delete<{ deleted: boolean }>(`${A}/plans/${id}`),

  orders: async (params: { status?: string; audience?: string; plan?: string; q?: string; from?: string; to?: string; page?: number } = {}) => {
    const { data, meta } = await api.getWithMeta<AdminOrder[]>(`${A}/billing/orders`, { ...params, per_page: 20 });
    return { rows: data, meta: meta as unknown as { page: number; total: number; total_pages: number } };
  },
  revokeAccess: (vendorId: number, entitlementId: number, reason: string) =>
    api.post(`${A}/vendors/${vendorId}/entitlements/${entitlementId}/revoke`, { reason }),

  listingQueue: () => api.get<QueueItem[]>(`${A}/listings/queue`),
  approveListing: (id: number) => api.post(`${A}/listings/${id}/approve`),
  rejectListing: (id: number, reason: string) => api.post(`${A}/listings/${id}/reject`, { reason }),
  approveRevision: (id: number) => api.post(`${A}/listing-revisions/${id}/approve`),
  rejectRevision: (id: number, reason: string) => api.post(`${A}/listing-revisions/${id}/reject`, { reason }),

  reports: (status = 'open') => api.get<StaffReport[]>(`${A}/reports`, { status }),
  resolveReport: (id: number, reason: string) => api.post<StaffReport>(`${A}/reports/${id}/resolve`, { reason }),
  dismissReport: (id: number, reason: string) => api.post<StaffReport>(`${A}/reports/${id}/dismiss`, { reason }),

  bannerQueue: (status = 'pending') => api.get<BannerQueueItem[]>(`${A}/banners/queue`, { status }),
  approveBanner: (id: number) => api.post(`${A}/banners/${id}/approve`),
  rejectBanner: (id: number, reason: string) => api.post(`${A}/banners/${id}/reject`, { reason }),
  approveBannerRevision: (id: number) => api.post(`${A}/banner-revisions/${id}/approve`),
  rejectBannerRevision: (id: number, reason: string) => api.post(`${A}/banner-revisions/${id}/reject`, { reason }),
  stopBanner: (id: number, reason: string) => api.post(`${A}/banners/${id}/stop`, { reason }),
};
