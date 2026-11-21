export type FieldType = 'text' | 'number' | 'select' | 'multiselect' | 'boolean';

export interface CatalogCategory {
  slug: string;
  name: string;
  description: string | null;
  icon: string | null;
  listing_count: number;
}

export interface CatalogFilter {
  key: string;
  label: string;
  type: FieldType;
  options: string[] | null;
}

export interface CatalogLocality {
  id: number;
  slug: string;
  name: string;
  listing_count: number;
}

export interface CatalogCategoryDetail {
  category: CatalogCategory;
  filters: CatalogFilter[];
  localities: CatalogLocality[];
}

export interface CatalogAttribute {
  key: string;
  label: string;
  type: FieldType;
  value: string | number | boolean | string[];
}

/** Exactly the fields the public API returns — it never includes contact details. */
export interface CatalogListing {
  id: number;
  slug: string;
  title: string;
  summary: string | null;
  description?: string | null;
  category: { slug: string; name: string };
  city: { slug: string; name: string } | null;
  locality: { id: number; slug: string; name: string } | null;
  attributes: CatalogAttribute[];
  published_at: string | null;
  refreshed_at: string | null;
}

export interface CatalogPage {
  total: number;
  page: number;
  per_page: number;
  last_page: number;
}
