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

export const marketplaceAdminApi = {
  vendors: (status?: string) => api.get<StaffVendorRow[]>(`${A}/vendors`, { status }),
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
