export interface City {
  id: number;
  name: string;
  slug: string;
}

export interface Locality {
  id: number;
  city_id: number;
  name: string;
  slug: string;
  lat: number | null;
  lng: number | null;
  listing_count: number;
}

export interface Amenity {
  id: number;
  name: string;
  slug: string;
  icon: string | null;
}

export interface PgSharingOption {
  id: number;
  /** Occupants sharing one room — 1 means private. */
  sharing: number;
  rent: number;
  deposit: number | null;
}

export interface Listing {
  id: number;
  type: 'flat' | 'room' | 'flatmate' | 'pg' | 'building';
  type_label: string;
  title: string;
  slug: string;
  headline: string;
  status: 'pending' | 'approved' | 'rejected';
  is_listed: boolean;
  /** Every spot filled by an active lease — only ever populated on GET /me/listings; defaults to false elsewhere. */
  is_rented: boolean;
  locality: string | null;
  locality_id: number;
  city: string | null;

  rent: number;
  deposit: number | null;
  typical_deposit: number;
  deposit_is_estimated: boolean;
  maintenance: number;
  move_in_total: number;
  /** Only meaningful when type === 'pg' — the canonical `rent` above is already the cheapest tier. */
  pg_sharing_options: PgSharingOption[];

  bhk: number | null;
  furnishing: 'unfurnished' | 'semi_furnished' | 'furnished';
  furnishing_label: string;
  meals_included: boolean | null;
  gender_preference: 'male' | 'female' | 'any';
  preferred_tenant: string | null;
  spots: number;
  available_from: string | null;

  photos: string[];
  photo_count: number;
  amenities: Amenity[];
  tags: string[];

  posted_at: string | null;
  bumped_at: string | null;
  recency_label: string;
  views: number;

  poster: { id: number | null; name: string | null; masked_name: string | null };

  is_favorite: boolean;
  contact_revealed: boolean;
  contact: string | null;

  // present only on the full detail view
  description?: string;
  lat?: number | null;
  lng?: number | null;
  metro_distance?: number | null;
  bus_distance?: number | null;
  grocery_distance?: number | null;
  hospital_distance?: number | null;
}

export interface PaginationMeta {
  page: number;
  per_page: number;
  total: number;
  total_pages: number;
  showing: string;
}

export interface Review {
  id: number;
  review_type: 'listing' | 'property_manager' | 'technician';
  author_name: string;
  overall_rating: number;
  dimensions: Record<string, number> | null;
  body: string | null;
  created_at: string;
}

export interface User {
  id: number;
  name: string;
  email: string | null;
  phone: string | null;
  phone_required?: boolean;
  roles: string[];
  /** Marketplace staff permissions (empty for everyone who is not marketplace staff). */
  permissions?: string[];
  reveals_used?: number;
  reveals_allowed?: number;
  listing_count?: number;
  favorite_count?: number;
  notification_preferences?: Record<string, boolean>;
}

export const ROLES = {
  SUPER_ADMIN: 'super_admin',
  MODERATOR: 'moderator',
  PROPERTY_MANAGER: 'property_manager',
  TENANT: 'tenant',
  TECHNICIAN: 'technician',
  USER: 'user',
  SUPPORT: 'support',
  BILLING: 'billing',
} as const;
