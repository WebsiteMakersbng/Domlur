import '../core/api_client.dart';
import '../models/listing.dart';

/// Aggregate rating stats for a listing/PM/technician. Mirrors
/// webapp/src/api/reviews.ts's ReviewSummary.
class ReviewSummary {
  ReviewSummary({required this.count, required this.average, required this.dimensionAverages});

  final int count;
  final double? average;
  final Map<String, double?> dimensionAverages;

  factory ReviewSummary.fromJson(Map<String, dynamic> j) => ReviewSummary(
        count: j['count'] as int? ?? 0,
        average: (j['average'] as num?)?.toDouble(),
        dimensionAverages: ((j['dimension_averages'] as Map?) ?? const {})
            .map((k, v) => MapEntry(k as String, (v as num?)?.toDouble())),
      );
}

/// Public read + write. Mirrors webapp/src/api/reviews.ts exactly — used on
/// ListingDetail for the rating summary, the review list, and submitting a
/// new one.
class ReviewsApi {
  const ReviewsApi._();
  static const instance = ReviewsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<Review>> list({String? reviewType, int? listingId, int? revieweeUserId}) async {
    final r = await _c.get('/reviews', query: {
      'review_type': reviewType,
      'listing_id': listingId,
      'reviewee_user_id': revieweeUserId,
    });
    return r.list.map(Review.fromJson).toList();
  }

  Future<ReviewSummary> summary({String? reviewType, int? listingId, int? revieweeUserId}) async {
    final r = await _c.get('/reviews/summary', query: {
      'review_type': reviewType,
      'listing_id': listingId,
      'reviewee_user_id': revieweeUserId,
    });
    return ReviewSummary.fromJson(r.map);
  }

  Future<int> create({
    required String reviewType,
    int? listingId,
    int? revieweeUserId,
    required int overallRating,
    Map<String, int>? dimensions,
    String? body,
  }) async {
    final r = await _c.post('/reviews', body: {
      'review_type': reviewType,
      'listing_id': listingId,
      'reviewee_user_id': revieweeUserId,
      'overall_rating': overallRating,
      'dimensions': dimensions,
      'body': body,
    });
    return r.map['id'] as int;
  }
}

/// A review awaiting the PM's own approve/reject decision — could be about
/// their listing, their own reputation as a PM, or a technician they manage.
/// Mirrors webapp/src/api/pmReviews.ts's PmPendingReview.
class PmPendingReview {
  PmPendingReview({
    required this.id,
    required this.reviewType,
    required this.authorName,
    required this.listingTitle,
    required this.revieweeName,
    required this.overallRating,
    required this.dimensions,
    required this.body,
    required this.createdAt,
  });

  final int id;
  final String reviewType;
  final String? authorName;
  final String? listingTitle;
  final String? revieweeName;
  final int overallRating;
  final Map<String, int>? dimensions;
  final String? body;
  final String createdAt;

  factory PmPendingReview.fromJson(Map<String, dynamic> j) => PmPendingReview(
        id: j['id'] as int? ?? 0,
        reviewType: j['review_type'] as String? ?? 'listing',
        authorName: j['author_name'] as String?,
        listingTitle: j['listing_title'] as String?,
        revieweeName: j['reviewee_name'] as String?,
        overallRating: j['overall_rating'] as int? ?? 0,
        dimensions: (j['dimensions'] as Map?)?.cast<String, int>(),
        body: j['body'] as String?,
        createdAt: j['created_at'] as String? ?? '',
      );
}

/// Mirrors webapp/src/api/pmReviews.ts — moderation is PM-scoped, not admin.
class PmReviewsApi {
  const PmReviewsApi._();
  static const instance = PmReviewsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<PmPendingReview>> pending() async {
    final r = await _c.get('/pm/reviews/pending');
    return r.list.map(PmPendingReview.fromJson).toList();
  }

  Future<void> updateStatus(int id, String status) => _c.put('/pm/reviews/$id/status', body: {'status': status});
}
