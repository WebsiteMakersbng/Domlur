import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/api_client.dart';
import '../core/formatters.dart';
import '../core/theme.dart';
import '../models/announcement.dart';
import '../models/lease.dart';
import '../models/maintenance.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';
import '../widgets/kyc_upload_sheet.dart';

/// Mirrors webapp/src/pages/tenant/TenantDashboard.tsx. Two web features are
/// deliberately deferred, not silently dropped: online rent payment (needs
/// the razorpay_flutter package + real test-mode keys, neither present yet —
/// "Pay now" shows a clear "coming soon" message instead of a fake button)
/// and PDF KYC-document preview (image documents open inline; a PDF shows a
/// short explanation instead of a blank screen).
class TenantDashboardScreen extends ConsumerWidget {
  const TenantDashboardScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final leases = ref.watch(myLeasesProvider);
    final profile = ref.watch(tenantProfileProvider);
    final me = ref.watch(currentUserProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('My tenancy')),
      body: leases.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => ErrorState(
          message: e is ApiException ? e.message : '$e',
          onRetry: () {
            ref.invalidate(myLeasesProvider);
            ref.invalidate(tenantProfileProvider);
          },
        ),
        data: (leaseList) {
          Lease? activeLease;
          for (final l in leaseList) {
            if (l.status == 'active') activeLease = l;
          }
          final history = leaseList.where((l) => l.status != 'active').toList();

          return RefreshIndicator(
            color: Brand.amber,
            onRefresh: () async {
              ref.invalidate(myLeasesProvider);
              ref.invalidate(tenantProfileProvider);
              ref.invalidate(myMaintenanceTicketsProvider);
              ref.invalidate(myAnnouncementsProvider);
            },
            child: ListView(
              padding: const EdgeInsets.all(14),
              children: [
                if (me != null) Text('Account #${me.id}', style: const TextStyle(fontSize: 12, color: Brand.muted)),
                const SizedBox(height: 12),
                _Card(
                  title: 'Current lease',
                  child: activeLease == null
                      ? const Text('No active lease.', style: TextStyle(color: Brand.muted))
                      : _LeaseSection(lease: activeLease, myUserId: me?.id, kycVerified: profile.value?.kycStatus == 'verified'),
                ),
                if (history.isNotEmpty) ...[
                  const SizedBox(height: 14),
                  _Card(
                    title: 'Lease history',
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        for (final l in history)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 4),
                            child: Text(
                              '${l.listingTitle ?? 'Listing #${l.listingId}'} — ${l.startDate.split('T').first} to '
                              '${l.endDate?.split('T').first ?? '—'} (${l.status})',
                              style: const TextStyle(fontSize: 12, color: Brand.muted),
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 14),
                _Card(title: 'Rent ledger', child: _RentLedgerSection(profile: profile)),
                const SizedBox(height: 14),
                const _Card(title: 'Maintenance tickets', child: _MaintenanceSection()),
                const SizedBox(height: 14),
                const _Card(title: 'Announcements', child: _AnnouncementsSection()),
                const SizedBox(height: 14),
                _Card(title: 'KYC verification', child: _KycSection(profile: profile)),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Brand.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: Brand.hairline),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: const TextStyle(fontWeight: FontWeight.w800, color: Brand.ink, fontSize: 15)),
          const SizedBox(height: 10),
          child,
        ],
      ),
    );
  }
}

class _StatusPill extends StatelessWidget {
  const _StatusPill({required this.text, required this.color});

  final String text;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(999)),
      child: Text(text, style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: color)),
    );
  }
}

class _LeaseSection extends ConsumerStatefulWidget {
  const _LeaseSection({required this.lease, required this.myUserId, required this.kycVerified});

  final Lease lease;
  final int? myUserId;
  final bool kycVerified;

  @override
  ConsumerState<_LeaseSection> createState() => _LeaseSectionState();
}

class _LeaseSectionState extends ConsumerState<_LeaseSection> {
  final _signNameCtrl = TextEditingController();
  bool _signing = false;
  String? _signError;

  @override
  void dispose() {
    _signNameCtrl.dispose();
    super.dispose();
  }

