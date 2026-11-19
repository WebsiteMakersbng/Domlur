import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/formatters.dart';
import '../../core/theme.dart';
import '../../providers/providers.dart';
import '../../services/kyc_api.dart';
import '../../widgets/common.dart';
import '../../widgets/kyc_upload_sheet.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmKyc.tsx.
class PmKycTab extends ConsumerStatefulWidget {
  const PmKycTab({super.key});

  @override
  ConsumerState<PmKycTab> createState() => _PmKycTabState();
}

class _PmKycTabState extends ConsumerState<PmKycTab> {
  int? _rejectingId;
  final _reasonCtrl = TextEditingController();
  int? _acting;

  @override
  void dispose() {
    _reasonCtrl.dispose();
    super.dispose();
  }

  Future<void> _review(PendingKyc k, String status, {String? reason}) async {
    setState(() => _acting = k.id);
    try {
      await ref.read(kycApiProvider).review(k.id, status, rejectionReason: reason);
      setState(() {
        _rejectingId = null;
        _reasonCtrl.clear();
      });
      ref.invalidate(pmPendingKycProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _acting = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final pending = ref.watch(pmPendingKycProvider);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const PmTabHeader(
            title: 'KYC verification',
            subtitle: "Every tenant who's submitted an ID document, whatever the outcome — verify a pending "
                'one before treating them as fully onboarded.',
          ),
          Expanded(
            child: PmAsyncList<PendingKyc>(
              value: pending,
              onRefresh: () => ref.invalidate(pmPendingKycProvider),
              emptyIcon: Icons.badge_outlined,
              emptyTitle: 'Nothing pending',
              emptyMessage: 'No KYC submissions yet.',
              itemBuilder: (context, k) => PmCard(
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
                              Wrap(
                                crossAxisAlignment: WrapCrossAlignment.center,
                                spacing: 8,
                                children: [
                                  Text(
                                    '${k.tenantName ?? 'Tenant'}${k.tenantId != null ? ' (#${k.tenantId})' : ''}',
                                    style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700),
                                  ),
                                  PmStatusChip(k.kycStatus == 'pending' ? 'Pending review' : k.kycStatus),
                                ],
                              ),
                              const SizedBox(height: 3),
                              Text(
                                '${k.tenantPhone ?? ''} · Submitted ${shortDate(k.submittedAt)}',
                                style: const TextStyle(fontSize: 12.5, color: Brand.muted),
                              ),
                              if (k.kycStatus == 'rejected' && k.kycRejectionReason != null) ...[
                                const SizedBox(height: 4),
                                Text(k.kycRejectionReason!, style: const TextStyle(fontSize: 12.5, color: Brand.danger)),
                              ],
                            ],
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        PmActionButton(
                          label: 'View document',
                          icon: Icons.visibility_outlined,
                          onPressed: (!k.hasDocument || k.documentEndpoint == null)
                              ? null
                              : () => showKycDocument(context, ref, documentPath: k.documentEndpoint!),
                        ),
                        if (k.kycStatus == 'pending') ...[
                          PmActionButton(
                            label: 'Verify',
                            icon: Icons.check,
                            onPressed: _acting == k.id ? null : () => _review(k, 'verified'),
                          ),
                          PmActionButton(
                            label: 'Reject',
                            danger: true,
                            onPressed: () => setState(() => _rejectingId = _rejectingId == k.id ? null : k.id),
                          ),
                        ],
                      ],
                    ),
                    if (_rejectingId == k.id) ...[
                      const SizedBox(height: 10),
                      const Divider(height: 1, color: Brand.hairline),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _reasonCtrl,
                        onChanged: (_) => setState(() {}), // keeps "Send back" enabled state live as they type
                        decoration: const InputDecoration(hintText: 'Reason (e.g. blurry photo, mismatched name)'),
                      ),
                      const SizedBox(height: 8),
                      SizedBox(
                        width: double.infinity,
                        child: ElevatedButton(
                          style: ElevatedButton.styleFrom(backgroundColor: Brand.danger, foregroundColor: Colors.white),
                          onPressed: _acting == k.id || _reasonCtrl.text.trim().isEmpty
                              ? null
                              : () => _review(k, 'rejected', reason: _reasonCtrl.text.trim()),
                          child: const Text('Send back'),
                        ),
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
