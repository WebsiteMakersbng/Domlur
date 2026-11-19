import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../models/announcement.dart';
import '../../providers/providers.dart';
import '../../widgets/common.dart';
import 'pm_widgets.dart';

const _announcementTypes = {
  'notice': 'Notice',
  'water_shutdown': 'Water shutdown',
  'maintenance': 'Maintenance',
  'community': 'Community',
  'emergency': 'Emergency',
};

/// Mirrors webapp/src/pages/pm/PmAnnouncements.tsx.
class PmAnnouncementsTab extends ConsumerStatefulWidget {
  const PmAnnouncementsTab({super.key});

  @override
  ConsumerState<PmAnnouncementsTab> createState() => _PmAnnouncementsTabState();
}

class _PmAnnouncementsTabState extends ConsumerState<PmAnnouncementsTab> {
  final _titleCtrl = TextEditingController();
  final _bodyCtrl = TextEditingController();
  String _type = 'notice';
  int? _listingId;
  bool _posting = false;
  String? _error;

  @override
  void dispose() {
    _titleCtrl.dispose();
    _bodyCtrl.dispose();
    super.dispose();
  }

  Future<void> _post() async {
    if (_titleCtrl.text.trim().isEmpty || _bodyCtrl.text.trim().isEmpty) {
      setState(() => _error = 'Title and message are both required.');
      return;
    }
    setState(() {
      _posting = true;
      _error = null;
    });
    try {
      await ref.read(announcementsApiProvider).create(
            title: _titleCtrl.text.trim(),
            body: _bodyCtrl.text.trim(),
            type: _type,
            listingId: _listingId,
          );
      _titleCtrl.clear();
      _bodyCtrl.clear();
      setState(() {
        _type = 'notice';
        _listingId = null;
      });
      ref.invalidate(myAnnouncementsProvider);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _posting = false);
    }
  }

  Future<void> _remove(int id) async {
    try {
      await ref.read(announcementsApiProvider).remove(id);
      ref.invalidate(myAnnouncementsProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final announcements = ref.watch(myAnnouncementsProvider);
    final listings = ref.watch(myListingsProvider);

    return RefreshIndicator(
      color: Brand.amber,
      onRefresh: () async {
        ref.invalidate(myAnnouncementsProvider);
        ref.invalidate(myListingsProvider);
      },
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 90),
        children: [
          const PmTabHeader(title: 'Announcements'),
          PmCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (_error != null) ...[
                  Text(_error!, style: const TextStyle(fontSize: 12.5, color: Brand.danger)),
                  const SizedBox(height: 10),
                ],
                TextField(controller: _titleCtrl, decoration: const InputDecoration(hintText: 'Title')),
                const SizedBox(height: 10),
                DropdownButtonFormField<String>(
                  initialValue: _type,
                  isExpanded: true,
                  items: [for (final e in _announcementTypes.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
                  onChanged: (v) => setState(() => _type = v ?? 'notice'),
                ),
                const SizedBox(height: 10),
                listings.when(
                  loading: () => const LinearProgressIndicator(color: Brand.amber, minHeight: 2),
                  error: (_, _) => const SizedBox.shrink(),
                  data: (list) => PropertyPickerField(
                    listings: list,
                    selectedId: _listingId,
                    allowBroadcast: true,
                    broadcastLabel: 'Broadcast to all tenants',
                    hint: 'Select property (optional)',
                    onChanged: (v) => setState(() => _listingId = v),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: _bodyCtrl,
                  maxLines: 3,
                  decoration: const InputDecoration(hintText: 'Message'),
                ),
                const SizedBox(height: 12),
                SizedBox(
                  width: double.infinity,
                  child: ElevatedButton(
                    onPressed: _posting ? null : _post,
                    child: _posting
                        ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.2))
                        : const Text('Post announcement'),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 8),
          announcements.when(
            loading: () => const Padding(
              padding: EdgeInsets.symmetric(vertical: 20),
              child: Center(child: CircularProgressIndicator(color: Brand.amber)),
            ),
            error: (e, _) => Padding(
              padding: const EdgeInsets.symmetric(vertical: 12),
              child: Text(e is ApiException ? e.message : '$e', style: const TextStyle(color: Brand.danger)),
            ),
            data: (list) => list.isEmpty
                ? const Padding(
                    padding: EdgeInsets.symmetric(vertical: 20),
                    child: Text('No announcements yet.', style: TextStyle(color: Brand.muted)),
                  )
                : Column(
                    children: [
                      for (final a in list)
                        PmCard(
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Expanded(child: _AnnouncementBody(a)),
                              TextButton(
                                onPressed: () => _remove(a.id),
                                style: TextButton.styleFrom(foregroundColor: Brand.danger, padding: EdgeInsets.zero),
                                child: const Text('Delete', style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                              ),
                            ],
                          ),
                        ),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}

class _AnnouncementBody extends StatelessWidget {
  const _AnnouncementBody(this.a);
  final Announcement a;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(a.title, style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700)),
        const SizedBox(height: 3),
        Text(a.body, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
        const SizedBox(height: 4),
        Text(a.listingTitle ?? 'All tenants', style: const TextStyle(fontSize: 11.5, color: Brand.muted)),
      ],
    );
  }
}
