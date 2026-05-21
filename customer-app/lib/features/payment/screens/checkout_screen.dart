import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_stripe/flutter_stripe.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/config/stripe_config.dart';
import '../../../core/theme/app_colors.dart';
import '../../bookings/data/bookings_repository.dart';
import '../../bookings/models/booking.dart';
import '../../home/data/home_repository.dart';
import '../../invoices/data/invoice_repository.dart';
import '../data/payment_repository.dart';
import '../models/payment_intent_response.dart';

/// Checkout screen for a freshly-created `pending` booking.
///
/// Flow:
///   1. POST /payments/create_intent.php  -> get client_secret
///   2. Initialise Stripe PaymentSheet with the client_secret
///   3. User taps "Pay" (amount matches server currency, e.g. USD) -> PaymentSheet opens
///   4. On PaymentSheet success: POST /payments/confirm.php
///      -> server flips booking to 'paid', creates invoice
///   5. Show success state with "Done" button -> /home
class CheckoutScreen extends ConsumerStatefulWidget {
  const CheckoutScreen({super.key, required this.bookingId});

  final String bookingId;

  @override
  ConsumerState<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends ConsumerState<CheckoutScreen> {
  PaymentIntentResponse? _intent;
  bool _loading = true;
  bool _paying = false;
  bool _paid = false;
  bool _downloadingInvoice = false;
  String? _error;
  String? _invoiceId;
  String? _invoiceNo;

  @override
  void initState() {
    super.initState();
    _bootstrap();
  }

  Future<void> _bootstrap() async {
    if (widget.bookingId.isEmpty) {
      setState(() {
        _loading = false;
        _error = 'Missing booking id.';
      });
      return;
    }

    if (!isStripeConfigured) {
      setState(() {
        _loading = false;
        _error =
            'Stripe is not configured yet. Paste your test publishable key '
            'in lib/core/config/stripe_config.dart and the secret key in '
            'admin-web/api/config/stripe.php.';
      });
      return;
    }

    try {
      final res = await ref
          .read(paymentRepositoryProvider)
          .createIntent(widget.bookingId);

      // The server returns its own publishable key; if the app's static one
      // hasn't been replaced yet, use the server's value. Otherwise the
      // PaymentSheet would call the wrong Stripe project.
      Stripe.publishableKey = res.publishableKey.isNotEmpty
          ? res.publishableKey
          : kStripePublishableKey;
      await Stripe.instance.applySettings();

      await Stripe.instance.initPaymentSheet(
        paymentSheetParameters: SetupPaymentSheetParameters(
          paymentIntentClientSecret: res.clientSecret,
          merchantDisplayName: res.merchantName,
          style: ThemeMode.system,
        ),
      );

      if (!mounted) return;
      setState(() {
        _intent = res;
        _loading = false;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e.message;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = 'Could not start checkout: $e';
      });
    }
  }

  Future<void> _pay() async {
    final intent = _intent;
    if (intent == null || _paying) return;
    setState(() => _paying = true);
    try {
      await Stripe.instance.presentPaymentSheet();

      // PaymentSheet returned without throwing -> payment succeeded on
      // the device. Now ask the server to verify with Stripe and flip
      // the booking.
      final confirmed = await ref.read(paymentRepositoryProvider).confirm(
            bookingId: intent.bookingId,
            paymentIntentId: intent.paymentIntentId,
          );

      ref.invalidate(homeProvider);
      ref.invalidate(bookingsProvider(BookingScope.upcoming));
      ref.invalidate(bookingsProvider(BookingScope.past));
      ref.invalidate(bookingsProvider(BookingScope.all));

      if (!mounted) return;
      setState(() {
        _paid = true;
        _paying = false;
        _invoiceId = confirmed.invoiceId;
        _invoiceNo = confirmed.invoiceNo;
      });
    } on StripeException catch (e) {
      if (!mounted) return;
      setState(() => _paying = false);
      // The user cancelling the sheet shows up here too with a 'Canceled'
      // code -- show a friendly note rather than an error banner.
      final code = e.error.code;
      final isCancel = code == FailureCode.Canceled;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(
          content: Text(isCancel
              ? 'Payment cancelled.'
              : (e.error.message ?? 'Payment failed.')),
        ));
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _paying = false);
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(e.message)));
    } catch (e) {
      if (!mounted) return;
      setState(() => _paying = false);
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text('Payment error: $e')));
    }
  }

  Future<void> _downloadInvoice() async {
    final id = _invoiceId;
    if (id == null || _downloadingInvoice) return;
    setState(() => _downloadingInvoice = true);
    try {
      await ref.read(invoiceRepositoryProvider).openInvoice(id);
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(e.message)));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text('Could not open invoice: $e')));
    } finally {
      if (mounted) setState(() => _downloadingInvoice = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return PopScope(
      canPop: !_paying,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Checkout'),
          automaticallyImplyLeading: !_paying && !_paid,
        ),
        body: SafeArea(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _error != null
                      ? _ErrorBody(message: _error!, onRetry: _bootstrap)
                      : _paid
                      ? _SuccessBody(
                          intent: _intent!,
                          invoiceId: _invoiceId,
                          invoiceNo: _invoiceNo,
                          downloading: _downloadingInvoice,
                          onDownload: _downloadInvoice,
                          onDone: () => context.go('/home'),
                        )
                      : _PayBody(
                          intent: _intent!,
                          paying: _paying,
                          onPay: _pay,
                          onCancel: () => context.go('/home'),
                          theme: theme,
                        ),
        ),
      ),
    );
  }
}

