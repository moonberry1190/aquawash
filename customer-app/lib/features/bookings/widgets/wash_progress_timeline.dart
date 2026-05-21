import 'dart:async';

import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../models/wash_progress.dart';

/// A 4-stage wash timeline that ticks once a second so the customer can
/// watch their car move through Pre-wash → Washing → Drying → Polishing
/// without the screen needing a refresh.
///
/// Pass the booking's status + slot window; we recompute the current
/// stage purely on the client. The optional [seed] is used as the
/// initial paint so we don't flash blank while the first tick fires.
class WashProgressTimeline extends StatefulWidget {
  const WashProgressTimeline({
    super.key,
    required this.bookingStatus,
    required this.slotStart,
    required this.slotEnd,
    this.seed,
    this.dense = false,
  });

  final String bookingStatus;
  final DateTime? slotStart;
  final DateTime? slotEnd;
  final WashProgress? seed;

  /// When `true`, render a smaller pill-strip (suited to the home upcoming
  /// card). When `false`, render the full timeline with stage labels and
  /// a "next stage in mm:ss" hint.
  final bool dense;

  @override
  State<WashProgressTimeline> createState() => _WashProgressTimelineState();
}

class _WashProgressTimelineState extends State<WashProgressTimeline> {
  Timer? _ticker;
  late WashProgress? _current;

  @override
  void initState() {
    super.initState();
    _current = _recompute();
    _maybeStartTicker();
  }

  @override
  void didUpdateWidget(covariant WashProgressTimeline oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.bookingStatus != widget.bookingStatus ||
        oldWidget.slotStart != widget.slotStart ||
        oldWidget.slotEnd   != widget.slotEnd) {
      setState(() => _current = _recompute());
      _maybeStartTicker();
    }
  }

  WashProgress? _recompute() => WashProgress.compute(
        bookingStatus: widget.bookingStatus,
        slotStart: widget.slotStart,
        slotEnd: widget.slotEnd,
      ) ??
      widget.seed;

  void _maybeStartTicker() {
    _ticker?.cancel();
    final p = _current;
    // Only tick while the wash is active or about to start within the next
    // 24 hours; nothing to animate otherwise.
    if (p == null) return;
    if (p.isComplete) return;
    if (p.isScheduled && p.startsInSeconds > 60 * 60 * 24) return;
    _ticker = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      final next = _recompute();
      if (next == null) {
        setState(() => _current = null);
        _ticker?.cancel();
        return;
      }
      setState(() => _current = next);
      if (next.isComplete) _ticker?.cancel();
    });
  }

  @override
  void dispose() {
    _ticker?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final p = _current;
    if (p == null) return const SizedBox.shrink();
    return widget.dense ? _DenseStrip(progress: p) : _FullTimeline(progress: p);
  }
}

// --- full timeline (booking details) -------------------------------------

class _FullTimeline extends StatelessWidget {
  const _FullTimeline({required this.progress});
  final WashProgress progress;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final stages = washStageOrder;
    final activeIdx = _activeIndex(progress.stage);

    return Container(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
      decoration: BoxDecoration(
        color: theme.colorScheme.surface,
        border: Border.all(color: theme.dividerColor),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.local_car_wash_rounded,
                  color: AppColors.brandBlue, size: 20),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Wash progress',
                  style: theme.textTheme.titleSmall?.copyWith(
                    fontWeight: FontWeight.w800,
                    letterSpacing: -0.2,
                  ),
                ),
              ),
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                decoration: BoxDecoration(
                  color: _badgeColor(progress).withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Text(
                  progress.stage.label,
                  style: TextStyle(
                    color: _badgeColor(progress),
                    fontWeight: FontWeight.w800,
                    fontSize: 12,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),

          // Stages with connecting bars.
          LayoutBuilder(
            builder: (context, c) {
              return Row(
                children: [
                  for (var i = 0; i < stages.length; i++) ...[
                    _StageDot(
                      label: stages[i].label,
                      done: progress.isComplete || i < activeIdx,
                      active: !progress.isComplete && i == activeIdx,
                    ),
                    if (i < stages.length - 1)
                      Expanded(
                        child: _Connector(
                          done: progress.isComplete || i < activeIdx,
                          active: !progress.isComplete && i == activeIdx,
                          partial: !progress.isComplete && i == activeIdx
                              ? _stagePartialFill(progress)
                              : 0,
                        ),
                      ),
                  ],
                ],
              );
            },
          ),

          const SizedBox(height: 12),

          // Overall progress bar.
          ClipRRect(
            borderRadius: BorderRadius.circular(999),
            child: LinearProgressIndicator(
              value: progress.progress,
              minHeight: 6,
              backgroundColor:
                  theme.colorScheme.onSurface.withValues(alpha: 0.08),
              valueColor: const AlwaysStoppedAnimation(AppColors.brandBlue),
            ),
          ),
          const SizedBox(height: 8),
          Text(
            _hint(progress),
            style: theme.textTheme.bodySmall?.copyWith(
              color: theme.colorScheme.onSurface.withValues(alpha: 0.7),
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}

class _StageDot extends StatelessWidget {
  const _StageDot({
    required this.label,
    required this.done,
    required this.active,
  });

  final String label;
  final bool done;
  final bool active;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final color = done
        ? AppColors.brandBlue
        : active
            ? AppColors.brandBlue
            : theme.colorScheme.onSurface.withValues(alpha: 0.18);
    return SizedBox(
      width: 64,
      child: Column(
        children: [
          Container(
            width: 22,
            height: 22,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: done
                  ? AppColors.brandBlue
                  : active
                      ? Colors.white
                      : Colors.white,
              border: Border.all(color: color, width: 2),
              boxShadow: active
                  ? [
                      BoxShadow(
                        color: AppColors.brandBlue.withValues(alpha: 0.35),
                        blurRadius: 10,
                      ),
                    ]
                  : null,
            ),
            child: done
                ? const Icon(Icons.check, color: Colors.white, size: 14)
                : active
                    ? Center(
                        child: Container(
                          width: 8,
                          height: 8,
                          decoration: const BoxDecoration(
                            shape: BoxShape.circle,
                            color: AppColors.brandBlue,
                          ),
                        ),
                      )
                    : null,
          ),
          const SizedBox(height: 6),
          Text(
            label,
            textAlign: TextAlign.center,
            style: theme.textTheme.labelSmall?.copyWith(
              fontWeight: FontWeight.w800,
              color: (done || active)
                  ? theme.colorScheme.onSurface
                  : theme.colorScheme.onSurface.withValues(alpha: 0.55),
            ),
          ),
        ],
      ),
    );
  }
}

class _Connector extends StatelessWidget {
  const _Connector({
    required this.done,
    required this.active,
    required this.partial,
  });
  final bool done;
  final bool active;
  final double partial;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final base = theme.colorScheme.onSurface.withValues(alpha: 0.12);
    return Container(
      height: 3,
      margin: const EdgeInsets.only(bottom: 22),
      decoration: BoxDecoration(
        color: base,
        borderRadius: BorderRadius.circular(99),
      ),
      alignment: Alignment.centerLeft,
      child: FractionallySizedBox(
        widthFactor: done ? 1.0 : (active ? partial : 0.0),
        child: Container(
          height: 3,
          decoration: BoxDecoration(
            color: AppColors.brandBlue,
            borderRadius: BorderRadius.circular(99),
          ),
        ),
      ),
    );
  }
}

