import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';

/// Mirrors webapp/src/pages/user/Messages.tsx's conversation list — pushed to
/// a full-screen thread on tap instead of a desktop split-pane, which suits a
/// phone screen better than shrinking the web layout down.
class MessagesScreen extends ConsumerWidget {
  const MessagesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(isSignedInProvider)) {
      return Scaffold(
        appBar: AppBar(title: const Text('Messages')),
        body: EmptyState(
          icon: Icons.forum_outlined,
          title: 'Sign in to see your messages',
          message: 'Conversations with property managers and owners will show up here.',
          actionLabel: 'Sign in',
          onAction: () => context.push('/login'),
        ),
      );
    }

    final conversations = ref.watch(conversationsProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Messages')),
      body: conversations.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => ErrorState(
          message: e is ApiException ? e.message : '$e',
          onRetry: () => ref.invalidate(conversationsProvider),
        ),
        data: (list) {
          if (list.isEmpty) {
            return const EmptyState(
              icon: Icons.chat_bubble_outline,
              title: 'No conversations yet',
              message: 'Message a property manager from a listing to start one.',
            );
          }
          return RefreshIndicator(
            color: Brand.amber,
            onRefresh: () async => ref.invalidate(conversationsProvider),
            child: ListView.separated(
              itemCount: list.length,
              separatorBuilder: (_, _) => const Divider(height: 1, color: Brand.hairline),
              itemBuilder: (_, i) {
                final c = list[i];
                return ListTile(
                  title: Text(c.otherParticipantName ?? 'Unknown', style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text(c.lastMessage ?? '', maxLines: 1, overflow: TextOverflow.ellipsis),
                  trailing: c.unreadCount > 0
                      ? Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(color: Brand.amber, borderRadius: BorderRadius.circular(999)),
                          child: Text('${c.unreadCount}',
                              style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: Brand.charcoal)),
                        )
                      : null,
                  onTap: () async {
                    await context.push('/messages/${c.id}');
                    ref.invalidate(conversationsProvider);
                  },
                );
              },
            ),
          );
        },
      ),
    );
  }
}
