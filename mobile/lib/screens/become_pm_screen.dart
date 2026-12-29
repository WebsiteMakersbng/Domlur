import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../providers/providers.dart';

/// Mirrors webapp/src/pages/public/BecomePm.tsx — request the
/// property_manager role. An admin reviews it separately; this just files
/// the request via POST /pm-applications.
class BecomePmScreen extends ConsumerStatefulWidget {
  const BecomePmScreen({super.key});

  @override
  ConsumerState<BecomePmScreen> createState() => _BecomePmScreenState();
}

class _BecomePmScreenState extends ConsumerState<BecomePmScreen> {
  final _nameCtrl = TextEditingController();
  final _detailsCtrl = TextEditingController();
  bool _submitting = false;
  bool _submitted = false;
  String? _error;

  @override
  void dispose() {
    _nameCtrl.dispose();
    _detailsCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() {
      _submitting = true;
      _error = null;
    });
    try {
      await ref.read(authApiProvider).submitPmApplication(
            businessName: _nameCtrl.text.trim().isEmpty ? null : _nameCtrl.text.trim(),
            businessDetails: _detailsCtrl.text.trim().isEmpty ? null : _detailsCtrl.text.trim(),
          );
      if (mounted) setState(() => _submitted = true);
    } on ApiException catch (e) {
      // already_pending lands here too — same message either way, since the
      // outcome the user cares about ("it's in review") is identical.
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final signedIn = ref.watch(isSignedInProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('List your properties')),
      body: SafeArea(
        child: !signedIn
            ? _LoginGate(onLogin: () => context.push('/login'))
            : _submitted
                ? const _Submitted()
                : SingleChildScrollView(
                    padding: const EdgeInsets.fromLTRB(24, 24, 24, 32),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'List your properties on Domlur.com',
                          style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: Brand.ink),
                        ),
                        const SizedBox(height: 8),
                        const Text(
                          'Tell us a little about your business — approval usually takes 1-2 days.',
                          style: TextStyle(fontSize: 14, color: Brand.muted, height: 1.45),
                        ),
                        const SizedBox(height: 24),
                        if (_error != null) ...[
                          Container(
                            padding: const EdgeInsets.all(12),
                            decoration: BoxDecoration(
                              color: Brand.danger.withValues(alpha: 0.07),
                              borderRadius: BorderRadius.circular(10),
                              border: Border.all(color: Brand.danger.withValues(alpha: 0.25)),
                            ),
                            child: Text(_error!, style: const TextStyle(fontSize: 13, color: Brand.danger)),
                          ),
                          const SizedBox(height: 16),
                        ],
                        TextField(
                          controller: _nameCtrl,
                          decoration: const InputDecoration(hintText: 'Business / broker name (optional)'),
                        ),
                        const SizedBox(height: 12),
                        TextField(
                          controller: _detailsCtrl,
                          maxLines: 4,
                          decoration: const InputDecoration(
                            hintText: 'A bit about the properties you manage (optional)',
                          ),
                        ),
                        const SizedBox(height: 20),
                        ElevatedButton(
                          onPressed: _submitting ? null : _submit,
                          child: _submitting
                              ? const SizedBox(
                                  width: 20,
                                  height: 20,
                                  child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.charcoal))
                              : const Text('Submit application'),
                        ),
                      ],
                    ),
                  ),
      ),
    );
  }
}

class _LoginGate extends StatelessWidget {
  const _LoginGate({required this.onLogin});

  final VoidCallback onLogin;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(32),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text('Log in first', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            const Text(
              "You'll need an account before applying to list properties.",
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 14, color: Brand.muted),
            ),
            const SizedBox(height: 20),
            ElevatedButton(onPressed: onLogin, child: const Text('Log in')),
          ],
        ),
      ),
    );
  }
}

class _Submitted extends StatelessWidget {
  const _Submitted();

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(32),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.check_circle, size: 48, color: Brand.success),
            const SizedBox(height: 16),
            const Text('Application submitted', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            const Text(
              "Our team will review it and you'll be able to list properties once approved.",
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 14, color: Brand.muted, height: 1.4),
            ),
          ],
        ),
      ),
    );
  }
}
