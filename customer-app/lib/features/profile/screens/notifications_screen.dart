import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_exception.dart';
import '../../bookings/data/bookings_repository.dart';
import '../../bookings/models/booking.dart';

class NotificationsScreen extends ConsumerWidget {
  const NotificationsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(bookingsProvider(BookingScope.upcoming));
    return Scaffold(
      appBar: AppBar(title: const Text('Notifications')),
      body: async.when(
        data: (bookings) => _NotificationsList(bookings: bookings),
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => _ErrorState(
          message: e is ApiException
              ? e.message
              : 'Could not load notifications right now.',
          onRetry: () => ref.invalidate(bookingsProvider(BookingScope.upcoming)),
        ),
      ),
    );
  }
}

class _NotificationsList extends StatelessWidget {
  const _NotificationsList({required this.bookings});

  final List<Booking> bookings;

  @override
  Widget build(BuildContext context) {
    final items = _buildNotifications(bookings);
    if (items.isEmpty) {
      return ListView(
        padding: const EdgeInsets.fromLTRB(24, 80, 24, 24),
        children: const [
          Icon(Icons.notifications_none_rounded, size: 56, color: Colors.grey),
          SizedBox(height: 10),
          Text(
            'No notifications yet',
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
          ),
          SizedBox(height: 6),
          Text(
            'Upcoming booking alerts and payment reminders will appear here.',
            textAlign: TextAlign.center,
          ),
        ],
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
      itemCount: items.length,
      separatorBuilder: (_, _) => const SizedBox(height: 10),
      itemBuilder: (_, i) {
        final n = items[i];
        return Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: Theme.of(context).dividerColor),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(n.icon, color: n.color),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      n.title,
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                    const SizedBox(height: 2),
                    Text(n.message),
                  ],
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}

class _ErrorState extends StatelessWidget {
  const _ErrorState({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.cloud_off_rounded, size: 50),
            const SizedBox(height: 10),
            Text(message, textAlign: TextAlign.center),
            const SizedBox(height: 12),
            FilledButton.icon(
              onPressed: onRetry,
              icon: const Icon(Icons.refresh_rounded),
              label: const Text('Try again'),
            ),
          ],
        ),
      ),
    );
  }
}

class _Notice {
  const _Notice({
    required this.title,
    required this.message,
    required this.icon,
    required this.color,
  });

  final String title;
  final String message;
  final IconData icon;
  final Color color;
}

List<_Notice> _buildNotifications(List<Booking> bookings) {
  final now = DateTime.now();
  final notices = <_Notice>[];

  for (final b in bookings) {
    final start = b.slotStart;
    if (start == null) continue;

    final packageName =
        (b.package?.name ?? '').isNotEmpty ? b.package!.name : 'your wash';
    final plate = (b.vehicle?.plateNumber ?? '').isNotEmpty
        ? ' (${b.vehicle!.plateNumber})'
        : '';

    if (start.isAfter(now)) {
      final mins = start.difference(now).inMinutes;
      if (mins <= 60) {
        notices.add(
          _Notice(
            title: 'Starting soon',
            message: '$packageName$plate starts in about $mins minutes.',
            icon: Icons.notifications_active_rounded,
            color: Colors.orange,
          ),
        );
      } else {
        notices.add(
          _Notice(
            title: 'Upcoming booking',
            message: '$packageName$plate is scheduled at ${b.startTime}.',
            icon: Icons.calendar_today_rounded,
            color: const Color(0xFF1A73E8),
          ),
        );
      }
    }

    if (b.isPayable && (b.finalPrice ?? 0) > 0) {
      notices.add(
        _Notice(
          title: 'Payment reminder',
          message: 'Pay Rs. ${b.finalPrice!.toStringAsFixed(0)} for $packageName.',
          icon: Icons.payments_rounded,
          color: const Color(0xFF1A73E8),
        ),
      );
    }
  }

  return notices;
}
