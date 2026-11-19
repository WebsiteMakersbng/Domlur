import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/config.dart';
import '../core/theme.dart';
import '../models/listing.dart';
import '../providers/providers.dart';
import '../services/listings_api.dart';
import '../widgets/common.dart';
import '../widgets/filter_sheet.dart';
import '../widgets/listing_card.dart';

class HomeScreen extends ConsumerStatefulWidget {
  const HomeScreen({super.key});

  @override
  ConsumerState<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends ConsumerState<HomeScreen> {
  final _scroll = ScrollController();
  final _searchCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_onScroll);
  }

  @override
  void dispose() {
    _scroll.removeListener(_onScroll);
    _scroll.dispose();
    _searchCtrl.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (_scroll.position.pixels >= _scroll.position.maxScrollExtent - 600) {
      ref.read(feedProvider.notifier).loadMore();
    }
  }

  Future<void> _toggleFavorite(Listing listing) async {
    if (!ref.read(isSignedInProvider)) {
      _promptSignIn('Sign in to save listings');
      return;
    }

    final next = !listing.isFavorite;
    ref.read(feedProvider.notifier).setFavorite(listing.id, next);

    try {
      final api = ref.read(listingsApiProvider);
      next ? await api.addFavorite(listing.id) : await api.removeFavorite(listing.id);
      ref.invalidate(favoritesProvider);
    } catch (_) {
      ref.read(feedProvider.notifier).setFavorite(listing.id, !next);
      if (mounted) showSnack(context, 'Could not update saved listings', error: true);
    }
  }

  void _promptSignIn(String message) {
    showSnack(context, message);
    context.push('/login');
  }

  @override
  Widget build(BuildContext context) {
    final feed = ref.watch(feedProvider);
    final filters = ref.watch(filtersProvider);

    return Scaffold(
      appBar: AppBar(
        titleSpacing: 16,
        title: Image.asset(AppConfig.wordmark, height: 30, fit: BoxFit.contain),
      ),
      body: RefreshIndicator(
        color: Brand.amber,
        onRefresh: () => ref.read(feedProvider.notifier).load(),
        child: CustomScrollView(
          controller: _scroll,
          slivers: [
            SliverToBoxAdapter(child: _SearchBar(controller: _searchCtrl)),
            SliverToBoxAdapter(child: _FilterBar(filters: filters)),

            if (feed.loading)
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(14, 4, 14, 14),
                sliver: SliverList.separated(
                  itemCount: 4,
                  separatorBuilder: _gap,
                  itemBuilder: _skeleton,
                ),
              )
            else if (feed.error != null)
              SliverFillRemaining(
                hasScrollBody: false,
                child: ErrorState(
                  message: feed.error!,
                  onRetry: () => ref.read(feedProvider.notifier).load(),
                ),
              )
            else if (feed.listings.isEmpty)
              SliverFillRemaining(
                hasScrollBody: false,
                child: EmptyState(
                  icon: Icons.search_off,
                  title: 'No matching homes',
                  message: 'Try widening your budget or clearing a few filters.',
                  actionLabel: filters.isEmpty ? null : 'Clear filters',
                  onAction: () => ref.read(filtersProvider.notifier).state = const ListingFilters(),
                ),
              )
            else ...[
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(18, 4, 18, 10),
                  child: Text(feed.showing, style: Theme.of(context).textTheme.bodySmall),
                ),
              ),
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(14, 0, 14, 8),
                sliver: SliverList.separated(
                  itemCount: feed.listings.length,
                  separatorBuilder: _gap,
                  itemBuilder: (_, i) {
                    final listing = feed.listings[i];
                    return ListingCard(
                      listing: listing,
                      onTap: () => context.push('/listing/${listing.id}'),
                      onFavorite: () => _toggleFavorite(listing),
                    );
                  },
                ),
              ),
              if (feed.loadingMore)
                const SliverToBoxAdapter(
                  child: Padding(
                    padding: EdgeInsets.symmetric(vertical: 24),
                    child: Center(
                      child: SizedBox(
                        width: 24,
                        height: 24,
                        child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.amber),
                      ),
                    ),
                  ),
                )
              else if (!feed.hasMore && feed.listings.length > 6)
                const SliverToBoxAdapter(
                  child: Padding(
                    padding: EdgeInsets.symmetric(vertical: 28),
                    child: Center(
                      child: Text("That's everything for now",
                          style: TextStyle(fontSize: 12.5, color: Brand.muted)),
                    ),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

Widget _gap(BuildContext _, int _) => const SizedBox(height: 14);
Widget _skeleton(BuildContext _, int _) => const ListingCardSkeleton();

class _SearchBar extends ConsumerWidget {
  const _SearchBar({required this.controller});

  final TextEditingController controller;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 10, 14, 8),
      child: TextField(
        controller: controller,
        textInputAction: TextInputAction.search,
        onSubmitted: (v) {
          final f = ref.read(filtersProvider);
          ref.read(filtersProvider.notifier).state =
              v.trim().isEmpty ? f.copyWith(clearQuery: true) : f.copyWith(q: v.trim());
        },
        decoration: InputDecoration(
          hintText: 'Search Koramangala, HSR Layout, Whitefield…',
          prefixIcon: const Icon(Icons.search, color: Brand.muted, size: 22),
          // Rebuilds on every keystroke so the clear button tracks the field.
          suffixIcon: ValueListenableBuilder<TextEditingValue>(
            valueListenable: controller,
            builder: (_, value, _) => value.text.isEmpty
                ? const SizedBox.shrink()
                : IconButton(
                    icon: const Icon(Icons.close, size: 18),
                    onPressed: () {
                      controller.clear();
                      ref.read(filtersProvider.notifier).state =
                          ref.read(filtersProvider).copyWith(clearQuery: true);
                    },
                  ),
          ),
        ),
      ),
    );
  }
}

