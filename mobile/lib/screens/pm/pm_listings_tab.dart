import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../../core/api_client.dart';
import '../../core/formatters.dart';
import '../../core/theme.dart';
import '../../models/listing.dart';
import '../../providers/providers.dart';
import '../../widgets/common.dart';
import '../../widgets/document_list.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmListings.tsx's management list (the create/
/// edit form itself lives in PostListingScreen, reused via context.push
/// so the field logic — PG type, locality-driven location default, and so
/// on — exists in exactly one place).
class PmListingsTab extends ConsumerWidget {
  const PmListingsTab({super.key});

  Future<void> _delete(BuildContext context, WidgetRef ref, Listing listing) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Remove listing?'),
        content: Text('"${listing.title}" will be archived. You can restore it later.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogContext, false), child: const Text('Cancel')),
          TextButton(
            style: TextButton.styleFrom(foregroundColor: Brand.danger),
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Remove'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await ref.read(listingsApiProvider).delete(listing.id);
      ref.invalidate(pmListingsProvider);
      ref.read(feedProvider.notifier).load();
      if (context.mounted) showSnack(context, 'Listing removed.');
    } on ApiException catch (e) {
      if (context.mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _restore(BuildContext context, WidgetRef ref, Listing listing) async {
    try {
      await ref.read(listingsApiProvider).restore(listing.id);
      ref.invalidate(pmListingsProvider);
      if (context.mounted) showSnack(context, 'Listing restored.');
    } on ApiException catch (e) {
      if (context.mounted) showSnack(context, e.message, error: true);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final showArchived = ref.watch(pmShowArchivedProvider);
    final listings = ref.watch(pmListingsProvider);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          PmTabHeader(
            title: showArchived ? 'Archived listings' : 'My listings',
            trailing: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextButton(
                  onPressed: () => ref.read(pmShowArchivedProvider.notifier).state = !showArchived,
                  child: Text(showArchived ? 'Back to active' : 'View archived',
                      style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                ),
                if (!showArchived)
                  IconButton(
                    icon: const Icon(Icons.add_circle_outline, color: Brand.amberDark),
                    tooltip: 'New listing',
                    onPressed: () => context.push('/post'),
                  ),
              ],
            ),
          ),
          Expanded(
            child: PmAsyncList<Listing>(
              value: listings,
              onRefresh: () => ref.invalidate(pmListingsProvider),
              emptyIcon: Icons.home_work_outlined,
              emptyTitle: 'No listings',
              emptyMessage: showArchived ? 'No archived listings.' : 'No listings yet.',
              itemBuilder: (context, listing) => PmCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              InkWell(
                                onTap: () => context.push('/listing/${listing.id}'),
                                child: Text(listing.title,
                                    style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700)),
                              ),
                              const SizedBox(height: 3),
                              Text(
                                '${listing.locality ?? ''} · ${money(listing.rent)}/month · ${listing.views} views'
                                '${listing.availableFrom != null ? ' · Available ${shortDate(listing.availableFrom)}' : ''}',
                                style: const TextStyle(fontSize: 12, color: Brand.muted),
                              ),
                            ],
                          ),
                        ),
                        if (!showArchived) PmStatusChip(listing.status),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: showArchived
                          ? [PmActionButton(label: 'Restore', filled: true, onPressed: () => _restore(context, ref, listing))]
                          : [
                              PmActionButton(
                                label: 'Edit',
                                icon: Icons.edit_outlined,
                                onPressed: () => context.push('/post', extra: listing),
                              ),
                              PmActionButton(
                                label: 'Photos',
                                icon: Icons.photo_library_outlined,
                                onPressed: () => _showPhotosSheet(context, ref, listing),
                              ),
                              PmActionButton(
                                label: 'Documents',
                                icon: Icons.description_outlined,
                                onPressed: () => _showDocumentsSheet(context, listing),
                              ),
                              PmActionButton(
                                label: 'Delete',
                                danger: true,
                                onPressed: () => _delete(context, ref, listing),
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

  void _showPhotosSheet(BuildContext context, WidgetRef ref, Listing listing) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (_) => _PhotosSheet(listing: listing),
    );
  }

  void _showDocumentsSheet(BuildContext context, Listing listing) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Brand.surface,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (sheetContext) => SafeArea(
        child: SizedBox(
          height: MediaQuery.of(sheetContext).size.height * 0.75,
          child: Padding(
            padding: EdgeInsets.fromLTRB(20, 20, 20, 20 + MediaQuery.of(sheetContext).viewInsets.bottom),
            child: DocumentList(kind: DocumentKind.listing, id: listing.id),
          ),
        ),
      ),
    );
  }
}

class _PhotosSheet extends ConsumerStatefulWidget {
  const _PhotosSheet({required this.listing});
  final Listing listing;

  @override
  ConsumerState<_PhotosSheet> createState() => _PhotosSheetState();
}

class _PhotosSheetState extends ConsumerState<_PhotosSheet> {
  bool _uploading = false;

  Future<void> _add() async {
    final picked = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 82, maxWidth: 1600);
    if (picked == null) return;
    setState(() => _uploading = true);
    try {
      await ref.read(listingsApiProvider).addPhoto(widget.listing.id, picked.path);
      ref.invalidate(listingPhotosProvider(widget.listing.id));
      ref.invalidate(listingDetailProvider(widget.listing.id));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  Future<void> _remove(int photoId) async {
    try {
      await ref.read(listingsApiProvider).removePhoto(photoId);
      ref.invalidate(listingPhotosProvider(widget.listing.id));
      ref.invalidate(listingDetailProvider(widget.listing.id));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final photos = ref.watch(listingPhotosProvider(widget.listing.id));

    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.6,
      builder: (_, scrollController) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 20, 20, 26),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text('Photos — ${widget.listing.title}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
            const SizedBox(height: 14),
            Expanded(
              child: photos.when(
                loading: () => const Center(child: CircularProgressIndicator(color: Brand.amber)),
                error: (e, _) => Text(e is ApiException ? e.message : '$e', style: const TextStyle(color: Brand.danger)),
                data: (list) => GridView.builder(
                  controller: scrollController,
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 3,
                    crossAxisSpacing: 10,
                    mainAxisSpacing: 10,
                  ),
                  itemCount: list.length,
                  itemBuilder: (_, i) => Stack(
                    children: [
                      ClipRRect(
                        borderRadius: BorderRadius.circular(10),
                        child: Image.network(list[i].path, fit: BoxFit.cover, width: double.infinity, height: double.infinity),
                      ),
                      Positioned(
                        top: 4,
                        right: 4,
                        child: InkWell(
                          onTap: () => _remove(list[i].id),
                          child: Container(
                            padding: const EdgeInsets.all(3),
                            decoration: const BoxDecoration(color: Colors.black54, shape: BoxShape.circle),
                            child: const Icon(Icons.close, size: 14, color: Colors.white),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                onPressed: _uploading ? null : _add,
                icon: _uploading
                    ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2))
                    : const Icon(Icons.add_a_photo_outlined, size: 18),
                label: Text(_uploading ? 'Uploading…' : 'Add photo'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
