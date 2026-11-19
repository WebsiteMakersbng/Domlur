import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../providers/providers.dart';

/// Full-screen, non-dismissable overlay shown when the signed-in user came in
/// via Google (which never gives us a phone number) and hasn't added one yet.
class PhoneRequiredGate extends ConsumerStatefulWidget {
  const PhoneRequiredGate({super.key});

  @override
  ConsumerState<PhoneRequiredGate> createState() => _PhoneRequiredGateState();
}

class _PhoneRequiredGateState extends ConsumerState<PhoneRequiredGate> {
  final _phoneCtrl = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _phoneCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final digits = _phoneCtrl.text.replaceAll(RegExp(r'\D'), '');
    if (digits.length != 10) {
      setState(() => _error = 'Enter a 10-digit mobile number.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref.read(authApiProvider).updateProfile(phone: digits);
      await ref.read(sessionProvider.notifier).refresh();
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.black54,
      child: Center(
        child: Container(
          margin: const EdgeInsets.symmetric(horizontal: 26),
          padding: const EdgeInsets.all(22),
          decoration: BoxDecoration(color: Brand.surface, borderRadius: BorderRadius.circular(18)),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('Add your mobile number',
                  style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: Brand.ink)),
              const SizedBox(height: 8),
              const Text(
                "Google sign-in doesn't share a phone number with us — we need one so property managers and technicians can reach you.",
                style: TextStyle(fontSize: 13.5, color: Brand.muted, height: 1.4),
              ),
              const SizedBox(height: 16),
              if (_error != null) ...[
                Text(_error!, style: const TextStyle(fontSize: 12.5, color: Brand.danger)),
                const SizedBox(height: 10),
              ],
              TextField(
                controller: _phoneCtrl,
                keyboardType: TextInputType.number,
                autofocus: true,
                autofillHints: const [],
                inputFormatters: [
                  FilteringTextInputFormatter.digitsOnly,
                  LengthLimitingTextInputFormatter(10),
                ],
                onSubmitted: (_) => _busy ? null : _submit(),
                decoration: const InputDecoration(hintText: '10-digit mobile number'),
              ),
              const SizedBox(height: 16),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton(
                  onPressed: _busy ? null : _submit,
                  child: _busy
                      ? const SizedBox(
                          width: 20,
                          height: 20,
                          child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.charcoal))
                      : const Text('Continue'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