// ----------------------------------------------------------------- pay body --

class _PayBody extends StatelessWidget {
  const _PayBody({
    required this.intent,
    required this.paying,
    required this.onPay,
    required this.onCancel,
    required this.theme,
  });

  final PaymentIntentResponse intent;
  final bool paying;
  final VoidCallback onPay;
  final VoidCallback onCancel;
  final ThemeData theme;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Expanded(
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 16, 20, 16),
            children: [
              Text(
                'Confirm payment',
                style: theme.textTheme.titleLarge
                    ?.copyWith(fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 4),
              Text(
                'Pay securely via Stripe to confirm your booking.',
                style: theme.textTheme.bodyMedium?.copyWith(
                  color:
                      theme.colorScheme.onSurface.withValues(alpha: 0.65),
                ),
              ),
              const SizedBox(height: 18),
              _SummaryCard(intent: intent),
              const SizedBox(height: 14),
              _SandboxNote(chargeCurrency: intent.currency),
            ],
          ),
        ),
        SafeArea(
          top: false,
          child: Container(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 14),
            decoration: BoxDecoration(
              color: theme.colorScheme.surface,
              border: Border(top: BorderSide(color: theme.dividerColor)),
            ),
            child: SizedBox(
              width: double.infinity,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  SizedBox(
                    width: double.infinity,
                    height: 46,
                    child: OutlinedButton(
                      onPressed: paying ? null : onCancel,
                      child: const Text(
                        'Cancel',
                        style: TextStyle(fontWeight: FontWeight.w700),
                      ),
                    ),
                  ),
                  const SizedBox(height: 8),
                  SizedBox(
                    width: double.infinity,
                    height: 52,
                    child: FilledButton.icon(
                      onPressed: paying ? null : onPay,
                      icon: paying
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(
                                  color: Colors.white, strokeWidth: 2.2),
                            )
                          : const Icon(Icons.lock_rounded),
                      label: Text(
                        paying
                            ? 'Processing...'
                            : 'Pay ${intent.chargedDisplayLabel}',
                        style: const TextStyle(fontWeight: FontWeight.w800),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({required this.intent});
  final PaymentIntentResponse intent;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: theme.colorScheme.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: theme.dividerColor),
      ),
      child: Column(
        children: [
          if (intent.packageName != null && intent.packageName!.isNotEmpty)
            _row(theme, Icons.workspace_premium_rounded, 'Package',
                intent.packageName!),
          if (intent.slotDate != null)
            _row(theme, Icons.event_rounded, 'Date', intent.slotDate!),
          if (intent.startTime != null && intent.endTime != null)
            _row(theme, Icons.access_time_rounded, 'Time',
                '${intent.startTime} – ${intent.endTime}'),
          const Divider(height: 22, thickness: 0.6),
          _row(theme, Icons.sell_rounded, 'Total',
              intent.chargedDisplayLabel,
              emphasise: true),
        ],
      ),
    );
  }

  Widget _row(ThemeData theme, IconData icon, String label, String value,
      {bool emphasise = false}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          Container(
            padding: const EdgeInsets.all(7),
            decoration: BoxDecoration(
              color: AppColors.brandBlue.withValues(alpha: 0.1),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(icon, size: 18, color: AppColors.brandBlue),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Text(
              label,
              style: theme.textTheme.bodyMedium?.copyWith(
                color: theme.colorScheme.onSurface.withValues(alpha: 0.7),
              ),
            ),
          ),
          Text(
            value,
            style: theme.textTheme.bodyMedium?.copyWith(
              fontWeight: FontWeight.w800,
              color: emphasise
                  ? AppColors.brandBlue
                  : theme.colorScheme.onSurface,
            ),
          ),
        ],
      ),
    );
  }
}

