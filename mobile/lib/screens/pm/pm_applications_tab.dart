import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../models/application.dart';
import '../../providers/providers.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmApplications.tsx — same status state machine
/// (NEXT_STEPS), same approve-creates-a-lease notice. Reuses
/// myApplicationsProvider rather than a separate PM-only provider: the API
/// already scopes GET /property-applications to "mine as applicant OR mine as
/// listing owner", so a PM reading this list gets exactly the applications on
/// their own properties without a second endpoint.
class PmApplicationsTab extends ConsumerStatefulWidget {
  const PmApplicationsTab({super.key});

  @override
  ConsumerState<PmApplicationsTab> createState() => _PmApplicationsTabState();
}

class _PmApplicationsTabState extends ConsumerState<PmApplicationsTab> {
  static const _nextSteps = <String, List<String>>{
    'applied': ['under_review', 'rejected'],
    'under_review': ['shortlisted', 'rejected'],
    'shortlisted': ['approved', 'rejected'],
  };

  int? _acting;
  String? _notice;
  String? _error;

  Future<void> _move(PropertyApplication app, String next) async {
    setState(() {
      _acting = app.id;
      _notice = null;
      _error = null;
    });
    try {
      final updated = await ref.read(applicationsApiProvider).updateStatus(app.id, next);
      ref.invalidate(myApplicationsProvider);
      if (updated.status == 'approved') {
        setState(() =>
            _notice = 'Lease created — this tenant can now sign in and see their tenancy, sign the lease, and raise maintenance tickets.');
      }
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _acting = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final applications = ref.watch(myApplicationsProvider);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const PmTabHeader(title: 'Applications on your properties'),
          if (_notice != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(color: Brand.success.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(10)),
                child: Text(_notice!, style: const TextStyle(fontSize: 12.5, color: Brand.success)),
              ),
            ),
          if (_error != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(color: Brand.danger.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(10)),
                child: Text(_error!, style: const TextStyle(fontSize: 12.5, color: Brand.danger)),
              ),
            ),
          Expanded(
            child: PmAsyncList<PropertyApplication>(
              value: applications,
              onRefresh: () => ref.invalidate(myApplicationsProvider),
              emptyIcon: Icons.description_outlined,
              emptyTitle: 'No applications yet',
              emptyMessage: 'No applications yet.',
              itemBuilder: (context, app) {
                final next = _nextSteps[app.status];
                return PmCard(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                InkWell(
                                  onTap: () => context.push('/listing/${app.listingId}'),
                                  child: Text(
                                    app.listingTitle ?? 'Listing #${app.listingId}',
                                    style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700, decoration: TextDecoration.underline),
                                  ),
                                ),
                                const SizedBox(height: 3),
                                Text(
                                  '${app.applicantName ?? 'Applicant'} (#${app.applicantId})${app.applicantPhone != null ? ' · ${app.applicantPhone}' : ''}',
                                  style: const TextStyle(fontSize: 12.5, color: Brand.muted),
                                ),
                              ],
                            ),
                          ),
                          PmStatusChip(app.status),
                        ],
                      ),
                      if (app.status == 'approved' && app.leaseId != null) ...[
                        const SizedBox(height: 6),
                        const Text('Lease created — see this tenant under the Tenants tab.',
                            style: TextStyle(fontSize: 11.5, color: Brand.muted)),
                      ],
                      if (next != null) ...[
                        const SizedBox(height: 10),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            for (final n in next)
                              PmActionButton(
                                label: 'Move to ${n.replaceAll('_', ' ')}',
                                danger: n == 'rejected',
                                filled: n != 'rejected',
                                onPressed: _acting == app.id ? null : () => _move(app, n),
                              ),
                          ],
                        ),
                      ],
                    ],
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}
