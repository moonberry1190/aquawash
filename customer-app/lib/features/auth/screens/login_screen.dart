import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/account_block_notice.dart';
import '../../../core/api/api_exception.dart';
import '../providers/auth_controller.dart';
import '../widgets/auth_hero.dart';
import '../widgets/auth_text_field.dart';
import '../widgets/primary_button.dart';

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _identifier = TextEditingController();
  final _password = TextEditingController();
  bool _showPassword = false;
  bool _loading = false;

  @override
  void dispose() {
    _identifier.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _loading = true);
    try {
      await ref.read(authControllerProvider.notifier).login(
            identifier: _identifier.text.trim(),
            password: _password.text,
          );
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.isAccountBlocked) {
        _showBlockedDialog(e);
      } else {
        _snack(e.message);
      }
    } catch (_) {
      if (mounted) _snack('Something went wrong. Please try again.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _showBlockedDialog(ApiException e) {
    final title =
        e.isAccountLocked ? 'Account temporarily locked' : 'Account disabled';
    final lines = <String>[e.message];
    if (e.isAccountLocked && e.disabledUntil != null) {
      lines.add('');
      lines.add('Try again after ${_formatUntil(e.disabledUntil!)}.');
    } else if (e.isAccountDisabled) {
      lines.add('');
      lines.add(
        'Please contact support if you believe this is a mistake.',
      );
    }
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(title),
        content: Text(lines.join('\n')),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(),
            child: const Text('OK'),
          ),
        ],
      ),
    );
  }

  String _formatUntil(DateTime until) {
    final local = until.toLocal();
    final now = DateTime.now();
    final diff = local.difference(now);
    if (diff.inMinutes <= 0) return 'a moment';
    if (diff.inHours < 1) return '${diff.inMinutes} min';
    final h = diff.inHours;
    final m = diff.inMinutes - h * 60;
    return m == 0 ? '${h}h' : '${h}h ${m}m';
  }

  void _snack(String msg) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(msg)));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    // If any in-flight protected call was rejected with a blocked-account
    // 403, the api client interceptor already signed us out and pushed a
    // banner message here. Show it once as a SnackBar and clear it.
    ref.listen<String?>(accountBlockNoticeProvider, (prev, next) {
      if (next == null || next.isEmpty) return;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        _snack(next);
        ref.read(accountBlockNoticeProvider.notifier).consume();
      });
    });

    return Scaffold(
      body: SafeArea(
        top: false,
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const AuthHero(),
              Padding(
                padding: const EdgeInsets.fromLTRB(24, 24, 24, 28),
                child: Form(
                  key: _formKey,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Text(
                            'Welcome Back',
                            style: theme.textTheme.headlineSmall?.copyWith(
                              fontWeight: FontWeight.w800,
                              letterSpacing: -0.4,
                            ),
                          ),
                          const SizedBox(width: 6),
                          const Text('👋', style: TextStyle(fontSize: 22)),
                        ],
                      ),
                      const SizedBox(height: 8),
                      Text(
                        'Login to continue using\nSmart Vehicle Service',
                        textAlign: TextAlign.center,
                        style: theme.textTheme.bodyMedium?.copyWith(
                          color: theme.colorScheme.onSurface
                              .withValues(alpha: 0.65),
                          height: 1.4,
                        ),
                      ),
                      const SizedBox(height: 28),
                      AuthTextField(
                        controller: _identifier,
                        label: 'Email or phone',
                        hint: 'Enter email or phone',
                        keyboardType: TextInputType.emailAddress,
                        textInputAction: TextInputAction.next,
                        prefixIcon: Icons.alternate_email_rounded,
                        autofillHints: const [
                          AutofillHints.email,
                          AutofillHints.telephoneNumber,
                        ],
                        validator: (v) {
                          final t = v?.trim() ?? '';
                          if (t.isEmpty) return 'Email or phone is required.';
                          return null;
                        },
                      ),
                      const SizedBox(height: 16),
                      AuthTextField(
                        controller: _password,
                        label: 'Password',
                        hint: 'Enter password',
                        obscure: !_showPassword,
                        textInputAction: TextInputAction.done,
                        prefixIcon: Icons.lock_outline_rounded,
                        autofillHints: const [AutofillHints.password],
                        suffix: IconButton(
                          icon: Icon(_showPassword
                              ? Icons.visibility_off_rounded
                              : Icons.visibility_rounded),
                          onPressed: () => setState(
                              () => _showPassword = !_showPassword),
                        ),
                        validator: (v) => (v == null || v.isEmpty)
                            ? 'Password is required.'
                            : null,
                      ),
                      const SizedBox(height: 6),
                      Align(
                        alignment: Alignment.centerRight,
                        child: TextButton(
                          onPressed: () => context.push('/forgot-password'),
                          style: TextButton.styleFrom(
                            padding: const EdgeInsets.symmetric(horizontal: 8),
                          ),
                          child: const Text('Forgot Password?'),
                        ),
                      ),
                      const SizedBox(height: 14),
                      PrimaryButton(
                        label: 'Login',
                        loading: _loading,
                        onPressed: _submit,
                      ),
                      const SizedBox(height: 22),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Text("Don't have an account?",
                              style: theme.textTheme.bodyMedium),
                          TextButton(
                            onPressed: () => context.go('/register'),
                            child: const Text('Sign up'),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
