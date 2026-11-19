import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../core/api_client.dart';
import '../../core/formatters.dart';
import '../../core/theme.dart';
import '../../models/lease.dart';
import '../../providers/providers.dart';
import '../../services/leases_api.dart';
import '../../widgets/common.dart';
import '../../widgets/document_list.dart';
import '../../widgets/lease_signature_panel.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmTenants.tsx — the largest PM page on web,
/// ported panel-for-panel: ledger, documents, deposit, signature, renewal
/// each expand under their own lease card instead of a shared column layout,
/// which suits a phone width better than the web's side-by-side sections.
class PmTenantsTab extends ConsumerStatefulWidget {
  const PmTenantsTab({super.key});

  @override
  ConsumerState<PmTenantsTab> createState() => _PmTenantsTabState();
}

enum _Panel { none, ledger, deposit, signature, renew }

class _PmTenantsTabState extends ConsumerState<PmTenantsTab> {
  bool _showInvite = false;
  int? _expandedLease;
  _Panel _panel = _Panel.none;

  final _inviteListingId = ValueNotifier<int?>(null);
  final _inviteName = TextEditingController();
  final _invitePhone = TextEditingController();
  final _inviteRent = TextEditingController();
  final _inviteDeposit = TextEditingController();
  bool _inviting = false;
  String? _inviteError;

  final _dueMonth = TextEditingController();
  final _dueAmount = TextEditingController();
  final _dueDate = TextEditingController();
  bool _addingDue = false;

  final _renewRent = TextEditingController();
  final _renewDeposit = TextEditingController();
  bool _renewing = false;

  final _deductionReason = TextEditingController();
  final _deductionAmount = TextEditingController();
  bool _addingDeduction = false;

  String? _error;
  String? _signError;
  bool _signing = false;

  @override
  void dispose() {
    _inviteName.dispose();
    _invitePhone.dispose();
    _inviteRent.dispose();
    _inviteDeposit.dispose();
    _dueMonth.dispose();
    _dueAmount.dispose();
    _dueDate.dispose();
    _renewRent.dispose();
    _renewDeposit.dispose();
    _deductionReason.dispose();
    _deductionAmount.dispose();
    super.dispose();
  }

  void _togglePanel(int leaseId, _Panel panel) {
    setState(() {
      if (_expandedLease == leaseId && _panel == panel) {
        _expandedLease = null;
        _panel = _Panel.none;
      } else {
        _expandedLease = leaseId;
        _panel = panel;
        _signError = null;
      }
    });
  }

