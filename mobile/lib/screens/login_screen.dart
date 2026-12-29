import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/api_client.dart';
import '../core/config.dart';
import '../core/theme.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';

/// Google sign-in, phone/SMS OTP, or email/password — matches the three auth
/// methods the API supports (webapp/src/pages/public/Login.tsx has the same
/// three, phone via Firebase's RecaptchaVerifier/signInWithPhoneNumber there).
class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

enum _Mode { start, login, register, forgotPassword, phoneNumber, phoneOtp, nameRequired }

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _nameCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _otpCtrl = TextEditingController();

  _Mode _mode = _Mode.start;
  bool _busy = false;
  String? _error;
  String? _notice;
  String? _reqId;
  String? _pendingVerifiedToken;

  @override
  void dispose() {
    _nameCtrl.dispose();
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    _phoneCtrl.dispose();
    _otpCtrl.dispose();
    super.dispose();
  }

  void _refreshAfterAuth() {
    ref.invalidate(favoritesProvider);
    ref.invalidate(myListingsProvider);
  }

  Future<void> _run(Future<void> Function() action) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
      _refreshAfterAuth();
      if (!mounted) return;
      showSnack(context, 'Welcome to Domlur.com!');
      context.canPop() ? context.pop() : context.go('/');
    } on ApiException catch (e) {
      if (e.code == 'cancelled') {
        setState(() {}); // user cancelled the Google picker — no error banner
      } else {
        setState(() => _error = e.message);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _google() => _run(() => ref.read(sessionProvider.notifier).signInWithGoogle());

  Future<void> _sendPhoneOtp() async {
    final digits = _phoneCtrl.text.replaceAll(RegExp(r'\D'), '');
    if (digits.length < 10) {
      setState(() => _error = 'Enter a valid mobile number.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      // MSG91's identifier convention: country code + number, no "+".
      final identifier = digits.length == 10 ? '91$digits' : digits;
      _reqId = await ref.read(sessionProvider.notifier).sendPhoneOtp(identifier);
      if (!mounted) return;
      setState(() => _mode = _Mode.phoneOtp);
    } on ApiException catch (e) {
      setState(() => _error = 'Could not send the code (${e.code}).');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _verifyPhoneCode() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final result = await ref
          .read(sessionProvider.notifier)
          .verifyPhoneOtp(reqId: _reqId!, otp: _otpCtrl.text.trim());
      if (result.needsName) {
        _pendingVerifiedToken = result.verifiedToken;
        if (!mounted) return;
        setState(() => _mode = _Mode.nameRequired);
        return;
      }
      _refreshAfterAuth();
      if (!mounted) return;
      final name = result.user!.name;
      showSnack(context, name.isEmpty ? 'Welcome to Domlur.com!' : 'Welcome, $name!');
      context.canPop() ? context.pop() : context.go('/');
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _submitPhoneName() async {
    if (_nameCtrl.text.trim().isEmpty) {
      setState(() => _error = 'Enter your name.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref
          .read(sessionProvider.notifier)
          .completePhoneSignup(verifiedToken: _pendingVerifiedToken!, name: _nameCtrl.text.trim());
      _refreshAfterAuth();
      if (!mounted) return;
      showSnack(context, 'Welcome to Domlur.com!');
      context.canPop() ? context.pop() : context.go('/');
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _submitLogin() {
    if (_emailCtrl.text.trim().isEmpty || _passwordCtrl.text.isEmpty) {
      setState(() => _error = 'Enter your email and password.');
      return Future.value();
    }
    return _run(() => ref.read(sessionProvider.notifier).login(
          email: _emailCtrl.text.trim(),
          password: _passwordCtrl.text,
        ));
  }

  Future<void> _submitRegister() {
    if (_nameCtrl.text.trim().isEmpty || _emailCtrl.text.trim().isEmpty || _passwordCtrl.text.isEmpty) {
      setState(() => _error = 'Fill in your name, email, and a password.');
      return Future.value();
    }
    return _run(() => ref.read(sessionProvider.notifier).register(
          name: _nameCtrl.text.trim(),
          email: _emailCtrl.text.trim(),
          password: _passwordCtrl.text,
        ));
  }

  Future<void> _submitForgotPassword() async {
    if (_emailCtrl.text.trim().isEmpty) {
      setState(() => _error = 'Enter your account email.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref.read(authApiProvider).forgotPassword(_emailCtrl.text.trim());
      if (!mounted) return;
      setState(() {
        _mode = _Mode.login;
        _notice = 'If that email has an account, a reset link is on its way.';
      });
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Brand.surface,
      appBar: AppBar(
        backgroundColor: Brand.surface,
        leading: _mode == _Mode.start
            ? null
            : IconButton(
                icon: const Icon(Icons.arrow_back),
                onPressed: () => setState(() {
                  _mode = _Mode.start;
                  _error = null;
                }),
              ),
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(26, 8, 26, 32),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(child: Image.asset(AppConfig.iconMark, height: 88)),
              const SizedBox(height: 16),
              Text(_title(), style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w800, color: Brand.ink)),
              const SizedBox(height: 6),
              Text(_subtitle(), style: const TextStyle(fontSize: 14, color: Brand.muted, height: 1.45)),
              const SizedBox(height: 28),

              if (_notice != null) ...[
                _Banner(text: _notice!, color: Brand.success),
                const SizedBox(height: 14),
              ],
              if (_error != null) ...[
                _Banner(text: _error!, color: Brand.danger),
                const SizedBox(height: 14),
              ],

              switch (_mode) {
                _Mode.start => _StartOptions(
                    busy: _busy,
                    onGoogle: _google,
                    onPhone: () => setState(() {
                      _mode = _Mode.phoneNumber;
                      _error = null;
                      _notice = null;
                    }),
                    onEmail: () => setState(() {
                      _mode = _Mode.login;
                      _error = null;
                      _notice = null;
                    }),
                  ),
                _Mode.phoneNumber => _PhoneNumberForm(
                    phoneCtrl: _phoneCtrl,
                    busy: _busy,
                    onSubmit: _sendPhoneOtp,
                  ),
                _Mode.phoneOtp => _PhoneOtpForm(
                    otpCtrl: _otpCtrl,
                    busy: _busy,
                    onSubmit: _verifyPhoneCode,
                    onResend: () => setState(() => _mode = _Mode.phoneNumber),
                  ),
                _Mode.nameRequired => _NameRequiredForm(
                    nameCtrl: _nameCtrl,
                    busy: _busy,
                    onSubmit: _submitPhoneName,
                  ),
                _Mode.login => _EmailForm(
                    emailCtrl: _emailCtrl,
                    passwordCtrl: _passwordCtrl,
                    busy: _busy,
                    submitLabel: 'Log in',
                    onSubmit: _submitLogin,
                    footer: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        TextButton(
                          onPressed: _busy ? null : () => setState(() => _mode = _Mode.forgotPassword),
                          child: const Text('Forgot password?'),
                        ),
                        TextButton(
                          onPressed: _busy ? null : () => setState(() => _mode = _Mode.register),
                          child: const Text('Need an account? Sign up'),
                        ),
                      ],
                    ),
                  ),
                _Mode.register => _EmailForm(
                    nameCtrl: _nameCtrl,
                    emailCtrl: _emailCtrl,
                    passwordCtrl: _passwordCtrl,
                    busy: _busy,
                    submitLabel: 'Create account',
                    passwordHint: 'At least 8 characters, mixed case, a number',
                    onSubmit: _submitRegister,
                    footer: TextButton(
                      onPressed: _busy ? null : () => setState(() => _mode = _Mode.login),
                      child: const Text('Already have an account? Log in'),
                    ),
                  ),
                _Mode.forgotPassword => _ForgotPasswordForm(
                    emailCtrl: _emailCtrl,
                    busy: _busy,
                    onSubmit: _submitForgotPassword,
                    onBackToLogin: () => setState(() => _mode = _Mode.login),
                  ),
              },
            ],
          ),
        ),
      ),
    );
  }

  String _title() => switch (_mode) {
        _Mode.start => 'Welcome',
        _Mode.login => 'Log in',
        _Mode.register => 'Create your account',
        _Mode.forgotPassword => 'Reset your password',
        _Mode.phoneNumber => 'Sign in with phone',
        _Mode.phoneOtp => 'Enter the code',
        _Mode.nameRequired => 'Almost there',
      };

  String _subtitle() => switch (_mode) {
        _Mode.start => 'Find your flat and your flatmate — with zero brokerage.',
        _Mode.login => 'Good to see you again.',
        _Mode.register => 'Takes less than a minute.',
        _Mode.forgotPassword => "We'll email you a link to set a new one.",
        _Mode.phoneNumber => "We'll text you a one-time code.",
        _Mode.phoneOtp => 'Sent to your mobile number.',
        _Mode.nameRequired => '',
      };
}

class _StartOptions extends StatelessWidget {
  const _StartOptions({required this.busy, required this.onGoogle, required this.onPhone, required this.onEmail});

  final bool busy;
  final VoidCallback onGoogle;
  final VoidCallback onPhone;
  final VoidCallback onEmail;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        ElevatedButton.icon(
          onPressed: busy ? null : onGoogle,
          icon: busy
              ? const SizedBox(
                  width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.2, color: Brand.charcoal))
              : const Icon(Icons.g_mobiledata, size: 26),
          label: const Text('Continue with Google'),
        ),
        const SizedBox(height: 12),
        OutlinedButton(
          onPressed: busy ? null : onPhone,
          child: const Text('Continue with phone number'),
        ),
        const SizedBox(height: 12),
        OutlinedButton(
          onPressed: busy ? null : onEmail,
          child: const Text('Continue with email'),
        ),
        const SizedBox(height: 20),
        const Text(
          '🔒  100% secure. No spam, ever.',
          style: TextStyle(fontSize: 12.5, color: Brand.muted),
        ),
      ],
    );
  }
}

