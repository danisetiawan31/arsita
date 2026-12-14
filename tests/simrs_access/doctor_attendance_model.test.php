<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// In-memory fixtures only. Never bootstrap the application or use configured databases.
define('BASEPATH', __DIR__);
date_default_timezone_set('Asia/Jakarta');
class CI_Model { public $db; public function __construct() {} }
require __DIR__ . '/../../application/models/Rekap_absensi_dokter_model.php';

$attendance_assertions = 0;
function attendance_check($ok, $label) {
    global $attendance_assertions;
    $attendance_assertions++;
    if (!$ok) throw new Exception('FAIL: ' . $label);
}
function attendance_invalid($mode, $input, $label) {
    try { Rekap_absensi_dokter_model::normalize_filters($mode, $input, '2026-10-25'); }
    catch (InvalidArgumentException $error) { attendance_check($error->getMessage() === 'FILTER_INVALID', $label); return; }
    attendance_check(false, $label);
}
class AttendanceResult {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function row_array() { return $this->rows ? $this->rows[0] : null; }
    public function result_array() { return $this->rows; }
}
class AttendanceDB {
    public $calls = array(); public $schema; public $events = array(); public $employees = array();
    public $fail = null; public $roster = true; public $clock = '2026-10-25 23:50:00';
    public function __construct() {
        $this->schema = array(
            'simrs_active_sessions' => array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'modul_id',
                'nama_modul', 'unit_id', 'ruang_id', 'nama_unit', 'nama_ruang', 'login_method', 'client_ip', 'client_user_agent',
                'logged_in_at', 'last_seen_at', 'expires_at', 'logout_at', 'logout_reason', 'status'),
            'simrs_login_requests' => array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'nama_dokter', 'nama_user'),
            'simrs_access_logs' => array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'nama_dokter', 'nama_user', 'nama_lokasi'),
            'simrs_access_manual_requests' => array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id',
                'nama_dokter', 'nama_user', 'decided_by_name', 'decided_at')
        );
        $base = array('karyawan_id' => '101', 'pegawai_id_simrs' => '11', 'simrs_user_id' => '21', 'modul_id' => '4',
            'unit_id' => '1', 'ruang_id' => null, 'nama_dokter' => 'dr. Alfa', 'nama_user' => 'klinik', 'nama_modul' => 'Klinik',
            'nama_unit' => 'Penyakit Dalam', 'nama_ruang' => null, 'login_method' => 'qr', 'client_ip' => '192.0.2.10',
            'client_user_agent' => 'Synthetic browser', 'last_seen_at' => '2026-10-25 17:00:00', 'expires_at' => '2026-10-26 03:00:00',
            'logout_reason' => 'logout_manual', 'status' => 'closed', 'effective_status' => 'closed',
            'decided_by_name' => null, 'decided_at' => null, 'nama_lokasi' => 'RS');
        // Five successful sessions, including another account/module, are one attendance day.
        foreach (array(array('07:15:00', '08:00:00'), array('08:30:00', '09:15:00'), array('09:30:00', '11:30:00'),
            array('12:00:00', '13:00:00'), array('13:30:00', '16:05:00')) as $index => $times) {
            $this->events[] = array_merge($base, array('id' => (string) ($index + 1), 'login_ref' => 'synthetic-' . $index,
                'logged_in_at' => '2026-10-25 ' . $times[0], 'logout_at' => '2026-10-25 ' . $times[1],
                'simrs_user_id' => $index === 3 ? '22' : '21', 'modul_id' => $index === 3 ? '10' : '4',
                'login_method' => $index === 2 ? 'manual' : ($index === 3 ? 'password' : 'qr'),
                'decided_by_name' => $index === 2 ? 'Admin SDM' : null));
        }
        $this->events[] = array_merge($base, array('id' => '6', 'login_ref' => 'synthetic-overnight',
            'logged_in_at' => '2026-10-24 23:00:00', 'logout_at' => '2026-10-25 01:00:00'));
        $this->events[] = array_merge($base, array('id' => '7', 'login_ref' => 'synthetic-month-before',
            'logged_in_at' => '2026-09-30 23:55:00', 'logout_at' => '2026-10-01 01:00:00'));
        $this->events[] = array_merge($base, array('id' => '8', 'login_ref' => 'synthetic-month-after',
            'logged_in_at' => '2026-11-01 00:00:00', 'logout_at' => '2026-11-01 01:00:00'));
        // Historical doctor is retained even when no longer in the active roster.
        $this->events[] = array_merge($base, array('id' => '9', 'login_ref' => 'synthetic-inactive', 'pegawai_id_simrs' => '12',
            'nama_dokter' => 'dr. Beta', 'logged_in_at' => '2026-10-25 10:00:00', 'logout_at' => null,
            'expires_at' => '2026-10-25 11:00:00', 'status' => 'active', 'effective_status' => 'expired'));
        $this->employees = array(
            array('pegawai_id_simrs' => '11', 'nama' => 'dr. Alfa', 'st_aktif' => 1, 'tipe_pegawai_id' => 1),
            array('pegawai_id_simrs' => '11', 'nama' => 'dr. Alfa', 'st_aktif' => 1, 'tipe_pegawai_id' => 1), // duplicate mapping
            array('pegawai_id_simrs' => '13', 'nama' => 'dr. Gamma', 'st_aktif' => 1, 'tipe_pegawai_id' => 1), // no access
            array('pegawai_id_simrs' => '14', 'nama' => 'Non dokter', 'st_aktif' => 1, 'tipe_pegawai_id' => 2),
            array('pegawai_id_simrs' => '15', 'nama' => 'Tidak aktif', 'st_aktif' => 0, 'tipe_pegawai_id' => 1),
            array('pegawai_id_simrs' => null, 'nama' => 'Belum dipetakan', 'st_aktif' => 1, 'tipe_pegawai_id' => 1)
        );
    }
    public function table_exists($table) { return isset($this->schema[$table]); }
    public function list_fields($table) { return $this->schema[$table]; }
    private function period($start, $end, $ids = array()) {
        return array_values(array_filter($this->events, function ($row) use ($start, $end, $ids) {
            return (int) $row['pegawai_id_simrs'] > 0 && $row['logged_in_at'] >= $start && $row['logged_in_at'] < $end &&
                (!$ids || in_array((string) $row['pegawai_id_simrs'], array_map('strval', $ids), true));
        }));
    }
    private function people($start, $end, $q = '') {
        $items = array();
        foreach ($this->period($start, $end) as $row) $items[$row['pegawai_id_simrs']] = array('pegawai_id_simrs' => $row['pegawai_id_simrs'], 'nama_dokter' => $row['nama_dokter']);
        if ($this->roster) foreach ($this->employees as $employee) {
            if ($employee['st_aktif'] !== 1 || $employee['tipe_pegawai_id'] !== 1 || (int) $employee['pegawai_id_simrs'] <= 0) continue;
            $items[$employee['pegawai_id_simrs']] = array('pegawai_id_simrs' => $employee['pegawai_id_simrs'], 'nama_dokter' => $employee['nama']);
        }
        $items = array_values(array_filter($items, function ($row) use ($q) {
            return $q === '' || stripos($row['nama_dokter'], $q) !== false || $row['pegawai_id_simrs'] === $q;
        }));
        usort($items, function ($a, $b) { return strcmp($a['nama_dokter'], $b['nama_dokter']) ?: ((int) $a['pegawai_id_simrs'] - (int) $b['pegawai_id_simrs']); });
        return $items;
    }
    private function aggregates($start, $end, $now, $ids = array()) {
        $groups = array();
        foreach ($this->period($start, $end, $ids) as $row) {
            $key = $row['pegawai_id_simrs'] . ':' . substr($row['logged_in_at'], 0, 10);
            if (!isset($groups[$key])) $groups[$key] = array();
            $groups[$key][] = $row;
        }
        $result = array();
        foreach ($groups as $rows) {
            usort($rows, function ($a, $b) { return strcmp($a['logged_in_at'], $b['logged_in_at']) ?: ((int) $a['id'] - (int) $b['id']); });
            $last_logout = null; $active = false; $missing = false;
            foreach ($rows as $row) {
                $valid = $row['logout_at'] !== null && $row['logout_at'] >= $row['logged_in_at'];
                if ($valid && ($last_logout === null || $row['logout_at'] > $last_logout)) $last_logout = $row['logout_at'];
                if (!$valid) $missing = true;
                if ($row['status'] === 'active' && ($row['expires_at'] === null || $row['expires_at'] > $now)) $active = true;
            }
            $latest = $rows[count($rows) - 1];
            $result[] = array('pegawai_id_simrs' => $rows[0]['pegawai_id_simrs'], 'attendance_date' => substr($rows[0]['logged_in_at'], 0, 10),
                'first_login_at' => $rows[0]['logged_in_at'], 'last_logout_at' => $last_logout, 'session_count' => count($rows),
                'manual_session_count' => count(array_filter($rows, function ($r) { return $r['login_method'] === 'manual'; })),
                'qr_session_count' => count(array_filter($rows, function ($r) { return $r['login_method'] === 'qr'; })),
                'password_session_count' => count(array_filter($rows, function ($r) { return $r['login_method'] === 'password'; })),
                'has_active_session' => $active ? 1 : 0, 'has_unrecorded_logout' => $missing ? 1 : 0,
                'latest_session_missing' => $latest['logout_at'] === null || $latest['logout_at'] < $latest['logged_in_at'] ? 1 : 0);
        }
        return $result;
    }
    public function query($sql, $bindings = array()) {
        attendance_check(preg_match('/^SELECT\s/i', $sql) === 1, 'every query is read-only SELECT');
        $this->calls[] = array('sql' => $sql, 'bindings' => $bindings);
        if (strpos($sql, 'AS tolerance_date') !== false) {
            $groups = array();
            foreach ($this->period($bindings[0], $bindings[1], array_slice($bindings, 2)) as $row) {
                if (!in_array($row['login_method'], array('manual', 'qr'), true)) continue;
                $date = substr($row['logged_in_at'], 0, 10); $key = $row['pegawai_id_simrs'] . ':' . $date;
                if (!isset($groups[$key])) $groups[$key] = array('pegawai_id_simrs' => $row['pegawai_id_simrs'],
                    'tolerance_date' => $date, 'has_manual' => 0, 'has_qr' => 0);
                $groups[$key][$row['login_method'] === 'qr' ? 'has_qr' : 'has_manual'] = 1;
            }
            ksort($groups, SORT_STRING); return new AttendanceResult(array_values($groups));
        }
        if (strpos($sql, 'SELECT NOW()') === 0) $kind = 'clock';
        elseif (strpos($sql, 'SELECT COLUMN_NAME') === 0) $kind = 'schema';
        elseif (strpos($sql, 'SELECT COUNT(DISTINCT') === 0) $kind = 'summary';
        elseif (strpos($sql, 'SELECT c.pegawai_id_simrs') === 0) $kind = 'people';
        elseif (strpos($sql, 'SELECT r.pegawai_id_simrs') === 0) $kind = 'aggregate';
        elseif (strpos($sql, 'SELECT r.id,') === 0) $kind = 'sessions';
        else throw new Exception('Unexpected fixture query');
        if ($kind === $this->fail) return false;
        if ($kind === 'clock') return new AttendanceResult(array(array('server_time' => $this->clock)));
        if ($kind === 'schema') return new AttendanceResult($this->roster ? array_map(function ($column) {
            return array('COLUMN_NAME' => $column);
        }, array('PEGAWAI_ID_SIMRS', 'nama', 'st_aktif', 'tipe_pegawai_id')) : array());
        if ($kind === 'aggregate') return new AttendanceResult($this->aggregates($bindings[1], $bindings[2], $bindings[0], array_slice($bindings, 3)));
        if ($kind === 'summary') {
            $people = $this->people($bindings[0], $bindings[1], count($bindings) > 5 ? $bindings[count($bindings) - 1] : '');
            $ids = array_column($people, 'pegawai_id_simrs');
            $days = $ids ? $this->aggregates($bindings[0], $bindings[1], $bindings[2], $ids) : array();
            $present = array(); $sessions = 0; $unfinished = 0;
            foreach ($days as $day) {
                $present[$day['pegawai_id_simrs']] = true; $sessions += $day['session_count'];
                if ($day['has_active_session'] || $day['latest_session_missing']) $unfinished++;
            }
            return new AttendanceResult(array(array('total_doctors' => count($people), 'present_doctors' => count($present),
                'attendance_days' => count($days), 'total_sessions' => $sessions, 'unfinished_days' => $unfinished)));
        }
        if ($kind === 'people') {
            $people = $this->people($bindings[0], $bindings[1], strpos($sql, 'c.nama_dokter LIKE') !== false ? $bindings[count($bindings) - 1] : '');
            if (strpos($sql, 'WHERE c.pegawai_id_simrs = ?') !== false) {
                $id = $bindings[count($bindings) - 1];
                return new AttendanceResult(array_values(array_filter($people, function ($row) use ($id) { return $row['pegawai_id_simrs'] === $id; })));
            }
            preg_match('/LIMIT ([0-9]+) OFFSET ([0-9]+)/', $sql, $matches);
            return new AttendanceResult(array_slice($people, (int) $matches[2], (int) $matches[1]));
        }
        $sessions = $this->period($bindings[1], $bindings[2], array($bindings[3]));
        usort($sessions, function ($a, $b) { return strcmp($a['logged_in_at'], $b['logged_in_at']) ?: ((int) $a['id'] - (int) $b['id']); });
        preg_match('/LIMIT ([0-9]+) OFFSET ([0-9]+)/', $sql, $matches);
        return new AttendanceResult(array_slice($sessions, (int) $matches[2], (int) $matches[1]));
    }
}
class AttendanceHarness extends Rekap_absensi_dokter_model { public function __construct($db) { $this->db = $db; } }
function attendance_model() { $db = new AttendanceDB(); return array(new AttendanceHarness($db), $db); }
function attendance_doctor($data, $id) { foreach ($data['rows'] as $row) if ($row['pegawai_id_simrs'] === $id) return $row; return null; }

