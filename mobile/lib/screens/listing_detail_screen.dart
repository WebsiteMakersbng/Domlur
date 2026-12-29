import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:share_plus/share_plus.dart';

import '../core/api_client.dart';
import '../core/config.dart';
import '../core/formatters.dart';
import '../core/theme.dart';
import '../models/listing.dart';
import '../providers/providers.dart';
import '../services/listings_api.dart';
import '../services/reviews_api.dart';
import '../widgets/common.dart';
import '../widgets/listing_card.dart';
import '../widgets/listing_map.dart';

final _reviewsProvider = FutureProvider.family<List<Review>, int>(
  (ref, listingId) => ref.read(reviewsApiProvider).list(reviewType: 'listing', listingId: listingId),
);

final _reviewSummaryProvider = FutureProvider.family<ReviewSummary, int>(
  (ref, listingId) => ref.read(reviewsApiProvider).summary(reviewType: 'listing', listingId: listingId),
);

class ListingDetailScreen extends ConsumerStatefulWidget {
  const ListingDetailScreen({super.key, required this.id});

  final int id;

  @override
  ConsumerState<ListingDetailScreen> createState() => _ListingDetailScreenState();
}

class _ListingDetailScreenState extends ConsumerState<ListingDetailScreen> {
  bool? _favoriteOverride;
  bool _sending = false;
  bool _applying = false;
  bool _schedulingVisit = false;

