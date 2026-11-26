import { api } from './client';
import type {
  CatalogCategory,
  CatalogCategoryDetail,
  CatalogListing,
  CatalogPage,
  Enquiry,
  EnquiryInput,
  PublicBanner,
  ReportReason,
  RevealedContact,
} from '@/types/marketplace';

export interface CatalogQuery {
  category?: string;
  locality?: string;
  q?: string;
  sort?: 'recent' | 'title';
  page?: number;
  per_page?: number;
  /** Raw attribute filters, already shaped as `attr[key]` / `attr[key][min]` keys. */
  attr?: Record<string, string>;
}

export const marketplaceApi = {
  categories: () => api.get<CatalogCategory[]>('/marketplace/categories'),
  category: (slug: string) => api.get<CatalogCategoryDetail>(`/marketplace/categories/${encodeURIComponent(slug)}`),
  async listings(query: CatalogQuery) {
    const { attr, ...rest } = query;
    const { data, meta } = await api.getWithMeta<CatalogListing[]>('/marketplace/listings', { ...rest, ...(attr ?? {}) });
    return { data, meta: meta as unknown as CatalogPage };
  },
  /** The live listings among these slugs (the Saved page). One taken down or expired is simply not returned. */
  async listingsBySlug(slugs: string[]) {
    const batches = Array.from({ length: Math.ceil(slugs.length / 48) }, (_, i) => slugs.slice(i * 48, (i + 1) * 48));
    const rows = await Promise.all(batches.map((batch) => api.get<CatalogListing[]>('/marketplace/listings', { slugs: batch, per_page: 48 })));
    return rows.flat();
  },
  /** The newest listing of each featured category (the home page row), in one request. */
  featured: () => api.get<CatalogListing[]>('/marketplace/featured'),
  banners: (placement = 'home_top') => api.get<PublicBanner[]>('/marketplace/banners', { placement }),
  listing: (slug: string) => api.get<CatalogListing>(`/marketplace/listings/${encodeURIComponent(slug)}`),
};

export const contactApi = {
  /** Spends one distinct unlock (free if already unlocked this period) and returns the private contact. Never cached. */
  reveal: (slug: string) => api.post<RevealedContact>(`/marketplace/listings/${encodeURIComponent(slug)}/reveal-contact`, {}),
  /** Re-opens an ALREADY unlocked contact. 409 not_revealed when locked; it can never spend an unlock. */
  reopen: (slug: string) => api.get<RevealedContact>(`/marketplace/listings/${encodeURIComponent(slug)}/contact`),
};

export const reportApi = {
  reasons: () => api.get<ReportReason[]>('/marketplace/report-reasons'),
  /** One open report per person per listing (409 already_reported). Does not change the listing. */
  report: (slug: string, body: { reason_code: string; details?: string }) =>
    api.post<{ id: number; status: string }>(`/marketplace/listings/${encodeURIComponent(slug)}/report`, body),
};

export const enquiryApi = {
  /** Book a site visit or make an offer. Free when signed in; 409 enquiry_already_open while one of that kind is open. */
  create: (slug: string, body: EnquiryInput) => api.post<Enquiry>(`/marketplace/listings/${encodeURIComponent(slug)}/enquiries`, body),
  /** The signed-in customer's own requests, newest first. */
  mine: () => api.get<Enquiry[]>('/marketplace/enquiries'),
};
