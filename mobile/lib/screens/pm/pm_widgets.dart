import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../models/listing.dart';
import '../../widgets/common.dart';

/// Card shell every PM list row uses — keeps the 12 tabs visually consistent
/// without each one re-deriving the same border/padding/radius.
class PmCard extends StatelessWidget {
  const PmCard({super.key, required this.child, this.padding = const EdgeInsets.all(14)});

  final Widget child;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: Brand.surface,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: const BorderSide(color: Brand.hairline),
        ),
        child: Padding(
          padding: padding,
          child: child,
        ),
      ),
    );
  }
}

/// Status pill. Colour comes from the semantic group the status belongs to,
/// not the raw string, so a new status lands on a sensible default instead of
/// an unstyled chip.
class PmStatusChip extends StatelessWidget {
  const PmStatusChip(this.status, {super.key, this.color});

  final String status;
  final Color? color;

  static Color colorFor(String status) => switch (status) {
        'active' || 'approved' || 'verified' || 'paid' || 'completed' || 'closed' => Brand.success,
        'rejected' || 'terminated' || 'overdue' || 'cancelled' => Brand.danger,
        'pending' || 'applied' || 'under_review' || 'shortlisted' || 'kyc_pending' || 'requested' || 'scheduled' ||
        'open' || 'in_progress' =>
          Brand.amberDark,
        _ => Brand.muted,
      };

  @override
  Widget build(BuildContext context) {
    final c = color ?? colorFor(status);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        color: c.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        status.replaceAll('_', ' '),
        style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: c),
      ),
    );
  }
}

/// Small outlined action used across PM rows (View ledger, Documents, …).
class PmActionButton extends StatelessWidget {
  const PmActionButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.icon,
    this.danger = false,
    this.filled = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final IconData? icon;
  final bool danger;
  final bool filled;

  @override
  Widget build(BuildContext context) {
    final fg = danger ? Brand.danger : Brand.charcoal;
    final style = filled
        ? ElevatedButton.styleFrom(
            backgroundColor: Brand.amber,
            foregroundColor: Brand.charcoal,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            textStyle: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
            minimumSize: Size.zero,
            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          )
        : OutlinedButton.styleFrom(
            foregroundColor: fg,
            side: BorderSide(color: danger ? Brand.danger.withValues(alpha: 0.4) : Brand.hairline),
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            textStyle: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
            minimumSize: Size.zero,
            tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          );

    final child = icon == null
        ? Text(label)
        : Row(mainAxisSize: MainAxisSize.min, children: [
            Icon(icon, size: 15),
            const SizedBox(width: 6),
            Text(label),
          ]);

    return filled
        ? ElevatedButton(onPressed: onPressed, style: style, child: child)
        : OutlinedButton(onPressed: onPressed, style: style, child: child);
  }
}

/// Standard async list body: spinner, real error text with retry, empty state,
/// pull-to-refresh. Every PM tab renders through this so refresh and error
/// handling behave identically across all 12.
class PmAsyncList<T> extends ConsumerWidget {
  const PmAsyncList({
    super.key,
    required this.value,
    required this.onRefresh,
    required this.itemBuilder,
    required this.emptyTitle,
    required this.emptyMessage,
    this.emptyIcon = Icons.inbox_outlined,
    this.header,
    this.padding = const EdgeInsets.fromLTRB(16, 16, 16, 90),
  });