$filters = Rekap_absensi_dokter_model::normalize_filters('harian', array(), '2026-10-25');
attendance_check($filters === array('q' => '', 'page' => 1, 'per_page' => 20, 'date' => '2026-10-25',
    'date_from' => '2026-10-25', 'date_to' => '2026-10-25'), 'daily defaults are today, twenty doctors');
attendance_check(Rekap_absensi_dokter_model::normalize_filters('bulanan', array(), '2026-10-25')['month'] === '2026-10', 'monthly default is WIB calendar month');
date_default_timezone_set('Europe/Berlin');
$jakarta = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
attendance_check(Rekap_absensi_dokter_model::normalize_filters('harian', array())['date'] === $jakarta->format('Y-m-d'), 'default date is independent of host timezone');
date_default_timezone_set('Asia/Jakarta');
foreach (array(array('date' => '2026-02-29'), array('date' => '2026-1-01'), array('date' => '0000-01-01'), array('date' => '9999-12-31'),
    array('date' => array()), array('q' => "\xFF"), array('q' => "Dokter\0"), array('q' => str_repeat('é', 101)),
    array('page' => 0), array('page' => 1000001), array('page' => '01'), array('page' => '1; DELETE'), array('per_page' => 100),
    array('q' => array('bad'))) as $input) attendance_invalid('harian', $input, 'invalid daily filter rejected');