  Future<void> _requestRenewal() async {
    await ref.read(leasesApiProvider).requestRenewal(widget.lease.id);
    ref.invalidate(myLeasesProvider);
  }

  Future<void> _sign() async {
    if (_signNameCtrl.text.trim().isEmpty) return;
    setState(() {
      _signing = true;
      _signError = null;
    });
    try {
      await ref.read(leasesApiProvider).sign(widget.lease.id, _signNameCtrl.text.trim());
      ref.invalidate(myLeasesProvider);
    } on ApiException catch (e) {
      setState(() => _signError = e.message);
    } finally {
      if (mounted) setState(() => _signing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = widget.lease;
    final depositColor = l.depositStatus == 'refunded'
        ? Brand.success
        : l.depositStatus == 'partially_deducted'
            ? Brand.amberDark
            : Brand.muted;
    final mySigned = widget.myUserId != null && l.mySigned(widget.myUserId!);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(l.listingTitle ?? 'Listing #${l.listingId}', style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.ink)),
        Text(
          '${l.startDate.split('T').first} – ${l.endDate?.split('T').first ?? 'ongoing'}',
          style: const TextStyle(fontSize: 12, color: Brand.muted),
        ),
        const SizedBox(height: 8),
        Text('Rent: ${money(l.rentAmount)}/month', style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
        const SizedBox(height: 4),
        Row(
          children: [
            Text('Deposit: ${money(l.depositAmount ?? 0)}', style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
            const SizedBox(width: 8),
            _StatusPill(text: labelFor(l.depositStatus), color: depositColor),
          ],
        ),
        for (final d in l.depositDeductions)
          Padding(
            padding: const EdgeInsets.only(top: 2),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(d.reason, style: const TextStyle(fontSize: 11, color: Brand.muted)),
                Text('-${money(d.amount)}', style: const TextStyle(fontSize: 11, color: Brand.muted)),
              ],
            ),
          ),
        const SizedBox(height: 10),
        if (l.renewalRequestedAt != null)
          const Text('Renewal requested', style: TextStyle(fontSize: 13, color: Brand.amberDark, fontWeight: FontWeight.w700))
        else
          OutlinedButton(onPressed: _requestRenewal, child: const Text('Request renewal')),
        const Divider(height: 28, color: Brand.hairline),
        Text('Lease signatures', style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.ink, fontSize: 13)),
        const SizedBox(height: 8),
        Row(
          children: [
            _StatusPill(text: l.pmSigned ? 'PM signed' : 'PM pending', color: l.pmSigned ? Brand.success : Brand.muted),
            const SizedBox(width: 6),
            _StatusPill(
                text: l.tenantSigned ? 'You signed' : 'Your signature pending',
                color: l.tenantSigned ? Brand.success : Brand.muted),
          ],
        ),
        if (!mySigned) ...[
          const SizedBox(height: 10),
          if (!widget.kycVerified)
            const Text('Complete KYC verification below before signing your lease.',
                style: TextStyle(fontSize: 12, color: Brand.amberDark))
          else ...[
            TextField(
              controller: _signNameCtrl,
              decoration: const InputDecoration(hintText: 'Type your full legal name'),
            ),
            const SizedBox(height: 8),
            if (_signError != null) Text(_signError!, style: const TextStyle(fontSize: 12, color: Brand.danger)),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton(
                onPressed: _signing ? null : _sign,
                child: Text(_signing ? 'Signing…' : 'I agree — sign this lease'),
              ),
            ),
          ],
        ],
      ],
    );
  }
}

class _RentLedgerSection extends ConsumerWidget {
  const _RentLedgerSection({required this.profile});

  final AsyncValue profile;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return profile.when(
      loading: () => const Padding(padding: EdgeInsets.all(8), child: LinearProgressIndicator()),
      error: (e, _) => Text(e is ApiException ? e.message : '$e', style: const TextStyle(fontSize: 12, color: Brand.danger)),
      data: (p) {
        final payments = p.rentPayments as List;
        if (payments.isEmpty) {
          return const Text('No payments recorded yet.', style: TextStyle(color: Brand.muted));
        }
        return Column(
          children: [
            for (final payment in payments)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 5),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(labelFor(payment.periodMonth), style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
                    ),
                    Text(money(payment.amount), style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: Brand.ink)),
                    const SizedBox(width: 8),
                    if (payment.status == 'paid')
                      const _StatusPill(text: 'paid', color: Brand.success)
                    else ...[
                      _StatusPill(text: payment.status, color: Brand.danger),
                      const SizedBox(width: 6),
                      TextButton(
                        style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(0, 0)),
                        onPressed: () => showSnack(
                            context, 'Online payment is coming soon — pay your PM directly for now.'),
                        child: const Text('Pay now', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                      ),
                    ],
                  ],
                ),
              ),
          ],
        );
      },
    );
  }
}

