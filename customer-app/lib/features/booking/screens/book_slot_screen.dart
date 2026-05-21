import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../home/data/home_repository.dart';
import '../../packages/data/packages_repository.dart';
import '../../packages/models/package.dart';
import '../../vehicles/data/vehicles_repository.dart';
import '../../vehicles/models/vehicle.dart';
import '../data/booking_repository.dart';
import '../models/slot.dart';

/// Book a slot flow.
///
/// Steps: Date (today/tomorrow) -> Slot -> Vehicle -> Review & confirm.
/// Entry: `/book?packageId=<uuid>`. If [packageId] is missing we bounce to
/// `/packages` so the user picks one first.
class BookSlotScreen extends ConsumerStatefulWidget {
  const BookSlotScreen({super.key, required this.packageId});

  final String packageId;

  @override
  ConsumerState<BookSlotScreen> createState() => _BookSlotScreenState();
}

class _BookSlotScreenState extends ConsumerState<BookSlotScreen> {
  int _step = 0;
  _DateChoice _dateChoice = _DateChoice.today;
  String? _slotId;
  String? _vehicleId;
  bool _submitting = false;

  @override
  void initState() {
    super.initState();
    if (widget.packageId.isEmpty) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        context.go('/packages');
      });
    }
  }

  String get _dateYmd {
    final now = DateTime.now();
    final d = _dateChoice == _DateChoice.today
        ? now
        : now.add(const Duration(days: 1));
    return '${d.year.toString().padLeft(4, '0')}-'
        '${d.month.toString().padLeft(2, '0')}-'
        '${d.day.toString().padLeft(2, '0')}';
  }

  bool _canContinueFromStep(int step) {
    switch (step) {
      case 0:
        return true;
      case 1:
        return _slotId != null;
      case 2:
        return _vehicleId != null;
      case 3:
        // Review step: enable Confirm once both prior picks are in hand.
        return _slotId != null && _vehicleId != null;
      default:
        return false;
    }
  }

  void _next() {
    if (!_canContinueFromStep(_step)) return;
    setState(() => _step = (_step + 1).clamp(0, 3));
  }

  void _back() {
    if (_step == 0) {
      context.pop();
      return;
    }
    setState(() => _step -= 1);
  }

  Future<void> _confirm() async {
    if (_slotId == null || _vehicleId == null || _submitting) return;
    setState(() => _submitting = true);
    try {
      final created = await ref.read(bookingRepositoryProvider).create(
            slotId: _slotId!,
            packageId: widget.packageId,
            vehicleId: _vehicleId!,
          );
      ref.invalidate(homeProvider);
      ref.invalidate(slotsForDateProvider(_dateYmd));
      if (!mounted) return;

      // Booking is now in 'pending' state on the server. Hand off to the
      // Stripe checkout screen, which will create a PaymentIntent, run
      // PaymentSheet, then call /payments/confirm.php to flip the booking
      // to 'paid'. If the user backs out of checkout the booking simply
      // stays pending and they can retry from booking history.
      if (created.finalPrice != null && created.finalPrice! > 0) {
        context.go('/checkout?bookingId=${created.id}');
      } else {
        await _showSuccessSheet(created);
        if (!mounted) return;
        context.go('/home');
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(e.message)));
      // If the failure was capacity/cap related, bounce back to slot step so
      // user can pick a different slot.
      if (e.statusCode == 409) {
        setState(() {
          _slotId = null;
          _step = 1;
        });
        ref.invalidate(slotsForDateProvider(_dateYmd));
      }
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(const SnackBar(
          content: Text('Could not confirm your booking. Please try again.'),
        ));
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  Future<void> _showSuccessSheet(CreatedBooking b) async {
    await showModalBottomSheet<void>(
      context: context,
      isDismissible: false,
      enableDrag: false,
      builder: (ctx) {
        final theme = Theme.of(ctx);
        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 18, 20, 22),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: AppColors.success.withValues(alpha: 0.12),
                    shape: BoxShape.circle,
                  ),
                  child: const Icon(
                    Icons.check_circle_rounded,
                    color: AppColors.success,
                    size: 40,
                  ),
                ),
                const SizedBox(height: 14),
                Text(
                  'Booking confirmed',
                  style: theme.textTheme.titleLarge
                      ?.copyWith(fontWeight: FontWeight.w800),
                ),
                const SizedBox(height: 6),
                Text(
                  '${_friendlyDate(b.slotDate)}  ·  '
                  '${b.startTime} – ${b.endTime}',
                  style: theme.textTheme.bodyMedium?.copyWith(
                    color: theme.colorScheme.onSurface
                        .withValues(alpha: 0.65),
                  ),
                ),
                if (b.finalPrice != null) ...[
                  const SizedBox(height: 4),
                  Text(
                    'Rs. ${b.finalPrice!.toStringAsFixed(0)}',
                    style: theme.textTheme.titleMedium
                        ?.copyWith(fontWeight: FontWeight.w800),
                  ),
                ],
                const SizedBox(height: 18),
                SizedBox(
                  width: double.infinity,
                  height: 48,
                  child: FilledButton(
                    onPressed: () => Navigator.of(ctx).pop(),
                    child: const Text('Go to home'),
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    if (widget.packageId.isEmpty) {
      return const Scaffold(body: SizedBox.shrink());
    }
    final pkgAsync = ref.watch(packageByIdProvider(widget.packageId));
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Book a Slot'),
        leading: IconButton(
          icon: const Icon(Icons.arrow_back_rounded),
          onPressed: _back,
        ),
      ),
      body: pkgAsync.when(
        data: (pkg) => _body(context, pkg),
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Text(
              e is ApiException ? e.message : 'Could not load package.',
              textAlign: TextAlign.center,
              style: theme.textTheme.bodyMedium,
            ),
          ),
        ),
      ),
    );
  }

  Widget _body(BuildContext context, Package? pkg) {
    return Column(
      children: [
        _StepperHeader(current: _step),
        if (pkg != null) _PackageBanner(pkg: pkg),
        Expanded(child: _stepBody(pkg)),
        _ActionBar(
          step: _step,
          canContinue: _canContinueFromStep(_step),
          submitting: _submitting,
          onBack: _back,
          onNext: _next,
          onConfirm: _confirm,
        ),
      ],
    );
  }

  Widget _stepBody(Package? pkg) {
    switch (_step) {
      case 0:
        return _DateStep(
          selected: _dateChoice,
          onChanged: (v) => setState(() {
            _dateChoice = v;
            _slotId = null; // reset — slots differ per day
          }),
        );
      case 1:
        return _SlotStep(
          dateYmd: _dateYmd,
          selectedSlotId: _slotId,
          onPicked: (id) => setState(() => _slotId = id),
        );
      case 2:
        return _VehicleStep(
          selectedVehicleId: _vehicleId,
          onPicked: (id) => setState(() => _vehicleId = id),
        );
      case 3:
      default:
        return _ReviewStep(
          pkg: pkg,
          dateYmd: _dateYmd,
          slotId: _slotId,
          vehicleId: _vehicleId,
        );
    }
  }

  String _friendlyDate(String ymd) {
    final parts = ymd.split('-');
    if (parts.length != 3) return ymd;
    final date = DateTime.tryParse(ymd);
    if (date == null) return ymd;
    final now = DateTime.now();
    final t = DateTime(now.year, now.month, now.day);
    final d = DateTime(date.year, date.month, date.day);
    final diff = d.difference(t).inDays;
    if (diff == 0) return 'Today';
    if (diff == 1) return 'Tomorrow';
    return '${date.day.toString().padLeft(2, '0')}/'
        '${date.month.toString().padLeft(2, '0')}/${date.year}';
  }
}