foreach (array('2026-13', '2026-2', '9999-12', '0000-01') as $month) attendance_invalid('bulanan', array('month' => $month), 'invalid monthly filter rejected');
attendance_invalid('other', array(), 'only harian and bulanan modes accepted');
attendance_check(Rekap_absensi_dokter_model::normalize_filters('bulanan', array('month' => '2024-02', 'q' => str_repeat('é', 100)))['month'] === '2024-02', 'leap month and 100 UTF8 characters accepted');

list($model, $db) = attendance_model();
$data = $model->listing('harian', array('date' => '2026-10-25'));
attendance_check($data['ready'] && $data['roster_available'] && $data['server_time'] === $db->clock, 'daily report uses canonical data and database clock');
attendance_check($data['summary'] === array('total_doctors' => 3, 'present_doctors' => 2, 'attendance_days' => 2, 'total_sessions' => 6, 'unfinished_days' => 1),
    'summary counts doctor/date attendance separately from sessions and deduplicates roster mapping');
$alfa = attendance_doctor($data, '11'); $day = $alfa['days']['2026-10-25'];
attendance_check($alfa['attendance_days'] === 1 && $alfa['total_sessions'] === 5 && $day['session_count'] === 5, 'five cross-account cross-module successful logins count one day');
attendance_check($day['first_login_at'] === '2026-10-25 07:15:00' && $day['departure_at'] === '2026-10-25 16:05:00', 'jam masuk is first login and jam pulang is last actual logout');
attendance_check($day['attendance_status'] === 'present' && !$day['has_active_session'], 'completed daily status');
attendance_check(attendance_doctor($data, '13')['days'] === array() && attendance_doctor($data, '13')['attendance_days'] === 0,
    'mapped active doctor with no sessions is retained without fabricated absence');
