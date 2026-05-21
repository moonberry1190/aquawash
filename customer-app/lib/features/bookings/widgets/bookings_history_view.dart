import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../data/bookings_repository.dart';
import '../models/booking.dart';
import 'wash_progress_timeline.dart';

/// Shared history UI (filter chips + list). Embedded in both the Home
/// bottom-nav History tab and the pushable `/history` route.
class BookingsHistoryView extends ConsumerStatefulWidget {
  const BookingsHistoryView({super.key, this.showHeader = true});

  /// When `true` (default) the view renders its own "My Bookings" title row.
  /// Set to `false` when the parent Scaffold already shows the title in an
  /// AppBar.
  final bool showHeader;

  @override
  ConsumerState<BookingsHistoryView> createState() =>
      _BookingsHistoryViewState();
}

class _BookingsHistoryViewState extends ConsumerState<BookingsHistoryView> {
  BookingScope _scope = BookingScope.upcoming;

  @override
  Widget build(BuildContext context) {
    final async = ref.watch(bookingsProvider(_scope));
    final theme = Theme.of(context);

    Future<void> refresh() async {
      ref.invalidate(bookingsProvider(_scope));
      await ref.read(bookingsProvider(_scope).future);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (widget.showHeader)
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 16, 20, 0),
            child: Text(
              'My Bookings',
              style: theme.textTheme.titleLarge
                  ?.copyWith(fontWeight: FontWeight.w800),
            ),
          ),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
          child: Row(
            children: [
              for (final s in BookingScope.values) ...[
                _FilterChip(
                  label: s.label,
                  selected: _scope == s,
                  onTap: () => setState(() => _scope = s),
                ),
                if (s != BookingScope.values.last) const SizedBox(width: 8),
              ],
            ],
          ),
        ),
        Expanded(
          child: RefreshIndicator(
            onRefresh: refresh,
            child: async.when(
              data: (items) => items.isEmpty
                  ? _EmptyState(scope: _scope)
                  : _BookingsList(items: items),
              loading: () => const _LoadingList(),
              error: (e, _) => _ErrorState(
                message: e is ApiException
                    ? e.message
                    : 'Could not load your bookings.',
                onRetry: refresh,
              ),
            ),
          ),
        ),
      ],
    );
  }
}

// ---------------------------------------------------------------- filter ---

