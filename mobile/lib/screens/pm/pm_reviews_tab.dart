import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../providers/providers.dart';
import '../../services/reviews_api.dart';
import '../../widgets/common.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmReviews.tsx.
class PmReviewsTab extends ConsumerStatefulWidget {
  const PmReviewsTab({super.key});

  @override
  ConsumerState<PmReviewsTab> createState() => _PmReviewsTabState();
}

class _PmReviewsTabState extends ConsumerState<PmReviewsTab> {
  int? _acting;

  Future<void> _moderate(PmPendingReview review, String status) async {
    setState(() => _acting = review.id);
    try {
      await ref.read(pmReviewsApiProvider).updateStatus(review.id, status);
      ref.invalidate(pmPendingReviewsProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _acting = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final reviews = ref.watch(pmPendingReviewsProvider);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const PmTabHeader(
            title: 'Pending reviews',
            subtitle: "Reviews about your listings, your work as a property manager, or a technician you "
                "manage — approve to publish, or reject if it's off-base.",
          ),
          Expanded(
            child: PmAsyncList<PmPendingReview>(
              value: reviews,
              onRefresh: () => ref.invalidate(pmPendingReviewsProvider),
              emptyIcon: Icons.star_border,
              emptyTitle: 'Nothing pending',
              emptyMessage: 'Nothing pending review.',
              itemBuilder: (context, r) => PmCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                '${r.reviewType.replaceAll('_', ' ')} — ${r.listingTitle ?? r.revieweeName ?? 'Domlur.com'}',
                                style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700),
                              ),
                              const SizedBox(height: 2),
                              Text('by ${r.authorName ?? 'Anonymous'}',
                                  style: const TextStyle(fontSize: 12, color: Brand.muted)),
                            ],
                          ),
                        ),
                        Text('★' * r.overallRating, style: const TextStyle(color: Brand.amberDark, fontWeight: FontWeight.w700)),
                      ],
                    ),
                    if (r.body != null && r.body!.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Text(r.body!, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
                    ],
                    const SizedBox(height: 10),
                    const Divider(height: 1, color: Brand.hairline),
                    const SizedBox(height: 10),
                    Row(
                      children: [
                        PmActionButton(
                          label: 'Approve',
                          icon: Icons.check,
                          onPressed: _acting == r.id ? null : () => _moderate(r, 'approved'),
                        ),
                        const SizedBox(width: 8),
                        PmActionButton(
                          label: 'Reject',
                          danger: true,
                          onPressed: _acting == r.id ? null : () => _moderate(r, 'rejected'),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