  void _askSignIn(String reason) {
    showModalBottomSheet(
      context: context,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (_) => Padding(
        padding: const EdgeInsets.fromLTRB(24, 26, 24, 26),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.lock_open_rounded, size: 40, color: Brand.amberDark),
            const SizedBox(height: 14),
            Text(reason, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800), textAlign: TextAlign.center),
            const SizedBox(height: 8),
            const Text(
              'Browsing is always free — sign in only when you want to act.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 13.5, color: Brand.muted, height: 1.45),
            ),
            const SizedBox(height: 22),
            ElevatedButton(
              onPressed: () {
                Navigator.pop(context);
                context.push('/login');
              },
              child: const Text('Sign in'),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _toggleFavorite(Listing listing) async {
    if (!ref.read(isSignedInProvider)) {
      _askSignIn('Sign in to save listings');
      return;
    }

    final next = !(_favoriteOverride ?? listing.isFavorite);
    setState(() => _favoriteOverride = next);
    try {
      final api = ref.read(listingsApiProvider);
      next ? await api.addFavorite(listing.id) : await api.removeFavorite(listing.id);
      ref.read(feedProvider.notifier).setFavorite(listing.id, next);
      ref.invalidate(favoritesProvider);
    } catch (_) {
      if (mounted) setState(() => _favoriteOverride = !next);
    }
  }

  /// Signed-in users message the owner directly; guests (or a self-viewed
  /// listing) fall back to the same Express Interest lead form the web app
  /// uses — the API accepts a lead with no token at all.
  Future<void> _messageOwner(Listing listing) async {
    final currentUser = ref.read(currentUserProvider);
    if (currentUser != null && listing.poster.id == currentUser.id) return;

    if (currentUser == null) {
      _openInterestSheet(listing);
      return;
    }
    if (listing.poster.id == null) {
      showSnack(context, 'This listing has no owner to message.', error: true);
      return;
    }

    final body = await _promptForMessage(
      title: 'Message the owner',
      hint: 'Hi, I\'m interested in this place — is it still available?',
    );
    if (body == null || body.trim().isEmpty) return;

    setState(() => _sending = true);
    try {
      final conversation = await ref.read(messagesApiProvider).start(listing.poster.id!, body.trim());
      if (!mounted) return;
      showSnack(context, 'Message sent — the owner will reply here on Domlur.com.');
      context.push('/messages/${conversation.id}');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _applyToRent(Listing listing) async {
    if (!ref.read(isSignedInProvider)) {
      _askSignIn('Sign in to apply');
      return;
    }
    setState(() => _applying = true);
    try {
      await ref.read(applicationsApiProvider).apply(listing.id);
      ref.invalidate(myApplicationsProvider);
      if (mounted) showSnack(context, 'Application submitted — track it under "Applications".');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _applying = false);
    }
  }

  Future<void> _scheduleVisit(Listing listing) async {
    if (!ref.read(isSignedInProvider)) {
      _askSignIn('Sign in to schedule a visit');
      return;
    }
    final result = await showModalBottomSheet<_VisitPickResult>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (_) => const _VisitPickerSheet(),
    );
    if (result == null) return;

    setState(() => _schedulingVisit = true);
    try {
      await ref.read(visitsApiProvider).create(listing.id, preferredAt: result.at?.toIso8601String());
      ref.invalidate(myVisitsProvider);
      if (!mounted) return;
      showSnack(
        context,
        result.at != null
            ? 'Visit requested for ${DateFormat('d MMM, h:mm a').format(result.at!)} — the property manager will confirm.'
            : 'Visit requested — the property manager will confirm a time.',
      );
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _schedulingVisit = false);
    }
  }

  Future<void> _shareListing(Listing listing) async {
    await SharePlus.instance.share(
      ShareParams(
        text: '${listing.headline}\n${AppConfig.listingShareUrl(listing.id)}',
        subject: listing.headline,
      ),
    );
  }

  void _openInterestSheet(Listing listing) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (_) => Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
        child: _ExpressInterestSheet(listing: listing),
      ),
    );
  }

  Future<String?> _promptForMessage({required String title, required String hint}) {
    final ctrl = TextEditingController();
    return showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (sheetContext) => Padding(
        padding: EdgeInsets.fromLTRB(20, 20, 20, 20 + MediaQuery.of(sheetContext).viewInsets.bottom),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
            const SizedBox(height: 14),
            TextField(controller: ctrl, maxLines: 3, autofocus: true, decoration: InputDecoration(hintText: hint)),
            const SizedBox(height: 16),
            ElevatedButton(
              onPressed: () => Navigator.pop(sheetContext, ctrl.text),
              child: const Text('Send'),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final async = ref.watch(listingDetailProvider(widget.id));

    return Scaffold(
      body: async.when(
        loading: () => const Center(child: CircularProgressIndicator(color: Brand.amber)),
        error: (e, _) => Scaffold(
          appBar: AppBar(),
          body: ErrorState(
            message: e is ApiException ? e.message : '$e',
            onRetry: () => ref.invalidate(listingDetailProvider(widget.id)),
          ),
        ),
        data: (result) {
          final listing = result.listing;
          final isFav = _favoriteOverride ?? listing.isFavorite;

          return CustomScrollView(
            slivers: [
              _PhotoHeader(listing: listing, isFavorite: isFav, onFavorite: () => _toggleFavorite(listing)),
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(18, 18, 18, 120),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      _Header(listing: listing),
                      const SizedBox(height: 20),
                      _CostBreakdown(listing: listing),
                      const SizedBox(height: 24),
                      _Facts(listing: listing),
                      if (listing.description != null && listing.description!.isNotEmpty) ...[
                        const SizedBox(height: 24),
                        const SectionTitle('About this place'),
                        Text(listing.description!, style: Theme.of(context).textTheme.bodyMedium),
                      ],
                      if (listing.amenities.isNotEmpty) ...[
                        const SizedBox(height: 24),
                        const SectionTitle('Amenities'),
                        _Amenities(listing: listing),
                      ],
                      if (listing.hasCoordinates) ...[
                        const SizedBox(height: 24),
                        const SectionTitle('Location'),
                        ListingMap(lat: listing.lat!, lng: listing.lng!, title: listing.title),
                      ],
                      const SizedBox(height: 24),
                      _PosterCard(listing: listing),
                      const SizedBox(height: 28),
                      Consumer(
                        builder: (context, ref, _) => SectionTitle(
                          'Reviews',
                          trailing: ref.watch(_reviewSummaryProvider(listing.id)).maybeWhen(
                                data: (s) => s.count > 0
                                    ? Text(
                                        '★ ${s.average?.toStringAsFixed(1) ?? '–'} (${s.count})',
                                        style: const TextStyle(fontSize: 12.5, color: Brand.muted, fontWeight: FontWeight.w600),
                                      )
                                    : null,
                                orElse: () => null,
                              ),
                        ),
                      ),
                      const SizedBox(height: 4),
                      _ReviewsSection(listingId: listing.id),
                      if (result.similar.isNotEmpty) ...[
                        const SizedBox(height: 28),
                        SectionTitle('More in ${listing.locality ?? 'this area'}'),
                        SizedBox(
                          height: ListingCard.compactHeight,
                          child: ListView.separated(
                            scrollDirection: Axis.horizontal,
                            clipBehavior: Clip.none,
                            itemCount: result.similar.length,
                            separatorBuilder: (_, _) => const SizedBox(width: 12),
                            itemBuilder: (_, i) => SizedBox(
                              width: 290,
                              child: ListingCard(
                                listing: result.similar[i],
                                compact: true,
                                onTap: () => context.push('/listing/${result.similar[i].id}'),
                              ),
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              ),
            ],
          );
        },
      ),
      bottomSheet: isSelf(async, ref)
          ? null
          : async.maybeWhen(
              data: (result) => _ActionBar(
                listing: result.listing,
                busy: _sending,
                applying: _applying,
                schedulingVisit: _schedulingVisit,
                signedIn: ref.watch(isSignedInProvider),
                onMessage: () => _messageOwner(result.listing),
                onApply: () => _applyToRent(result.listing),
                onScheduleVisit: () => _scheduleVisit(result.listing),
                onShare: () => _shareListing(result.listing),
              ),
              orElse: () => null,
            ),
    );
  }

  bool isSelf(AsyncValue<ListingDetailResult> async, WidgetRef ref) {
    final currentId = ref.watch(currentUserProvider)?.id;
    return async.maybeWhen(data: (r) => currentId != null && currentId == r.listing.poster.id, orElse: () => false);
  }
}

class _ExpressInterestSheet extends ConsumerStatefulWidget {
  const _ExpressInterestSheet({required this.listing});

  final Listing listing;

  @override
  ConsumerState<_ExpressInterestSheet> createState() => _ExpressInterestSheetState();
}

class _ExpressInterestSheetState extends ConsumerState<_ExpressInterestSheet> {
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _messageCtrl = TextEditingController();
  bool _sending = false;
  String? _error;

  @override
  void dispose() {
    _nameCtrl.dispose();
    _phoneCtrl.dispose();
    _messageCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final signedIn = ref.read(isSignedInProvider);
    if (!signedIn && (_nameCtrl.text.trim().isEmpty || _phoneCtrl.text.trim().isEmpty)) {
      setState(() => _error = 'Enter your name and phone so the owner can reach you.');
      return;
    }
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      await ref.read(leadsApiProvider).create(
            listingId: widget.listing.id,
            name: _nameCtrl.text.trim().isEmpty ? null : _nameCtrl.text.trim(),
            phone: _phoneCtrl.text.trim().isEmpty ? null : _phoneCtrl.text.trim(),
            message: _messageCtrl.text.trim().isEmpty ? null : _messageCtrl.text.trim(),
            source: 'interest',
          );
      if (!mounted) return;
      Navigator.pop(context);
      showSnack(
        context,
        signedIn ? "Thanks — the owner will message you here on Domlur.com." : 'Thanks — the owner will be in touch.',
      );
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final signedIn = ref.watch(isSignedInProvider);
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 26),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Express interest', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          Text(
            signedIn
                ? "We'll notify the owner — they can message you right here on Domlur.com."
                : 'The owner will be in touch on the number you provide.',
            style: const TextStyle(fontSize: 13, color: Brand.muted),
          ),
          const SizedBox(height: 16),
          if (!signedIn) ...[
            TextField(controller: _nameCtrl, decoration: const InputDecoration(hintText: 'Your name')),
            const SizedBox(height: 10),
            TextField(
              controller: _phoneCtrl,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(hintText: 'Phone number'),
            ),
            const SizedBox(height: 10),
          ],
          TextField(
            controller: _messageCtrl,
            maxLines: 3,
            decoration: const InputDecoration(hintText: 'A short message (optional)'),
          ),
          if (_error != null) ...[
            const SizedBox(height: 10),
            Text(_error!, style: const TextStyle(fontSize: 12.5, color: Brand.danger)),
          ],
          const SizedBox(height: 16),
          ElevatedButton(
            onPressed: _sending ? null : _submit,
            child: _sending
                ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4))
                : const Text('Send'),
          ),
        ],
      ),
    );
  }
}