  final AsyncValue<List<T>> value;
  final VoidCallback onRefresh;
  final Widget Function(BuildContext, T) itemBuilder;
  final String emptyTitle;
  final String emptyMessage;
  final IconData emptyIcon;
  final Widget? header;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return value.when(
      loading: () => const Center(child: CircularProgressIndicator(color: Brand.amber)),
      error: (e, _) => ErrorState(
        message: e is ApiException ? e.message : '$e',
        onRetry: onRefresh,
      ),
      data: (items) => RefreshIndicator(
        color: Brand.amber,
        onRefresh: () async => onRefresh(),
        child: items.isEmpty && header == null
            ? Stack(children: [
                ListView(), // keeps pull-to-refresh reachable on an empty list
                EmptyState(icon: emptyIcon, title: emptyTitle, message: emptyMessage),
              ])
            : ListView(
                padding: padding,
                children: [
                  ?header,
                  if (items.isEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 28),
                      child: Text(
                        emptyMessage,
                        textAlign: TextAlign.center,
                        style: const TextStyle(fontSize: 13.5, color: Brand.muted),
                      ),
                    )
                  else
                    for (final item in items) itemBuilder(context, item),
                ],
              ),
      ),
    );
  }
}

/// Heading + optional trailing action, used at the top of most PM tabs.
class PmTabHeader extends StatelessWidget {
  const PmTabHeader({super.key, required this.title, this.subtitle, this.trailing});

  final String title;
  final String? subtitle;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800, color: Brand.ink)),
                if (subtitle != null) ...[
                  const SizedBox(height: 4),
                  Text(subtitle!, style: const TextStyle(fontSize: 12.5, color: Brand.muted, height: 1.4)),
                ],
              ],
            ),
          ),
          ?trailing,
        ],
      ),
    );
  }
}

/// Label/value row used by the deposit panel, ledger and reports.
class PmKeyValue extends StatelessWidget {
  const PmKeyValue(this.label, this.value, {super.key, this.valueColor, this.bold = false});

  final String label;
  final String value;
  final Color? valueColor;
  final bool bold;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        children: [
          Expanded(child: Text(label, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft))),
          Text(
            value,
            style: TextStyle(
              fontSize: 13,
              fontWeight: bold ? FontWeight.w800 : FontWeight.w600,
              color: valueColor ?? Brand.ink,
            ),
          ),
        ],
      ),
    );
  }
}

/// High-performance virtualized property selector that handles thousands of listings smoothly without blocking the UI thread.
class PropertyPickerField extends StatelessWidget {
  const PropertyPickerField({
    super.key,
    required this.listings,
    required this.selectedId,
    required this.onChanged,
    this.allowBroadcast = false,
    this.broadcastLabel = 'Broadcast to all properties',
    this.hint = 'Select property',
  });

  final List<Listing> listings;
  final int? selectedId;
  final ValueChanged<int?> onChanged;
  final bool allowBroadcast;
  final String broadcastLabel;
  final String hint;

  void _showPicker(BuildContext context) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Brand.surface,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (sheetContext) => _PropertyPickerModal(
        listings: listings,
        selectedId: selectedId,
        onChanged: (id) {
          onChanged(id);
          Navigator.pop(sheetContext);
        },
        allowBroadcast: allowBroadcast,
        broadcastLabel: broadcastLabel,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final selectedListing = selectedId == null
        ? null
        : listings.where((l) => l.id == selectedId).firstOrNull;

    final String displayText;
    final bool isPlaceholder;
    if (selectedId == null) {
      if (allowBroadcast) {
        displayText = broadcastLabel;
        isPlaceholder = false;
      } else {
        displayText = hint;
        isPlaceholder = true;
      }
    } else {
      displayText = selectedListing?.title ?? 'Listing #$selectedId';
      isPlaceholder = false;
    }

    return InkWell(
      onTap: () => _showPicker(context),
      borderRadius: BorderRadius.circular(12),
      child: InputDecorator(
        decoration: InputDecoration(
          hintText: hint,
          suffixIcon: const Icon(Icons.arrow_drop_down, color: Brand.muted),
          contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        ),
        child: Text(
          displayText,
          style: TextStyle(
            fontSize: 14.5,
            color: isPlaceholder ? Brand.muted : Brand.ink,
            fontWeight: isPlaceholder ? FontWeight.normal : FontWeight.w500,
          ),
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
      ),
    );
  }
}

class _PropertyPickerModal extends StatefulWidget {
  const _PropertyPickerModal({
    required this.listings,
    required this.selectedId,
    required this.onChanged,
    required this.allowBroadcast,
    required this.broadcastLabel,
  });

