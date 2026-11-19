import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/theme.dart';
import '../../providers/providers.dart';
import '../../services/reports_api.dart';
import 'pm_widgets.dart';

const _sortLabels = {
  'views': 'Sort by views',
  'leads_count': 'Sort by leads',
  'applications_count': 'Sort by applications',
  'reviews_count': 'Sort by reviews',
};

/// Mirrors webapp/src/pages/pm/PmReports.tsx — same three sections
/// (occupancy stats, tenants + maintenance breakdown, sortable property
/// performance), laid out as stacked cards instead of an HTML table since a
/// 6-column table doesn't fit a phone width.
class PmReportsTab extends ConsumerStatefulWidget {
  const PmReportsTab({super.key});

  @override
  ConsumerState<PmReportsTab> createState() => _PmReportsTabState();
}

class _PmReportsTabState extends ConsumerState<PmReportsTab> {
  String _sortKey = 'views';

  @override
  Widget build(BuildContext context) {
    final occupancy = ref.watch(pmOccupancyReportProvider);
    final maintenance = ref.watch(pmMaintenanceReportProvider);
    final performance = ref.watch(pmPerformanceReportProvider);
    final leases = ref.watch(pmLeasesProvider);

    final sortedPerformance = [...performance.valueOrNull ?? const <PropertyPerformanceRow>[]]
      ..sort((a, b) => b.metric(_sortKey).compareTo(a.metric(_sortKey)));

    Future<void> refresh() async {
      ref.invalidate(pmOccupancyReportProvider);
      ref.invalidate(pmMaintenanceReportProvider);
      ref.invalidate(pmPerformanceReportProvider);
      ref.invalidate(pmLeasesProvider);
    }

    return RefreshIndicator(
      color: Brand.amber,
      onRefresh: refresh,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 90),
        children: [
          const PmTabHeader(title: 'Reports'),
          GridView.count(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            crossAxisCount: 3,
            childAspectRatio: 0.95,
            crossAxisSpacing: 10,
            mainAxisSpacing: 10,
            children: [
              _StatCard('Total listings', occupancy.valueOrNull?.totalListings.toString() ?? '—'),
              _StatCard('Active leases', occupancy.valueOrNull?.activeLeases.toString() ?? '—'),
              _StatCard('Occupancy rate', occupancy.hasValue ? '${occupancy.value!.occupancyRate}%' : '—'),
            ],
          ),
          const SizedBox(height: 20),
          const Text('Tenants', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800)),
          const SizedBox(height: 10),
          PmCard(
            child: leases.valueOrNull == null || leases.valueOrNull!.isEmpty
                ? const Text('No tenants yet.', style: TextStyle(fontSize: 13, color: Brand.muted))
                : Column(
                    children: [
                      for (final l in leases.value!)
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: 4),
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(l.tenantName ?? 'Tenant', style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700)),
                                    Text(l.listingTitle ?? '', style: const TextStyle(fontSize: 11.5, color: Brand.muted)),
                                  ],
                                ),
                              ),
                              PmStatusChip(l.status),
                            ],
                          ),
                        ),
                    ],
                  ),
          ),
          const SizedBox(height: 20),
          const Text('Maintenance', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800)),
          const SizedBox(height: 10),
          PmCard(
            child: maintenance.valueOrNull == null
                ? const SizedBox(height: 20, child: Center(child: CircularProgressIndicator(strokeWidth: 2, color: Brand.amber)))
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${maintenance.value!.total} tickets total', style: const TextStyle(fontSize: 12.5, color: Brand.muted)),
                      const SizedBox(height: 10),
                      _MaintenanceGroup('Status', maintenance.value!.byStatus),
                      _MaintenanceGroup('Category', maintenance.value!.byCategory),
                      _MaintenanceGroup('Urgency', maintenance.value!.byUrgency),
                    ],
                  ),
          ),
          const SizedBox(height: 20),
          Row(
            children: [
              const Expanded(child: Text('Property performance', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800))),
              DropdownButton<String>(
                value: _sortKey,
                underline: const SizedBox.shrink(),
                style: const TextStyle(fontSize: 12.5, color: Brand.charcoalSoft),
                items: [for (final e in _sortLabels.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
                onChanged: (v) => setState(() => _sortKey = v ?? _sortKey),
              ),
            ],
          ),
          const SizedBox(height: 10),
          if (sortedPerformance.isEmpty)
            const PmCard(child: Text('No listings yet.', style: TextStyle(fontSize: 13, color: Brand.muted)))
          else
            for (final row in sortedPerformance)
              PmCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(row.title, style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700)),
                        ),
                        PmStatusChip(row.status),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        _MetricPill('Views', row.views),
                        _MetricPill('Leads', row.leadsCount),
                        _MetricPill('Applications', row.applicationsCount),
                        _MetricPill('Reviews', row.reviewsCount),
                      ],
                    ),
                  ],
                ),
              ),
        ],
      ),
    );
  }
}

class _StatCard extends StatelessWidget {
  const _StatCard(this.label, this.value);
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: Brand.surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: Brand.hairline),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(label, style: const TextStyle(fontSize: 10.5, color: Brand.muted)),
          const SizedBox(height: 4),
          FittedBox(
            child: Text(value, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: Brand.ink)),
          ),
        ],
      ),
    );
  }
}

class _MaintenanceGroup extends StatelessWidget {
  const _MaintenanceGroup(this.title, this.counts);
  final String title;
  final Map<String, int> counts;

  @override
  Widget build(BuildContext context) {
    if (counts.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title.toUpperCase(),
              style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, color: Brand.muted, letterSpacing: 0.4)),
          const SizedBox(height: 4),
          for (final e in counts.entries)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 1.5),
              child: Row(
                children: [
                  Expanded(
                      child: Text(e.key.replaceAll('_', ' '),
                          style: const TextStyle(fontSize: 12.5, color: Brand.charcoalSoft))),
                  Text('${e.value}', style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _MetricPill extends StatelessWidget {
  const _MetricPill(this.label, this.value);
  final String label;
  final int value;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        children: [
          Text('$value', style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: Brand.ink)),
          Text(label, style: const TextStyle(fontSize: 10, color: Brand.muted)),
        ],
      ),
    );
  }
}
