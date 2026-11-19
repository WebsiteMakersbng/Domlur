import { api } from './client';
import type { Listing, PaginationMeta } from '@/types/models';

export interface ListingFilters {
  types: string[];
  bhks: number[];
  localityIds: number[];
  amenities: string[];
  furnishing: string[];
  rentMin?: number;
  rentMax?: number;
  depositMin?: number;
  depositMax?: number;
  gender?: string;
  q?: string;
  sort: 'relevance' | 'recent' | 'rent_asc' | 'rent_desc';
}

export const EMPTY_FILTERS: ListingFilters = {
  types: [],
  bhks: [],
  localityIds: [],
  amenities: [],
  furnishing: [],
  sort: 'relevance',
};

export function activeFilterCount(f: ListingFilters): number {
  return (
    f.types.length +
    f.bhks.length +
    f.localityIds.length +
    f.amenities.length +
    f.furnishing.length +
    (f.rentMin != null || f.rentMax != null ? 1 : 0) +
    (f.depositMin != null || f.depositMax != null ? 1 : 0) +
    (f.gender != null && f.gender !== 'any' ? 1 : 0)
  );
}

export interface ListingsPage {
  data: Listing[];
  meta: PaginationMeta;
}

async function listListings(filters: Partial<ListingFilters>, page: number, perPage = 20): Promise<ListingsPage> {
  const { data, meta } = await api.getWithMeta<Listing[]>('/listings', {
    type: filters.types,
    bhk: filters.bhks,
    locality_id: filters.localityIds,
    amenity: filters.amenities,
    furnishing: filters.furnishing,
    rent_min: filters.rentMin,
    rent_max: filters.rentMax,
    deposit_min: filters.depositMin,
    deposit_max: filters.depositMax,
    gender: filters.gender,
    q: filters.q,
    sort: filters.sort ?? 'relevance',
    page,
    per_page: perPage,
  });
  return { data, meta: meta as unknown as PaginationMeta };
}

export interface MyListingsFilters {
  archived?: boolean;
  search?: string;
  page?: number;
  per_page?: number;
}

export const listingsApi = {
  list: listListings,
  mine: (archived?: boolean) => api.get<Listing[]>('/me/listings', { archived }),
  // Opt-in paginated + searchable variant — same endpoint, only actually paginates
  // when `page` is present (see MeController::myListings()). Used by the My
  // Listings management page; `mine()` above stays as-is for every other caller
  // that just needs the PM's full listing list to populate a dropdown.
  minePaged: (filters: MyListingsFilters) => api.getWithMeta<Listing[]>('/me/listings', { ...filters }),
  // No `ids` deletes everything the PM owns (used elsewhere); with `ids`, only
  // that selected subset — backs the bulk archive/delete action.
  bulkDelete: (ids?: number[]) =>
    api.delete<{ deleted: number }>('/me/listings', ids && ids.length > 0 ? { ids } : undefined),
  get: (id: number | string) =>
    api.get<{ listing: Listing; similar: Listing[]; quota: { used: number; allowed: number } | null }>(
      `/listings/${id}`
    ),
  create: (form: FormData) => api.post<{ listing: Listing }>('/listings', form),
  update: (id: number, body: Record<string, unknown>) => api.put<{ listing: Listing }>(`/listings/${id}`, body),
  delete: (id: number) => api.delete(`/listings/${id}`),
  restore: (id: number) => api.post<{ restored: boolean }>(`/listings/${id}/restore`),
  // Named publish/unpublish, not list/unlist — this object already has a `list` key (the
  // public browse function above). A same-named second `list` here would silently shadow
  // it in the object literal (TS doesn't error on this), breaking public browse entirely.
  publish: (id: number) => api.post<{ is_listed: boolean }>(`/listings/${id}/list`),
  unpublish: (id: number) => api.post<{ is_listed: boolean }>(`/listings/${id}/unlist`),
  revealContact: (id: number) =>
    api.post<{ contact: { phone: string | null }; quota: { used: number; allowed: number } }>(
      `/listings/${id}/reveal-contact`
    ),
  photos: (id: number) => api.get<{ id: number; path: string }[]>(`/listings/${id}/photos`),
  addPhoto: (id: number, form: FormData) => api.post<{ id: number; path: string }>(`/listings/${id}/photos`, form),
  removePhoto: (photoId: number) => api.delete(`/listing-photos/${photoId}`),
};
