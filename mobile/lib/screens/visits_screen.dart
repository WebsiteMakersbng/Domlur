import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../models/visit_request.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';

/// Mirrors webapp/src/pages/user/Visits.tsx.
class VisitsScreen extends ConsumerWidget {
  const VisitsScreen({super.key});

  static const _colors = {
    'requested': Brand.muted,
    'scheduled': Brand.amberDark,
    'completed': Brand.success,
    'cancelled': Brand.muted,
  };

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(isSignedInProvider)) {
      return Scaffold(
        appBar: AppBar(title: const Text('My visit requests')),
        body: EmptyState(
          icon: Icons.event_outlined,
          title: 'Sign in to see your visits',
          message: 'Visit requests you make from a listing page will show up here.',
          actionLabel: 'Sign in',
          onAction: () => context.push('/login'),
        ),
      );
    }

    final visits = ref.watch(myVisitsProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('My visit requests')),
      body: visits.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => ErrorState(
          message: e is ApiException ? e.message : '$e',
          onRetry: () => ref.invalidate(myVisitsProvider),
        ),
        data: (list) {
          if (list.isEmpty) {
            return const EmptyState(
              icon: Icons.event_outlined,
              title: 'No visits requested yet',
              message: 'Request a visit from a listing detail page to track it here.',
            );
          }
          return RefreshIndicator(
            color: Brand.amber,
            onRefresh: () async => ref.invalidate(myVisitsProvider),
            child: ListView.separated(
              padding: const EdgeInsets.all(14),
              itemCount: list.length,
              separatorBuilder: (_, _) => const SizedBox(height: 10),
              itemBuilder: (_, i) => _VisitTile(visit: list[i]),
            ),
          );
        },
      ),
    );
  }
}

class _VisitTile extends ConsumerWidget {
  const _VisitTile({required this.visit});

  final VisitRequest visit;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cancellable = visit.status == 'requested' || visit.status == 'scheduled';

    Future<void> cancel() async {
      await ref.read(visitsApiProvider).cancel(visit.id);
      ref.invalidate(myVisitsProvider);
    }

    final subtitle = visit.scheduledAt != null
        ? 'Scheduled for ${visit.scheduledAt}'
        : 'Requested ${visit.requestedAt.split('T').first}';

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Brand.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: Brand.hairline),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                GestureDetector(
                  onTap: () => context.push('/listing/${visit.listingId}'),
                  child: Text(
                    visit.listingTitle ?? 'Listing #${visit.listingId}',
                    style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.ink, decoration: TextDecoration.underline),
                  ),
                ),
                const SizedBox(height: 4),
                Text(subtitle, style: const TextStyle(fontSize: 12, color: Brand.muted)),
                if (visit.notes != null && visit.notes!.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text(visit.notes!, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
                ],
              ],
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                decoration: BoxDecoration(
                  color: (VisitsScreen._colors[visit.status] ?? Brand.muted).withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  visit.status,
                  style: TextStyle(
                      fontSize: 11, fontWeight: FontWeight.w800, color: VisitsScreen._colors[visit.status] ?? Brand.muted),
                ),
              ),
              if (cancellable) ...[
                const SizedBox(height: 8),
                TextButton(
                  onPressed: cancel,
                  style: TextButton.styleFrom(foregroundColor: Brand.danger, padding: EdgeInsets.zero, minimumSize: const Size(0, 0)),
                  child: const Text('Cancel', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}
