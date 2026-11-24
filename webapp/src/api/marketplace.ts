import { api } from './client';
import type {
  CatalogCategory,
  CatalogCategoryDetail,
  CatalogListing,
  CatalogPage,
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