class _PhoneNumberForm extends StatelessWidget {
  const _PhoneNumberForm({required this.phoneCtrl, required this.busy, required this.onSubmit});

  final TextEditingController phoneCtrl;
  final bool busy;
  final Future<void> Function() onSubmit;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const _Label('Mobile number'),
        TextField(
          controller: phoneCtrl,
          keyboardType: TextInputType.number,
          autofillHints: const [],
          inputFormatters: [
            FilteringTextInputFormatter.digitsOnly,
            LengthLimitingTextInputFormatter(10),
          ],
          onSubmitted: (_) => busy ? null : onSubmit(),
          decoration: const InputDecoration(hintText: '10-digit mobile number'),
        ),
        const SizedBox(height: 22),
        ElevatedButton(
          onPressed: busy ? null : onSubmit,
          child: busy
              ? const SizedBox(
                  width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.charcoal))
              : const Text('Send OTP'),
        ),
      ],
    );
  }
}

class _PhoneOtpForm extends StatelessWidget {
  const _PhoneOtpForm({required this.otpCtrl, required this.busy, required this.onSubmit, required this.onResend});

  final TextEditingController otpCtrl;
  final bool busy;
  final Future<void> Function() onSubmit;
  final VoidCallback onResend;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const _Label('Verification code'),
        TextField(
          controller: otpCtrl,
          keyboardType: TextInputType.number,
          autofillHints: const [AutofillHints.oneTimeCode],
          inputFormatters: [
            FilteringTextInputFormatter.digitsOnly,
            // MSG91's widget is configured for 4-digit codes (its "OTP
            // Length" setting also allows 6 or 8) — cap at 8 so any of those
            // three options works without a code change if it's adjusted.
            LengthLimitingTextInputFormatter(8),
          ],
          onSubmitted: (_) => busy ? null : onSubmit(),
          decoration: const InputDecoration(hintText: 'Enter the code'),
        ),
        const SizedBox(height: 22),
        ElevatedButton(
          onPressed: busy ? null : onSubmit,
          child: busy
              ? const SizedBox(
                  width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.charcoal))
              : const Text('Verify & continue'),
        ),
        const SizedBox(height: 8),
        TextButton(onPressed: busy ? null : onResend, child: const Text('Didn\'t get it? Send again')),
      ],
    );
  }
}

