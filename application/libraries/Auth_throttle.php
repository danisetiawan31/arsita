<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Login & PIN-change rate-limiter for employee PIN and admin authentication.
 *
 * Fail-closed when required attempt tables are missing. For PIN logins, attempts
 * are inserted before password verification so concurrent requests are counted,
 * and only that specific attempt row is removed on full authentication success.
 * The payslip PIN has its own counter, shared with the Android API.
 */
class Auth_throttle
{
    const WINDOW_SECONDS = 900; // 15 minutes
    const DAY_SECONDS = 86400; // 24 hours
    const PIN_MAX_PER_DEVICE = 5;
    const PIN_MAX_PER_IP = 30;
    const PIN_MAX_PER_IP_DAILY = 150;
    const PIN_GLOBAL_ALARM = 100;
    const PIN_GLOBAL_MAX_DELAY_SECONDS = 5;
    const PIN_RESET_MAX_PER_USER_DAILY = 3;
    const SLIP_PIN_MAX_PER_USER = 5; // per WINDOW_SECONDS; the Android API's PIN_MAX_PER_ACCOUNT
    const ADMIN_MAX_PER_IDENTIFIER = 5;
    const ADMIN_MAX_PER_IP = 15;

    /**
     * Atomically inserts the PIN attempt row first so parallel requests are counted,
     * then checks device, 15m IP, 24h IP, and global volume limits.
     *
     * @param object $db
     * @param string $ip
     * @param string $deviceId
     * @param int|null $now
     * @return array
     */
    public function begin_pin_attempt($db, $ip, $deviceId, $now = null)
    {
        if (!$this->has_table($db, 'pin_login_attempts')) {
            return $this->unavailable_pin_result();
        }

        $nowTs = $now === null ? time() : (int) $now;
        $ts = date('Y-m-d H:i:s', $nowTs);
        $inserted = $db->insert('pin_login_attempts', [
            'ip_address'   => substr((string) $ip, 0, 45),
            'device_id'    => substr((string) $deviceId, 0, 100),
            'attempted_at' => $ts,
        ]);
        $attemptId = ($inserted && method_exists($db, 'insert_id')) ? (int) $db->insert_id() : 0;

        $counts = $this->read_pin_counts($db, $ip, $deviceId, $nowTs);
        return $this->evaluate_pin_counts($counts, true, $attemptId);
    }

    /**
     * Read-only inspection of current PIN failure counts (uses `< limit`).
     */
    public function check_pin_allowed($db, $ip, $deviceId, $now = null)
    {
        if (!$this->has_table($db, 'pin_login_attempts')) {
            return $this->unavailable_pin_result();
        }
        $nowTs = $now === null ? time() : (int) $now;
        $counts = $this->read_pin_counts($db, $ip, $deviceId, $nowTs);
        return $this->evaluate_pin_counts($counts, false, null);
    }

    public function record_pin_failure($db, $ip, $deviceId, $now = null)
    {
        if (!$this->has_table($db, 'pin_login_attempts')) {
            return null;
        }
        $ts = date('Y-m-d H:i:s', $now === null ? time() : (int) $now);
        $ok = $db->insert('pin_login_attempts', [
            'ip_address'   => substr((string) $ip, 0, 45),
            'device_id'    => substr((string) $deviceId, 0, 100),
            'attempted_at' => $ts,
        ]);
        return ($ok && method_exists($db, 'insert_id')) ? (int) $db->insert_id() : null;
    }

    /**
     * Removes only the specific succeeded attempt row, preserving prior failures.
     */
    public function remove_pin_attempt($db, $attemptId)
    {
        $id = (int) $attemptId;
        if ($id <= 0 || !$this->has_table($db, 'pin_login_attempts')) {
            return;
        }
        $db->where('id', $id)->delete('pin_login_attempts');
    }

