import 'package:flutter/material.dart';

import '../core/theme.dart';

/// Mirrors webapp/src/components/LeaseSignaturePanel.tsx exactly, including
/// the disabledReason slot (used when KYC isn't verified yet) even though no
/// current caller passes one — kept so a future caller doesn't have to
/// re-add it.
class LeaseSignaturePanel extends StatefulWidget {
  const LeaseSignaturePanel({
    super.key,
    required this.pmSigned,
    required this.tenantSigned,
    required this.mySigned,
    required this.onSign,
    required this.isPending,
    this.error,
    this.disabledReason,
  });

  final bool pmSigned;
  final bool tenantSigned;
  final bool mySigned;
  final ValueChanged<String> onSign;
  final bool isPending;
  final String? error;
  final String? disabledReason;

  @override
  State<LeaseSignaturePanel> createState() => _LeaseSignaturePanelState();
}

class _LeaseSignaturePanelState extends State<LeaseSignaturePanel> {
  final _nameCtrl = TextEditingController();
  bool _agree = false;

  @override
  void dispose() {
    _nameCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Brand.surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: Brand.hairline),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          const Text('Lease signatures', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800)),
          const SizedBox(height: 8),
          Row(
            children: [
              _SignedIndicator(label: 'Property manager', signed: widget.pmSigned),
              const SizedBox(width: 16),
              _SignedIndicator(label: 'Tenant', signed: widget.tenantSigned),
            ],
          ),
          const SizedBox(height: 10),
          if (widget.mySigned)
            const Text("You've signed this lease.", style: TextStyle(fontSize: 13, color: Brand.success))
          else if (widget.disabledReason != null)
            Text(widget.disabledReason!, style: const TextStyle(fontSize: 13, color: Brand.muted))
          else ...[
            if (widget.error != null) ...[
              Text(widget.error!, style: const TextStyle(fontSize: 12, color: Brand.danger)),
              const SizedBox(height: 8),
            ],
            TextField(
              controller: _nameCtrl,
              onChanged: (_) => setState(() {}),
              decoration: const InputDecoration(hintText: 'Type your full legal name'),
            ),
            const SizedBox(height: 8),
            InkWell(
              onTap: () => setState(() => _agree = !_agree),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Checkbox(value: _agree, onChanged: (v) => setState(() => _agree = v ?? false)),
                  const Expanded(
                    child: Padding(
                      padding: EdgeInsets.only(top: 12),
                      child: Text(
                        'I agree that typing my name above constitutes my signature on this lease.',
                        style: TextStyle(fontSize: 11.5, color: Brand.charcoalSoft),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 4),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton(
                style: ElevatedButton.styleFrom(backgroundColor: Brand.charcoal, foregroundColor: Colors.white),
                onPressed: (widget.isPending || !_agree || _nameCtrl.text.trim().isEmpty)
                    ? null
                    : () => widget.onSign(_nameCtrl.text.trim()),
                child: Text(widget.isPending ? 'Signing…' : 'Sign this lease'),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _SignedIndicator extends StatelessWidget {
  const _SignedIndicator({required this.label, required this.signed});
  final String label;
  final bool signed;

  @override
  Widget build(BuildContext context) {
    return Text(
      '${signed ? '✓' : '○'} $label',
      style: TextStyle(fontSize: 13, color: signed ? Brand.success : Brand.muted),
    );
  }
}