enum _DateChoice { today, tomorrow }

// ----------------------------------------------------------- stepper header --

class _StepperHeader extends StatelessWidget {
  const _StepperHeader({required this.current});

  final int current;

  @override
  Widget build(BuildContext context) {
    const labels = ['Date', 'Slot', 'Vehicle', 'Review'];
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
      child: Row(
        children: List.generate(labels.length, (i) {
          final active = i <= current;
          final done = i < current;
          return Expanded(
            child: Row(
              children: [
                CircleAvatar(
                  radius: 12,
                  backgroundColor:
                      active ? AppColors.brandBlue : Colors.grey.shade300,
                  child: done
                      ? const Icon(Icons.check_rounded,
                          color: Colors.white, size: 14)
                      : Text(
                          '${i + 1}',
                          style: TextStyle(
                            color: active ? Colors.white : Colors.grey.shade600,
                            fontSize: 11,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                ),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(
                    labels[i],
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: active
                          ? AppColors.brandBlue
                          : Colors.grey.shade600,
                    ),
                  ),
                ),
                if (i != labels.length - 1)
                  Expanded(
                    child: Container(
                      height: 2,
                      margin: const EdgeInsets.symmetric(horizontal: 6),
                      color: done ? AppColors.brandBlue : Colors.grey.shade300,
                    ),
                  ),
              ],
            ),
          );
        }),
      ),
    );
  }
}