    /**
     * Counts a PIN-change attempt against the employee's 24-hour quota (every outcome counts).
     *
     * @return array ['available' => bool, 'allowed' => bool, 'count' => int, 'retry_after' => int]
     */
    public function consume_pin_reset_attempt($db, $karyawanId, $ip, $now = null)
    {
        if (!$this->has_table($db, 'pin_reset_attempts')) {
            return ['available' => false, 'allowed' => false, 'count' => 0, 'retry_after' => 0];
        }

        $nowTs = $now === null ? time() : (int) $now;
        $db->insert('pin_reset_attempts', [
            'karyawan_id'  => (int) $karyawanId,
            'ip_address'   => substr((string) $ip, 0, 45),
            'attempted_at' => date('Y-m-d H:i:s', $nowTs),
        ]);

        $cutoffDay = date('Y-m-d H:i:s', $nowTs - self::DAY_SECONDS);
        $count = $this->count_where($db, 'pin_reset_attempts', [
            'karyawan_id'     => (int) $karyawanId,
            'attempted_at >=' => $cutoffDay,
        ]);
        $allowed = ($count <= self::PIN_RESET_MAX_PER_USER_DAILY);
        return [
            'available'   => true,
            'allowed'     => $allowed,
            'count'       => $count,
            'retry_after' => $allowed ? 0 : self::DAY_SECONDS,
        ];
    }

    /**
     * Reserves one payslip PIN attempt before the PIN is checked, so parallel requests cannot pass the limit.
     *
     * The row in `android_pin_attempts` is the one the Android API uses (bucket = SHA-256 of "slip:<id>"),
     * so both apps count against one quota. Only the database clock is used. A refused attempt is rolled
     * back and does not extend the window.
     *
     * @return array ['available' => bool, 'allowed' => bool, 'bucket' => string, 'started_at' => string]
     */
    public function begin_slip_attempt($db, $karyawanId)
    {
        $result = ['available' => false, 'allowed' => false, 'bucket' => '', 'started_at' => ''];
        if (!$this->has_table($db, 'android_pin_attempts')) {
            return $result;
        }

        $bucket = hash('sha256', 'slip:' . (int) $karyawanId);
        $expired = 'started_at <= NOW() - INTERVAL ' . (int) self::WINDOW_SECONDS . ' SECOND';

        $db->trans_begin();
        // attempts is assigned first: both conditions must see the old started_at.
        $written = $db->query(
            'INSERT INTO android_pin_attempts (bucket, started_at, attempts) VALUES (UNHEX(?), NOW(), 1)'
            . ' ON DUPLICATE KEY UPDATE attempts = IF(' . $expired . ', 1, attempts + 1),'
            . ' started_at = IF(' . $expired . ', NOW(), started_at)',
            [$bucket]
        );
        $read = $written
            ? $db->query('SELECT attempts, started_at FROM android_pin_attempts WHERE bucket = UNHEX(?)', [$bucket])
            : false;
        $row = $read ? $read->row() : null;
        if (!$row) {
            $db->trans_rollback();
            return $result;
        }
        if ((int) $row->attempts > self::SLIP_PIN_MAX_PER_USER) {
            $db->trans_rollback();
            $result['available'] = true;
            return $result;
        }
        if ($db->trans_commit() === false) {
            return $result;
        }

        return ['available' => true, 'allowed' => true, 'bucket' => $bucket, 'started_at' => (string) $row->started_at];
    }

    /**
     * Gives back the reservation after the PIN proved correct; earlier failures stay counted.
     */
    public function release_slip_attempt($db, array $attempt)
    {
        if (empty($attempt['allowed'])) {
            return;
        }
        $db->query(
            'UPDATE android_pin_attempts SET attempts = GREATEST(0, attempts - 1) WHERE bucket = UNHEX(?) AND started_at = ?',
            [$attempt['bucket'], $attempt['started_at']]
        );
    }

    public function check_admin_allowed($db, $ip, $identifier, $stepType = 'password', $now = null)
    {
        if (!$this->has_table($db, 'admin_login_attempts')) {
            return true;
        }

        $cutoff = date('Y-m-d H:i:s', ($now === null ? time() : (int) $now) - self::WINDOW_SECONDS);

        $idCount = $this->count_where($db, 'admin_login_attempts', [
            'identifier'      => (string) $identifier,
            'step_type'       => (string) $stepType,
            'attempted_at >=' => $cutoff,
        ]);
        $ipCount = $this->count_where($db, 'admin_login_attempts', [
            'ip_address'      => (string) $ip,
            'step_type'       => (string) $stepType,
            'attempted_at >=' => $cutoff,
        ]);

        return ($idCount < self::ADMIN_MAX_PER_IDENTIFIER) && ($ipCount < self::ADMIN_MAX_PER_IP);
    }