class _MaintenanceSection extends ConsumerStatefulWidget {
  const _MaintenanceSection();

  @override
  ConsumerState<_MaintenanceSection> createState() => _MaintenanceSectionState();
}

class _MaintenanceSectionState extends ConsumerState<_MaintenanceSection> {
  final _categoryCtrl = TextEditingController();
  final _descriptionCtrl = TextEditingController();
  String _urgency = 'medium';
  bool _raising = false;

  @override
  void dispose() {
    _categoryCtrl.dispose();
    _descriptionCtrl.dispose();
    super.dispose();
  }

  Future<void> _raise() async {
    if (_categoryCtrl.text.trim().isEmpty || _descriptionCtrl.text.trim().isEmpty) return;
    setState(() => _raising = true);
    try {
      await ref.read(maintenanceApiProvider).create(
            category: _categoryCtrl.text.trim(),
            description: _descriptionCtrl.text.trim(),
            urgency: _urgency,
          );
      _categoryCtrl.clear();
      _descriptionCtrl.clear();
      setState(() => _urgency = 'medium');
      ref.invalidate(myMaintenanceTicketsProvider);
    } finally {
      if (mounted) setState(() => _raising = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final tickets = ref.watch(myMaintenanceTicketsProvider);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        TextField(controller: _categoryCtrl, decoration: const InputDecoration(hintText: 'Category (e.g. plumbing)')),
        const SizedBox(height: 8),
        TextField(
          controller: _descriptionCtrl,
          decoration: const InputDecoration(hintText: 'Describe the issue'),
          maxLines: 2,
        ),
        const SizedBox(height: 8),
        DropdownButtonFormField<String>(
          initialValue: _urgency,
          items: const [
            DropdownMenuItem(value: 'low', child: Text('Low')),
            DropdownMenuItem(value: 'medium', child: Text('Medium')),
            DropdownMenuItem(value: 'high', child: Text('High')),
          ],
          onChanged: (v) => setState(() => _urgency = v ?? 'medium'),
        ),
        const SizedBox(height: 8),
        SizedBox(
          width: double.infinity,
          child: ElevatedButton(onPressed: _raising ? null : _raise, child: Text(_raising ? 'Raising…' : 'Raise ticket')),
        ),
        const SizedBox(height: 14),
        tickets.when(
          loading: () => const LinearProgressIndicator(),
          error: (e, _) => Text(e is ApiException ? e.message : '$e', style: const TextStyle(fontSize: 12, color: Brand.danger)),
          data: (list) => Column(
            children: [for (final t in list) _TicketTile(ticket: t)],
          ),
        ),
      ],
    );
  }
}

class _TicketTile extends StatelessWidget {
  const _TicketTile({required this.ticket});

  final MaintenanceTicket ticket;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(border: Border.all(color: Brand.hairline), borderRadius: BorderRadius.circular(10)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(labelFor(ticket.category), style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.ink)),
              _StatusPill(text: labelFor(ticket.status), color: Brand.charcoalSoft),
            ],
          ),
          const SizedBox(height: 4),
          Text(ticket.description, style: const TextStyle(fontSize: 13, color: Brand.muted)),
          if (ticket.assigneeName != null) ...[
            const SizedBox(height: 4),
            Text('Assigned to ${ticket.assigneeName}', style: const TextStyle(fontSize: 11, color: Brand.muted)),
          ],
        ],
      ),
    );
  }
}

