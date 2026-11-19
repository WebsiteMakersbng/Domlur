import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../models/maintenance.dart';
import '../../providers/providers.dart';
import '../../widgets/common.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmMaintenance.tsx.
class PmMaintenanceTab extends ConsumerStatefulWidget {
  const PmMaintenanceTab({super.key});

  @override
  ConsumerState<PmMaintenanceTab> createState() => _PmMaintenanceTabState();
}

class _PmMaintenanceTabState extends ConsumerState<PmMaintenanceTab> {
  final _selectedTech = <int, int>{};
  int? _assigning;

  Future<void> _assign(MaintenanceTicket ticket) async {
    final techId = _selectedTech[ticket.id];
    if (techId == null) return;
    setState(() => _assigning = ticket.id);
    try {
      await ref.read(maintenanceApiProvider).assign(ticket.id, techId);
      ref.invalidate(myMaintenanceTicketsProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _assigning = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final tickets = ref.watch(myMaintenanceTicketsProvider);
    final technicians = ref.watch(pmTechniciansProvider);
    final activeTechnicians = technicians.valueOrNull?.where((t) => t.status == 'active').toList() ?? [];

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const PmTabHeader(title: 'Maintenance tickets'),
          Expanded(
            child: PmAsyncList<MaintenanceTicket>(
              value: tickets,
              onRefresh: () => ref.invalidate(myMaintenanceTicketsProvider),
              emptyIcon: Icons.build_outlined,
              emptyTitle: 'No tickets',
              emptyMessage: 'No tickets raised yet.',
              itemBuilder: (context, t) => PmCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(t.category[0].toUpperCase() + t.category.substring(1),
                                  style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700)),
                              const SizedBox(height: 3),
                              Text(
                                '${t.listingTitle ?? 'Listing #${t.listingId}'}${t.tenantName != null ? ' · ${t.tenantName}' : ''}'
                                '${t.tenantId != null ? ' (#${t.tenantId})' : ''}',
                                style: const TextStyle(fontSize: 12.5, color: Brand.muted),
                              ),
                              const SizedBox(height: 6),
                              Text(t.description, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
                              if (t.technicianNotes != null) ...[
                                const SizedBox(height: 4),
                                Text('Notes: ${t.technicianNotes}', style: const TextStyle(fontSize: 11.5, color: Brand.muted)),
                              ],
                            ],
                          ),
                        ),
                        PmStatusChip(t.status),
                      ],
                    ),
                    if (t.status == 'open') ...[
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          Expanded(
                            child: DropdownButtonFormField<int>(
                              initialValue: _selectedTech[t.id],
                              isExpanded: true,
                              hint: const Text('Assign technician…', style: TextStyle(fontSize: 13)),
                              items: [
                                for (final tech in activeTechnicians)
                                  DropdownMenuItem(value: tech.userId, child: Text(tech.name ?? 'Technician #${tech.userId}')),
                              ],
                              onChanged: (v) => setState(() => _selectedTech[t.id] = v ?? 0),
                            ),
                          ),
                          const SizedBox(width: 8),
                          PmActionButton(
                            label: 'Assign',
                            filled: true,
                            onPressed: (_selectedTech[t.id] == null || _assigning == t.id) ? null : () => _assign(t),
                          ),
                        ],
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
