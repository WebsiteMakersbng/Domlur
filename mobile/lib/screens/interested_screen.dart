import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';

/// Mirrors webapp/src/pages/user/Interested.tsx.
class InterestedScreen extends ConsumerWidget {
  const InterestedScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(isSignedInProvider)) {
      return Scaffold(
        appBar: AppBar(title: const Text('Interested')),
        body: EmptyState(
          icon: Icons.chat_bubble_outline,
          title: 'Sign in to see your interest',
          message: 'Listings you\'ve expressed interest in will show up here.',
          actionLabel: 'Sign in',
          onAction: () => context.push('/login'),
        ),
      );
    }

    final leads = ref.watch(myInterestedProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Interested')),
      body: leads.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => ErrorState(
          message: e is ApiException ? e.message : '$e',
          onRetry: () => ref.invalidate(myInterestedProvider),
        ),
        data: (list) {
          if (list.isEmpty) {
            return const EmptyState(
              icon: Icons.chat_bubble_outline,
              title: 'No interest expressed yet',
              message: "Tap \"I'm interested\" on a listing and it will show up here.",
            );
          }
          return RefreshIndicator(
            color: Brand.amber,
            onRefresh: () async => ref.invalidate(myInterestedProvider),
            child: ListView.separated(
              padding: const EdgeInsets.all(14),
              itemCount: list.length,
              separatorBuilder: (_, _) => const SizedBox(height: 10),
              itemBuilder: (_, i) {
                final lead = list[i];
                return Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: Brand.surface,
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: Brand.hairline),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Expanded(
                            child: GestureDetector(
                              onTap: () => context.push('/listing/${lead.listingId}'),
                              child: Text(
                                lead.listingTitle ?? 'Listing #${lead.listingId}',
                                style: const TextStyle(
                                    fontWeight: FontWeight.w700, color: Brand.ink, decoration: TextDecoration.underline),
                              ),
                            ),
                          ),
                          Text(lead.createdAt.split('T').first, style: const TextStyle(fontSize: 11, color: Brand.muted)),
                        ],
                      ),
                      if (lead.message != null && lead.message!.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        Text(lead.message!, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
                      ],
                    ],
                  ),
                );
              },
            ),
          );
        },
      ),
    );
  }
}