class _PhotoHeader extends StatefulWidget {
  const _PhotoHeader({required this.listing, required this.isFavorite, required this.onFavorite});

  final Listing listing;
  final bool isFavorite;
  final VoidCallback onFavorite;

  @override
  State<_PhotoHeader> createState() => _PhotoHeaderState();
}

class _PhotoHeaderState extends State<_PhotoHeader> {
  final _controller = PageController();
  int _index = 0;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final photos = widget.listing.photos;

    return SliverAppBar(
      expandedHeight: 300,
      pinned: true,
      backgroundColor: Brand.surface,
      leading: _RoundIcon(icon: Icons.arrow_back, onTap: () => Navigator.pop(context)),
      actions: [
        _RoundIcon(
          icon: widget.isFavorite ? Icons.favorite : Icons.favorite_border,
          color: widget.isFavorite ? Brand.danger : Brand.charcoal,
          onTap: widget.onFavorite,
        ),
        const SizedBox(width: 10),
      ],
      flexibleSpace: FlexibleSpaceBar(
        background: Stack(
          fit: StackFit.expand,
          children: [
            if (photos.isEmpty)
              Container(color: Brand.canvas, child: const Icon(Icons.apartment, size: 60, color: Brand.hairline))
            else
              PageView.builder(
                controller: _controller,
                itemCount: photos.length,
                onPageChanged: (i) => setState(() => _index = i),
                itemBuilder: (_, i) => CachedNetworkImage(
                  imageUrl: photos[i],
                  fit: BoxFit.cover,
                  placeholder: (_, _) => Container(color: Brand.canvas),
                  errorWidget: (_, _, _) => Container(color: Brand.canvas),
                ),
              ),
            if (photos.length > 1)
              Positioned(
                bottom: 14,
                right: 16,
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.62),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text('${_index + 1} / ${photos.length}',
                      style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600)),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _RoundIcon extends StatelessWidget {
  const _RoundIcon({required this.icon, required this.onTap, this.color});

  final IconData icon;
  final VoidCallback onTap;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Material(
        color: Colors.white.withValues(alpha: 0.94),
        shape: const CircleBorder(),
        child: InkWell(
          customBorder: const CircleBorder(),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(8),
            child: Icon(icon, size: 20, color: color ?? Brand.charcoal),
          ),
        ),
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.listing});

  final Listing listing;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
              decoration: BoxDecoration(
                color: Brand.typeColor(listing.type),
                borderRadius: BorderRadius.circular(20),
              ),
              child: Text(listing.typeLabel,
                  style: const TextStyle(color: Colors.white, fontSize: 11.5, fontWeight: FontWeight.w700)),
            ),
            const SizedBox(width: 10),
            Text(listing.recencyLabel, style: const TextStyle(fontSize: 12, color: Brand.muted)),
          ],
        ),
        const SizedBox(height: 12),
        Text(listing.headline, style: Theme.of(context).textTheme.headlineSmall),
        const SizedBox(height: 6),
        Row(
          children: [
            const Icon(Icons.location_on_outlined, size: 15, color: Brand.muted),
            const SizedBox(width: 4),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.only(top: 2, bottom: 10),
                child: Text(
                  [listing.locality, listing.city].whereType<String>().where((e) => e.isNotEmpty).join(', '),
                  style: const TextStyle(fontSize: 14, color: Brand.muted),
                ),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

/// The full move-in number, itemised. This is the thing FlatX makes you
/// work out for yourself.
class _CostBreakdown extends StatefulWidget {
  const _CostBreakdown({required this.listing});

  final Listing listing;

  @override
  State<_CostBreakdown> createState() => _CostBreakdownState();
}

class _CostBreakdownState extends State<_CostBreakdown> {
  @override
  Widget build(BuildContext context) {
    final listing = widget.listing;
    final isPg = listing.type == 'pg' && listing.pgSharingOptions.isNotEmpty;

    if (isPg) {
      return Column(
        children: [
          for (final opt in listing.pgSharingOptions)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: _buildBox(
                context,
                title: opt.sharing == 1 ? 'Private Room' : '${opt.sharing} Sharing',
                rent: opt.rent,
                deposit: opt.deposit,
                maintenance: listing.maintenance,
              ),
            ),
        ],
      );
    }

    return _buildBox(
      context,
      rent: listing.rent,
      deposit: listing.depositIsEstimated ? listing.typicalDeposit : (listing.deposit ?? 0),
      maintenance: listing.maintenance,
      depositIsEstimated: listing.depositIsEstimated,
    );
  }

  Widget _buildBox(
    BuildContext context, {
    String? title,
    required int rent,
    int? deposit,
    required int maintenance,
    bool depositIsEstimated = false,
  }) {
    final actualDeposit = deposit ?? (rent * 3);
    final isEst = depositIsEstimated || deposit == null;
    final moveInTotal = rent + actualDeposit + maintenance;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Brand.amberSoft,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: Brand.amber.withValues(alpha: 0.35)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (title != null) ...[
            Text(
              title,
              style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800, color: Brand.amberDark),
            ),
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 12),
              child: Divider(height: 1, color: Brand.amber),
            ),
          ],
          _row(context, 'Monthly rent', money(rent), bold: true),
          const SizedBox(height: 10),
          _row(
            context,
            isEst ? 'Security deposit (typical)' : 'Security deposit',
            isEst ? '~${money(actualDeposit)}' : money(actualDeposit),
          ),
          if (maintenance > 0) ...[
            const SizedBox(height: 10),
            _row(context, 'Maintenance', '${money(maintenance)}/mo'),
          ],
          const SizedBox(height: 10),
          _row(context, 'Brokerage', 'Zero', highlight: true),
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 12),
            child: Divider(height: 1, color: Brand.amber),
          ),
          Row(
            children: [
              const Expanded(
                child: Text('Total to move in',
                    style: TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: Brand.charcoal)),
              ),
              Text(money(moveInTotal),
                  style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: Brand.charcoal)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _row(BuildContext context, String label, String value, {bool bold = false, bool highlight = false}) {
    return Row(
      children: [
        Expanded(child: Text(label, style: const TextStyle(fontSize: 13.5, color: Brand.charcoalSoft))),
        Text(
          value,
          style: TextStyle(
            fontSize: bold ? 15 : 13.5,
            fontWeight: bold ? FontWeight.w800 : FontWeight.w600,
            color: highlight ? Brand.success : Brand.charcoal,
          ),
        ),
      ],
    );
  }
}



