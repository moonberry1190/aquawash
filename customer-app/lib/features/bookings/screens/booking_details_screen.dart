import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../home/data/home_repository.dart';
import '../../invoices/data/invoice_repository.dart';
import '../../refunds/widgets/request_refund_sheet.dart';
import '../data/bookings_repository.dart';
import '../models/booking.dart';
import '../widgets/wash_progress_timeline.dart';

class BookingDetailsScreen extends ConsumerStatefulWidget {
  const BookingDetailsScreen({
    super.key,
    required this.bookingId,
    this.seed,
  });

  final String bookingId;

  /// When the user taps a row in the list, we pass the row object here so the
  /// screen renders instantly without re-fetching. Deep-links (or a fresh
  /// app launch on this route) fall back to fetching the list.
  final Booking? seed;

  @override
  ConsumerState<BookingDetailsScreen> createState() =>
      _BookingDetailsScreenState();
}

class _BookingDetailsScreenState extends ConsumerState<BookingDetailsScreen> {
  bool _cancelling = false;
  bool _downloadingInvoice = false;

  Future<void> _requestRefund(Booking b) async {
    final amount = b.refundAmount ??
        ((b.finalPrice ?? 0) * 0.5).clamp(0.0, double.infinity).toDouble();
    final result = await showRequestRefundSheet(
      context,
      bookingId: b.id,
      refundAmount: amount,
      slotLabel: '${b.slotDate} • ${b.startTime}–${b.endTime}',
    );
    if (!mounted) return;
    if (result != null) {
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(result.message)));
    }
  }

  Future<void> _downloadInvoice(BookingInvoiceRef inv) async {
    if (_downloadingInvoice) return;
    setState(() => _downloadingInvoice = true);
    try {
      await ref.read(invoiceRepositoryProvider).openInvoice(inv.id);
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

    // Prefer the seeded row; otherwise try to find it in any cached list
    // (upcoming first, then past, then all).
    Booking? booking = widget.seed;
    if (booking == null) {
      for (final scope in BookingScope.values) {
        final async = ref.watch(bookingsProvider(scope));
        final list = async.asData?.value;
        if (list == null) continue;
        for (final b in list) {
          if (b.id == widget.bookingId) {
            booking = b;
            break;
          }
        }
        if (booking != null) break;
      }
    }

    if (booking == null) {
      // Trigger a fetch once so the provider starts loading.
      final async = ref.watch(bookingsProvider(BookingScope.all));
      return Scaffold(
        appBar: AppBar(title: const Text('Booking details')),
        body: async.when(
          data: (list) {
            final match = list.where((b) => b.id == widget.bookingId).toList();
            if (match.isEmpty) {
              return _NotFound(
                onBack: () => context.pop(),
              );
            }
            return _Details(booking: match.first, onCancel: _confirmCancel);
          },
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (e, _) => Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Text(
                e is ApiException
                    ? e.message
                    : 'Could not load booking.',
                textAlign: TextAlign.center,
                style: theme.textTheme.bodyMedium,
              ),
            ),
          ),
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Booking details')),
      body: _Details(booking: booking, onCancel: _confirmCancel),
      bottomNavigationBar: _bottomBar(booking),
    );
  }

  Widget? _bottomBar(Booking booking) {
    final actions = <Widget>[];

    if (booking.isPayable && booking.finalPrice != null) {
      actions.add(SizedBox(
        width: double.infinity,
        height: 50,
        child: FilledButton.icon(
          icon: const Icon(Icons.lock_rounded),
          label: Text(
            'Pay Rs. ${booking.finalPrice!.toStringAsFixed(0)}',
            style: const TextStyle(fontWeight: FontWeight.w800),
          ),
          onPressed: () => context.push('/checkout?bookingId=${booking.id}'),
        ),
      ));
    }

    if (booking.hasInvoice && booking.invoice != null) {
      actions.add(SizedBox(
        width: double.infinity,
        height: 50,
        child: OutlinedButton.icon(
          icon: _downloadingInvoice
              ? const SizedBox(
                  width: 18,
                  height: 18,
                  child: CircularProgressIndicator(strokeWidth: 2.2),
                )
              : const Icon(Icons.picture_as_pdf_rounded),
          label: Text(
            _downloadingInvoice ? 'Opening...' : 'Download invoice',
            style: const TextStyle(fontWeight: FontWeight.w800),
          ),
          onPressed: _downloadingInvoice
              ? null
              : () => _downloadInvoice(booking.invoice!),
        ),
      ));
    }

    if (booking.canRequestRefund) {
      actions.add(SizedBox(
        width: double.infinity,
        height: 50,
        child: FilledButton.tonalIcon(
          icon: const Icon(Icons.assignment_return_rounded),
          label: Text(
            'Request 50% refund'
            '${booking.refundAmount != null ? ' (Rs. ${booking.refundAmount!.toStringAsFixed(0)})' : ''}',
            style: const TextStyle(fontWeight: FontWeight.w800),
          ),
          onPressed: () => _requestRefund(booking),
        ),
      ));
    }

    if (booking.canCancel) {
      actions.add(SizedBox(
        width: double.infinity,
        height: 50,
        child: FilledButton.icon(
          style: FilledButton.styleFrom(backgroundColor: AppColors.danger),
          icon: _cancelling
              ? const SizedBox.shrink()
              : const Icon(Icons.cancel_rounded),
          label: _cancelling
              ? const SizedBox(
                  width: 20,
                  height: 20,
                  child: CircularProgressIndicator(
                      color: Colors.white, strokeWidth: 2.2),
                )
              : const Text(
                  'Cancel booking',
                  style: TextStyle(fontWeight: FontWeight.w800),
                ),
          onPressed: _cancelling ? null : () => _confirmCancel(booking),
        ),
      ));
    }

    if (actions.isEmpty) return null;

    return SafeArea(
      top: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 8, 20, 14),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            for (var i = 0; i < actions.length; i++) ...[
              if (i > 0) const SizedBox(height: 10),
              actions[i],
            ],
          ],
        ),
      ),
    );
  }

  Future<void> _confirmCancel(Booking b) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Cancel this booking?'),
        content: Text(
          'This will free up the slot on ${b.slotDate} at '
          '${b.startTime}. You can book another later.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Keep it'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppColors.danger),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Cancel booking'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    setState(() => _cancelling = true);
    try {
      await cancelBooking(ref, b.id);
      ref.invalidate(homeProvider);
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(const SnackBar(content: Text('Booking cancelled.')));
      context.pop();
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(e.message)));
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(const SnackBar(
          content: Text('Could not cancel. Please try again.'),
        ));
    } finally {
      if (mounted) setState(() => _cancelling = false);
    }
  }
}