    public function record_admin_failure($db, $ip, $identifier, $stepType = 'password', $now = null)
    {
        if (!$this->has_table($db, 'admin_login_attempts')) {
            return;
        }
        $ts = date('Y-m-d H:i:s', $now === null ? time() : (int) $now);
        $db->insert('admin_login_attempts', [
            'ip_address'   => substr((string) $ip, 0, 45),
            'identifier'   => substr((string) $identifier, 0, 100),
            'step_type'    => substr((string) $stepType, 0, 20),
            'attempted_at' => $ts,
        ]);
    }

    public function clear_admin_failures($db, $ip, $identifier, $stepType = 'password')
    {
        if (!$this->has_table($db, 'admin_login_attempts')) {
            return;
        }
        $db->where('identifier', (string) $identifier)
            ->where('step_type', (string) $stepType)
            ->delete('admin_login_attempts');
    }

    private function read_pin_counts($db, $ip, $deviceId, $nowTs)
    {
        $cutoff15m = date('Y-m-d H:i:s', $nowTs - self::WINDOW_SECONDS);
        $cutoff24h = date('Y-m-d H:i:s', $nowTs - self::DAY_SECONDS);

        return [
            'dev15m' => $this->count_where($db, 'pin_login_attempts', [
                'device_id'       => (string) $deviceId,
                'attempted_at >=' => $cutoff15m,
            ]),
            'ip15m' => $this->count_where($db, 'pin_login_attempts', [
                'ip_address'      => (string) $ip,
                'attempted_at >=' => $cutoff15m,
            ]),
            'ip24h' => $this->count_where($db, 'pin_login_attempts', [
                'ip_address'      => (string) $ip,
                'attempted_at >=' => $cutoff24h,
            ]),
            'global15m' => $this->count_where($db, 'pin_login_attempts', [
                'attempted_at >=' => $cutoff15m,
            ]),
        ];
    }

    private function evaluate_pin_counts(array $counts, $inclusiveCurrentRow, $attemptId)
    {
        $perIp = $this->server_limit('pin_max_per_ip', self::PIN_MAX_PER_IP);
        $perIpDay = $this->server_limit('pin_max_per_ip_daily', self::PIN_MAX_PER_IP_DAILY);
        if ($inclusiveCurrentRow) {
            $devOk   = $counts['dev15m'] <= self::PIN_MAX_PER_DEVICE;
            $ip15Ok  = $counts['ip15m'] <= $perIp;
            $ipDayOk = $counts['ip24h'] <= $perIpDay;
        } else {
            $devOk   = $counts['dev15m'] < self::PIN_MAX_PER_DEVICE;
            $ip15Ok  = $counts['ip15m'] < $perIp;
            $ipDayOk = $counts['ip24h'] < $perIpDay;
        }

        $allowed = $devOk && $ip15Ok && $ipDayOk;
        $globalAlarm = ($counts['global15m'] >= self::PIN_GLOBAL_ALARM);
        $delaySeconds = $globalAlarm
            ? min(self::PIN_GLOBAL_MAX_DELAY_SECONDS, 1 + (int) floor(($counts['global15m'] - self::PIN_GLOBAL_ALARM) / 25))
            : 0;

        $retryAfter = 0;
        if (!$allowed) {
            $retryAfter = !$ipDayOk ? self::DAY_SECONDS : self::WINDOW_SECONDS;
        }

        return [
            'available'     => true,
            'allowed'       => $allowed,
            'global_alarm'  => $globalAlarm,
            'delay_seconds' => $delaySeconds,
            'retry_after'   => $retryAfter,
            'attempt_id'    => $attemptId,
        ];
    }

    /** Optional server override, e.g. when the whole hospital shares one IP address. */
    private function server_limit($key, $default)
    {
        $ci = function_exists('get_instance') ? get_instance() : null;
        if (!$ci || !isset($ci->config) || !method_exists($ci->config, 'item')) {
            return $default;
        }
        if (method_exists($ci->config, 'load')) {
            $ci->config->load('qr_config', false, true);
        }
        $value = (int) $ci->config->item($key);
        return $value > 0 ? $value : $default;
    }

    private function unavailable_pin_result()
    {
        return [
            'available'     => false,
            'allowed'       => false,
            'global_alarm'  => false,
            'delay_seconds' => 0,
            'retry_after'   => 0,
            'attempt_id'    => null,
        ];
    }

    private function has_table($db, $table)
    {
        return $db && method_exists($db, 'table_exists') ? $db->table_exists($table) : false;
    }

    private function count_where($db, $table, array $where)
    {
        foreach ($where as $col => $val) {
            $db->where($col, $val);
        }
        return (int) $db->count_all_results($table);
    }
}