attendance_check(attendance_doctor($data, '12') !== null && attendance_doctor($data, '14') === null && attendance_doctor($data, '15') === null,
    'historical registry doctor retained while unrelated inactive/non-doctor roster excluded');
$unknown = attendance_doctor($data, '12')['days']['2026-10-25'];
attendance_check($unknown['departure_at'] === null && $unknown['attendance_status'] === 'unrecorded', 'expired session without logout does not invent jam pulang');
attendance_check(count($data['days']) === 1 && $data['days'][0]['weekday'] === 0, 'daily calendar returns its WIB Sunday');

$data = $model->listing('bulanan', array('month' => '2026-10'));
$alfa = attendance_doctor($data, '11');
attendance_check(count($data['days']) === 31 && $data['days'][30]['is_future'] && !$data['days'][24]['is_future'], 'month has proper dates and server-clock future flags');
attendance_check($alfa['attendance_days'] === 2 && $alfa['total_sessions'] === 6, 'multiple dates count attendance days without session inflation');
attendance_check($alfa['days']['2026-10-24']['departure_at'] === '2026-10-25 01:00:00' && !isset($alfa['days']['2026-10-01']), 'overnight belongs login date, previous-month login excluded');
attendance_check($data['summary']['total_sessions'] === 7 && $data['summary']['attendance_days'] === 3, 'half-open month excludes next-month login');
$leap = $model->listing('bulanan', array('month' => '2024-02'));
attendance_check(count($leap['days']) === 29 && $leap['days'][28]['date'] === '2024-02-29', 'leap February is fully represented');