class _AnnouncementsSection extends ConsumerWidget {
  const _AnnouncementsSection();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final announcements = ref.watch(myAnnouncementsProvider);
    return announcements.when(
      loading: () => const LinearProgressIndicator(),
      error: (e, _) => Text(e is ApiException ? e.message : '$e', style: const TextStyle(fontSize: 12, color: Brand.danger)),
      data: (list) {
        if (list.isEmpty) {
          return const Text('Nothing from your property manager yet.', style: TextStyle(color: Brand.muted));
        }
        return Column(children: [for (final a in list) _AnnouncementTile(a: a)]);
      },
    );
  }
}

class _AnnouncementTile extends StatelessWidget {
  const _AnnouncementTile({required this.a});

  final Announcement a;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: a.isEmergency ? Brand.danger.withValues(alpha: 0.05) : Brand.canvas,
        border: a.isEmergency ? Border.all(color: Brand.danger) : null,
        borderRadius: BorderRadius.circular(10),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              if (a.isEmergency) ...[
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                  decoration: BoxDecoration(color: Brand.danger, borderRadius: BorderRadius.circular(999)),
                  child: const Text('EMERGENCY', style: TextStyle(fontSize: 10, fontWeight: FontWeight.w800, color: Colors.white)),
                ),
                const SizedBox(width: 6),
              ],
              Expanded(child: Text(a.title, style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.ink))),
            ],
          ),
          const SizedBox(height: 4),
          Text(a.body, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
        ],
      ),
    );
  }
}

class _KycSection extends ConsumerWidget {
  const _KycSection({required this.profile});

  final AsyncValue profile;

  static const _labels = {'pending': 'Under review', 'verified': 'Verified', 'rejected': 'Rejected'};

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return profile.when(
      loading: () => const LinearProgressIndicator(),
      error: (e, _) => Text(e is ApiException ? e.message : '$e', style: const TextStyle(fontSize: 12, color: Brand.danger)),
      data: (p) {
        final status = p.kycStatus as String?;
        final color = status == 'verified'
            ? Brand.success
            : status == 'rejected'
                ? Brand.danger
                : Brand.muted;
        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                _StatusPill(text: status != null ? (_labels[status] ?? status) : 'Not submitted', color: color),
                if (p.hasKycDocument as bool) ...[
                  const SizedBox(width: 10),
                  TextButton(
                    style: TextButton.styleFrom(padding: EdgeInsets.zero, minimumSize: const Size(0, 0)),
                    onPressed: () => showKycDocument(context, ref, documentPath: '/me/tenant-profile/kyc-document'),
                    child: const Text('View your document', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                  ),
                ],
              ],
            ),
            if ((p.kycRejectionReason as String?) != null) ...[
              const SizedBox(height: 8),
              Text(p.kycRejectionReason as String, style: const TextStyle(fontSize: 13, color: Brand.danger)),
            ],
            if (status != 'verified') ...[
              const SizedBox(height: 12),
              _KycUploadForm(onUploaded: () => ref.invalidate(tenantProfileProvider)),
            ],
          ],
        );
      },
    );
  }
}

class _KycUploadForm extends ConsumerStatefulWidget {
  const _KycUploadForm({required this.onUploaded});

  final VoidCallback onUploaded;

  @override
  ConsumerState<_KycUploadForm> createState() => _KycUploadFormState();
}

class _KycUploadFormState extends ConsumerState<_KycUploadForm> {
  bool _uploading = false;
  String? _error;

  Future<void> _pickAndUpload() async {
    final file = await pickKycFile(context);
    if (file == null) return;
    setState(() {
      _uploading = true;
      _error = null;
    });
    try {
      await ref.read(leasesApiProvider).updateTenantProfile(kycFile: file);
      widget.onUploaded();
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Upload a clear photo of your Aadhar card (front side)',
            style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: Brand.charcoalSoft)),
        const SizedBox(height: 8),
        if (_error != null) ...[
          Text(_error!, style: const TextStyle(fontSize: 12, color: Brand.danger)),
          const SizedBox(height: 8),
        ],
        SizedBox(
          width: double.infinity,
          child: OutlinedButton.icon(
            onPressed: _uploading ? null : _pickAndUpload,
            icon: _uploading
                ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2))
                : const Icon(Icons.upload_file_outlined, size: 18),
            label: Text(_uploading ? 'Uploading…' : 'Choose photo & submit'),
          ),
        ),
      ],
    );
  }
}