class _Facts extends StatelessWidget {
  const _Facts({required this.listing});

  final Listing listing;

  @override
  Widget build(BuildContext context) {
    final facts = <(IconData, String, String)>[
      if (listing.bhk != null) (Icons.meeting_room_outlined, 'Configuration', '${listing.bhk} BHK'),
      (Icons.chair_outlined, 'Furnishing', listing.furnishingLabel),
      if (listing.isShared)
        (Icons.event_seat_outlined, 'Open spots', '${listing.spots}')
      else
        (Icons.home_outlined, 'Type', 'Entire flat'),
      (
        Icons.people_outline,
        'Preferred',
        listing.genderPreference == 'any' ? 'Anyone' : labelFor(listing.genderPreference)
      ),
      if (listing.availableFrom != null)
        (Icons.calendar_today_outlined, 'Available', dateLabel(listing.availableFrom)),
      if (listing.preferredTenant != null) (Icons.badge_outlined, 'Suited to', listing.preferredTenant!),
      if (listing.mealsIncluded == true) (Icons.restaurant_outlined, 'Meals', 'Included'),
      (Icons.visibility_outlined, 'Views', '${listing.views}'),
      if (listing.metroDistance != null) (Icons.train_outlined, 'Nearest metro', '${listing.metroDistance} km'),
      if (listing.busDistance != null) (Icons.directions_bus_outlined, 'Nearest bus stop', '${listing.busDistance} km'),
      if (listing.groceryDistance != null)
        (Icons.local_grocery_store_outlined, 'Nearest grocery', '${listing.groceryDistance} km'),
      if (listing.hospitalDistance != null)
        (Icons.local_hospital_outlined, 'Nearest hospital', '${listing.hospitalDistance} km'),
    ];

    return GridView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      itemCount: facts.length,
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 2,
        childAspectRatio: 3.2,
        crossAxisSpacing: 12,
        mainAxisSpacing: 12,
      ),
      itemBuilder: (_, i) {
        final (icon, label, value) = facts[i];
        return Row(
          children: [
            Icon(icon, size: 19, color: Brand.muted),
            const SizedBox(width: 9),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Text(label, style: const TextStyle(fontSize: 11, color: Brand.muted)),
                  Text(value,
                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700, color: Brand.ink),
                      overflow: TextOverflow.ellipsis),
                ],
              ),
            ),
          ],
        );
      },
    );
  }
}