list($model, $db) = attendance_model();
$db->events[4]['status'] = 'active'; $db->events[4]['logout_at'] = null;
$data = $model->listing('harian', array('date' => '2026-10-25')); $day = attendance_doctor($data, '11')['days']['2026-10-25'];
attendance_check($day['departure_at'] === null && $day['last_logout_at'] === '2026-10-25 13:00:00' && $day['has_active_session'] && $day['attendance_status'] === 'active',
    'last earlier logout is not jam pulang while latest session remains active');
$db->events[4]['status'] = 'closed';
$data = $model->listing('harian', array('date' => '2026-10-25'));
attendance_check(attendance_doctor($data, '11')['days']['2026-10-25']['departure_at'] === null, 'closed latest session without actual logout remains unrecorded');
$db->events[4]['logout_at'] = '2026-10-25 16:05:00'; $db->events[1]['logout_at'] = null;
$data = $model->listing('harian', array('date' => '2026-10-25')); $day = attendance_doctor($data, '11')['days']['2026-10-25'];
attendance_check($day['departure_at'] === '2026-10-25 16:05:00' && $day['has_unrecorded_logout'] && !$day['latest_session_missing'], 'earlier historical logout gap does not hide final recorded departure');
$db->events[1]['status'] = 'active';
$data = $model->listing('harian', array('date' => '2026-10-25'));
attendance_check(attendance_doctor($data, '11')['days']['2026-10-25']['departure_at'] === null, 'any nonexpired active session suppresses final departure');
$db->events[1]['expires_at'] = '2026-10-25 09:15:00';
$data = $model->listing('harian', array('date' => '2026-10-25'));
attendance_check(attendance_doctor($data, '11')['days']['2026-10-25']['departure_at'] === '2026-10-25 16:05:00', 'earlier expired gap retains diagnostic while completed latest departure is shown');
$db->events[4]['logout_at'] = '2026-10-25 12:00:00';
$data = $model->listing('harian', array('date' => '2026-10-25')); $day = attendance_doctor($data, '11')['days']['2026-10-25'];
attendance_check($day['departure_at'] === null && $day['latest_session_missing'], 'logout before its login is invalid');

