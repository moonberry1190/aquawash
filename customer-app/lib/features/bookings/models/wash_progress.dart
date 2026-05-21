import 'package:flutter/foundation.dart';

/// One of the four "auto" wash stages. The slot window is divided into
/// four equal parts so the customer can watch the wash advance without
/// the operator clicking anything.
enum WashStage { scheduled, preWash, washing, drying, polishing, complete }

const _kStageOrder = <WashStage>[
  WashStage.preWash,
  WashStage.washing,
  WashStage.drying,
  WashStage.polishing,
];

extension WashStageX on WashStage {
  String get wire => switch (this) {
        WashStage.scheduled => 'scheduled',
        WashStage.preWash   => 'pre_wash',
        WashStage.washing   => 'washing',
        WashStage.drying    => 'drying',
        WashStage.polishing => 'polishing',
        WashStage.complete  => 'complete',
      };

  String get label => switch (this) {
        WashStage.scheduled => 'Scheduled',
        WashStage.preWash   => 'Pre-wash',
        WashStage.washing   => 'Washing',
        WashStage.drying    => 'Drying',
        WashStage.polishing => 'Polishing',
        WashStage.complete  => 'Complete',
      };

  static WashStage parse(String s) => switch (s) {
        'pre_wash'  => WashStage.preWash,
        'washing'   => WashStage.washing,
        'drying'    => WashStage.drying,
        'polishing' => WashStage.polishing,
        'complete'  => WashStage.complete,
        _           => WashStage.scheduled,
      };
}

/// The four real stages, in order. Useful for rendering a 4-step timeline.
List<WashStage> get washStageOrder => List.unmodifiable(_kStageOrder);

/// Snapshot of where a booking is in its wash window.
///
/// The server sends one of these inside `booking.wash_progress` for paid
/// bookings; on the client we recompute it once a second from the slot
/// window so the timeline animates smoothly without polling.
@immutable
class WashProgress {
  const WashProgress({
    required this.stage,
    required this.progress,
    required this.startsInSeconds,
    required this.endsInSeconds,
    required this.currentStageRemainingSeconds,
    required this.slotStart,
    required this.slotEnd,
  });

  final WashStage stage;

  /// 0.0 (not started) -> 1.0 (complete).
  final double progress;
  final int startsInSeconds;
  final int endsInSeconds;
  final int? currentStageRemainingSeconds;
  final DateTime slotStart;
  final DateTime slotEnd;

  bool get isScheduled => stage == WashStage.scheduled;
  bool get isComplete  => stage == WashStage.complete;
  bool get isActive    => !isScheduled && !isComplete;

  /// Compute the wash progress purely from the slot window. Returns null
  /// when the booking isn't paid (pending/unpaid/cancelled/refunded show no
  /// progress). The shape mirrors the PHP helper so we tick locally
  /// between server fetches.
  static WashProgress? compute({
    required String bookingStatus,
    required DateTime? slotStart,
    required DateTime? slotEnd,
    DateTime? now,
  }) {
    if (bookingStatus != 'paid') return null;
    if (slotStart == null || slotEnd == null) return null;
    if (!slotEnd.isAfter(slotStart)) return null;

    final n = now ?? DateTime.now();
    final totalMs = slotEnd.difference(slotStart).inMilliseconds.toDouble();
    final partMs  = totalMs / 4.0;

    if (n.isBefore(slotStart)) {
      return WashProgress(
        stage: WashStage.scheduled,
        progress: 0,
        startsInSeconds: slotStart.difference(n).inSeconds,
        endsInSeconds: slotEnd.difference(n).inSeconds,
        currentStageRemainingSeconds: null,
        slotStart: slotStart,
        slotEnd: slotEnd,
      );
    }
    if (!n.isBefore(slotEnd)) {
      return WashProgress(
        stage: WashStage.complete,
        progress: 1,
        startsInSeconds: 0,
        endsInSeconds: 0,
        currentStageRemainingSeconds: 0,
        slotStart: slotStart,
        slotEnd: slotEnd,
      );
    }
    final elapsedMs = n.difference(slotStart).inMilliseconds.toDouble();
    var idx = (elapsedMs / partMs).floor();
    if (idx > 3) idx = 3;
    final stageEndMs = (idx + 1) * partMs;
    final stageRemainingMs = (stageEndMs - elapsedMs).clamp(0.0, partMs);

    return WashProgress(
      stage: _kStageOrder[idx],
      progress: (elapsedMs / totalMs).clamp(0.0, 1.0),
      startsInSeconds: 0,
      endsInSeconds: slotEnd.difference(n).inSeconds,
      currentStageRemainingSeconds: (stageRemainingMs / 1000).round(),
      slotStart: slotStart,
      slotEnd: slotEnd,
    );
  }

  /// Parse the server-side payload. We still keep [slotStart] / [slotEnd]
  /// so the client can recompute locally without re-fetching.
  static WashProgress? fromJson(
    Map<String, dynamic>? json, {
    required DateTime? slotStart,
    required DateTime? slotEnd,
  }) {
    if (json == null) return null;
    final iso = json['slot_start_iso']?.toString();
    final iso2 = json['slot_end_iso']?.toString();
    final s = (iso != null ? DateTime.tryParse(iso) : null) ?? slotStart;
    final e = (iso2 != null ? DateTime.tryParse(iso2) : null) ?? slotEnd;
    if (s == null || e == null) return null;

    final stage = WashStageX.parse((json['stage'] ?? 'scheduled').toString());
    final progress = ((json['progress'] as num?) ?? 0).toDouble();
    return WashProgress(
      stage: stage,
      progress: progress.clamp(0.0, 1.0),
      startsInSeconds: ((json['starts_in_seconds'] as num?) ?? 0).toInt(),
      endsInSeconds:   ((json['ends_in_seconds']   as num?) ?? 0).toInt(),
      currentStageRemainingSeconds:
          (json['current_stage_remaining_seconds'] as num?)?.toInt(),
      slotStart: s,
      slotEnd: e,
    );
  }
}