class _Amenities extends StatelessWidget {
  const _Amenities({required this.listing});

  final Listing listing;

  static const _icons = {
    'wifi': Icons.wifi,
    'parking': Icons.local_parking,
    'ac': Icons.ac_unit,
    'lift': Icons.elevator,
    'power_backup': Icons.bolt,
    'gym': Icons.fitness_center,
    'pool': Icons.pool,
    'security': Icons.shield_outlined,
    'water_purifier': Icons.water_drop_outlined,
    'washing_machine': Icons.local_laundry_service_outlined,
    'fridge': Icons.kitchen_outlined,
    'gated_community': Icons.apartment,
    'pets': Icons.pets,
    'non_veg_allowed': Icons.restaurant,
    'balcony': Icons.balcony_outlined,
    'housekeeping': Icons.cleaning_services_outlined,
  };

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: 10,
      runSpacing: 10,
      children: [
        for (final a in listing.amenities)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
            decoration: BoxDecoration(
              color: Brand.surface,
              border: Border.all(color: Brand.hairline),
              borderRadius: BorderRadius.circular(9),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(_icons[a.slug] ?? Icons.check, size: 15, color: Brand.charcoalSoft),
                const SizedBox(width: 7),
                Text(a.name, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
              ],
            ),
          ),
      ],
    );
  }
}