list($model, $db) = attendance_model();
$detail = $model->detail('11', '2026-10-25', array('per_page' => 10));
attendance_check($detail['ready'] && count($detail['rows']) === 5 && $detail['pagination']['total'] === 5 && $detail['attendance']['session_count'] === 5, 'date drilldown returns all actual session context');
attendance_check($detail['rows'][0]['logged_in_at'] === '2026-10-25 07:15:00' && $detail['rows'][4]['logout_at'] === '2026-10-25 16:05:00', 'history is in stable chronological order');
attendance_check($detail['rows'][2]['login_method'] === 'manual' && $detail['rows'][2]['decided_by_name'] === 'Admin SDM' &&
    $detail['rows'][3]['modul_id'] === '10' && $detail['rows'][3]['simrs_user_id'] === '22', 'QR SDM password methods and account/module/IP context are preserved');
attendance_check($model->detail('13', '2026-10-25')['attendance'] === null, 'no-access date drilldown has no fabricated session or timestamp');
foreach (array('0', '-1', '2147483648', array('11')) as $id) {
    try { $model->detail($id, '2026-10-25'); attendance_check(false, 'invalid doctor rejected'); }
    catch (InvalidArgumentException $error) { attendance_check(true, 'invalid doctor rejected'); }
}

// SQL invariants supplement the business fixtures: grouping, binding, identity, pagination, and no hidden writes.
$model->listing('harian', array('date' => '2026-10-25'));
$all_sql = implode("\n", array_column($db->calls, 'sql'));
attendance_check(strpos($all_sql, 'e.st_aktif = 1 AND e.tipe_pegawai_id = 1') !== false && strpos($all_sql, 'GROUP BY e.PEGAWAI_ID_SIMRS') !== false,
    'roster SQL strictly selects doctors and deduplicates mapped identities');
attendance_check(strpos($all_sql, 'GROUP BY r.pegawai_id_simrs, DATE(r.logged_in_at)') !== false && strpos($all_sql, 'MIN(r.logged_in_at)') !== false &&
    strpos($all_sql, 'MAX(CASE WHEN r.logout_at >= r.logged_in_at THEN r.logout_at ELSE NULL END)') !== false, 'SQL aggregates by doctor and login date using true timestamps');
attendance_check(strpos($all_sql, 'newer.id > r.id') !== false && strpos($all_sql, 'newer.logged_in_at > r.logged_in_at') !== false, 'latest-session check is deterministic for simultaneous logins');
attendance_check(strpos($all_sql, 'r.pegawai_id_simrs IN (?)') !== false && strpos($all_sql, 'ORDER BY c.nama_dokter ASC, c.pegawai_id_simrs ASC LIMIT') !== false,
    'doctor IDs are paginated before selected day aggregation');
foreach (array('rq', 'q', 'm') as $alias) attendance_check(strpos($all_sql, $alias . '.id = (SELECT MAX(' . $alias . '_pick.id)') !== false &&
    strpos($all_sql, $alias . '_pick.karyawan_id = r.karyawan_id') !== false && strpos($all_sql, $alias . '_pick.pegawai_id_simrs = r.pegawai_id_simrs') !== false &&
    strpos($all_sql, $alias . '_pick.simrs_user_id = r.simrs_user_id') !== false, 'duplicate optional audit cannot multiply or misattribute sessions: ' . $alias);
attendance_check(strpos($all_sql, "AND r.login_method = 'qr'") !== false && strpos($all_sql, "AND r.login_method = 'manual'") !== false, 'method-specific optional audit attribution');
attendance_check(!preg_match('/SELECT\s+\*|session_token_hash|browser_token_hash|\bNIK\b|\bNIP\b/i', $all_sql), 'projection excludes credentials and identity numbers');