class _NameRequiredForm extends StatelessWidget {
  const _NameRequiredForm({required this.nameCtrl, required this.busy, required this.onSubmit});

  final TextEditingController nameCtrl;
  final bool busy;
  final Future<void> Function() onSubmit;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('One last thing — what should we call you?', style: TextStyle(fontSize: 13.5, color: Brand.charcoalSoft)),
        const SizedBox(height: 10),
        TextField(
          controller: nameCtrl,
          textCapitalization: TextCapitalization.words,
          onSubmitted: (_) => busy ? null : onSubmit(),
          decoration: const InputDecoration(hintText: 'Full name'),
        ),
        const SizedBox(height: 22),
        ElevatedButton(
          onPressed: busy ? null : onSubmit,
          child: busy
              ? const SizedBox(
                  width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.charcoal))
              : const Text('Create account'),
        ),
      ],
    );
  }
}

class _EmailForm extends StatefulWidget {
  const _EmailForm({
    this.nameCtrl,
    required this.emailCtrl,
    required this.passwordCtrl,
    required this.busy,
    required this.submitLabel,
    required this.onSubmit,
    required this.footer,
    this.passwordHint,
  });

  final TextEditingController? nameCtrl;
  final TextEditingController emailCtrl;
  final TextEditingController passwordCtrl;
  final bool busy;
  final String submitLabel;
  final Future<void> Function() onSubmit;
  final Widget footer;
  final String? passwordHint;