// --- dense strip (home upcoming card) -----------------------------------

class _DenseStrip extends StatelessWidget {
  const _DenseStrip({required this.progress});
  final WashProgress progress;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            const Icon(Icons.local_car_wash_rounded,
                size: 14, color: AppColors.brandBlue),
            const SizedBox(width: 6),
            Text(
              progress.isScheduled
                  ? 'Wash starts ${_relative(progress.startsInSeconds)}'
                  : progress.isComplete
                      ? 'Wash complete'
                      : '${progress.stage.label} • ${_relative(progress.endsInSeconds, prefix: "ends in ")}',
              style: theme.textTheme.labelSmall?.copyWith(
                fontWeight: FontWeight.w800,
                color: AppColors.brandBlue,
                letterSpacing: -0.1,
              ),
            ),
          ],
        ),
        const SizedBox(height: 6),
        ClipRRect(
          borderRadius: BorderRadius.circular(99),
          child: LinearProgressIndicator(
            value: progress.progress,
            minHeight: 5,
            backgroundColor: AppColors.brandBlue.withValues(alpha: 0.12),
            valueColor: const AlwaysStoppedAnimation(AppColors.brandBlue),
          ),
        ),
      ],
    );
  }
}

// --- helpers -------------------------------------------------------------

int _activeIndex(WashStage s) => switch (s) {
      WashStage.scheduled => 0,
      WashStage.preWash   => 0,
      WashStage.washing   => 1,
      WashStage.drying    => 2,
      WashStage.polishing => 3,
      WashStage.complete  => 4,
    };

double _stagePartialFill(WashProgress p) {
  // How much of the *current* stage's connector is filled, 0..1.
  final remaining = p.currentStageRemainingSeconds;
  if (remaining == null) return 0;
  final partTotal = p.slotEnd.difference(p.slotStart).inSeconds / 4.0;
  if (partTotal <= 0) return 0;
  return ((partTotal - remaining) / partTotal).clamp(0.0, 1.0);
}

Color _badgeColor(WashProgress p) {
  if (p.isComplete) return AppColors.success;
  if (p.isScheduled) return Colors.grey;
  return AppColors.brandBlue;
}

String _hint(WashProgress p) {
  if (p.isScheduled) {
    return 'Starts ${_relative(p.startsInSeconds)}.';
  }
  if (p.isComplete) {
    return 'All four stages finished. Hope your ride sparkles!';
  }
  final remaining = p.currentStageRemainingSeconds;
  if (remaining == null || remaining <= 0) {
    return '${p.stage.label} in progress.';
  }
  return '${p.stage.label} — next stage in ${_mmss(remaining)}.';
}

String _mmss(int seconds) {
  final s = seconds.clamp(0, 86400);
  final m = s ~/ 60;
  final r = s % 60;
  return '${m.toString().padLeft(2, '0')}:${r.toString().padLeft(2, '0')}';
}

String _relative(int seconds, {String prefix = 'in '}) {
  if (seconds <= 0) return 'now';
  if (seconds < 60) return '$prefix${seconds}s';
  final m = seconds ~/ 60;
  if (m < 60) return '$prefix${m}m';
  final h = m ~/ 60;
  final r = m % 60;
  return r == 0 ? '$prefix${h}h' : '$prefix${h}h ${r}m';
}