list($model, $db) = attendance_model();
$model->listing('bulanan', array('month' => '2026-10', 'q' => "Dokter_100%! O'Reilly"));
$summary = $db->calls[2];
attendance_check(strpos($summary['sql'], "O'Reilly") === false && strpos($summary['sql'], "LIKE ? ESCAPE '!'") !== false, 'name filter is bound, escaped literally');
attendance_check($summary['bindings'] === array('2026-10-01 00:00:00', '2026-11-01 00:00:00', $db->clock,
    '2026-10-01 00:00:00', '2026-11-01 00:00:00', "%Dokter!_100!%!! O'Reilly%", "Dokter_100%! O'Reilly"), 'period clock and literal-search bindings follow SQL placeholder order');

list($model, $db) = attendance_model(); $db->roster = false;
$data = $model->listing('harian', array('date' => '2026-10-25'));
attendance_check($data['ready'] && !$data['roster_available'] && $data['summary']['total_doctors'] === 2, 'missing optional roster falls back to real historical registry doctors');
list($model, $db) = attendance_model();
$db->schema = array('simrs_active_sessions' => $db->schema['simrs_active_sessions']);
$data = $model->listing('harian', array('date' => '2026-10-25'));
attendance_check($data['ready'] && strpos(implode("\n", array_column($db->calls, 'sql')), 'LEFT JOIN simrs_login_requests') === false, 'missing optional audit schema does not block canonical attendance');
foreach (array('clock', 'schema', 'summary', 'people', 'aggregate') as $failure) {
    list($model, $db) = attendance_model(); $db->fail = $failure;
    $data = $model->listing('harian', array('date' => '2026-10-25'));
    attendance_check(!$data['ready'] && $data['setup_message'] && !$data['rows'] && $data['summary']['total_sessions'] === 0, 'query failure is unavailable, never partial empty-success: ' . $failure);
}
foreach (array('clock', 'schema', 'people', 'aggregate', 'sessions') as $failure) {
    list($model, $db) = attendance_model(); $db->fail = $failure;
    $data = $model->detail('11', '2026-10-25');
    attendance_check(!$data['ready'] && !$data['rows'] && $data['attendance'] === null && $data['pagination']['total'] === 0, 'detail query failure clears partial timestamps: ' . $failure);
}
list($model, $db) = attendance_model(); $db->schema['simrs_active_sessions'] = array('id');
attendance_check(!$model->listing('harian')['ready'] && !$db->calls, 'incomplete required schema cannot report a false zero attendance');
list($model, $db) = attendance_model();
for ($id = 20; $id <= 42; $id++) $db->employees[] = array('pegawai_id_simrs' => (string) $id, 'nama' => 'dr. Zeta ' . $id, 'st_aktif' => 1, 'tipe_pegawai_id' => 1);
$data = $model->listing('harian', array('date' => '2026-10-25', 'page' => 999999, 'per_page' => 10));
attendance_check($data['pagination']['page'] === 3 && $data['pagination']['total'] === 26 && $data['pagination']['has_previous'] && !$data['pagination']['has_next'] && count($data['rows']) === 6,
    'doctor pagination clamps large requests and does not alter full summary');
$db->events = array_fill(0, 25, $db->events[0]);
foreach ($db->events as $i => &$event) { $event['id'] = (string) ($i + 1); } unset($event);
$detail = $model->detail('11', '2026-10-25', array('page' => 999999, 'per_page' => 10));
attendance_check($detail['pagination']['page'] === 3 && count($detail['rows']) === 5 && $detail['attendance']['session_count'] === 25,
    'detail session pagination retains full-day summary');