// ----------------------------------------------------------- package banner --

class _PackageBanner extends StatelessWidget {
  const _PackageBanner({required this.pkg});

  final Package pkg;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        decoration: BoxDecoration(
          color: AppColors.brandBlue.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(14),
        ),
        child: Row(
          children: [
            const Icon(Icons.workspace_premium_rounded,
                color: AppColors.brandBlue, size: 20),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                pkg.name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.titleSmall
                    ?.copyWith(fontWeight: FontWeight.w800),
              ),
            ),
            if (pkg.basePrice != null)
              Text(
                'Rs. ${pkg.basePrice!.toStringAsFixed(0)}',
                style: theme.textTheme.titleSmall?.copyWith(
                  fontWeight: FontWeight.w800,
                  color: AppColors.brandBlue,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ step 1 --

class _DateStep extends StatelessWidget {
  const _DateStep({required this.selected, required this.onChanged});

  final _DateChoice selected;
  final ValueChanged<_DateChoice> onChanged;

  @override
  Widget build(BuildContext context) {
    final now = DateTime.now();
    final tomorrow = now.add(const Duration(days: 1));
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
      children: [
        Text(
          'When would you like the wash?',
          style: Theme.of(context)
              .textTheme
              .titleMedium
              ?.copyWith(fontWeight: FontWeight.w800),
        ),
        const SizedBox(height: 4),
        Text(
          'We only take bookings for today or tomorrow.',
          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                color: Theme.of(context)
                    .colorScheme
                    .onSurface
                    .withValues(alpha: 0.6),
              ),
        ),
        const SizedBox(height: 16),
        _DateCard(
          title: 'Today',
          subtitle: _fullDate(now),
          selected: selected == _DateChoice.today,
          onTap: () => onChanged(_DateChoice.today),
        ),
        const SizedBox(height: 12),
        _DateCard(
          title: 'Tomorrow',
          subtitle: _fullDate(tomorrow),
          selected: selected == _DateChoice.tomorrow,
          onTap: () => onChanged(_DateChoice.tomorrow),
        ),
      ],
    );
  }

  String _fullDate(DateTime d) {
    const months = [
      'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
      'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
    ];
    const weekdays = [
      'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun',
    ];
    return '${weekdays[(d.weekday - 1).clamp(0, 6)]}, '
        '${d.day} ${months[d.month - 1]} ${d.year}';
  }
}

class _DateCard extends StatelessWidget {
  const _DateCard({
    required this.title,
    required this.subtitle,
    required this.selected,
    required this.onTap,
  });

