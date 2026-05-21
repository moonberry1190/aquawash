import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/brand_logo.dart';
import '../../auth/providers/auth_controller.dart';
import '../../bookings/data/bookings_repository.dart';
import '../../bookings/widgets/wash_progress_timeline.dart';
import '../data/home_repository.dart';
import '../models/home_models.dart';

class HomeTab extends ConsumerWidget {
  const HomeTab({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(homeProvider);

    Future<void> refresh() async {
      ref.invalidate(homeProvider);
      await ref.read(homeProvider.future);
    }

    return RefreshIndicator(
      onRefresh: refresh,
      child: async.when(
        data: (data) => _HomeContent(data: data, onRefresh: refresh),
        loading: () => _loadingShell(context),
        error: (err, _) => _HomeError(
          message: err is ApiException
              ? err.message
              : 'Could not load your home screen.',
          onRetry: refresh,
        ),
      ),
    );
  }

  Widget _loadingShell(BuildContext context) {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 20),
      children: const [
        _SkeletonBlock(height: 128, radius: 20),
        SizedBox(height: 20),
        _SkeletonBlock(height: 72, radius: 16),
        SizedBox(height: 12),
        _SkeletonBlock(height: 72, radius: 16),
        SizedBox(height: 20),
        _SkeletonBlock(height: 200, radius: 18),
      ],
    );
  }
}

// -------------------------------------------------------------- content -----

class _HomeContent extends ConsumerWidget {
  const _HomeContent({required this.data, required this.onRefresh});

  final HomeData data;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    ref.listen(homeProvider, (previous, next) {
      next.whenData(
        (d) => ref
            .read(authControllerProvider.notifier)
            .syncLoyaltyFromHome(d.user.loyaltyPoints),
      );
    });

    final name = data.user.fullName.isNotEmpty
        ? data.user.fullName
        : (data.user.email.isNotEmpty ? data.user.email : 'there');
    final shortId = data.user.id.replaceAll('-', '');
    final last4 =
        shortId.length >= 4 ? shortId.substring(shortId.length - 4) : '----';

    final theme = Theme.of(context);

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
      children: [
        _WelcomeHeader(
          name: name,
          userIdShort: last4,
          loyaltyPoints: data.user.loyaltyPoints,
        ),
        const SizedBox(height: 20),
        const _QuickActions(),
        const SizedBox(height: 20),
        Row(
          children: [
            Text(
              'Upcoming Bookings',
              style: theme.textTheme.titleMedium
                  ?.copyWith(fontWeight: FontWeight.w800),
            ),
            const Spacer(),
            if (data.upcomingBookings.isNotEmpty)
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: AppColors.brandBlue.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  '${data.upcomingBookings.length}',
                  style: const TextStyle(
                    color: AppColors.brandBlue,
                    fontWeight: FontWeight.w800,
                    fontSize: 12,
                  ),
                ),
              ),
          ],
        ),
        const SizedBox(height: 12),
        if (data.upcomingBookings.isEmpty)
          const _NoUpcomingBookingCard()
        else
          ...data.upcomingBookings.map(
            (b) => Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: _UpcomingBookingCard(booking: b),
            ),
          ),
      ],
    );
  }
}

// -------------------------------------------------------------- welcome -----

class _WelcomeHeader extends StatelessWidget {
  const _WelcomeHeader({
    required this.name,
    required this.userIdShort,
    required this.loyaltyPoints,
  });