class _FilterChip extends StatelessWidget {
  const _FilterChip({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Material(
      color: selected
          ? AppColors.brandBlue
          : AppColors.brandBlue.withValues(alpha: 0.08),
      borderRadius: BorderRadius.circular(999),
      child: InkWell(
        borderRadius: BorderRadius.circular(999),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: Text(
            label,
            style: theme.textTheme.labelLarge?.copyWith(
              color: selected ? Colors.white : AppColors.brandBlue,
              fontWeight: FontWeight.w800,
            ),
          ),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ list ---

class _BookingsList extends StatelessWidget {
  const _BookingsList({required this.items});

  final List<Booking> items;

  @override
  Widget build(BuildContext context) {
    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
      itemCount: items.length,
      separatorBuilder: (_, _) => const SizedBox(height: 10),
      itemBuilder: (context, i) => _BookingRow(
        booking: items[i],
        onTap: () => context.push(
          '/bookings/${items[i].id}',
          extra: items[i],
        ),
      ),
    );
  }
}

class _BookingRow extends StatelessWidget {
  const _BookingRow({required this.booking, required this.onTap});

  final Booking booking;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final statusColor = _bookingStatusColor(booking.bookingStatus);
    final statusLabel = _bookingStatusLabel(booking.bookingStatus);

    return Material(
      color: theme.colorScheme.surface,
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: theme.dividerColor),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      booking.package?.name ?? 'Booking',
                      style: theme.textTheme.titleSmall
                          ?.copyWith(fontWeight: FontWeight.w800),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(
                        horizontal: 10, vertical: 4),
                    decoration: BoxDecoration(
                      color: statusColor.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(999),
                    ),
                    child: Text(
                      statusLabel,
                      style: TextStyle(
                        fontSize: 11,
                        color: statusColor,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  Icon(Icons.event_rounded,
                      size: 16,
                      color: theme.colorScheme.onSurface
                          .withValues(alpha: 0.6)),
                  const SizedBox(width: 6),
                  Text(
                    _friendlyDate(booking.slotDate),
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurface
                          .withValues(alpha: 0.7),
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(width: 14),
                  Icon(Icons.access_time_rounded,
                      size: 16,
                      color: theme.colorScheme.onSurface
                          .withValues(alpha: 0.6)),
                  const SizedBox(width: 6),
                  Text(
                    '${booking.startTime} – ${booking.endTime}',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurface
                          .withValues(alpha: 0.7),
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
              if (booking.vehicle != null) ...[
                const SizedBox(height: 6),
                Row(
                  children: [
                    Icon(Icons.directions_car_filled_rounded,
                        size: 16,
                        color: theme.colorScheme.onSurface
                            .withValues(alpha: 0.6)),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        _vehicleLabel(booking.vehicle!),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: theme.colorScheme.onSurface
                              .withValues(alpha: 0.7),
                        ),
                      ),
                    ),
                    if (booking.finalPrice != null)
                      Text(
                        'Rs. ${booking.finalPrice!.toStringAsFixed(0)}',
                        style: theme.textTheme.titleSmall?.copyWith(
                          fontWeight: FontWeight.w800,
                          color: AppColors.brandBlue,
                        ),
                      ),
                  ],
                ),
              ],
              if (booking.bookingStatus == 'paid' &&
                  booking.washProgress != null &&
                  !booking.washProgress!.isComplete) ...[
                const SizedBox(height: 10),
                WashProgressTimeline(
                  bookingStatus: booking.bookingStatus,
                  slotStart: booking.slotStart,
                  slotEnd: booking.slotEnd,
                  seed: booking.washProgress,
                  dense: true,
                ),
              ],
              if (booking.isPayable && booking.finalPrice != null) ...[
                const SizedBox(height: 10),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton.icon(
                    style: FilledButton.styleFrom(
                      padding: const EdgeInsets.symmetric(vertical: 10),
                    ),
                    icon: const Icon(Icons.lock_rounded, size: 16),
                    label: Text(
                      'Pay Rs. ${booking.finalPrice!.toStringAsFixed(0)}',
                      style: const TextStyle(fontWeight: FontWeight.w800),
                    ),
                    onPressed: () =>
                        context.push('/checkout?bookingId=${booking.id}'),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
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

String _bookingStatusLabel(String s) {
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

String _friendlyDate(String ymd) {
  final date = DateTime.tryParse(ymd);
  if (date == null) return ymd;
  final now = DateTime.now();
  final today = DateTime(now.year, now.month, now.day);
  final d = DateTime(date.year, date.month, date.day);
  final diff = d.difference(today).inDays;
  if (diff == 0) return 'Today';
  if (diff == 1) return 'Tomorrow';
  if (diff == -1) return 'Yesterday';
  return '${date.day.toString().padLeft(2, '0')}/'
      '${date.month.toString().padLeft(2, '0')}/${date.year}';
}

// --------------------------------------------------------------- states ----

class _EmptyState extends StatelessWidget {
  const _EmptyState({required this.scope});

  final BookingScope scope;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    late final String title;
    late final String message;
    switch (scope) {
      case BookingScope.upcoming:
        title = 'No upcoming bookings';
        message = 'Pick a package and book a slot for today or tomorrow.';
        break;
      case BookingScope.past:
        title = 'Nothing in the past yet';
        message = 'Completed and cancelled bookings will show up here.';
        break;
      case BookingScope.all:
        title = 'No bookings yet';
        message = 'Your booking history will appear here once you book a wash.';
        break;
    }

    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(24, 60, 24, 24),
      children: [
        Center(
          child: Container(
            padding: const EdgeInsets.all(22),
            decoration: BoxDecoration(
              color: AppColors.brandBlue.withValues(alpha: 0.1),
              shape: BoxShape.circle,
            ),
            child: const Icon(
              Icons.history_rounded,
              color: AppColors.brandBlue,
              size: 44,
            ),
          ),
        ),
        const SizedBox(height: 16),
        Text(
          title,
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
      ],
    );
  }
}

class _ErrorState extends StatelessWidget {
  const _ErrorState({required this.message, required this.onRetry});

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
        const SizedBox(height: 12),
        Text(
          'Could not load your bookings',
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
        const SizedBox(height: 16),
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

class _LoadingList extends StatelessWidget {
  const _LoadingList();

  @override
  Widget build(BuildContext context) {
    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
      itemCount: 4,
      separatorBuilder: (_, _) => const SizedBox(height: 10),
      itemBuilder: (_, _) => Container(
        height: 98,
        decoration: BoxDecoration(
          color: Theme.of(context)
              .colorScheme
              .onSurface
              .withValues(alpha: 0.06),
          borderRadius: BorderRadius.circular(14),
        ),
      ),
    );
  }
}
