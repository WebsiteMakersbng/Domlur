import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/theme.dart';
import '../../models/technician.dart';
import '../../providers/providers.dart';
import '../../widgets/common.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmTechnicians.tsx.
class PmTechniciansTab extends ConsumerStatefulWidget {
  const PmTechniciansTab({super.key});

  @override
  ConsumerState<PmTechniciansTab> createState() => _PmTechniciansTabState();
}

const _typeLabels = {
  'plumber': 'Plumber',
  'electrician': 'Electrician',
  'carpenter': 'Carpenter',
  'appliance_repair': 'Appliance repair',
  'painter': 'Painter',
  'pest_control': 'Pest control',
  'cleaning': 'Cleaning',
  'hvac': 'HVAC',
  'general_maintenance': 'General maintenance',
  'other': 'Other',
};

class _PmTechniciansTabState extends ConsumerState<PmTechniciansTab> {
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  String _type = 'general_maintenance';
  bool _creating = false;
  String? _error;

  @override
  void dispose() {
    _nameCtrl.dispose();
    _phoneCtrl.dispose();
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    super.dispose();
  }

  Future<void> _create() async {
    if (_nameCtrl.text.trim().isEmpty ||
        _phoneCtrl.text.trim().isEmpty ||
        _emailCtrl.text.trim().isEmpty ||
        _passwordCtrl.text.isEmpty) {
      setState(() => _error = 'Fill in every field.');
      return;
    }
    setState(() {
      _creating = true;
      _error = null;
    });
    try {
      await ref.read(techniciansApiProvider).create(
            name: _nameCtrl.text.trim(),
            phone: _phoneCtrl.text.trim(),
            email: _emailCtrl.text.trim(),
            password: _passwordCtrl.text,
            type: _type,
          );
      _nameCtrl.clear();
      _phoneCtrl.clear();
      _emailCtrl.clear();
      _passwordCtrl.clear();
      ref.invalidate(pmTechniciansProvider);
      if (mounted) showSnack(context, 'Technician added.');
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _creating = false);
    }
  }

  Future<void> _toggleStatus(Technician t) async {
    try {
      await ref.read(techniciansApiProvider).updateStatus(t.id, t.status == 'active' ? 'disabled' : 'active');
      ref.invalidate(pmTechniciansProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final technicians = ref.watch(pmTechniciansProvider);
    final types = ref.watch(pmTechnicianTypesProvider);

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 90),
      children: [
        const PmTabHeader(title: 'Technicians'),
        PmCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text("Creates a real login for them — they'll sign in with this email and password directly.",
                  style: TextStyle(fontSize: 12.5, color: Brand.muted)),
              const SizedBox(height: 12),
              if (_error != null) ...[
                Text(_error!, style: const TextStyle(fontSize: 12.5, color: Brand.danger)),
                const SizedBox(height: 10),
              ],
              TextField(controller: _nameCtrl, decoration: const InputDecoration(hintText: 'Technician name')),
              const SizedBox(height: 10),
              TextField(
                controller: _phoneCtrl,
                keyboardType: TextInputType.phone,
                decoration: const InputDecoration(hintText: 'Phone number'),
              ),
              const SizedBox(height: 10),
              types.when(
                loading: () => const LinearProgressIndicator(color: Brand.amber, minHeight: 2),
                error: (_, _) => const SizedBox.shrink(),
                data: (list) => DropdownButtonFormField<String>(
                  initialValue: _type,
                  isExpanded: true,
                  items: [
                    for (final t in list.isEmpty ? _typeLabels.keys.toList() : list)
                      DropdownMenuItem(value: t, child: Text(_typeLabels[t] ?? t)),
                  ],
                  onChanged: (v) => setState(() => _type = v ?? _type),
                ),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: _emailCtrl,
                keyboardType: TextInputType.emailAddress,
                decoration: const InputDecoration(hintText: 'Email address'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: _passwordCtrl,
                obscureText: true,
                decoration: const InputDecoration(hintText: 'Password (min 8, mixed case + number)'),
              ),
              const SizedBox(height: 12),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton(
                  onPressed: _creating ? null : _create,
                  child: _creating
                      ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.2))
                      : const Text('Add technician'),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 8),
        technicians.when(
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
                  child: Text('No technicians yet.', style: TextStyle(color: Brand.muted)),
                )
              : Column(
                  children: [
                    for (final t in list)
                      PmCard(
                        child: Row(
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text('${t.name ?? 'Technician'} (#${t.userId})',
                                      style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700)),
                                  const SizedBox(height: 3),
                                  Text(
                                    [
                                      if (t.phone != null) t.phone!,
                                      if (t.type != null) _typeLabels[t.type] ?? t.type!,
                                    ].join(' · '),
                                    style: const TextStyle(fontSize: 12.5, color: Brand.muted),
                                  ),
                                  const SizedBox(height: 3),
                                  Text(
                                    '${t.jobsCompletedCount} job${t.jobsCompletedCount == 1 ? '' : 's'} completed'
                                    '${t.averageRating != null ? ' · ${t.averageRating!.toStringAsFixed(1)} ★ avg rating' : ''}',
                                    style: const TextStyle(fontSize: 11.5, color: Brand.muted),
                                  ),
                                ],
                              ),
                            ),
                            InkWell(
                              onTap: () => _toggleStatus(t),
                              borderRadius: BorderRadius.circular(20),
                              child: PmStatusChip(t.status),
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
        ),
      ],
    );
  }
}