  final String name;
  final String userIdShort;
  final int loyaltyPoints;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.fromLTRB(18, 18, 12, 18),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFFE8F1FF), Color(0xFFCFE0FF)],
        ),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.center,
                  children: [
                    Flexible(
                      child: Text(
                        'Welcome, $name',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.titleLarge?.copyWith(
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.4,
                          color: AppColors.textLight,
                        ),
                      ),
                    ),
                    const SizedBox(width: 4),
                    const Text('👋', style: TextStyle(fontSize: 18)),
                  ],
                ),
                const SizedBox(height: 8),
                _MetaRow(label: 'User ID:', value: userIdShort),
                const SizedBox(height: 4),
                _MetaRow(
                  label: 'Loyalty Points:',
                  value: '$loyaltyPoints',
                  valueBold: true,
                ),
                const SizedBox(height: 4),
                Text(
                  'Earn 10 points per completed wash',
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: AppColors.textLight.withValues(alpha: 0.88),
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          Container(
            width: 92,
            height: 92,
            padding: const EdgeInsets.all(6),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.75),
              shape: BoxShape.circle,
            ),
            child: const ClipOval(
              child: BrandLogo(
                height: 80,
                width: 80,
                fit: BoxFit.contain,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _MetaRow extends StatelessWidget {
  const _MetaRow({
    required this.label,
    required this.value,
    this.valueBold = false,
  });

  final String label;
  final String value;
  final bool valueBold;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Row(
      children: [
        Text(
          label,
          style: theme.textTheme.bodyMedium
              ?.copyWith(color: AppColors.textLight),
        ),
        const SizedBox(width: 6),
        Text(
          value,
          style: theme.textTheme.bodyMedium?.copyWith(
            color: AppColors.textLight,
            fontWeight: valueBold ? FontWeight.w800 : FontWeight.w600,
          ),
        ),
      ],
    );
  }
}

// ---------------------------------------------------------- quick actions ---

class _QuickActions extends StatelessWidget {
  const _QuickActions();

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Row(
          children: [
            Expanded(
              child: _ActionCard(
                icon: Icons.workspace_premium_rounded,
                label: 'View Packages',
                onTap: () => context.push('/packages'),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _ActionCard(
                icon: Icons.event_available_rounded,
                label: 'Book Slot',
                onTap: () => context.push('/packages'),
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: _ActionCard(
                icon: Icons.directions_car_filled_rounded,
                label: 'My Vehicles',
                onTap: () => context.push('/vehicles'),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _ActionCard(
                icon: Icons.history_toggle_off_rounded,
                label: 'Booking History',
                onTap: () => context.push('/history'),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

class _ActionCard extends StatelessWidget {
  const _ActionCard({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Material(
      color: theme.colorScheme.surface,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 16),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: theme.dividerColor),
          ),
          child: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: AppColors.brandBlue.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(icon, color: AppColors.brandBlue, size: 20),
              ),
              const SizedBox(width: 12),
              Flexible(
                child: Text(
                  label,
                  style: theme.textTheme.titleSmall
                      ?.copyWith(fontWeight: FontWeight.w700),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

// ---------------------------------------------------------- booking card ----

class _UpcomingBookingCard extends ConsumerStatefulWidget {
  const _UpcomingBookingCard({required this.booking});

  final UpcomingBooking booking;

  @override
  ConsumerState<_UpcomingBookingCard> createState() =>
      _UpcomingBookingCardState();
}

class _UpcomingBookingCardState extends ConsumerState<_UpcomingBookingCard> {
  Timer? _tick;
  bool _cancelling = false;

  @override
  void initState() {
    super.initState();
    // Refresh the progress label once a minute so "Starts in 2h 15m" stays
    // honest without us needing to poll the backend.
    _tick = Timer.periodic(const Duration(seconds: 30), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _tick?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final b = widget.booking;
    final progress = _progressFor(b);

    return GestureDetector(
      onTap: () => context.push('/bookings/${b.id}'),
      child: Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: theme.colorScheme.surface,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: theme.dividerColor),
        ),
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
                      if ((b.packageName ?? '').isNotEmpty)
                        Text(
                          b.packageName!,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.titleMedium
                              ?.copyWith(fontWeight: FontWeight.w800),
                        ),
                      const SizedBox(height: 2),
                      Text(
                        _friendlyDate(b.slotDate),
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: theme.colorScheme.onSurface
                              .withValues(alpha: 0.6),
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ),
                ),
                _ProgressPill(progress: progress),
              ],
            ),
            const _Sep(),
            _InfoRow(
              icon: Icons.access_time_rounded,
              label: 'Slot Timing:',
              value: '${b.startTime} – ${b.endTime}',
            ),
            if (b.bookingStatus == 'paid') ...[
              const SizedBox(height: 12),
              WashProgressTimeline(
                bookingStatus: b.bookingStatus,
                slotStart: b.startAt,
                slotEnd: b.endAt,
                seed: b.washProgress,
                dense: true,
              ),
            ],
            const _Sep(),
            _InfoRow(
              icon: Icons.verified_rounded,
              label: 'Booking Status:',
              value: _bookingStatusLabel(b.bookingStatus),
              valueColor: _bookingStatusColor(b.bookingStatus),
              badge: true,
            ),
            const _Sep(),
            _InfoRow(
              icon: Icons.payments_rounded,
              label: 'Payment:',
              value: _paymentStatusLabel(b.paymentStatus),
              valueColor: _paymentStatusColor(b.paymentStatus),
            ),
            if ((b.vehiclePlate ?? '').isNotEmpty) ...[
              const _Sep(),
              _InfoRow(
                icon: Icons.directions_car_filled_rounded,
                label: 'Vehicle:',
                value: (b.vehicleMakeModel ?? '').isNotEmpty
                    ? '${b.vehicleMakeModel} · ${b.vehiclePlate}'
                    : b.vehiclePlate!,
              ),
            ],
            if (b.finalPrice != null) ...[
              const _Sep(),
              _InfoRow(
                icon: Icons.sell_rounded,
                label: 'Total:',
                value: 'Rs. ${b.finalPrice!.toStringAsFixed(0)}',
              ),
            ],
            if (b.bookingStatus == 'pending' &&
                b.finalPrice != null &&
                b.finalPrice! > 0) ...[
              const SizedBox(height: 12),
              SizedBox(
                width: double.infinity,
                child: FilledButton.icon(
                  icon: const Icon(Icons.lock_rounded, size: 18),
                  label: Text(
                    'Pay Rs. ${b.finalPrice!.toStringAsFixed(0)}',
                    style: const TextStyle(fontWeight: FontWeight.w800),
                  ),
                  onPressed: () =>
                      context.push('/checkout?bookingId=${b.id}'),
                ),
              ),
            ],
            if (b.isCancellable) ...[
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(
                        foregroundColor: AppColors.danger,
                        side: BorderSide(
                            color: AppColors.danger.withValues(alpha: 0.5)),
                      ),
                      onPressed: _cancelling ? null : _confirmCancel,
                      icon: _cancelling
                          ? const SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(
                                  strokeWidth: 2, color: AppColors.danger),
                            )
                          : const Icon(Icons.cancel_rounded, size: 18),
                      label: Text(
                        _cancelling ? 'Cancelling…' : 'Cancel booking',
                        style: const TextStyle(fontWeight: FontWeight.w700),
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }

  Future<void> _confirmCancel() async {
    final b = widget.booking;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Cancel this booking?'),
        content: Text(
          'This will free up the slot on ${_friendlyDate(b.slotDate)} at '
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
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(const SnackBar(content: Text('Booking cancelled.')));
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

class _NoUpcomingBookingCard extends StatelessWidget {
  const _NoUpcomingBookingCard();

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(20, 22, 20, 22),
      decoration: BoxDecoration(
        color: theme.colorScheme.surface,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: theme.dividerColor),
      ),
      child: Column(
        children: [
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: AppColors.brandBlue.withValues(alpha: 0.1),
              shape: BoxShape.circle,
            ),
            child: const Icon(
              Icons.event_busy_rounded,
              color: AppColors.brandBlue,
              size: 32,
            ),
          ),
          const SizedBox(height: 12),
          Text(
            'No upcoming bookings',
            style: theme.textTheme.titleSmall
                ?.copyWith(fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 4),
          Text(
            'Add your vehicle once and book a package whenever you need a wash.',
            textAlign: TextAlign.center,
            style: theme.textTheme.bodyMedium?.copyWith(
              color: theme.colorScheme.onSurface.withValues(alpha: 0.6),
            ),
          ),
          const SizedBox(height: 14),
          Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  icon: const Icon(Icons.directions_car_filled_rounded,
                      size: 18),
                  label: const Text('My vehicles'),
                  onPressed: () => context.push('/vehicles'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: FilledButton.icon(
                  icon: const Icon(Icons.workspace_premium_rounded, size: 18),
                  label: const Text('Browse packages'),
                  onPressed: () => context.push('/packages'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------- progress -----

enum _ProgressKind { inFuture, startingSoon, inProgress, wrappingUp, ended }

class _Progress {
  const _Progress(this.kind, this.label);
  final _ProgressKind kind;
  final String label;
}

_Progress _progressFor(UpcomingBooking b) {
  final now = DateTime.now();
  final start = b.startAt;
  final end = b.endAt;
  if (now.isBefore(start)) {
    final diff = start.difference(now);
    if (diff.inMinutes < 30) {
      return _Progress(_ProgressKind.startingSoon, 'Starting soon');
    }
    return _Progress(_ProgressKind.inFuture, 'Starts in ${_fmtDuration(diff)}');
  }
  if (now.isBefore(end)) {
    final remaining = end.difference(now);
    if (remaining.inMinutes <= 5) {
      return _Progress(_ProgressKind.wrappingUp, 'Wrapping up');
    }
    return _Progress(_ProgressKind.inProgress, 'In progress');
  }
  return const _Progress(_ProgressKind.ended, 'Ended');
}

String _fmtDuration(Duration d) {
  final hours = d.inHours;
  final minutes = d.inMinutes - hours * 60;
  if (hours <= 0) return '${d.inMinutes}m';
  if (minutes == 0) return '${hours}h';
  return '${hours}h ${minutes}m';
}

class _ProgressPill extends StatelessWidget {
  const _ProgressPill({required this.progress});

  final _Progress progress;

  @override
  Widget build(BuildContext context) {
    Color color;
    IconData icon;
    switch (progress.kind) {
      case _ProgressKind.inFuture:
        color = AppColors.brandBlue;
        icon = Icons.schedule_rounded;
        break;
      case _ProgressKind.startingSoon:
        color = Colors.orange;
        icon = Icons.notifications_active_rounded;
        break;
      case _ProgressKind.inProgress:
        color = AppColors.success;
        icon = Icons.play_circle_fill_rounded;
        break;
      case _ProgressKind.wrappingUp:
        color = AppColors.success;
        icon = Icons.check_circle_rounded;
        break;
      case _ProgressKind.ended:
        color = Colors.grey;
        icon = Icons.check_circle_outline_rounded;
        break;
    }

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 14, color: color),
          const SizedBox(width: 5),
          Text(
            progress.label,
            style: TextStyle(
              color: color,
              fontWeight: FontWeight.w800,
              fontSize: 11.5,
            ),
          ),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------------ shared --

String _friendlyDate(DateTime date) {
  final today = DateTime.now();
  final t = DateTime(today.year, today.month, today.day);
  final d = DateTime(date.year, date.month, date.day);
  final diff = d.difference(t).inDays;
  if (diff == 0) return 'Today';
  if (diff == 1) return 'Tomorrow';
  return '${_weekday(date.weekday)}, '
      '${date.day.toString().padLeft(2, '0')}/'
      '${date.month.toString().padLeft(2, '0')}/'
      '${date.year}';
}

String _weekday(int w) => const [
      'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun',
    ][(w - 1).clamp(0, 6)];

String _bookingStatusLabel(String s) {
  switch (s) {
    case 'paid':
      return 'Paid';
    case 'pending':
      return 'Pending';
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

Color _bookingStatusColor(String s) {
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

String _paymentStatusLabel(String? s) {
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

Color _paymentStatusColor(String? s) {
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

class _InfoRow extends StatelessWidget {
  const _InfoRow({
    required this.icon,
    required this.label,
    required this.value,
    this.valueColor,
    this.badge = false,
  });

  final IconData icon;
  final String label;
  final String value;
  final Color? valueColor;
  final bool badge;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final valueWidget = Text(
      value,
      style: theme.textTheme.bodyMedium?.copyWith(
        color: valueColor ?? theme.colorScheme.onSurface,
        fontWeight: FontWeight.w700,
      ),
    );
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
        if (badge && valueColor != null)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
            decoration: BoxDecoration(
              color: valueColor!.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(20),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Icons.check_circle_rounded, color: valueColor, size: 14),
                const SizedBox(width: 4),
                valueWidget,
              ],
            ),
          )
        else
          valueWidget,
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

// ------------------------------------------------------------------- error --

class _HomeError extends StatelessWidget {
  const _HomeError({required this.message, required this.onRetry});

  final String message;
  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(24, 48, 24, 24),
      children: [
        Icon(
          Icons.cloud_off_rounded,
          size: 56,
          color: theme.colorScheme.onSurface.withValues(alpha: 0.4),
        ),
        const SizedBox(height: 14),
        Text(
          'Could not load your home screen',
          textAlign: TextAlign.center,
          style: theme.textTheme.titleMedium
              ?.copyWith(fontWeight: FontWeight.w800),
        ),
        const SizedBox(height: 6),
        Text(
          message,
          textAlign: TextAlign.center,
          style: theme.textTheme.bodyMedium?.copyWith(
            color: theme.colorScheme.onSurface.withValues(alpha: 0.65),
          ),
        ),
        const SizedBox(height: 18),
        Center(
          child: FilledButton.icon(
            onPressed: onRetry,
            icon: const Icon(Icons.refresh_rounded),
            label: const Text('Try again'),
          ),
        ),
      ],
    );
  }
}

// --------------------------------------------------------------- skeleton ---

class _SkeletonBlock extends StatelessWidget {
  const _SkeletonBlock({required this.height, required this.radius});

  final double height;
  final double radius;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: height,
      decoration: BoxDecoration(
        color:
            Theme.of(context).colorScheme.onSurface.withValues(alpha: 0.06),
        borderRadius: BorderRadius.circular(radius),
      ),
    );
  }
}
