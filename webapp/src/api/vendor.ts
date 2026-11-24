import { api } from './client';
import type {
  CategoryField,
  VendorBanner,
  VendorDetail,
  PlanTransition,
  VendorListing,
  VendorPerformance,
  VendorSummary,
} from '@/types/marketplace';

const base = (id: number) => `/vendor/businesses/${id}`;

export interface OnboardInput {
  name: string;
  category: string;
  locality_id: number;
  description?: string;
  phone?: string;
  email?: string;
  consent: boolean;
}

export const vendorApi = {
  businesses: () => api.get<VendorSummary[]>('/vendor/businesses'),
  onboard: (body: OnboardInput) => api.post<VendorDetail>('/vendor/businesses', body),
  show: (id: number) => api.get<VendorDetail>(base(id)),
  planTransition: (id: number) => api.get<{ transition: PlanTransition | null }>(`${base(id)}/plan-transition`),
  saveTransitionSelection: (id: number, body: { listing_ids: number[]; banner_ids: number[] }) => api.put<{ transition: PlanTransition | null }>(`${base(id)}/plan-transition/selection`, body),
  clearTransitionSelection: (id: number) => api.delete<{ transition: PlanTransition | null }>(`${base(id)}/plan-transition/selection`),
  performance: (id: number, range: { from: string; to: string }) => api.get<VendorPerformance>(`${base(id)}/performance`, range),
  update: (id: number, body: Record<string, unknown>) => api.put<VendorDetail>(base(id), body),
  submit: (id: number) => api.post<VendorDetail>(`${base(id)}/submit`),

  categoryFields: (slug: string) =>
    api.get<{ category: { slug: string; name: string }; fields: CategoryField[] }>(`/vendor/categories/${encodeURIComponent(slug)}/fields`),

  listings: (id: number) => api.get<VendorListing[]>(`${base(id)}/listings`),
  createListing: (id: number, body: Record<string, unknown>) => api.post<VendorListing>(`${base(id)}/listings`, body),
  updateListing: (id: number, listingId: number, body: Record<string, unknown>) =>
    api.put<VendorListing & { revision_pending?: boolean }>(`${base(id)}/listings/${listingId}`, body),
  submitListing: (id: number, listingId: number) => api.post<VendorListing>(`${base(id)}/listings/${listingId}/submit`),
  archiveListing: (id: number, listingId: number) => api.post<VendorListing>(`${base(id)}/listings/${listingId}/archive`),
  resumeListing: (id: number, listingId: number) => api.post<VendorListing>(`${base(id)}/listings/${listingId}/resume`),
  restoreListing: (id: number, listingId: number) => api.post<VendorListing>(`${base(id)}/listings/${listingId}/restore`),

  banners: (id: number) => api.get<VendorBanner[]>(`${base(id)}/banners`),
  createBanner: (id: number, form: FormData) => api.post<VendorBanner>(`${base(id)}/banners`, form),
  updateBanner: (id: number, bannerId: number, form: FormData) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}`, form),
  withdrawBannerRevision: (id: number, bannerId: number) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}/revision/withdraw`),
  submitBanner: (id: number, bannerId: number) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}/submit`),
  withdrawBanner: (id: number, bannerId: number) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}/withdraw`),
  resumeBanner: (id: number, bannerId: number) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}/resume`),
  deleteBanner: (id: number, bannerId: number) => api.delete<{ deleted: boolean }>(`${base(id)}/banners/${bannerId}`),
};
