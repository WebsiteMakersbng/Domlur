import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/theme.dart';
import '../../providers/providers.dart';
import 'pm_announcements_tab.dart';
import 'pm_applications_tab.dart';
import 'pm_kyc_tab.dart';
import 'pm_leads_tab.dart';
import 'pm_listings_tab.dart';
import 'pm_maintenance_tab.dart';
import 'pm_reports_tab.dart';
import 'pm_reviews_tab.dart';
import 'pm_technicians_tab.dart';
import 'pm_tenants_tab.dart';
import 'pm_visits_tab.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmLayout.tsx — same 12 tabs in the same order.
/// A scrollable TabBar replaces the web's wrapping nav row: on a phone the
/// tabs can't all fit at once, and horizontal scroll keeps the active tab
/// visible rather than pushing content down two rows.
class PmDashboardScreen extends ConsumerWidget {
  const PmDashboardScreen({super.key});

  static const _tabs = <(String, Widget)>[
    ('Overview', PmOverviewTab()),
    ('Listings', PmListingsTab()),
    ('Leads', PmLeadsTab()),
    ('Applications', PmApplicationsTab()),
    ('Tenants', PmTenantsTab()),
    ('KYC', PmKycTab()),
    ('Reviews', PmReviewsTab()),
    ('Technicians', PmTechniciansTab()),
    ('Maintenance', PmMaintenanceTab()),
    ('Announcements', PmAnnouncementsTab()),
    ('Visits', PmVisitsTab()),
    ('Reports', PmReportsTab()),
  ];

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return DefaultTabController(
      length: _tabs.length,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Property Manager'),
          bottom: TabBar(
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            labelColor: Brand.ink,
            unselectedLabelColor: Brand.muted,
            indicatorColor: Brand.amber,
            indicatorWeight: 2.5,
            labelStyle: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700),
            unselectedLabelStyle: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600),
            tabs: [for (final (label, _) in _tabs) Tab(text: label)],
          ),
        ),
        body: TabBarView(children: [for (final (_, view) in _tabs) view]),
      ),
    );
  }
}

/// Mirrors PmOverview.tsx — the same four counts, each tapping through to the
/// tab that owns it (the web cards are links for the same reason).
class PmOverviewTab extends ConsumerWidget {
  const PmOverviewTab({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final listings = ref.watch(myListingsProvider);
    final applications = ref.watch(myApplicationsProvider);
    final tickets = ref.watch(myMaintenanceTicketsProvider);
    final leases = ref.watch(pmLeasesProvider);

    // Same predicates as the web: "pending" excludes terminal states, "open"
    // excludes finished work, "active" is the live-lease count.
    final pendingApplications = applications.valueOrNull
            ?.where((a) => const ['applied', 'under_review', 'shortlisted'].contains(a.status))
            .length ??
        0;
    final openTickets =
        tickets.valueOrNull?.where((t) => !const ['completed', 'closed'].contains(t.status)).length ?? 0;
    final activeLeases = leases.valueOrNull?.where((l) => l.status == 'active').length ?? 0;

    Future<void> refresh() async {
      ref.invalidate(myListingsProvider);
      ref.invalidate(myApplicationsProvider);
      ref.invalidate(myMaintenanceTicketsProvider);
      ref.invalidate(pmLeasesProvider);
    }

    return RefreshIndicator(
      color: Brand.amber,
      onRefresh: refresh,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 18, 16, 90),
        children: [
          GridView.count(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            crossAxisCount: 2,
            childAspectRatio: 1.45,
            crossAxisSpacing: 12,
            mainAxisSpacing: 12,
            children: [
              _StatCard(
                label: 'Listings',
                value: listings.valueOrNull?.length,
                loading: listings.isLoading,
                icon: Icons.home_work_outlined,
                onTap: () => DefaultTabController.of(context).animateTo(1),
              ),
              _StatCard(
                label: 'Pending applications',
                value: applications.isLoading ? null : pendingApplications,
                loading: applications.isLoading,
                icon: Icons.description_outlined,
                onTap: () => DefaultTabController.of(context).animateTo(3),
              ),
              _StatCard(
                label: 'Active tenants',
                value: leases.isLoading ? null : activeLeases,
                loading: leases.isLoading,
                icon: Icons.people_outline,
                onTap: () => DefaultTabController.of(context).animateTo(4),
              ),
              _StatCard(
                label: 'Open maintenance',
                value: tickets.isLoading ? null : openTickets,
                loading: tickets.isLoading,
                icon: Icons.build_outlined,
                onTap: () => DefaultTabController.of(context).animateTo(8),
              ),
            ],
          ),
          const SizedBox(height: 22),
          const PmTabHeader(title: 'Quick actions'),
          PmCard(
            padding: EdgeInsets.zero,
            child: Column(
              children: [
                _QuickAction(
                  icon: Icons.add_home_outlined,
                  label: 'Post a new listing',
                  onTap: () => context.push('/post'),
                ),
                const Divider(height: 1, color: Brand.hairline),
                _QuickAction(
                  icon: Icons.campaign_outlined,
                  label: 'Post an announcement',
                  onTap: () => DefaultTabController.of(context).animateTo(9),
                ),
                const Divider(height: 1, color: Brand.hairline),
                _QuickAction(
                  icon: Icons.insights_outlined,
                  label: 'View reports',
                  onTap: () => DefaultTabController.of(context).animateTo(11),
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
  const _StatCard({
    required this.label,
    required this.value,
    required this.loading,
    required this.icon,
    required this.onTap,
  });

  final String label;
  final int? value;
  final bool loading;
  final IconData icon;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Brand.surface,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: Brand.hairline),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(icon, size: 20, color: Brand.amberDark),
              const Spacer(),
              if (loading)
                const SizedBox(height: 30, width: 30, child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.amber))
              else
                Text('${value ?? 0}',
                    style: const TextStyle(fontSize: 30, fontWeight: FontWeight.w800, color: Brand.ink, height: 1.1)),
              const SizedBox(height: 4),
              Text(label, style: const TextStyle(fontSize: 12.5, color: Brand.muted), maxLines: 2),
            ],
          ),
        ),
      ),
    );
  }
}

class _QuickAction extends StatelessWidget {
  const _QuickAction({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      leading: Icon(icon, size: 20, color: Brand.charcoalSoft),
      title: Text(label, style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600)),
      trailing: const Icon(Icons.chevron_right, size: 20, color: Brand.muted),
      onTap: onTap,
    );
  }
}
