import { api } from './client';
import type { Review } from '@/types/models';

export interface ReviewSummary {
  count: number;
  average: number | null;
  dimension_averages: Record<string, number | null>;
}

export const reviewsApi = {
  list: (params: { review_type?: string; listing_id?: number; reviewee_user_id?: number }) =>
    api.get<Review[]>('/reviews', params),
  summary: (params: { review_type?: string; listing_id?: number; reviewee_user_id?: number }) =>
    api.get<ReviewSummary>('/reviews/summary', params),
  create: (input: {
    review_type: 'listing' | 'property_manager' | 'technician';
    listing_id?: number;
    reviewee_user_id?: number;
    overall_rating: number;
    dimensions?: Record<string, number>;
    body?: string;
  }) => api.post<{ id: number }>('/reviews', input),
};
