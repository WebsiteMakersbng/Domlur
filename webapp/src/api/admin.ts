import { api } from './client';

export interface AdminUser {
  id: number;
  name: string;
  email: string | null;
  phone: string | null;
  status: 'active' | 'suspended';
  roles: string[];
  created_at: string;
}

export interface PendingListing {
  id: number;
  title: string;
  owner: string | null;
  locality: string | null;
  rent: number;
  created_at: string;
}

export interface AdminListingRow {
  id: number;
  title: string;
  type: 'flat' | 'room' | 'flatmate' | 'pg';
  status: 'pending' | 'approved' | 'rejected';
  owner: { id: number; name: string; phone: string | null } | null;
  locality: string | null;
  city: string | null;
  rent: number;
  deposit: number | null;
  bhk: number | null;
  furnishing: string;
  photo_count: number;
  photo_preview?: string | null;
  views: number;
  posted_at: string | null;
  bumped_at: string | null;
}

export interface ListingCountRow {
  owner_id: number;
  status: 'pending' | 'approved' | 'rejected';
  total: number;
}

export interface AuditLogEntry {
  id: number;
  actor_name: string;
  action: string;
  auditable_type: string | null;
  auditable_id: number | null;
  metadata: Record<string, unknown> | null;
  created_at: string;
}

export interface PendingReview {
  id: number;
  review_type: 'listing' | 'property_manager' | 'technician';
  author_name: string | null;
  listing_title: string | null;
  reviewee_name: string | null;
  overall_rating: number;
  dimensions: Record<string, number> | null;
  body: string | null;
  created_at: string;
}

export interface Coupon {
  id: number;
  code: string;
  type: 'percentage' | 'fixed';
  value: number;
  status: 'active' | 'inactive';
  expires_at: string | null;
  usage_limit: number | null;
}

export const adminApi = {
  users: (role?: string) => api.get<AdminUser[]>('/admin/users', { role }),
  updateUserRoles: (id: number, roles: string[]) => api.put<{ id: number; roles: string[] }>(`/admin/users/${id}/roles`, { roles }),
  updateUser: (id: number, input: { name?: string; phone?: string }) => api.put<AdminUser>(`/admin/users/${id}`, input),
  updateUserStatus: (id: number, status: 'active' | 'suspended') =>
    api.put<{ id: number; status: string }>(`/admin/users/${id}/status`, { status }),

  pendingListings: () => api.get<PendingListing[]>('/admin/listings/pending'),
  allListings: (params?: { status?: string; owner_id?: number }) => api.get<AdminListingRow[]>('/admin/listings', params),
  listingCounts: () => api.get<ListingCountRow[]>('/admin/listings/counts'),
  updateListingStatus: (id: number, status: 'approved' | 'rejected') =>
    api.put<{ id: number; status: string }>(`/admin/listings/${id}/status`, { status }),

  auditLog: () => api.get<AuditLogEntry[]>('/admin/audit-log'),

  pendingReviews: () => api.get<PendingReview[]>('/admin/reviews/pending'),

  coupons: () => api.get<Coupon[]>('/admin/coupons'),
  createCoupon: (input: { code: string; type: string; value: number; expires_at?: string; usage_limit?: number }) =>
    api.post<Coupon>('/admin/coupons', input),
  updateCoupon: (id: number, input: Partial<Pick<Coupon, 'value' | 'expires_at' | 'status'>>) =>
    api.put<Coupon>(`/admin/coupons/${id}`, input),
  deleteCoupon: (id: number) => api.delete(`/admin/coupons/${id}`),

  settings: () => api.get<Record<string, string>>('/settings'),
  updateSettings: (input: Record<string, string | boolean>) => api.post<Record<string, string>>('/settings', input),
};
