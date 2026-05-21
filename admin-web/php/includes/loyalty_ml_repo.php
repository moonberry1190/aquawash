<?php

declare(strict_types=1);

/**
 * Read-only access to slot demand AI output (public.ai_recommendations).
 */

/**
 * @return list<array{
 *   id:string,
 *   service_slot_id:string,
 *   slot_date:string,
 *   start_time:string,
 *   end_time:string,
 *   max_capacity:int,
 *   booked_count:int,
 *   recommendation_type:string,
 *   confidence_score:float
 * }>
 */
function slot_demand_ai_rows(PDO $pdo): array
{
    try {
        $st = $pdo->query(
            <<<'SQL'
SELECT ar.id::text AS id,
       ar.service_slot_id::text AS service_slot_id,
       s.slot_date::text AS slot_date,
       s.start_time::text AS start_time,
       s.end_time::text AS end_time,
       s.max_capacity::int AS max_capacity,
       s.booked_count::int AS booked_count,
       ar.recommendation_type,
       ar.confidence_score::float AS confidence_score
  FROM public.ai_recommendations ar
  INNER JOIN public.service_slots s ON s.id = ar.service_slot_id
 ORDER BY s.slot_date ASC, s.start_time ASC
SQL
        );
    } catch (Throwable $e) {
        return [];
    }

    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $out[] = [
            'id'                   => (string) $r['id'],
            'service_slot_id'      => (string) $r['service_slot_id'],
            'slot_date'            => (string) $r['slot_date'],
            'start_time'           => (string) $r['start_time'],
            'end_time'             => (string) $r['end_time'],
            'max_capacity'         => (int) $r['max_capacity'],
            'booked_count'         => (int) $r['booked_count'],
            'recommendation_type'  => (string) $r['recommendation_type'],
            'confidence_score'     => (float) $r['confidence_score'],
        ];
    }

    return $out;
}

function slot_demand_ai_count(PDO $pdo): int
{
    try {
        $n = $pdo->query('SELECT COUNT(*)::int AS c FROM public.ai_recommendations')->fetchColumn();

        return (int) $n;
    } catch (Throwable $e) {
        return 0;
    }
}
