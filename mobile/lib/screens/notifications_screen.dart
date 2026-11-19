import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';

/// Mirrors webapp/src/pages/user/Notifications.tsx.
class NotificationsScreen extends ConsumerWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(isSignedInProvider)) {
      return Scaffold(
        appBar: AppBar(title: const Text('Notifications')),
        body: EmptyState(
          icon: Icons.notifications_none,
          title: 'Sign in to see notifications',
          message: 'Updates about your applications, visits, and leases will show up here.',
          actionLabel: 'Sign in',
          onAction: () => context.push('/login'),
        ),
      );
    }

    final notifications = ref.watch(myNotificationsProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Notifications')),
      body: notifications.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => ErrorState(
          message: e is ApiException ? e.message : '$e',
          onRetry: () => ref.invalidate(myNotificationsProvider),
        ),
        data: (list) {
          if (list.isEmpty) {
            return const EmptyState(
              icon: Icons.notifications_none,
              title: "You're all caught up",
              message: 'New notifications will show up here.',
            );
          }
          return RefreshIndicator(
            color: Brand.amber,
            onRefresh: () async {
              ref.invalidate(myNotificationsProvider);
              // Same reasoning as ApplicationsScreen's pull-to-refresh: an
              // "application_status" notification about an approval means
              // the account's roles just changed server-side too.
              await ref.read(sessionProvider.notifier).refresh();
            },
            child: ListView.separated(
              padding: const EdgeInsets.all(14),
              itemCount: list.length,
              separatorBuilder: (_, _) => const SizedBox(height: 8),
              itemBuilder: (_, i) {
                final n = list[i];
                return Material(
                  color: n.isRead ? Brand.surface : Brand.amberSoft,
                  borderRadius: BorderRadius.circular(14),
                  child: InkWell(
                    borderRadius: BorderRadius.circular(14),
                    onTap: n.isRead
                        ? null
                        : () async {
                            await ref.read(notificationsApiProvider).markRead(n.id);
                            ref.invalidate(myNotificationsProvider);
                          },
                    child: Container(
                      padding: const EdgeInsets.all(14),
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(color: n.isRead ? Brand.hairline : Brand.amber),
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Expanded(
                                child: Text(n.title, style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.ink)),
                              ),
                              Text(n.createdAt.split('T').first, style: const TextStyle(fontSize: 11, color: Brand.muted)),
                            ],
                          ),
                          const SizedBox(height: 4),
                          Text(n.message, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
                        ],
                      ),
                    ),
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