  final String title;
  final String subtitle;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Material(
      color: selected
          ? AppColors.brandBlue.withValues(alpha: 0.08)
          : theme.colorScheme.surface,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(
              color: selected ? AppColors.brandBlue : theme.dividerColor,
              width: selected ? 1.5 : 1,
            ),
          ),
          child: Row(
            children: [
              Icon(
                Icons.event_rounded,
                color: selected ? AppColors.brandBlue : theme.iconTheme.color,
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: theme.textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w800,
                        color: selected
                            ? AppColors.brandBlue
                            : theme.colorScheme.onSurface,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      subtitle,
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: theme.colorScheme.onSurface
                            .withValues(alpha: 0.6),
                      ),
                    ),
                  ],
                ),
              ),
              Icon(
                selected
                    ? Icons.check_circle_rounded
                    : Icons.radio_button_unchecked_rounded,
                color: selected
                    ? AppColors.brandBlue
                    : theme.colorScheme.onSurface.withValues(alpha: 0.35),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ step 2 --

class _SlotStep extends ConsumerWidget {
  const _SlotStep({
    required this.dateYmd,
    required this.selectedSlotId,
    required this.onPicked,
  });

  final String dateYmd;
  final String? selectedSlotId;
  final ValueChanged<String> onPicked;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(slotsForDateProvider(dateYmd));
    final theme = Theme.of(context);

    Future<void> refresh() async {
      ref.invalidate(slotsForDateProvider(dateYmd));
      await ref.read(slotsForDateProvider(dateYmd).future);
    }

    return RefreshIndicator(
      onRefresh: refresh,
      child: async.when(
        data: (day) {
          if (!day.userHasRoom) {
            return _InfoState(
              icon: Icons.event_busy_rounded,
              title: 'Daily limit reached',
              message:
                  'You already have ${day.userBookingsThisDay} bookings for this day. '
                  'Cancel one first or pick another day.',
            );
          }
          if (day.slots.isEmpty) {
            return _InfoState(
              icon: Icons.hourglass_disabled_rounded,
              title: 'No slots yet',
              message: 'No time slots have been published for this day.',
            );
          }

          return ListView(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
            physics: const AlwaysScrollableScrollPhysics(),
            children: [
              Text(
                'Pick a time',
                style: theme.textTheme.titleMedium
                    ?.copyWith(fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 4),
              Text(
                day.userBookingsThisDay > 0
                    ? 'You already have ${day.userBookingsThisDay} of ${day.dailyCap} '
                        'bookings for this day.'
                    : 'Up to ${day.dailyCap} bookings per day.',
                style: theme.textTheme.bodySmall?.copyWith(
                  color:
                      theme.colorScheme.onSurface.withValues(alpha: 0.6),
                ),
              ),
              const SizedBox(height: 14),
              ...day.slots.map(
                (s) => Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: _SlotRow(
                    slot: s,
                    selected: s.id == selectedSlotId,
                    onTap: s.isBookable ? () => onPicked(s.id) : null,
                  ),
                ),
              ),
            ],
          );
        },
        loading: () => ListView.separated(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 16),
          itemCount: 5,
          separatorBuilder: (_, _) => const SizedBox(height: 10),
          itemBuilder: (_, _) => Container(
            height: 64,
            decoration: BoxDecoration(
              color:
                  theme.colorScheme.onSurface.withValues(alpha: 0.06),
              borderRadius: BorderRadius.circular(14),
            ),
          ),
        ),
        error: (e, _) => _InfoState(
          icon: Icons.cloud_off_rounded,
          title: 'Could not load slots',
          message: e is ApiException ? e.message : 'Please try again.',
          action: FilledButton.icon(
            onPressed: refresh,
            icon: const Icon(Icons.refresh_rounded),
            label: const Text('Try again'),
          ),
        ),
      ),
    );
  }
}

class _SlotRow extends StatelessWidget {
  const _SlotRow({
    required this.slot,
    required this.selected,
    required this.onTap,
  });

  final Slot slot;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final disabled = onTap == null;
    String rightLabel;
    Color rightColor;
    if (slot.isExpired) {
      rightLabel = 'Ended';
      rightColor = theme.colorScheme.onSurface.withValues(alpha: 0.5);
    } else if (slot.isFull) {
      rightLabel = 'Full';
      rightColor = Colors.orange;
    } else {
      rightLabel = '${slot.available} left';
      rightColor = AppColors.success;
    }