  final List<Listing> listings;
  final int? selectedId;
  final ValueChanged<int?> onChanged;
  final bool allowBroadcast;
  final String broadcastLabel;

  @override
  State<_PropertyPickerModal> createState() => _PropertyPickerModalState();
}

class _PropertyPickerModalState extends State<_PropertyPickerModal> {
  String _query = '';
  final _searchCtrl = TextEditingController();

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final q = _query.trim().toLowerCase();
    final filtered = q.isEmpty
        ? widget.listings
        : widget.listings.where((l) => l.title.toLowerCase().contains(q) || (l.locality ?? '').toLowerCase().contains(q)).toList();

    final showBroadcast = widget.allowBroadcast && q.isEmpty;
    final totalCount = filtered.length + (showBroadcast ? 1 : 0);

    return SafeArea(
      child: SizedBox(
        height: MediaQuery.of(context).size.height * 0.75,
        child: Padding(
          padding: EdgeInsets.fromLTRB(18, 18, 18, 18 + MediaQuery.of(context).viewInsets.bottom),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Expanded(
                    child: Text('Select Property', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                  ),
                  IconButton(
                    onPressed: () => Navigator.pop(context),
                    icon: const Icon(Icons.close, size: 20),
                    padding: EdgeInsets.zero,
                    constraints: const BoxConstraints(),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _searchCtrl,
                onChanged: (v) => setState(() => _query = v),
                autofocus: widget.listings.length > 15,
                decoration: InputDecoration(
                  hintText: 'Search properties...',
                  prefixIcon: const Icon(Icons.search, size: 20, color: Brand.muted),
                  suffixIcon: _query.isNotEmpty
                      ? IconButton(
                          icon: const Icon(Icons.clear, size: 18),
                          onPressed: () {
                            _searchCtrl.clear();
                            setState(() => _query = '');
                          },
                        )
                      : null,
                  contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                ),
              ),
              const SizedBox(height: 10),
              Expanded(
                child: totalCount == 0
                    ? const Center(child: Text('No matching properties found.', style: TextStyle(color: Brand.muted)))
                    : ListView.separated(
                        itemCount: totalCount,
                        separatorBuilder: (_, _) => const Divider(height: 1, color: Brand.hairline),
                        itemBuilder: (context, index) {
                          if (showBroadcast && index == 0) {
                            final isSelected = widget.selectedId == null;
                            return ListTile(
                              leading: Icon(
                                Icons.campaign_outlined,
                                color: isSelected ? Brand.amberDark : Brand.charcoalSoft,
                              ),
                              title: Text(
                                widget.broadcastLabel,
                                style: TextStyle(
                                  fontWeight: isSelected ? FontWeight.w800 : FontWeight.w600,
                                  color: isSelected ? Brand.amberDark : Brand.ink,
                                ),
                              ),
                              trailing: isSelected ? const Icon(Icons.check, color: Brand.amberDark) : null,
                              onTap: () => widget.onChanged(null),
                            );
                          }
                          final item = filtered[index - (showBroadcast ? 1 : 0)];
                          final isSelected = widget.selectedId == item.id;
                          return ListTile(
                            leading: Icon(
                              Icons.home_outlined,
                              color: isSelected ? Brand.amberDark : Brand.charcoalSoft,
                            ),
                            title: Text(
                              item.title,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontWeight: isSelected ? FontWeight.w800 : FontWeight.w600,
                                color: isSelected ? Brand.amberDark : Brand.ink,
                              ),
                            ),
                            subtitle: item.locality != null ? Text(item.locality!, style: const TextStyle(fontSize: 12, color: Brand.muted)) : null,
                            trailing: isSelected ? const Icon(Icons.check, color: Brand.amberDark) : null,
                            onTap: () => widget.onChanged(item.id),
                          );
                        },
                      ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