// ---------------------------------------------------------------- details --

class _Details extends StatelessWidget {
  const _Details({required this.booking, required this.onCancel});

  final Booking booking;
  final void Function(Booking) onCancel;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final statusColor = _statusColor(booking.bookingStatus);

    return ListView(
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
      children: [
        Container(
          padding: const EdgeInsets.fromLTRB(18, 18, 18, 18),
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
              colors: [Color(0xFFE8F1FF), Color(0xFFCFE0FF)],
            ),
            borderRadius: BorderRadius.circular(20),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      booking.package?.name ?? 'Booking',
                      style: theme.textTheme.titleLarge?.copyWith(
                        fontWeight: FontWeight.w800,
                        color: AppColors.textLight,
                        letterSpacing: -0.4,
                      ),
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(
                        horizontal: 12, vertical: 6),
                    decoration: BoxDecoration(
                      color: statusColor.withValues(alpha: 0.14),
                      borderRadius: BorderRadius.circular(999),
                    ),
                    child: Text(
                      _statusLabel(booking.bookingStatus),
                      style: TextStyle(
                        color: statusColor,
                        fontWeight: FontWeight.w800,
                        fontSize: 12.5,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 6),
              Text(
                _friendlyFullDate(booking.slotDate),
                style: theme.textTheme.bodyMedium?.copyWith(
                  color: AppColors.textLight.withValues(alpha: 0.75),
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: theme.colorScheme.surface,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: theme.dividerColor),
          ),
          child: Column(
            children: [
              _Row(
                icon: Icons.access_time_rounded,
                label: 'Slot time',
                value: '${booking.startTime} – ${booking.endTime}',
              ),
              const _Sep(),
              _Row(
                icon: Icons.directions_car_filled_rounded,
                label: 'Vehicle',
                value: booking.vehicle != null
                    ? _vehicleLabel(booking.vehicle!)
                    : '—',
              ),
              const _Sep(),
              _Row(
                icon: Icons.payments_rounded,
                label: 'Payment',
                value: _paymentLabel(booking.paymentStatus),
                valueColor: _paymentColor(booking.paymentStatus),
              ),
              if (booking.finalPrice != null) ...[
                const _Sep(),
                _Row(
                  icon: Icons.sell_rounded,
                  label: 'Total',
                  value: 'Rs. ${booking.finalPrice!.toStringAsFixed(0)}',
                  emphasise: true,
                ),
              ],
            ],
          ),
        ),
        if (booking.bookingStatus == 'paid') ...[
          const SizedBox(height: 16),
          WashProgressTimeline(
            bookingStatus: booking.bookingStatus,
            slotStart: booking.slotStart,
            slotEnd: booking.slotEnd,
            seed: booking.washProgress,
          ),
        ],
        if (booking.refundRequest != null) ...[
          const SizedBox(height: 16),
          _RefundStatusBanner(refund: booking.refundRequest!),
        ],
        if (!booking.canCancel &&
            booking.bookingStatus != 'cancelled' &&
            booking.bookingStatus != 'paid' &&
            booking.bookingStatus != 'refunded') ...[
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: Colors.orange.withValues(alpha: 0.08),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              children: [
                const Icon(Icons.info_outline_rounded,
                    color: Colors.orange, size: 20),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    'Same-day bookings cannot be cancelled.',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color:
                          theme.colorScheme.onSurface.withValues(alpha: 0.75),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
        if (booking.bookingStatus == 'paid' &&
            !booking.canRequestRefund &&
            booking.refundRequest == null) ...[
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: Colors.orange.withValues(alpha: 0.08),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              children: [
                const Icon(Icons.info_outline_rounded,
                    color: Colors.orange, size: 20),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    'Refunds are only available for tomorrow or later. '
                    'Same-day and past bookings cannot be refunded.',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color:
                          theme.colorScheme.onSurface.withValues(alpha: 0.75),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ],
    );
  }
}

String _vehicleLabel(BookingVehicleRef v) {
  final parts = <String>[
    if ((v.makeModel ?? '').isNotEmpty) v.makeModel!,
    if (v.plateNumber.isNotEmpty) v.plateNumber,
  ];
  return parts.isEmpty ? '—' : parts.join(' · ');
}

String _statusLabel(String s) {
  switch (s) {
    case 'pending':
      return 'Pending';
    case 'paid':
      return 'Paid';
    case 'unpaid':
      return 'Unpaid';
    case 'cancelled':
      return 'Cancelled';
    case 'refunded':
      return 'Refunded';
    default:
      return s.isEmpty ? '—' : s[0].toUpperCase() + s.substring(1);
  }
}

Color _statusColor(String s) {
  switch (s) {
    case 'paid':
      return AppColors.success;
    case 'pending':
      return AppColors.brandBlue;
    case 'unpaid':
      return Colors.orange;
    case 'cancelled':
      return AppColors.danger;
    case 'refunded':
      return Colors.purple;
    default:
      return AppColors.brandBlue;
  }
}

String _paymentLabel(String? s) {
  switch (s) {
    case 'paid':
      return 'Paid';
    case 'unpaid':
      return 'Unpaid';
    case 'refunded':
      return 'Refunded';
    default:
      return 'Not invoiced';
  }
}

Color _paymentColor(String? s) {
  switch (s) {
    case 'paid':
      return AppColors.success;
    case 'unpaid':
      return Colors.orange;
    case 'refunded':
      return Colors.purple;
    default:
      return Colors.grey;
  }
}

String _friendlyFullDate(String ymd) {
  final date = DateTime.tryParse(ymd);
  if (date == null) return ymd;
  const months = [
    'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
    'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
  ];
  const weekdays = [
    'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun',
  ];
  final now = DateTime.now();
  final today = DateTime(now.year, now.month, now.day);
  final d = DateTime(date.year, date.month, date.day);
  final diff = d.difference(today).inDays;
  final prefix = diff == 0
      ? 'Today'
      : diff == 1
          ? 'Tomorrow'
          : diff == -1
              ? 'Yesterday'
              : weekdays[(date.weekday - 1).clamp(0, 6)];
  return '$prefix, ${date.day} ${months[date.month - 1]} ${date.year}';
}

class _Row extends StatelessWidget {
  const _Row({
    required this.icon,
    required this.label,
    required this.value,
    this.valueColor,
    this.emphasise = false,
  });

  final IconData icon;
  final String label;
  final String value;
  final Color? valueColor;
  final bool emphasise;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Row(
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
            color: valueColor ??
                (emphasise
                    ? AppColors.brandBlue
                    : theme.colorScheme.onSurface),
          ),
        ),
      ],
    );
  }
}