  @override
  State<_EmailForm> createState() => _EmailFormState();
}

class _EmailFormState extends State<_EmailForm> {
  bool _obscure = true;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (widget.nameCtrl != null) ...[
          const _Label('Full name'),
          TextField(
            controller: widget.nameCtrl,
            textCapitalization: TextCapitalization.words,
            decoration: const InputDecoration(hintText: 'e.g. Ananya Sharma'),
          ),
          const SizedBox(height: 18),
        ],
        const _Label('Email address'),
        TextField(
          controller: widget.emailCtrl,
          keyboardType: TextInputType.emailAddress,
          decoration: const InputDecoration(hintText: 'you@example.com'),
        ),
        const SizedBox(height: 18),
        const _Label('Password'),
        TextField(
          controller: widget.passwordCtrl,
          obscureText: _obscure,
          onSubmitted: (_) => widget.busy ? null : widget.onSubmit(),
          decoration: InputDecoration(
            hintText: '••••••••',
            suffixIcon: IconButton(
              icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined, size: 20),
              onPressed: () => setState(() => _obscure = !_obscure),
            ),
          ),
        ),
        if (widget.passwordHint != null) ...[
          const SizedBox(height: 6),
          Text(widget.passwordHint!, style: const TextStyle(fontSize: 12, color: Brand.muted)),
        ],
        const SizedBox(height: 22),
        ElevatedButton(
          onPressed: widget.busy ? null : widget.onSubmit,
          child: widget.busy
              ? const SizedBox(
                  width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.charcoal))
              : Text(widget.submitLabel),
        ),
        const SizedBox(height: 8),
        widget.footer,
      ],
    );
  }
}

class _ForgotPasswordForm extends StatelessWidget {
  const _ForgotPasswordForm({
    required this.emailCtrl,
    required this.busy,
    required this.onSubmit,
    required this.onBackToLogin,
  });

  final TextEditingController emailCtrl;
  final bool busy;
  final Future<void> Function() onSubmit;
  final VoidCallback onBackToLogin;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const _Label('Email address'),
        TextField(
          controller: emailCtrl,
          keyboardType: TextInputType.emailAddress,
          onSubmitted: (_) => busy ? null : onSubmit(),
          decoration: const InputDecoration(hintText: 'you@example.com'),
        ),
        const SizedBox(height: 22),
        ElevatedButton(
          onPressed: busy ? null : onSubmit,
          child: busy
              ? const SizedBox(
                  width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.charcoal))
              : const Text('Send reset link'),
        ),
        const SizedBox(height: 8),
        TextButton(onPressed: busy ? null : onBackToLogin, child: const Text('Back to log in')),
      ],
    );
  }
}

class _Banner extends StatelessWidget {
  const _Banner({required this.text, required this.color});

  final String text;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.07),
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: color.withValues(alpha: 0.25)),
      ),
      child: Row(
        children: [
          Icon(color == Brand.danger ? Icons.error_outline : Icons.check_circle_outline, size: 17, color: color),
          const SizedBox(width: 9),
          Expanded(child: Text(text, style: TextStyle(fontSize: 13, color: color))),
        ],
      ),
    );
  }
}

class _Label extends StatelessWidget {
  const _Label(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Text(text, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: Brand.charcoalSoft)),
    );
  }
}
