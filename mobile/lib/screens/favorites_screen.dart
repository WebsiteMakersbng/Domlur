import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';
import '../widgets/listing_card.dart';

class FavoritesScreen extends ConsumerWidget {
  const FavoritesScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final signedIn = ref.watch(isSignedInProvider);
    final favorites = ref.watch(favoritesProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Saved')),
      body: !signedIn
          ? EmptyState(
              icon: Icons.favorite_border,
              title: 'Nothing saved yet',
              message: 'Sign in to keep track of the places you like.',
              actionLabel: 'Sign in',
              onAction: () => context.push('/login'),
            )
          : favorites.when(
              loading: () => ListView.separated(
                padding: const EdgeInsets.all(14),
                itemCount: 3,
                separatorBuilder: (_, _) => const SizedBox(height: 14),
                itemBuilder: (_, _) => const ListingCardSkeleton(),
              ),
              error: (e, _) => ErrorState(
                message: e is ApiException ? e.message : '$e',
                onRetry: () => ref.invalidate(favoritesProvider),
              ),
              data: (list) {
                if (list.isEmpty) {
                  return EmptyState(
                    icon: Icons.favorite_border,
                    title: 'No saved homes yet',
                    message: 'Tap the heart on any listing and it will show up here.',
                    actionLabel: 'Browse homes',
                    onAction: () => context.go('/'),
                  );
                }

                return RefreshIndicator(
                  color: Brand.amber,
                  onRefresh: () async => ref.invalidate(favoritesProvider),
                  child: ListView.separated(
                    padding: const EdgeInsets.all(14),
                    itemCount: list.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 14),
                    itemBuilder: (_, i) {
                      final listing = list[i];
                      return ListingCard(
                        listing: listing,
                        onTap: () => context.push('/listing/${listing.id}'),
                        onFavorite: () async {
                          await ref.read(listingsApiProvider).removeFavorite(listing.id);
                          ref.read(feedProvider.notifier).setFavorite(listing.id, false);
                          ref.invalidate(favoritesProvider);
                          if (context.mounted) showSnack(context, 'Removed from saved');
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