  void _showDocumentsSheet(BuildContext context, Lease lease) {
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
            child: DocumentList(kind: DocumentKind.lease, id: lease.id),
          ),
        ),
      ),
    );
  }

  Future<void> _invite() async {
    if (_inviteListingId.value == null || _inviteName.text.trim().isEmpty || _invitePhone.text.trim().isEmpty) {
      setState(() => _inviteError = 'Pick a listing and fill in the tenant\'s name and phone.');
      return;
    }
    setState(() {
      _inviting = true;
      _inviteError = null;
    });
    try {
      await ref.read(pmLeasesApiProvider).inviteTenant(
            _inviteListingId.value!,
            InviteTenantInput(
              name: _inviteName.text.trim(),
              phone: _invitePhone.text.trim(),
              rentAmount: int.tryParse(_inviteRent.text.trim()),
              depositAmount: int.tryParse(_inviteDeposit.text.trim()),
            ),
          );
      _inviteName.clear();
      _invitePhone.clear();
      _inviteRent.clear();
      _inviteDeposit.clear();
      _inviteListingId.value = null;
      setState(() => _showInvite = false);
      ref.invalidate(pmLeasesProvider);
    } on ApiException catch (e) {
      setState(() => _inviteError = e.message);
    } finally {
      if (mounted) setState(() => _inviting = false);
    }
  }

  Future<void> _markPaid(int leaseId, int paymentId) async {
    try {
      await ref.read(pmLeasesApiProvider).markPaid(paymentId);
      ref.invalidate(pmLeasePaymentsProvider(leaseId));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _addDue(int leaseId) async {
    final amount = int.tryParse(_dueAmount.text.trim());
    if (_dueMonth.text.trim().isEmpty || amount == null) {
      setState(() => _error = 'Pick a month and amount.');
      return;
    }
    setState(() {
      _addingDue = true;
      _error = null;
    });
    try {
      await ref.read(pmLeasesApiProvider).addPayment(
            leaseId,
            amount: amount,
            periodMonth: _dueMonth.text.trim(),
            dueDate: _dueDate.text.trim().isEmpty ? null : _dueDate.text.trim(),
          );
      _dueMonth.clear();
      _dueAmount.clear();
      _dueDate.clear();
      ref.invalidate(pmLeasePaymentsProvider(leaseId));
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _addingDue = false);
    }
  }

  Future<void> _terminate(int leaseId) async {
    try {
      await ref.read(pmLeasesApiProvider).updateStatus(leaseId, 'terminated');
      ref.invalidate(pmLeasesProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _renew(Lease lease) async {
    setState(() => _renewing = true);
    try {
      await ref.read(pmLeasesApiProvider).renew(
            lease.id,
            rentAmount: int.tryParse(_renewRent.text.trim()),
            depositAmount: int.tryParse(_renewDeposit.text.trim()),
          );
      setState(() {
        _expandedLease = null;
        _panel = _Panel.none;
      });
      ref.invalidate(pmLeasesProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _renewing = false);
    }
  }

  Future<void> _addDeduction(int leaseId) async {
    final amount = int.tryParse(_deductionAmount.text.trim());
    if (_deductionReason.text.trim().isEmpty || amount == null) {
      setState(() => _error = 'Enter a reason and amount.');
      return;
    }
    setState(() {
      _addingDeduction = true;
      _error = null;
    });
    try {
      await ref.read(pmLeasesApiProvider).addDepositDeduction(leaseId, reason: _deductionReason.text.trim(), amount: amount);
      _deductionReason.clear();
      _deductionAmount.clear();
      ref.invalidate(pmLeasesProvider);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _addingDeduction = false);
    }
  }

  Future<void> _refundDeposit(int leaseId) async {
    try {
      await ref.read(pmLeasesApiProvider).refundDeposit(leaseId);
      ref.invalidate(pmLeasesProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _sign(Lease lease, String signedName) async {
    setState(() {
      _signing = true;
      _signError = null;
    });
    try {
      await ref.read(pmLeasesApiProvider).sign(lease.id, signedName);
      ref.invalidate(pmLeasesProvider);
    } on ApiException catch (e) {
      setState(() => _signError = e.message);
    } finally {
      if (mounted) setState(() => _signing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final leases = ref.watch(pmLeasesProvider);
    final listings = ref.watch(myListingsProvider);
    final me = ref.watch(currentUserProvider);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          PmTabHeader(
            title: 'Tenants',
            trailing: PmActionButton(
              label: _showInvite ? 'Cancel' : '+ Onboard walk-in',
              filled: !_showInvite,
              onPressed: () => setState(() => _showInvite = !_showInvite),
            ),
          ),
          if (_showInvite)
            Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: PmCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      "For a tenant who didn't apply through the app. If they applied, approve their "
                      'application from the Applications tab instead — that creates the lease '
                      "automatically, tied to their own account.",
                      style: TextStyle(fontSize: 11.5, color: Brand.muted),
                    ),
                    const SizedBox(height: 10),
                    if (_inviteError != null) ...[
                      Text(_inviteError!, style: const TextStyle(fontSize: 12, color: Brand.danger)),
                      const SizedBox(height: 8),
                    ],
                    listings.when(
                      loading: () => const LinearProgressIndicator(color: Brand.amber, minHeight: 2),
                      error: (_, _) => const SizedBox.shrink(),
                      data: (list) => ValueListenableBuilder<int?>(
                        valueListenable: _inviteListingId,
                        builder: (_, value, _) => PropertyPickerField(
                          listings: list,
                          selectedId: value,
                          hint: 'Select property',
                          onChanged: (v) => _inviteListingId.value = v,
                        ),
                      ),
                    ),
                    const SizedBox(height: 8),
                    TextField(controller: _inviteName, decoration: const InputDecoration(hintText: 'Tenant name')),
                    const SizedBox(height: 8),
                    TextField(
                      controller: _invitePhone,
                      keyboardType: TextInputType.phone,
                      decoration: const InputDecoration(hintText: 'Phone number'),
                    ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: TextField(
                            controller: _inviteRent,
                            keyboardType: TextInputType.number,
                            decoration: const InputDecoration(hintText: 'Rent (defaults to listing)'),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: TextField(
                            controller: _inviteDeposit,
                            keyboardType: TextInputType.number,
                            decoration: const InputDecoration(hintText: 'Deposit'),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    SizedBox(
                      width: double.infinity,
                      child: ElevatedButton(
                        style: ElevatedButton.styleFrom(backgroundColor: Brand.charcoal, foregroundColor: Colors.white),
                        onPressed: _inviting ? null : _invite,
                        child: Text(_inviting ? 'Creating…' : 'Create lease'),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          Expanded(
            child: PmAsyncList<Lease>(
              value: leases,
              onRefresh: () => ref.invalidate(pmLeasesProvider),
              emptyIcon: Icons.people_outline,
              emptyTitle: 'No tenants',
              emptyMessage: 'No tenants yet.',
              itemBuilder: (context, lease) {
                final expanded = _expandedLease == lease.id;
                return PmCard(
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
                                Text(
                                  '${lease.tenantName ?? 'Tenant'}${lease.tenantId != null ? ' (#${lease.tenantId})' : ''}',
                                  style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700),
                                ),
                                const SizedBox(height: 3),
                                Text(
                                  '${lease.listingTitle ?? ''} · ${money(lease.rentAmount)}/month'
                                  '${lease.tenantPhone != null ? ' · ${lease.tenantPhone}' : ''}',
                                  style: const TextStyle(fontSize: 12, color: Brand.muted),
                                ),
                                if (lease.renewalRequestedAt != null && lease.status == 'active') ...[
                                  const SizedBox(height: 3),
                                  const Text('Renewal requested',
                                      style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: Brand.amberDark)),
                                ],
                              ],
                            ),
                          ),
                          PmStatusChip(lease.status),
                        ],
                      ),
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          PmActionButton(
                            label: expanded && _panel == _Panel.ledger ? 'Hide ledger' : 'View ledger',
                            onPressed: () => _togglePanel(lease.id, _Panel.ledger),
                          ),
                          PmActionButton(
                            label: 'Documents',
                            onPressed: () => _showDocumentsSheet(context, lease),
                          ),
                          PmActionButton(
                            label: 'Deposit',
                            onPressed: () => _togglePanel(lease.id, _Panel.deposit),
                          ),
                          PmActionButton(
                            label: lease.pmSigned && lease.tenantSigned ? '✓ Signed' : 'Sign lease',
                            onPressed: () => _togglePanel(lease.id, _Panel.signature),
                          ),
                          if (lease.status == 'active') ...[
                            PmActionButton(
                              label: 'Renew',
                              filled: true,
                              onPressed: () {
                                _renewRent.text = '${lease.rentAmount}';
                                _renewDeposit.text = lease.depositAmount != null ? '${lease.depositAmount}' : '';
                                _togglePanel(lease.id, _Panel.renew);
                              },
                            ),
                            PmActionButton(
                              label: 'Terminate',
                              danger: true,
                              onPressed: () => _terminate(lease.id),
                            ),
                          ],
                        ],
                      ),
                      if (expanded) ...[
                        const SizedBox(height: 10),
                        const Divider(height: 1, color: Brand.hairline),
                        const SizedBox(height: 10),
                        switch (_panel) {
                          _Panel.ledger => _LedgerPanel(
                              lease: lease,
                              dueMonth: _dueMonth,
                              dueAmount: _dueAmount,
                              dueDate: _dueDate,
                              adding: _addingDue,
                              error: _error,
                              onMarkPaid: (paymentId) => _markPaid(lease.id, paymentId),
                              onAddDue: () => _addDue(lease.id),
                            ),
                          _Panel.deposit => _DepositPanel(
                              lease: lease,
                              reasonCtrl: _deductionReason,
                              amountCtrl: _deductionAmount,
                              adding: _addingDeduction,
                              error: _error,
                              onAdd: () => _addDeduction(lease.id),
                              onRefund: () => _refundDeposit(lease.id),
                            ),
                          _Panel.signature => LeaseSignaturePanel(
                              pmSigned: lease.pmSigned,
                              tenantSigned: lease.tenantSigned,
                              mySigned: lease.signatures.any((s) => s.userId == me?.id),
                              isPending: _signing,
                              error: _signError,
                              onSign: (name) => _sign(lease, name),
                            ),
                          _Panel.renew => _RenewPanel(
                              rentCtrl: _renewRent,
                              depositCtrl: _renewDeposit,
                              renewing: _renewing,
                              onConfirm: () => _renew(lease),
                            ),
                          _Panel.none => const SizedBox.shrink(),
                        },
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

class _LedgerPanel extends ConsumerWidget {
  const _LedgerPanel({
    required this.lease,
    required this.dueMonth,
    required this.dueAmount,
    required this.dueDate,
    required this.adding,
    required this.error,
    required this.onMarkPaid,
    required this.onAddDue,
  });

  final Lease lease;
  final TextEditingController dueMonth;
  final TextEditingController dueAmount;
  final TextEditingController dueDate;
  final bool adding;
  final String? error;
  final ValueChanged<int> onMarkPaid;
  final VoidCallback onAddDue;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final payments = ref.watch(pmLeasePaymentsProvider(lease.id));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        payments.when(
          loading: () => const Center(child: CircularProgressIndicator(strokeWidth: 2, color: Brand.amber)),
          error: (e, _) => Text(e is ApiException ? e.message : '$e', style: const TextStyle(color: Brand.danger, fontSize: 12)),
          data: (list) => list.isEmpty
              ? const Text('No payments recorded.', style: TextStyle(fontSize: 12.5, color: Brand.muted))
              : Column(
                  children: [
                    for (final p in list)
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 4),
                        child: Row(
                          children: [
                            Expanded(
                              child: Text(
                                DateFormat('MMMM yyyy').format(DateTime.tryParse(p.periodMonth) ?? DateTime.now()),
                                style: const TextStyle(fontSize: 12.5, color: Brand.charcoalSoft),
                              ),
                            ),
                            Text(money(p.amount), style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700)),
                            const SizedBox(width: 8),
                            if (p.status == 'paid')
                              const PmStatusChip('paid')
                            else ...[
                              if (p.status == 'overdue') ...[const PmStatusChip('overdue'), const SizedBox(width: 6)],
                              InkWell(
                                onTap: () => onMarkPaid(p.id),
                                child: Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                  decoration: BoxDecoration(color: Brand.amberSoft, borderRadius: BorderRadius.circular(20)),
                                  child: const Text('Mark paid',
                                      style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w800, color: Brand.amberDark)),
                                ),
                              ),
                            ],
                          ],
                        ),
                      ),
                  ],
                ),
        ),
        const SizedBox(height: 10),
        const Divider(height: 1, color: Brand.hairline),
        const SizedBox(height: 10),
        if (error != null) ...[
          Text(error!, style: const TextStyle(fontSize: 12, color: Brand.danger)),
          const SizedBox(height: 8),
        ],
        Row(
          children: [
            Expanded(
              child: TextField(
                controller: dueMonth,
                decoration: const InputDecoration(hintText: 'Month (YYYY-MM-01)', isDense: true),
              ),
            ),
            const SizedBox(width: 8),
            Expanded(
              child: TextField(
                controller: dueAmount,
                keyboardType: TextInputType.number,
                decoration: InputDecoration(hintText: '${lease.rentAmount}', isDense: true),
              ),
            ),
          ],
        ),
        const SizedBox(height: 8),
        PmActionButton(label: adding ? 'Adding…' : 'Add rent due', filled: true, onPressed: adding ? null : onAddDue),
      ],
    );
  }
}

class _DepositPanel extends StatelessWidget {
  const _DepositPanel({
    required this.lease,
    required this.reasonCtrl,
    required this.amountCtrl,
    required this.adding,
    required this.error,
    required this.onAdd,
    required this.onRefund,
  });

  final Lease lease;
  final TextEditingController reasonCtrl;
  final TextEditingController amountCtrl;
  final bool adding;
  final String? error;
  final VoidCallback onAdd;
  final VoidCallback onRefund;

  @override
  Widget build(BuildContext context) {
    final refunded = lease.depositStatus == 'refunded';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: PmKeyValue(
                'Deposit: ${money(lease.depositAmount ?? 0)}',
                lease.depositStatus.replaceAll('_', ' '),
                valueColor: refunded
                    ? Brand.success
                    : lease.depositStatus == 'partially_deducted'
                        ? Brand.amberDark
                        : Brand.muted,
              ),
            ),
            if (!refunded) PmActionButton(label: 'Mark fully refunded', filled: true, onPressed: onRefund),
          ],
        ),
        if (lease.depositDeductions.isNotEmpty) ...[
          const SizedBox(height: 6),
          for (final d in lease.depositDeductions)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 2),
              child: Row(
                children: [
                  Expanded(child: Text(d.reason, style: const TextStyle(fontSize: 12.5, color: Brand.charcoalSoft))),
                  Text('-${money(d.amount)}', style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: Brand.danger)),
                ],
              ),
            ),
        ],
        if (!refunded) ...[
          const SizedBox(height: 10),
          if (error != null) ...[
            Text(error!, style: const TextStyle(fontSize: 12, color: Brand.danger)),
            const SizedBox(height: 8),
          ],
          TextField(controller: reasonCtrl, decoration: const InputDecoration(hintText: 'Reason (e.g. wall damage)')),
          const SizedBox(height: 8),
          TextField(
            controller: amountCtrl,
            keyboardType: TextInputType.number,
            decoration: const InputDecoration(hintText: 'Amount (₹)'),
          ),
          const SizedBox(height: 8),
          PmActionButton(label: adding ? 'Adding…' : 'Add deduction', filled: true, onPressed: adding ? null : onAdd),
        ],
      ],
    );
  }
}

class _RenewPanel extends StatelessWidget {
  const _RenewPanel({
    required this.rentCtrl,
    required this.depositCtrl,
    required this.renewing,
    required this.onConfirm,
  });

  final TextEditingController rentCtrl;
  final TextEditingController depositCtrl;
  final bool renewing;
  final VoidCallback onConfirm;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Ends this lease and starts a new one today. Adjust rent/deposit if revising.',
            style: TextStyle(fontSize: 11.5, color: Brand.muted)),
        const SizedBox(height: 10),
        Row(
          children: [
            Expanded(
              child: TextField(
                controller: rentCtrl,
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(hintText: 'New rent (₹/month)'),
              ),
            ),
            const SizedBox(width: 8),
            Expanded(
              child: TextField(
                controller: depositCtrl,
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(hintText: 'New deposit (₹)'),
              ),
            ),
          ],
        ),
        const SizedBox(height: 10),
        SizedBox(
          width: double.infinity,
          child: ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: Brand.charcoal, foregroundColor: Colors.white),
            onPressed: renewing ? null : onConfirm,
            child: Text(renewing ? 'Confirming…' : 'Confirm renewal'),
          ),
        ),
      ],
    );
  }
}