class _PosterCard extends StatelessWidget {
  const _PosterCard({required this.listing});

  final Listing listing;

  @override
  Widget build(BuildContext context) {
    final p = listing.poster;
    final displayName = p.name?.isNotEmpty == true ? p.name! : (p.maskedName ?? 'Domlur.com owner');
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Brand.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: Brand.hairline),
      ),
      child: Row(
        children: [
          CircleAvatar(
            radius: 24,
            backgroundColor: Brand.amberSoft,
            child: Text(p.initial,
                style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: Brand.charcoal)),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(displayName, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700), overflow: TextOverflow.ellipsis),
                const SizedBox(height: 3),
                Text(
                  listing.type == 'flat' ? 'Owner' : 'Current tenant',
                  style: const TextStyle(fontSize: 12.5, color: Brand.muted),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _ReviewsSection extends ConsumerWidget {
  const _ReviewsSection({required this.listingId});

  final int listingId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(_reviewsProvider(listingId));
    final signedIn = ref.watch(isSignedInProvider);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        async.when(
          loading: () => const Padding(
            padding: EdgeInsets.symmetric(vertical: 12),
            child: Center(child: CircularProgressIndicator(strokeWidth: 2, color: Brand.amber)),
          ),
          error: (e, _) => Text(
            e is ApiException ? e.message : 'Could not load reviews.',
            style: const TextStyle(fontSize: 13, color: Brand.muted),
          ),
          data: (reviews) => reviews.isEmpty
              ? const Text('No reviews yet.', style: TextStyle(fontSize: 13.5, color: Brand.muted))
              : Column(
                  children: [
                    for (final r in reviews.take(6))
                      Container(
                        margin: const EdgeInsets.only(bottom: 10),
                        padding: const EdgeInsets.all(14),
                        decoration: BoxDecoration(
                          color: Brand.surface,
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: Brand.hairline),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Expanded(
                                  child: Text(r.authorName,
                                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700)),
                                ),
                                Row(
                                  children: List.generate(
                                    5,
                                    (i) => Icon(
                                      i < r.overallRating ? Icons.star : Icons.star_border,
                                      size: 14,
                                      color: Brand.amberDark,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                            if (r.body != null && r.body!.isNotEmpty) ...[
                              const SizedBox(height: 6),
                              Text(r.body!, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
                            ],
                          ],
                        ),
                      ),
                  ],
                ),
        ),
        if (signedIn) ...[
          const SizedBox(height: 10),
          _WriteReviewForm(listingId: listingId),
        ],
      ],
    );
  }
}