class _Sep extends StatelessWidget {
  const _Sep();
  @override
  Widget build(BuildContext context) =>
      const Divider(height: 22, thickness: 0.6);
}

class _RefundStatusBanner extends StatelessWidget {
  const _RefundStatusBanner({required this.refund});
  final RefundRequest refund;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final (Color color, IconData icon, String title, String body) = switch (
        refund.status) {
      'pending' => (
          AppColors.brandBlue,
          Icons.hourglass_top_rounded,
          'Refund pending review',
          '50% (Rs. ${refund.refundAmount.toStringAsFixed(0)}) will be '
              'refunded within 24 hours. Our team will contact you for the '
              'refund process.',
        ),
      'approved' => (
          AppColors.success,
          Icons.check_circle_rounded,
          'Refund approved',
          'Rs. ${refund.refundAmount.toStringAsFixed(0)} will be paid back '
              'manually. The slot has been freed up.',
        ),
      'rejected' => (
          AppColors.danger,
          Icons.cancel_rounded,
          'Refund rejected',
          (refund.adminNote ?? '').isNotEmpty
              ? refund.adminNote!
              : 'Your refund request was not approved.',
        ),
      _ => (
          Colors.grey,
          Icons.info_outline_rounded,
          'Refund request',
          refund.status,
        ),
    };

