import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/formatters.dart';
import '../../core/theme.dart';
import '../../models/visit_request.dart';
import '../../providers/providers.dart';
import '../../widgets/common.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmVisits.tsx — same scheduled/completed
/// actions, reusing myVisitsProvider since the API already scopes
/// GET /visit-requests to "mine as requester OR mine as listing owner".
class PmVisitsTab extends ConsumerStatefulWidget {
  const PmVisitsTab({super.key});

  @override
  ConsumerState<PmVisitsTab> createState() => _PmVisitsTabState();
}

class _PmVisitsTabState extends ConsumerState<PmVisitsTab> {
  final _scheduled = <int, DateTime>{};
  int? _acting;

  Future<void> _pickDateTime(VisitRequest v) async {
    final now = DateTime.now();
    final initial = _scheduled[v.id] ?? DateTime.tryParse(v.preferredAt ?? '') ?? now;
    final date = await showDatePicker(
      context: context,
      initialDate: initial.isBefore(now) ? now : initial,
      firstDate: now,
      lastDate: now.add(const Duration(days: 365)),
    );
    if (date == null || !mounted) return;
    final time = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(initial));
    if (time == null) return;
    setState(() => _scheduled[v.id] = DateTime(date.year, date.month, date.day, time.hour, time.minute));
  }

  Future<void> _confirm(VisitRequest v) async {
    final when = _scheduled[v.id] ?? DateTime.tryParse(v.preferredAt ?? '');
    if (when == null) return;
    setState(() => _acting = v.id);
    try {
      await ref.read(visitsApiProvider).updateStatus(v.id, 'scheduled', scheduledAt: when.toIso8601String());
      ref.invalidate(myVisitsProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _acting = null);
    }
  }

  Future<void> _complete(VisitRequest v) async {
    setState(() => _acting = v.id);
    try {
      await ref.read(visitsApiProvider).updateStatus(v.id, 'completed');
      ref.invalidate(myVisitsProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _acting = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final visits = ref.watch(myVisitsProvider);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const PmTabHeader(title: 'Visit requests'),
          Expanded(
            child: PmAsyncList<VisitRequest>(
              value: visits,
              onRefresh: () => ref.invalidate(myVisitsProvider),
              emptyIcon: Icons.event_outlined,
              emptyTitle: 'No visits',
              emptyMessage: 'No visit requests yet.',
              itemBuilder: (context, v) => PmCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(v.listingTitle ?? 'Listing #${v.listingId}',
                                  style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700)),
                              const SizedBox(height: 3),
                              Text('Requested by ${v.requesterName ?? 'a user'}',
                                  style: const TextStyle(fontSize: 12.5, color: Brand.muted)),
                              if (v.preferredAt != null) ...[
                                const SizedBox(height: 4),
                                Text('Preferred: ${shortDateTime(v.preferredAt)}',
                                    style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: Brand.amberDark)),
                              ],
                              if (v.notes != null && v.notes!.isNotEmpty) ...[
                                const SizedBox(height: 4),
                                Text(v.notes!, style: const TextStyle(fontSize: 12.5, color: Brand.charcoalSoft)),
                              ],
                            ],
                          ),
                        ),
                        PmStatusChip(v.status),
                      ],
                    ),
                    if (v.status == 'requested') ...[
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          Expanded(
                            child: InkWell(
                              onTap: () => _pickDateTime(v),
                              borderRadius: BorderRadius.circular(9),
                              child: Container(
                                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                                decoration: BoxDecoration(
                                  border: Border.all(color: Brand.hairline),
                                  borderRadius: BorderRadius.circular(9),
                                ),
                                child: Text(
                                  _scheduled[v.id] != null
                                      ? shortDateTime(_scheduled[v.id]!.toIso8601String())
                                      : (v.preferredAt != null ? shortDateTime(v.preferredAt) : 'Pick date & time'),
                                  style: const TextStyle(fontSize: 12.5),
                                ),
                              ),
                            ),
                          ),
                          const SizedBox(width: 8),
                          PmActionButton(
                            label: 'Confirm time',
                            filled: true,
                            onPressed: (_scheduled[v.id] == null && v.preferredAt == null) || _acting == v.id
                                ? null
                                : () => _confirm(v),
                          ),
                        ],
                      ),
                    ],
                    if (v.status == 'scheduled') ...[
                      const SizedBox(height: 10),
                      PmActionButton(
                        label: 'Mark completed',
                        onPressed: _acting == v.id ? null : () => _complete(v),
                      ),
                    ],
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
