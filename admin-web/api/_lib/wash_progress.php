<?php

declare(strict_types=1);

require_once __DIR__ . '/../../php/includes/app_timezone.php';

/**
 * Wash progress helper.
 *
 * A paid booking's slot window is split into 4 equal stages so the
 * customer (and the admin) can watch the wash advance in real time
 * without anyone manually clicking "next stage":
 *
 *     |--- Pre-wash ---|--- Washing ---|--- Drying ---|--- Polishing ---|
 *  start                                                              end
 *
 * Before `start` the booking is still 'scheduled'.
 * After  `end`  the booking is 'complete'.
 *
 * Only paid bookings produce a progress payload -- pending / unpaid /
 * cancelled / refunded bookings return null and the UI hides the timeline.
 *
 * The shape is intentionally chatty (stage list + remaining seconds) so
 * the Flutter client can render the same look without any extra round-
 * trips, and even tick the timeline locally while the screen is open.
 */

const WASH_STAGES = [
    ['key' => 'pre_wash',  'label' => 'Pre-wash'],
    ['key' => 'washing',   'label' => 'Washing'],
    ['key' => 'drying',    'label' => 'Drying'],
    ['key' => 'polishing', 'label' => 'Polishing'],
];

/**
 * Compute the wash progress payload for a booking.
 *
 * Returns null when the booking is not paid (we don't show progress for
 * pending / unpaid / cancelled / refunded), or when the slot window is
 * malformed.
 */
function wash_progress_normalize_time(?string $t): string
{
    if ($t === null) {
        return '00:00:00';
    }
    $t = trim($t);
    if ($t === '') {
        return '00:00:00';
    }
    if (strlen($t) === 5 && $t[2] === ':') {
        return $t . ':00';
    }

    return $t;
}

function wash_progress_for(
    ?string $slotDate,
    ?string $startTime,
    ?string $endTime,
    string $bookingStatus,
    ?DateTimeImmutable $now = null
): ?array {
    if ($bookingStatus !== 'paid') {
        return null;
    }
    if (!$slotDate || !$startTime || !$endTime) {
        return null;
    }

    $tz = app_business_timezone();
    $st = wash_progress_normalize_time($startTime);
    $en = wash_progress_normalize_time($endTime);

    try {
        $start = new DateTimeImmutable($slotDate . ' ' . $st, $tz);
        $end   = new DateTimeImmutable($slotDate . ' ' . $en, $tz);
    } catch (Exception $e) {
        return null;
    }

    if ($end <= $start) {
        return null;
    }

    $now = ($now ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);
    $totalSec = $end->getTimestamp() - $start->getTimestamp();
    $partSec  = $totalSec / 4.0;

    // Before the wash starts.
    if ($now < $start) {
        $startsIn = $start->getTimestamp() - $now->getTimestamp();
        return [
            'stage'        => 'scheduled',
            'stage_label'  => 'Scheduled',
            'stage_index'  => -1,
            'is_active'    => false,
            'is_complete'  => false,
            'progress'     => 0.0,
            'starts_in_seconds'              => $startsIn,
            'ends_in_seconds'                => $end->getTimestamp() - $now->getTimestamp(),
            'current_stage_remaining_seconds'=> null,
            'stage_part_seconds'             => (int) round($partSec),
            'slot_total_seconds'             => $totalSec,
            'slot_start_iso'                 => $start->format('c'),
            'slot_end_iso'                   => $end->format('c'),
            'stages'                         => WASH_STAGES,
        ];
    }

    // After the wash ends.
    if ($now >= $end) {
        return [
            'stage'        => 'complete',
            'stage_label'  => 'Complete',
            'stage_index'  => 4,
            'is_active'    => false,
            'is_complete'  => true,
            'progress'     => 1.0,
            'starts_in_seconds'              => 0,
            'ends_in_seconds'                => 0,
            'current_stage_remaining_seconds'=> 0,
            'stage_part_seconds'             => (int) round($partSec),
            'slot_total_seconds'             => $totalSec,
            'slot_start_iso'                 => $start->format('c'),
            'slot_end_iso'                   => $end->format('c'),
            'stages'                         => WASH_STAGES,
        ];
    }

    // Mid-wash.
    $elapsedSec = $now->getTimestamp() - $start->getTimestamp();
    $idx        = (int) floor($elapsedSec / $partSec);
    if ($idx > 3) $idx = 3;

    $stageStart = $start->getTimestamp() + (int) round($idx * $partSec);
    $stageEnd   = $start->getTimestamp() + (int) round(($idx + 1) * $partSec);

    return [
        'stage'        => WASH_STAGES[$idx]['key'],
        'stage_label'  => WASH_STAGES[$idx]['label'],
        'stage_index'  => $idx,
        'is_active'    => true,
        'is_complete'  => false,
        'progress'     => max(0.0, min(1.0, $elapsedSec / $totalSec)),
        'starts_in_seconds'              => 0,
        'ends_in_seconds'                => $end->getTimestamp() - $now->getTimestamp(),
        'current_stage_remaining_seconds'=> max(0, $stageEnd - $now->getTimestamp()),
        'stage_part_seconds'             => (int) round($partSec),
        'slot_total_seconds'             => $totalSec,
        'slot_start_iso'                 => $start->format('c'),
        'slot_end_iso'                   => $end->format('c'),
        'stages'                         => WASH_STAGES,
    ];
}