    return Container(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: color.withValues(alpha: 0.25)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(icon, color: color, size: 20),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  title,
                  style: theme.textTheme.titleSmall?.copyWith(
                    fontWeight: FontWeight.w800,
                    color: color,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            body,
            style: theme.textTheme.bodyMedium?.copyWith(
              color: theme.colorScheme.onSurface.withValues(alpha: 0.78),
            ),
          ),
          if (refund.status == 'approved' &&
              (refund.adminNote ?? '').isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              'Note from admin: ${refund.adminNote}',
              style: theme.textTheme.bodySmall?.copyWith(
                color: theme.colorScheme.onSurface.withValues(alpha: 0.65),
                fontStyle: FontStyle.italic,
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _NotFound extends StatelessWidget {
  const _NotFound({required this.onBack});

  final VoidCallback onBack;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              Icons.help_outline_rounded,
              size: 56,
              color: theme.colorScheme.onSurface.withValues(alpha: 0.4),
            ),
            const SizedBox(height: 12),
            Text(
              'Booking not found',
              style: theme.textTheme.titleMedium
                  ?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 6),
            Text(
              'It may have been removed. Pull to refresh your history list.',
              textAlign: TextAlign.center,
              style: theme.textTheme.bodyMedium?.copyWith(
                color: theme.colorScheme.onSurface.withValues(alpha: 0.65),
              ),
            ),
            const SizedBox(height: 14),
            FilledButton.icon(
              onPressed: onBack,
              icon: const Icon(Icons.arrow_back_rounded),
              label: const Text('Go back'),
            ),
          ],
        ),
      ),
    );
  }
}
