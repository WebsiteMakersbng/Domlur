import { api } from './client';
import type {
  CategoryField,
  VendorBanner,
  VendorDetail,
  VendorEnquiry,
  EnquiryStatus,
  PlanTransition,
  VendorListing,
  VendorPerformance,
  VendorSummary,
} from '@/types/marketplace';

const base = (id: number) => `/vendor/businesses/${id}`;

/** Files and media choices sent with a listing save. */
export type ListingMedia = {
  photos?: File[];
  /** The photo order: a current photo's position or "nI" for the I-th new file (omit to leave the photos as they are). */
  keep?: (number | string)[];
  video?: File | null;
  removeVideo?: boolean;
};

/** A multipart body: new photo files as photos[], the kept photos as JSON, and the video. */
function listingForm(body: Record<string, unknown>, media: ListingMedia): FormData {
  const form = new FormData();
  for (const [key, value] of Object.entries(body)) {
    if (value === undefined) continue;
    form.set(key, key === 'attributes' ? JSON.stringify(value) : String(value ?? ''));
  }
  (media.photos ?? []).forEach((photo) => form.append('photos[]', photo));
  if (media.keep) form.set('keep_photos', JSON.stringify(media.keep));
  if (media.video) form.set('video', media.video);
  if (media.removeVideo) form.set('remove_video', '1');
  return form;
}

const hasFiles = (m: ListingMedia) => (m.photos?.length ?? 0) > 0 || !!m.video;
const jsonMedia = (m: ListingMedia) => ({ ...(m.keep ? { keep_photos: m.keep } : {}), ...(m.removeVideo ? { remove_video: true } : {}) });

/** A listing with the staged change of a live listing, if one is waiting for review. */
export type VendorListingDetail = VendorListing & {
  pending_revision: {
    id: number;
    data: Partial<Pick<VendorListing, 'title' | 'summary' | 'description' | 'locality_id' | 'attributes' | 'lat' | 'lng'>>;
    submitted_at: string;
    /** The photos in this waiting change, cover first. */
    photo_urls?: string[];
    video_url?: string | null;
  } | null;
};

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
  listing: (id: number, listingId: number) => api.get<VendorListingDetail>(`${base(id)}/listings/${listingId}`),
  createListing: (id: number, body: Record<string, unknown>, media: ListingMedia = {}) =>
    api.post<VendorListing>(`${base(id)}/listings`, hasFiles(media) ? listingForm(body, media) : body),
  updateListing: (id: number, listingId: number, body: Record<string, unknown>, media: ListingMedia = {}) => {
    const path = `${base(id)}/listings/${listingId}`;
    return hasFiles(media)
      ? api.putForm<VendorListing & { revision_pending?: boolean }>(path, listingForm(body, media))
      : api.put<VendorListing & { revision_pending?: boolean }>(path, { ...body, ...jsonMedia(media) });
  },
  submitListing: (id: number, listingId: number) => api.post<VendorListing>(`${base(id)}/listings/${listingId}/submit`),
  archiveListing: (id: number, listingId: number) => api.post<VendorListing>(`${base(id)}/listings/${listingId}/archive`),
  resumeListing: (id: number, listingId: number) => api.post<VendorListing>(`${base(id)}/listings/${listingId}/resume`),
  restoreListing: (id: number, listingId: number) => api.post<VendorListing>(`${base(id)}/listings/${listingId}/restore`),
  deleteListing: (id: number, listingId: number) => api.delete<{ id: number; deleted: boolean }>(`${base(id)}/listings/${listingId}`),

  banners: (id: number) => api.get<VendorBanner[]>(`${base(id)}/banners`),
  createBanner: (id: number, form: FormData) => api.post<VendorBanner>(`${base(id)}/banners`, form),
  updateBanner: (id: number, bannerId: number, form: FormData) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}`, form),
  withdrawBannerRevision: (id: number, bannerId: number) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}/revision/withdraw`),
  submitBanner: (id: number, bannerId: number) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}/submit`),
  withdrawBanner: (id: number, bannerId: number) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}/withdraw`),
  resumeBanner: (id: number, bannerId: number) => api.post<VendorBanner>(`${base(id)}/banners/${bannerId}/resume`),
  deleteBanner: (id: number, bannerId: number) => api.delete<{ deleted: boolean }>(`${base(id)}/banners/${bannerId}`),

  /** The Enquiries inbox, newest first. meta.new_count is the number still waiting for a reply. */
  async enquiries(id: number, query: { status?: EnquiryStatus | 'all'; page?: number; per_page?: number } = {}) {
    const { data, meta } = await api.getWithMeta<VendorEnquiry[]>(`${base(id)}/enquiries`, query);
    return { data, meta: meta as unknown as { page: number; total: number; total_pages: number; new_count: number } };
  },
  respondEnquiry: (id: number, enquiryId: number, body: { status: Exclude<EnquiryStatus, 'new'>; reply?: string }) =>
    api.post<VendorEnquiry>(`${base(id)}/enquiries/${enquiryId}/respond`, body),
};
