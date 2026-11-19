import { api } from './client';

export interface PmPendingReview {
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

export const pmReviewsApi = {
  pending: () => api.get<PmPendingReview[]>('/pm/reviews/pending'),
  updateStatus: (id: number, status: 'approved' | 'rejected') =>
    api.put<{ id: number; status: string }>(`/pm/reviews/${id}/status`, { status }),
};
