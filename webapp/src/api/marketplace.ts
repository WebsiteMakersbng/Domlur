import { api } from './client';
import type {
  CatalogCategory,
  CatalogCategoryDetail,
  CatalogListing,
  CatalogPage,
  PublicBanner,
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