    return Opacity(
      opacity: disabled ? 0.6 : 1.0,
      child: Material(
        color: selected
            ? AppColors.brandBlue.withValues(alpha: 0.08)
            : theme.colorScheme.surface,
        borderRadius: BorderRadius.circular(14),
        child: InkWell(
          borderRadius: BorderRadius.circular(14),
          onTap: onTap,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(14),
              border: Border.all(
                color:
                    selected ? AppColors.brandBlue : theme.dividerColor,
                width: selected ? 1.5 : 1,
              ),
            ),
            child: Row(
              children: [
                Icon(Icons.access_time_rounded,
                    color: selected
                        ? AppColors.brandBlue
                        : theme.iconTheme.color),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    '${slot.startTime} – ${slot.endTime}',
                    style: theme.textTheme.titleSmall?.copyWith(
                      fontWeight: FontWeight.w800,
                      color: selected
                          ? AppColors.brandBlue
                          : theme.colorScheme.onSurface,
                    ),
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(
                      horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: rightColor.withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(
                    rightLabel,
                    style: TextStyle(
                      fontSize: 12,
                      color: rightColor,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ step 3 --

class _VehicleStep extends ConsumerWidget {
  const _VehicleStep({
    required this.selectedVehicleId,
    required this.onPicked,
  });

  final String? selectedVehicleId;
  final ValueChanged<String> onPicked;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(vehiclesProvider);
    final theme = Theme.of(context);

    Future<void> refresh() async {
      ref.invalidate(vehiclesProvider);
      await ref.read(vehiclesProvider.future);
    }

    return RefreshIndicator(
      onRefresh: refresh,
      child: async.when(
        data: (list) {
          if (list.isEmpty) {
            return _InfoState(
              icon: Icons.directions_car_filled_rounded,
              title: 'No vehicles yet',
              message: 'Add a vehicle to continue.',
              action: FilledButton.icon(
                icon: const Icon(Icons.add_rounded),
                label: const Text('Add vehicle'),
                onPressed: () => context.push('/vehicles/new'),
              ),
            );
          }
          return ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
            children: [
              Text(
                'Which vehicle?',
                style: theme.textTheme.titleMedium
                    ?.copyWith(fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 14),
              ...list.map(
                (v) => Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: _VehicleRow(
                    vehicle: v,
                    selected: v.id == selectedVehicleId,
                    onTap: () => onPicked(v.id),
                  ),
                ),
              ),
              const SizedBox(height: 6),
              Center(
                child: TextButton.icon(
                  onPressed: () => context.push('/vehicles/new'),
                  icon: const Icon(Icons.add_rounded),
                  label: const Text('Add another vehicle'),
                ),
              ),
            ],
          );
        },
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => _InfoState(
          icon: Icons.cloud_off_rounded,
          title: 'Could not load vehicles',
          message: e is ApiException ? e.message : 'Please try again.',
          action: FilledButton.icon(
            onPressed: refresh,
            icon: const Icon(Icons.refresh_rounded),
            label: const Text('Try again'),
          ),
        ),
      ),
    );
  }
}

class _VehicleRow extends StatelessWidget {
  const _VehicleRow({
    required this.vehicle,
    required this.selected,
    required this.onTap,
  });

  final Vehicle vehicle;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final subtitleParts = <String>[
      vehicle.make,
      if (vehicle.color.isNotEmpty) vehicle.color,
    ].where((s) => s.isNotEmpty).toList();
    return Material(
      color: selected
          ? AppColors.brandBlue.withValues(alpha: 0.08)
          : theme.colorScheme.surface,
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(14),
            border: Border.all(
              color: selected ? AppColors.brandBlue : theme.dividerColor,
              width: selected ? 1.5 : 1,
            ),
          ),
          child: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(
                  color: AppColors.brandBlue.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(
                  iconForCategory(vehicle.category),
                  color: AppColors.brandBlue,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      vehicle.plateNumber,
                      style: theme.textTheme.titleSmall?.copyWith(
                        fontWeight: FontWeight.w800,
                        letterSpacing: 0.4,
                        color: selected
                            ? AppColors.brandBlue
                            : theme.colorScheme.onSurface,
                      ),
                    ),
                    if (subtitleParts.isNotEmpty) ...[
                      const SizedBox(height: 2),
                      Text(
                        subtitleParts.join(' · '),
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: theme.colorScheme.onSurface
                              .withValues(alpha: 0.6),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              Icon(
                selected
                    ? Icons.check_circle_rounded
                    : Icons.radio_button_unchecked_rounded,
                color: selected
                    ? AppColors.brandBlue
                    : theme.colorScheme.onSurface.withValues(alpha: 0.35),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ step 4 --

class _ReviewStep extends ConsumerWidget {
  const _ReviewStep({
    required this.pkg,
    required this.dateYmd,
    required this.slotId,
    required this.vehicleId,
  });

  final Package? pkg;
  final String dateYmd;
  final String? slotId;
  final String? vehicleId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final slotsAsync = ref.watch(slotsForDateProvider(dateYmd));
    final vehiclesAsync = ref.watch(vehiclesProvider);

    Slot? slot;
    slotsAsync.whenData((day) {
      for (final s in day.slots) {
        if (s.id == slotId) {
          slot = s;
          break;
        }
      }
    });
    Vehicle? vehicle;
    vehiclesAsync.whenData((list) {
      for (final v in list) {
        if (v.id == vehicleId) {
          vehicle = v;
          break;
        }
      }
    });

    String friendlyDate(String ymd) {
      final date = DateTime.tryParse(ymd);
      if (date == null) return ymd;
      final now = DateTime.now();
      final t = DateTime(now.year, now.month, now.day);
      final d = DateTime(date.year, date.month, date.day);
      final diff = d.difference(t).inDays;
      if (diff == 0) return 'Today';
      if (diff == 1) return 'Tomorrow';
      return ymd;
    }

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        Text(
          'Review and confirm',
          style: theme.textTheme.titleMedium
              ?.copyWith(fontWeight: FontWeight.w800),
        ),
        const SizedBox(height: 12),
        Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: theme.colorScheme.surface,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: theme.dividerColor),
          ),
          child: Column(
            children: [
              _ReviewRow(
                icon: Icons.workspace_premium_rounded,
                label: 'Package',
                value: pkg?.name ?? '—',
              ),
              const _Sep(),
              _ReviewRow(
                icon: Icons.event_rounded,
                label: 'Date',
                value: friendlyDate(dateYmd),
              ),
              const _Sep(),
              _ReviewRow(
                icon: Icons.access_time_rounded,
                label: 'Time',
                value: slot != null
                    ? '${slot!.startTime} – ${slot!.endTime}'
                    : '—',
              ),
              const _Sep(),
              _ReviewRow(
                icon: Icons.directions_car_filled_rounded,
                label: 'Vehicle',
                value: vehicle != null
                    ? (vehicle!.make.isNotEmpty
                        ? '${vehicle!.make} · ${vehicle!.plateNumber}'
                        : vehicle!.plateNumber)
                    : '—',
              ),
              if (pkg?.basePrice != null) ...[
                const _Sep(),
                _ReviewRow(
                  icon: Icons.sell_rounded,
                  label: 'Total',
                  value: 'Rs. ${pkg!.basePrice!.toStringAsFixed(0)}',
                  emphasise: true,
                ),
              ],
            ],
          ),
        ),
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
                  'Same-day bookings cannot be cancelled. '
                  'Tomorrow bookings can be cancelled before the slot starts.',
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
    );
  }
}

class _ReviewRow extends StatelessWidget {
  const _ReviewRow({
    required this.icon,
    required this.label,
    required this.value,
    this.emphasise = false,
  });

  final IconData icon;
  final String label;
  final String value;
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
            color: emphasise
                ? AppColors.brandBlue
                : theme.colorScheme.onSurface,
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

// --------------------------------------------------------------- shared UX --

class _InfoState extends StatelessWidget {
  const _InfoState({
    required this.icon,
    required this.title,
    required this.message,
    this.action,
  });

  final IconData icon;
  final String title;
  final String message;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(24, 48, 24, 24),
      children: [
        Icon(
          icon,
          size: 56,
          color: theme.colorScheme.onSurface.withValues(alpha: 0.5),
        ),
        const SizedBox(height: 12),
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
        if (action != null) ...[
          const SizedBox(height: 16),
          Center(child: action!),
        ],
      ],
    );
  }
}

class _ActionBar extends StatelessWidget {
  const _ActionBar({
    required this.step,
    required this.canContinue,
    required this.submitting,
    required this.onBack,
    required this.onNext,
    required this.onConfirm,
  });

  final int step;
  final bool canContinue;
  final bool submitting;
  final VoidCallback onBack;
  final VoidCallback onNext;
  final VoidCallback onConfirm;

  @override
  Widget build(BuildContext context) {
    final isLast = step == 3;
    return SafeArea(
      top: false,
      child: Container(
        padding: const EdgeInsets.fromLTRB(16, 10, 16, 14),
        decoration: BoxDecoration(
          color: Theme.of(context).colorScheme.surface,
          border: Border(
            top: BorderSide(color: Theme.of(context).dividerColor),
          ),
        ),
        child: Row(
          children: [
            Expanded(
              child: OutlinedButton(
                onPressed: submitting ? null : onBack,
                child: Text(step == 0 ? 'Cancel' : 'Back'),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              flex: 2,
              child: SizedBox(
                height: 48,
                child: FilledButton(
                  onPressed:
                      submitting || !canContinue ? null : (isLast ? onConfirm : onNext),
                  child: submitting
                      ? const SizedBox(
                          width: 20,
                          height: 20,
                          child: CircularProgressIndicator(
                              color: Colors.white, strokeWidth: 2.2),
                        )
                      : Text(
                          isLast ? 'Confirm booking' : 'Continue',
                          style: const TextStyle(fontWeight: FontWeight.w800),
                        ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