$source = file_get_contents(__DIR__ . '/../../application/models/Rekap_absensi_dokter_model.php');
attendance_check(!preg_match('/\b(INSERT\s+INTO|UPDATE\s+simrs|DELETE\s+FROM|ALTER\s+TABLE|CREATE\s+TABLE|FOR\s+UPDATE)\b/i', $source), 'new recap model cannot persist, lock, or change authentication flows');
// A daily range preserves one attendance per doctor/date and full-month policy context.
foreach (array(array('date_from' => '2026-10-26', 'date_to' => '2026-10-25'),
    array('date_from' => '2026-02-29'), array('date_to' => array()),
    array('date_from' => '2026-01-01', 'date_to' => '2026-04-03')) as $bad) {
    attendance_invalid('harian', $bad, 'invalid or oversized daily date range rejected');
}
list($model, $db) = attendance_model();
$base = $db->events[0]; $db->events = array();
foreach (array('01', '03', '05', '07', '09', '11', '13', '15') as $index => $day_number) {
    $db->events[] = array_merge($base, array('id' => (string) ($index + 1), 'login_method' => 'manual',
        'logged_in_at' => '2026-10-' . $day_number . ' 07:00:00', 'logout_at' => '2026-10-' . $day_number . ' 16:00:00'));
}
$db->events[] = array_merge($db->events[7], array('id' => '9', 'logged_in_at' => '2026-10-15 17:00:00', 'logout_at' => '2026-10-15 18:00:00'));
$report = $model->listing('harian', array('date_from' => '2026-10-15', 'date_to' => '2026-10-15', 'q' => 'Alfa'));
$doctor = attendance_doctor($report, '11'); $day = $doctor['days']['2026-10-15'];
attendance_check($day['attendance_method_status'] === 'manual_over' && $day['assistance_day_number'] === 8
    && $day['session_count'] === 2 && $doctor['violation_days'] === 1 && $doctor['attendance_days'] === 1,
    'eighth distinct date is red even when earlier seven dates lie outside visible daily range; repeats count once');
$earlier = $model->listing('harian', array('date' => '2026-10-13', 'q' => 'Alfa'));
attendance_check(attendance_doctor($earlier, '11')['days']['2026-10-13']['attendance_method_status'] === 'manual_within'
    && attendance_doctor($earlier, '11')['days']['2026-10-13']['assistance_day_number'] === 7,
    'seventh assisted date remains yellow');
$db->events[] = array_merge($base, array('id' => '10', 'login_method' => 'qr',
    'logged_in_at' => '2026-10-15 19:00:00', 'logout_at' => '2026-10-15 20:00:00'));
$mixed = $model->listing('harian', array('date' => '2026-10-15', 'q' => 'Alfa'));
$doctor = attendance_doctor($mixed, '11'); $day = $doctor['days']['2026-10-15'];
attendance_check($day['attendance_method_status'] === 'qr' && $day['assistance_day_number'] === null
    && !$day['tolerance_used'] && $day['manual_session_count'] === 2 && $doctor['qr_days'] === 1
    && $doctor['violation_days'] === 0 && $doctor['tolerance']['used_days'] === 7,
    'any QR turns mixed date green, excludes tolerance and preserves raw manual/session history');
$db->events[] = array_merge($base, array('id' => '11', 'login_method' => 'manual',
    'logged_in_at' => '2026-11-01 07:00:00', 'logout_at' => '2026-11-01 16:00:00'));
$range = $model->listing('harian', array('date_from' => '2026-10-13', 'date_to' => '2026-11-01', 'q' => 'Alfa'));
$doctor = attendance_doctor($range, '11');
attendance_check($range['ready'] && count($range['days']) === 20 && $range['filters']['date'] === '2026-10-13'
    && array_keys($doctor['days']) === array('2026-10-13', '2026-10-15', '2026-11-01'),
    'inclusive range returns actual doctor dates and keeps legacy date alias');
attendance_check($doctor['days']['2026-11-01']['assistance_day_number'] === 1
    && $doctor['days']['2026-11-01']['attendance_method_status'] === 'manual_within'
    && $doctor['tolerance_by_month']['2026-10']['used_days'] === 7
    && $doctor['tolerance_by_month']['2026-11']['used_days'] === 1
    && $doctor['qr_days'] === 1 && $doctor['tolerance_days'] === 2 && $doctor['violation_days'] === 0,
    'month transition resets date ordinal and row totals cover only dates in selected range');
$detail = $model->detail('11', '2026-10-15', array('date_from' => '2026-10-01', 'date_to' => '2026-11-01'));
attendance_check($detail['ready'] && $detail['date'] === '2026-10-15' && $detail['attendance']['session_count'] === 3
    && $detail['attendance']['attendance_method_status'] === 'qr', 'detail remains exact clicked date despite surrounding range');

echo 'PASS ' . $attendance_assertions . " doctor attendance model assertions\n";