class _WriteReviewForm extends ConsumerStatefulWidget {
  const _WriteReviewForm({required this.listingId});

  final int listingId;

  @override
  ConsumerState<_WriteReviewForm> createState() => _WriteReviewFormState();
}

class _WriteReviewFormState extends ConsumerState<_WriteReviewForm> {
  final _bodyCtrl = TextEditingController();
  int _rating = 5;
  bool _submitting = false;

  @override
  void dispose() {
    _bodyCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _submitting = true);
    try {
      await ref.read(reviewsApiProvider).create(
            reviewType: 'listing',
            listingId: widget.listingId,
            overallRating: _rating,
            body: _bodyCtrl.text.trim().isEmpty ? null : _bodyCtrl.text.trim(),
          );
      _bodyCtrl.clear();
      ref.invalidate(_reviewsProvider(widget.listingId));
      if (mounted) showSnack(context, 'Thanks — your review is in for approval.');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Brand.surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: Brand.hairline),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Leave a review', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700)),
          const SizedBox(height: 10),
          Row(
            children: List.generate(5, (i) {
              final starValue = i + 1;
              return IconButton(
                onPressed: () => setState(() => _rating = starValue),
                padding: EdgeInsets.zero,
                constraints: const BoxConstraints(minWidth: 32, minHeight: 32),
                icon: Icon(
                  starValue <= _rating ? Icons.star : Icons.star_border,
                  color: Brand.amberDark,
                  size: 24,
                ),
              );
            }),
          ),
          TextField(
            controller: _bodyCtrl,
            maxLines: 2,
            decoration: const InputDecoration(hintText: 'What was your experience like? (optional)'),
          ),
          const SizedBox(height: 10),
          ElevatedButton(
            onPressed: _submitting ? null : _submit,
            child: _submitting
                ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.2))
                : const Text('Submit review'),
          ),
        ],
      ),
    );
  }
}

class _ActionBar extends StatelessWidget {
  const _ActionBar({
    required this.listing,
    required this.busy,
    required this.applying,
    required this.schedulingVisit,
    required this.signedIn,
    required this.onMessage,
    required this.onApply,
    required this.onScheduleVisit,
    required this.onShare,
  });

