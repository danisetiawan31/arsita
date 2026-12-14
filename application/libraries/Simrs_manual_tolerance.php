<?php defined('BASEPATH') or exit('No direct script access allowed');

/** Read-only monthly assistance tracking; QR on a date overrides manual assistance. */
class Simrs_manual_tolerance
{
    const LIMIT_DAYS = 7;

    public static function usage($db, $pegawai_id, $at = null)
    {
        $id = self::id($pegawai_id);
        if ($id === null) return self::unavailable(null);
        $rows = self::batch($db, array($id), null, $at);
        return $rows[$id];
    }

    /** One bounded grouped query for all requested identities, irrespective of account or module. */
    public static function batch($db, array $pegawai_ids, $period = null, $at = null)
    {
        $ids = array();
        foreach ($pegawai_ids as $value) {
            $id = self::id($value);
            if ($id === null) throw new InvalidArgumentException('MANUAL_TOLERANCE_INVALID');
            $ids[$id] = true;
        }
        $result = array();
        foreach ($ids as $id => $unused) $result[$id] = self::unavailable($period);
        if (!$ids) return $result;
        try {
            if ($at === null) {
                $query = $db->query('SELECT DATE_ADD(UTC_TIMESTAMP(), INTERVAL 7 HOUR) AS server_time', array());
                if (!$query) throw new RuntimeException('MANUAL_TOLERANCE_UNAVAILABLE');
                $clock = $query->row_array();
                $at = isset($clock['server_time']) ? $clock['server_time'] : null;
            }
            if (!self::datetime($at)) throw new RuntimeException('MANUAL_TOLERANCE_UNAVAILABLE');
            if ($period === null) $period = substr($at, 0, 7);
            if (!is_string($period) || !preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $period) || $period === '9999-12') {
                throw new InvalidArgumentException('MANUAL_TOLERANCE_INVALID');
            }
            foreach ($ids as $id => $unused) $result[$id] = self::unavailable($period);
            if (!$db->table_exists('simrs_active_sessions')) throw new RuntimeException('MANUAL_TOLERANCE_UNAVAILABLE');
            $fields = $db->list_fields('simrs_active_sessions');
            if (!is_array($fields) || array_diff(array('pegawai_id_simrs', 'login_method', 'logged_in_at'), array_map('strtolower', $fields))) {
                throw new RuntimeException('MANUAL_TOLERANCE_UNAVAILABLE');
            }
            $start = new DateTime($period . '-01 00:00:00', new DateTimeZone('Asia/Jakarta'));
            $end = clone $start; $end->modify('+1 month');
            $bindings = array($start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'));
            $bindings = array_merge($bindings, array_keys($ids));
            $sql = "SELECT pegawai_id_simrs, DATE(logged_in_at) AS tolerance_date,
                MAX(CASE WHEN login_method = 'qr' THEN 1 ELSE 0 END) AS has_qr,
                MAX(CASE WHEN login_method = 'manual' THEN 1 ELSE 0 END) AS has_manual FROM simrs_active_sessions
                WHERE login_method IN ('manual', 'qr') AND logged_in_at >= ? AND logged_in_at < ?
                AND pegawai_id_simrs IN (" . implode(', ', array_fill(0, count($ids), '?')) . ')
                GROUP BY pegawai_id_simrs, DATE(logged_in_at) ORDER BY pegawai_id_simrs, tolerance_date';
            $query = $db->query($sql, $bindings);
            if (!$query) throw new RuntimeException('MANUAL_TOLERANCE_UNAVAILABLE');
            $rows = $query->result_array();
            if (!is_array($rows)) throw new RuntimeException('MANUAL_TOLERANCE_UNAVAILABLE');
            $dates = array();
            foreach ($ids as $id => $unused) $dates[$id] = array();
            foreach ($rows as $row) {
                $id = isset($row['pegawai_id_simrs']) ? self::id($row['pegawai_id_simrs']) : null;
                $date = isset($row['tolerance_date']) ? $row['tolerance_date'] : null;
                $qr = isset($row['has_qr']) && in_array($row['has_qr'], array(0, 1, '0', '1'), true) ? (int) $row['has_qr'] : null;
                $manual = isset($row['has_manual']) && in_array($row['has_manual'], array(0, 1, '0', '1'), true) ? (int) $row['has_manual'] : null;
                if ($id === null || !isset($ids[$id]) || !self::datetime($date . ' 00:00:00') || substr($date, 0, 7) !== $period
                    || $qr === null || $manual === null || (!$qr && !$manual)) {
                    throw new RuntimeException('MANUAL_TOLERANCE_UNAVAILABLE');
                }
                if (!isset($dates[$id][$date])) $dates[$id][$date] = array('qr' => false, 'manual' => false);
                $dates[$id][$date]['qr'] = $dates[$id][$date]['qr'] || $qr;
                $dates[$id][$date]['manual'] = $dates[$id][$date]['manual'] || $manual;
            }
            foreach ($dates as $id => $values) {
                $days = array(); $qr_days = array(); $ordinals = array(); $statuses = array();
                foreach ($values as $day => $methods) {
                    if ($methods['qr']) { $qr_days[] = $day; $statuses[$day] = 'qr'; }
                    elseif ($methods['manual']) $days[] = $day;
                }
                sort($days, SORT_STRING); sort($qr_days, SORT_STRING);
                foreach ($days as $index => $day) {
                    $ordinals[$day] = $index + 1;
                    $statuses[$day] = $index < self::LIMIT_DAYS ? 'within_tolerance' : 'over_tolerance';
                }
                $today = substr($at, 0, 10); $today_used = isset($ordinals[$today]);
                $today_qr = in_array($today, $qr_days, true); $used = count($days);
                $result[$id] = array('available' => true, 'limit_days' => self::LIMIT_DAYS, 'used_days' => $used,
                    'remaining_days' => max(0, self::LIMIT_DAYS - $used),
                    'over_limit_days' => max(0, $used - self::LIMIT_DAYS), 'violation_days' => max(0, $used - self::LIMIT_DAYS),
                    'usage_percent' => (int) round(min(100, $used * 100 / self::LIMIT_DAYS)),
                    'period' => $period, 'today_used' => $today_used, 'today_qr' => $today_qr,
                    'manual_allowed' => true, 'dates' => $days, 'qr_dates' => $qr_days,
                    'date_ordinals' => $ordinals, 'date_statuses' => $statuses,
                    'prospective_day_ordinal' => $today_qr ? null : ($today_used ? $ordinals[$today] : $used + 1));
            }
        } catch (Exception $error) {
            foreach ($ids as $id => $unused) $result[$id] = self::unavailable($period);
        }
        return $result;
    }

    public static function unavailable($period = null)
    {
        return array('available' => false, 'limit_days' => self::LIMIT_DAYS, 'used_days' => null,
            'remaining_days' => null, 'usage_percent' => null, 'period' => $period,
            'today_used' => null, 'today_qr' => null, 'manual_allowed' => false, 'dates' => array(), 'qr_dates' => array(),
            'over_limit_days' => null, 'violation_days' => null, 'date_ordinals' => array(), 'date_statuses' => array(),
            'prospective_day_ordinal' => null);
    }

    private static function id($value)
    {
        return (is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) &&
            (float) $value <= 2147483647 ? (string) $value : null;
    }

    private static function datetime($value)
    {
        if (!is_string($value)) return false;
        $date = DateTime::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('Asia/Jakarta'));
        return $date && $date->format('Y-m-d H:i:s') === $value;
    }
}
