import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../models/application.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';

/// Mirrors webapp/src/pages/user/Applications.tsx.
class ApplicationsScreen extends ConsumerWidget {
  const ApplicationsScreen({super.key});

  static const _labels = {
    'applied': 'Applied',
    'under_review': 'Under review',
    'shortlisted': 'Shortlisted',
    'kyc_pending': 'KYC pending',
    'approved': 'Approved',
    'rejected': 'Rejected',
    'withdrawn': 'Withdrawn',
  };

  static const _colors = {
    'applied': Brand.muted,
    'under_review': Brand.amberDark,
    'shortlisted': Brand.amberDark,
    'kyc_pending': Brand.amberDark,
    'approved': Brand.success,
    'rejected': Brand.danger,
    'withdrawn': Brand.muted,
  };

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(isSignedInProvider)) {
      return Scaffold(
        appBar: AppBar(title: const Text('My applications')),
        body: EmptyState(
          icon: Icons.description_outlined,
          title: 'Sign in to see your applications',
          message: 'Applications you submit to rent a place will show up here.',
          actionLabel: 'Sign in',
          onAction: () => context.push('/login'),
        ),
      );
    }

    final applications = ref.watch(myApplicationsProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('My applications')),
      body: applications.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => ErrorState(
          message: e is ApiException ? e.message : '$e',
          onRetry: () => ref.invalidate(myApplicationsProvider),
        ),
        data: (list) {
          if (list.isEmpty) {
            return const EmptyState(
              icon: Icons.description_outlined,
              title: "You haven't applied yet",
              message: 'Apply to a listing from its detail page to track it here.',
            );
          }
          return RefreshIndicator(
            color: Brand.amber,
            onRefresh: () async {
              ref.invalidate(myApplicationsProvider);
              // A status flip to "approved" attaches the tenant role and
              // creates a lease server-side — re-sync the account itself too,
              // so "My Tenancy" appears the moment someone checks here rather
              // than needing an unrelated app restart first.
              await ref.read(sessionProvider.notifier).refresh();
            },
            child: ListView.separated(
              padding: const EdgeInsets.all(14),
              itemCount: list.length,
              separatorBuilder: (_, _) => const SizedBox(height: 10),
              itemBuilder: (_, i) => _ApplicationTile(app: list[i]),
            ),
          );
        },
      ),
    );
  }
}

class _ApplicationTile extends ConsumerWidget {
  const _ApplicationTile({required this.app});

  final PropertyApplication app;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    Future<void> withdraw() async {
      await ref.read(applicationsApiProvider).withdraw(app.id);
      ref.invalidate(myApplicationsProvider);
    }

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
                  onTap: () => context.push('/listing/${app.listingId}'),
                  child: Text(
                    app.listingTitle ?? 'Listing #${app.listingId}',
                    style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.ink, decoration: TextDecoration.underline),
                  ),
                ),
                const SizedBox(height: 4),
                Text('Applied ${app.createdAt.split('T').first}', style: const TextStyle(fontSize: 12, color: Brand.muted)),
              ],
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                decoration: BoxDecoration(
                  color: (ApplicationsScreen._colors[app.status] ?? Brand.muted).withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  ApplicationsScreen._labels[app.status] ?? app.status,
                  style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: ApplicationsScreen._colors[app.status] ?? Brand.muted),
                ),
              ),
              if (!app.isTerminal) ...[
                const SizedBox(height: 8),
                TextButton(
                  onPressed: withdraw,
                  style: TextButton.styleFrom(foregroundColor: Brand.danger, padding: EdgeInsets.zero, minimumSize: const Size(0, 0)),
                  child: const Text('Withdraw', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}