class _FilterBar extends ConsumerWidget {
  const _FilterBar({required this.filters});

  final ListingFilters filters;

  static const _sortLabels = {
    'relevance': 'Relevance',
    'recent': 'Newest',
    'rent_asc': 'Price: Low to High',
    'rent_desc': 'Price: High to Low',
  };

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return SizedBox(
      height: 48,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 14),
        children: [
          _Btn(
            label: filters.activeCount > 0 ? 'Filters · ${filters.activeCount}' : 'Filters',
            icon: Icons.tune,
            active: filters.activeCount > 0,
            onTap: () => showFilterSheet(context, ref),
          ),
          const SizedBox(width: 8),
          _Btn(
            label: _sortLabels[filters.sort] ?? 'Relevance',
            icon: Icons.swap_vert,
            onTap: () => _pickSort(context, ref),
          ),
          const SizedBox(width: 8),
          _Quick(label: 'Flats', type: 'flat', filters: filters),
          const SizedBox(width: 8),
          _Quick(label: 'Flatmates', type: 'flatmate', filters: filters),
          const SizedBox(width: 8),
          _Quick(label: 'Rooms', type: 'room', filters: filters),
          const SizedBox(width: 8),
          _Quick(label: 'PG', type: 'pg', filters: filters),
          const SizedBox(width: 14),
        ],
      ),
    );
  }

  void _pickSort(BuildContext context, WidgetRef ref) {
    showModalBottomSheet(
      context: context,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (_) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(20, 18, 20, 8),
              child: Align(
                alignment: Alignment.centerLeft,
                child: Text('Sort by', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
              ),
            ),
            for (final e in _sortLabels.entries)
              ListTile(
                title: Text(
                  e.value,
                  style: TextStyle(
                    fontSize: 14.5,
                    fontWeight: filters.sort == e.key ? FontWeight.w700 : FontWeight.w400,
                  ),
                ),
                trailing: filters.sort == e.key
                    ? const Icon(Icons.check_circle, color: Brand.amberDark, size: 21)
                    : const Icon(Icons.circle_outlined, color: Brand.hairline, size: 21),
                onTap: () {
                  ref.read(filtersProvider.notifier).state = filters.copyWith(sort: e.key);
                  Navigator.pop(context);
                },
              ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
  }
}

class _Btn extends StatelessWidget {
  const _Btn({required this.label, required this.icon, required this.onTap, this.active = false});

  final String label;
  final IconData icon;
  final VoidCallback onTap;
  final bool active;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(9),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 9),
          decoration: BoxDecoration(
            color: active ? Brand.charcoal : Brand.surface,
            border: Border.all(color: active ? Brand.charcoal : Brand.hairline),
            borderRadius: BorderRadius.circular(9),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: 15, color: active ? Colors.white : Brand.charcoalSoft),
              const SizedBox(width: 6),
              Text(
                label,
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: active ? Colors.white : Brand.charcoalSoft,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Quick extends ConsumerWidget {
  const _Quick({required this.label, required this.type, required this.filters});

  final String label;
  final String type;
  final ListingFilters filters;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final on = filters.types.contains(type);

    return Center(
      child: InkWell(
        borderRadius: BorderRadius.circular(9),
        onTap: () {
          final next = [...filters.types];
          on ? next.remove(type) : next.add(type);
          ref.read(filtersProvider.notifier).state = filters.copyWith(types: next);
        },
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
          decoration: BoxDecoration(
            color: on ? Brand.amberSoft : Brand.surface,
            border: Border.all(color: on ? Brand.amber : Brand.hairline),
            borderRadius: BorderRadius.circular(9),
          ),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: on ? Brand.charcoal : Brand.charcoalSoft,
            ),
          ),
        ),
      ),
    );
  }
}
