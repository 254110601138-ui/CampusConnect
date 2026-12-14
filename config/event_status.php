<?php
/**
 * Shared event classification helpers.
 *
 * All event-related pages use these rules:
 *  - cancelled: explicitly cancelled by an administrator;
 *  - schedule_incomplete: missing or invalid end time;
 *  - upcoming: before the event start;
 *  - in_progress: from start until end;
 *  - completed: at or after the end.
 *
 * Times are interpreted in Asia/Jakarta. SQL fragments use only bound
 * placeholders, matching the Database class SQL-template validator.
 */

if (!function_exists('cc_event_now')) {
    function cc_event_now()
    {
        return new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    }
}

if (!function_exists('cc_event_now_sql')) {
    function cc_event_now_sql()
    {
        return cc_event_now()->format('Y-m-d H:i:s');
    }
}

if (!function_exists('cc_event_classify')) {
    function cc_event_classify(array $event, $now = null)
    {
        $status = $event['status'] ?? '';

        if ($status === 'cancelled') {
            return 'cancelled';
        }

        $date = (string)($event['event_date'] ?? '');
        $startTime = (string)($event['event_time'] ?? '');
        $endTime = (string)($event['end_time'] ?? '');

        if ($date === '' || $startTime === '' || $endTime === '') {
            return 'schedule_incomplete';
        }

        $tz = new DateTimeZone('Asia/Jakarta');

        try {
            $start = new DateTimeImmutable($date . ' ' . $startTime, $tz);
            $end = new DateTimeImmutable($date . ' ' . $endTime, $tz);
        } catch (Throwable $e) {
            return 'schedule_incomplete';
        }

        if ($end <= $start) {
            return 'schedule_incomplete';
        }

        if ($now === null) {
            $now = cc_event_now();
        } elseif (!($now instanceof DateTimeImmutable)) {
            try {
                $now = new DateTimeImmutable((string)$now, $tz);
            } catch (Throwable $e) {
                $now = cc_event_now();
            }
        }

        if ($now < $start) {
            return 'upcoming';
        }

        if ($now < $end) {
            return 'in_progress';
        }

        return 'completed';
    }
}

if (!function_exists('cc_event_filter')) {
    /**
     * Return an SQL condition and its bound parameters for one logical state.
     *
     * @return array{0:string,1:array}
     */
    function cc_event_filter($state, $alias = 'e')
    {
        $now = cc_event_now_sql();
        $params = [];

        $validSchedule = $alias . '.end_time IS NOT NULL'
            . ' AND TIMESTAMP(' . $alias . '.event_date, ' . $alias . '.end_time)'
            . ' > TIMESTAMP(' . $alias . '.event_date, ' . $alias . '.event_time)';

        switch ($state) {
            case 'cancelled':
                $sql = $alias . '.status = :cc_cancel_1';
                $params[':cc_cancel_1'] = 'cancelled';
                break;

            case 'schedule_incomplete':
                $sql = '(' . $alias . '.status <> :cc_cancel_2'
                    . ' AND (' . $alias . '.end_time IS NULL'
                    . ' OR TIMESTAMP(' . $alias . '.event_date, ' . $alias . '.end_time)'
                    . ' <= TIMESTAMP(' . $alias . '.event_date, ' . $alias . '.event_time)))';
                $params[':cc_cancel_2'] = 'cancelled';
                break;

            case 'upcoming':
                $sql = '(' . $alias . '.status <> :cc_cancel_3 AND ' . $validSchedule
                    . ' AND TIMESTAMP(' . $alias . '.event_date, ' . $alias . '.event_time) > :cc_now_1)';
                $params[':cc_cancel_3'] = 'cancelled';
                $params[':cc_now_1'] = $now;
                break;

            case 'in_progress':
                $sql = '(' . $alias . '.status <> :cc_cancel_4 AND ' . $validSchedule
                    . ' AND TIMESTAMP(' . $alias . '.event_date, ' . $alias . '.event_time) <= :cc_now_2'
                    . ' AND TIMESTAMP(' . $alias . '.event_date, ' . $alias . '.end_time) > :cc_now_3)';
                $params[':cc_cancel_4'] = 'cancelled';
                $params[':cc_now_2'] = $now;
                $params[':cc_now_3'] = $now;
                break;

            case 'completed':
                $sql = '(' . $alias . '.status <> :cc_cancel_5 AND ' . $validSchedule
                    . ' AND TIMESTAMP(' . $alias . '.event_date, ' . $alias . '.end_time) <= :cc_now_4)';
                $params[':cc_cancel_5'] = 'cancelled';
                $params[':cc_now_4'] = $now;
                break;

            default:
                $sql = '';
                break;
        }

        return [$sql, $params];
    }
}

if (!function_exists('cc_event_label_key')) {
    function cc_event_label_key($state)
    {
        $map = [
            'upcoming' => 'status_upcoming',
            'in_progress' => 'status_in_progress',
            'completed' => 'status_completed',
            'cancelled' => 'status_cancelled',
            'schedule_incomplete' => 'status_schedule_incomplete',
        ];

        return $map[$state] ?? 'status_schedule_incomplete';
    }
}

if (!function_exists('cc_event_badge_class')) {
    function cc_event_badge_class($state)
    {
        $map = [
            'upcoming' => 'primary',
            'in_progress' => 'info',
            'completed' => 'success',
            'cancelled' => 'danger',
            'schedule_incomplete' => 'warning',
        ];

        return $map[$state] ?? 'secondary';
    }
}