  final Listing listing;
  final bool busy;
  final bool applying;
  final bool schedulingVisit;
  final bool signedIn;
  final VoidCallback onMessage;
  final VoidCallback onApply;
  final VoidCallback onScheduleVisit;
  final VoidCallback onShare;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: Brand.surface,
        border: Border(top: BorderSide(color: Brand.hairline)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(18, 12, 18, 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: applying ? null : onApply,
                      icon: applying
                          ? const SizedBox(width: 15, height: 15, child: CircularProgressIndicator(strokeWidth: 2))
                          : const Icon(Icons.assignment_turned_in_outlined, size: 17),
                      label: const Text('Apply to rent'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: schedulingVisit ? null : onScheduleVisit,
                      icon: schedulingVisit
                          ? const SizedBox(width: 15, height: 15, child: CircularProgressIndicator(strokeWidth: 2))
                          : const Icon(Icons.event_available_outlined, size: 17),
                      label: const Text('Schedule visit'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  IconButton(
                    onPressed: onShare,
                    style: IconButton.styleFrom(
                      side: const BorderSide(color: Brand.hairline),
                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                    ),
                    icon: const Icon(Icons.share_outlined, size: 19, color: Brand.charcoal),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(money(listing.rent), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                      const Text('per month', style: TextStyle(fontSize: 11.5, color: Brand.muted)),
                    ],
                  ),
                  const SizedBox(width: 18),
                  Expanded(
                    child: ElevatedButton.icon(
                      onPressed: busy ? null : onMessage,
                      style: ElevatedButton.styleFrom(minimumSize: const Size.fromHeight(50)),
                      icon: busy
                          ? const SizedBox(
                              width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Brand.charcoal))
                          : const Icon(Icons.chat_bubble_outline, size: 18),
                      label: Text(signedIn ? 'Message owner' : 'Express interest'),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Result of the visit date/time picker sheet — distinguishes "submitted with
/// no preferred time" (at: null) from "user dismissed the sheet" (sheet
/// returns null entirely, never constructs this class).
class _VisitPickResult {
  const _VisitPickResult(this.at);
  final DateTime? at;
}

class _VisitPickerSheet extends StatefulWidget {
  const _VisitPickerSheet();

  @override
  State<_VisitPickerSheet> createState() => _VisitPickerSheetState();
}

class _VisitPickerSheetState extends State<_VisitPickerSheet> {
  DateTime? _selected;

  Future<void> _pickDateTime() async {
    final now = DateTime.now();
    final date = await showDatePicker(
      context: context,
      initialDate: _selected ?? now,
      firstDate: now,
      lastDate: now.add(const Duration(days: 365)),
    );
    if (date == null || !mounted) return;
    final time = await showTimePicker(
      context: context,
      initialTime: _selected != null ? TimeOfDay.fromDateTime(_selected!) : TimeOfDay.fromDateTime(now),
    );
    if (time == null) return;
    setState(() => _selected = DateTime(date.year, date.month, date.day, time.hour, time.minute));
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 26),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Schedule a visit', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          const Text(
            'Pick a preferred time, or leave it open — the property manager will confirm.',
            style: TextStyle(fontSize: 13, color: Brand.muted, height: 1.4),
          ),
          const SizedBox(height: 16),
          InkWell(
            onTap: _pickDateTime,
            borderRadius: BorderRadius.circular(10),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
              decoration: BoxDecoration(
                border: Border.all(color: Brand.hairline),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Row(
                children: [
                  const Icon(Icons.calendar_today_outlined, size: 17, color: Brand.muted),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      _selected == null
                          ? 'Preferred date & time (optional)'
                          : DateFormat('d MMM yyyy, h:mm a').format(_selected!),
                      style: TextStyle(
                        fontSize: 14,
                        fontWeight: _selected == null ? FontWeight.w500 : FontWeight.w700,
                        color: _selected == null ? Brand.muted : Brand.ink,
                      ),
                    ),
                  ),
                  if (_selected != null)
                    InkWell(
                      onTap: () => setState(() => _selected = null),
                      child: const Icon(Icons.close, size: 17, color: Brand.muted),
                    ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 18),
          Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: () => Navigator.pop(context),
                  child: const Text('Cancel'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: ElevatedButton(
                  onPressed: () => Navigator.pop(context, _VisitPickResult(_selected)),
                  child: const Text('Request visit'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