class _SandboxNote extends StatelessWidget {
  const _SandboxNote({required this.chargeCurrency});

  /// As returned by the API (`USD`, `PKR`, …) — what Stripe is charging in.
  final String chargeCurrency;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final c = chargeCurrency.toUpperCase();
    final usdNote = c == 'USD'
        ? 'This checkout is charged in US dollars. Prices elsewhere in the app '
            'may still show Rs. (PKR) for reference. '
        : '';
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.orange.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.info_outline_rounded,
              color: Colors.orange, size: 20),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              '${usdNote}Stripe Sandbox: use test card 4242 4242 4242 4242, any '
              'future expiry, any 3-digit CVC, any postcode.',
              style: theme.textTheme.bodySmall?.copyWith(
                color: theme.colorScheme.onSurface.withValues(alpha: 0.75),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------- success body --

class _SuccessBody extends StatelessWidget {
  const _SuccessBody({
    required this.intent,
    required this.invoiceId,
    required this.invoiceNo,
    required this.downloading,
    required this.onDownload,
    required this.onDone,
  });

  final PaymentIntentResponse intent;
  final String? invoiceId;
  final String? invoiceNo;
  final bool downloading;
  final VoidCallback onDownload;
  final VoidCallback onDone;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Container(
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              color: AppColors.success.withValues(alpha: 0.12),
              shape: BoxShape.circle,
            ),
            child: const Icon(Icons.check_circle_rounded,
                color: AppColors.success, size: 64),
          ),
          const SizedBox(height: 18),
          Text(
            'Payment successful',
            style: theme.textTheme.titleLarge
                ?.copyWith(fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 6),
          Text(
            'Your booking is confirmed. We will be ready for you on '
            '${intent.slotDate ?? "your slot"}.',
            textAlign: TextAlign.center,
            style: theme.textTheme.bodyMedium?.copyWith(
              color: theme.colorScheme.onSurface.withValues(alpha: 0.65),
            ),
          ),
          if (invoiceNo != null && invoiceNo!.isNotEmpty) ...[
            const SizedBox(height: 12),
            Container(
              padding: const EdgeInsets.symmetric(
                  horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: AppColors.brandBlue.withValues(alpha: 0.08),
                borderRadius: BorderRadius.circular(999),
              ),
              child: Text(
                'Invoice #$invoiceNo',
                style: theme.textTheme.bodyMedium?.copyWith(
                  fontWeight: FontWeight.w800,
                  color: AppColors.brandBlue,
                ),
              ),
            ),
          ],
          const SizedBox(height: 28),
          if (invoiceId != null) ...[
            SizedBox(
              width: double.infinity,
              height: 48,
              child: OutlinedButton.icon(
                icon: downloading
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(strokeWidth: 2.2),
                      )
                    : const Icon(Icons.picture_as_pdf_rounded),
                label: Text(
                  downloading ? 'Opening...' : 'Download invoice',
                  style: const TextStyle(fontWeight: FontWeight.w800),
                ),
                onPressed: downloading ? null : onDownload,
              ),
            ),
            const SizedBox(height: 10),
          ],
          SizedBox(
            width: double.infinity,
            height: 48,
            child: FilledButton(
              onPressed: onDone,
              child: const Text('Go to home'),
            ),
          ),
        ],
      ),
    );
  }
}

// --------------------------------------------------------------- error body --

class _ErrorBody extends StatelessWidget {
  const _ErrorBody({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(Icons.error_outline_rounded,
              size: 56, color: theme.colorScheme.error),
          const SizedBox(height: 12),
          Text(
            'Could not start checkout',
            style: theme.textTheme.titleMedium
                ?.copyWith(fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 6),
          Text(
            message,
            textAlign: TextAlign.center,
            style: theme.textTheme.bodyMedium?.copyWith(
              color: theme.colorScheme.onSurface.withValues(alpha: 0.7),
            ),
          ),
          const SizedBox(height: 18),
          FilledButton.icon(
            onPressed: onRetry,
            icon: const Icon(Icons.refresh_rounded),
            label: const Text('Try again'),
          ),
        ],
      ),
    );
  }
}
