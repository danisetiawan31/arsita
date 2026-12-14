<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Synthetic report source only. Never bootstrap an application or configured connection.
define('BASEPATH', __DIR__);
date_default_timezone_set('Asia/Jakarta');
class CI_Model { public $db; public function __construct() {} }
require __DIR__ . '/../../application/models/Rekap_absensi_dokter_model.php';
require __DIR__ . '/../../application/libraries/Doctor_attendance_excel.php';

$reporting_assertions = 0;
function reporting_check($condition, $label) {
    global $reporting_assertions; $reporting_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $label);
}
class ReportingResult {
    private $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function row_array() { return $this->rows ? $this->rows[0] : null; }
    public function result_array() { return $this->rows; }
}
class ReportingDB {
    public $calls = array(); public $fail_tolerance = false; public $clock = '2026-10-25 17:00:00';
    public function table_exists($table) { return in_array($table, array('simrs_active_sessions', 'simrs_access_manual_requests'), true); }
    public function list_fields($table) {
        if ($table === 'simrs_active_sessions') return array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'modul_id',
            'nama_modul', 'unit_id', 'ruang_id', 'nama_unit', 'nama_ruang', 'login_method', 'client_ip', 'client_user_agent', 'logged_in_at',
            'last_seen_at', 'expires_at', 'logout_at', 'logout_reason', 'status');
        return array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'nama_dokter', 'nama_user',
            'decided_by_name', 'decided_at', 'reason', 'decision_note');
    }
    public function query($sql, array $bindings) {
        reporting_check(strpos($sql, 'SELECT ') === 0, 'recap queries never mutate access or attendance');
        $this->calls[] = array($sql, $bindings);
        if (strpos($sql, 'SELECT NOW()') === 0) return new ReportingResult(array(array('server_time' => $this->clock)));
        if (strpos($sql, 'SELECT COLUMN_NAME') === 0) return new ReportingResult(array_map(function ($field) {
            return array('COLUMN_NAME' => $field);
        }, array('pegawai_id_simrs', 'nama', 'st_aktif', 'tipe_pegawai_id')));
        if (strpos($sql, 'AS tolerance_date') !== false) {
            reporting_check($bindings[0] === '2026-10-01 00:00:00' && $bindings[1] === '2026-11-01 00:00:00', 'daily/monthly tolerance always reads full selected month');
            reporting_check(strpos($sql, 'nama_dokter') === false && strpos($sql, 'LIKE') === false, 'name filter does not truncate doctor tolerance dates');
            if ($this->fail_tolerance) return false;
            return new ReportingResult(array(
                array('pegawai_id_simrs' => '11', 'tolerance_date' => '2026-10-03', 'has_manual' => 1, 'has_qr' => 0),
                array('pegawai_id_simrs' => '11', 'tolerance_date' => '2026-10-04', 'has_manual' => 1, 'has_qr' => 0),
                array('pegawai_id_simrs' => '11', 'tolerance_date' => '2026-10-25', 'has_manual' => 1, 'has_qr' => 0)));
        }
        if (strpos($sql, 'SELECT COUNT(DISTINCT') === 0) return new ReportingResult(array(array('total_doctors' => 2,
            'present_doctors' => 1, 'attendance_days' => 1, 'total_sessions' => 5, 'unfinished_days' => 0)));
        if (strpos($sql, 'SELECT c.pegawai_id_simrs') === 0) {
            $rows = array(array('pegawai_id_simrs' => '11', 'nama_dokter' => 'dr. Synthetic Alfa'),
                array('pegawai_id_simrs' => '12', 'nama_dokter' => 'dr. Synthetic Beta'));
            return new ReportingResult(strpos($sql, 'WHERE c.pegawai_id_simrs = ?') !== false ? array($rows[0]) : $rows);
        }
        if (strpos($sql, 'SELECT r.pegawai_id_simrs') === 0) {
            reporting_check(strpos($sql, "SUM(CASE WHEN r.login_method = 'manual' THEN 1 ELSE 0 END) AS manual_session_count") !== false, 'attendance aggregate counts manual sessions without changing count-all');
            return new ReportingResult(array(array('pegawai_id_simrs' => '11', 'attendance_date' => '2026-10-25',
                'first_login_at' => '2026-10-25 07:15:00', 'last_logout_at' => '2026-10-25 16:05:00', 'session_count' => 5,
                'manual_session_count' => 4, 'qr_session_count' => 0, 'password_session_count' => 1,
                'has_active_session' => 0, 'has_unrecorded_logout' => 0, 'latest_session_missing' => 0)));
        }
        if (strpos($sql, 'SELECT r.id,') === 0) {
            reporting_check(strpos($sql, 'm.reason AS reason') !== false && strpos($sql, 'm.decision_note AS decision_note') !== false, 'manual session history includes reason and SDM decision note');
            return new ReportingResult(array(array('id' => 1, 'login_ref' => 'synthetic', 'karyawan_id' => 101,
                'pegawai_id_simrs' => 11, 'simrs_user_id' => 21, 'modul_id' => 4, 'unit_id' => 3, 'ruang_id' => null,
                'login_method' => 'manual', 'reason' => 'HP tertinggal', 'decision_note' => 'Identitas diperiksa', 'decided_by_name' => 'Admin SDM')));
        }
        throw new Exception('Unexpected fixture query');
    }
}
function reporting_model($db) {
    $reflection = new ReflectionClass('Rekap_absensi_dokter_model');
    $model = $reflection->newInstanceWithoutConstructor(); $model->db = $db;
    return $model;
}
$db = new ReportingDB(); $model = reporting_model($db);
$daily = $model->listing('harian', array('date' => '2026-10-25', 'q' => 'Synthetic'));
reporting_check($daily['ready'] && count($daily['rows']) === 2, 'daily recap remains available with tolerance');
$doctor = $daily['rows'][0]; $day = $doctor['days']['2026-10-25'];
reporting_check($doctor['tolerance']['used_days'] === 3 && $doctor['tolerance']['usage_percent'] === 43, 'daily recap shows full-month usage');
reporting_check($day['session_count'] === 5 && $day['manual_session_count'] === 4 && $day['tolerance_used'], 'repeated assisted sessions mark just one attendance date');
reporting_check($day['attendance_method_status'] === 'manual_within' && $day['assistance_day_number'] === 3
    && $doctor['tolerance_days'] === 1 && $doctor['violation_days'] === 0, 'report carries yellow tolerated date and exact monthly ordinal');
reporting_check($doctor['attendance_days'] === 1 && $daily['summary']['attendance_days'] === 1, 'new policy leaves attendance total unchanged');
reporting_check($day['first_login_at'] === '2026-10-25 07:15:00' && $day['departure_at'] === '2026-10-25 16:05:00', 'arrival and departure rules unchanged');
reporting_check($daily['rows'][1]['tolerance']['available'] && $daily['rows'][1]['tolerance']['used_days'] === 0 && !$daily['rows'][1]['days'], 'mapped doctor with no access keeps zero of seven without manufactured attendance');
$batches = array_filter($db->calls, function ($call) { return strpos($call[0], 'AS tolerance_date') !== false; });
reporting_check(count($batches) === 1, 'one batch tolerance query per report page');
$monthly = $model->listing('bulanan', array('month' => '2026-10'));
reporting_check($monthly['ready'] && $monthly['rows'][0]['tolerance']['period'] === '2026-10', 'monthly recap carries selected month usage');
$detail = $model->detail(11, '2026-10-25');
reporting_check($detail['ready'] && $detail['tolerance']['used_days'] === 3 && $detail['attendance']['tolerance_used'], 'date detail carries tolerance and day flags');
reporting_check($detail['rows'][0]['reason'] === 'HP tertinggal' && $detail['rows'][0]['decided_by_name'] === 'Admin SDM', 'date detail explains why and by whom manual login was approved');
$db->fail_tolerance = true;
$unavailable = $model->listing('harian', array('date' => '2026-10-25'));
reporting_check($unavailable['ready'] && !$unavailable['rows'][0]['tolerance']['available'] && $unavailable['rows'][0]['tolerance']['used_days'] === null, 'tolerance query failure never becomes fake zero or hide attendance');

$reflection = new ReflectionClass('Doctor_attendance_excel');
$sanitize = $reflection->getMethod('rows'); $sanitize->setAccessible(true);
$clean = $sanitize->invoke(null, $daily['rows'], array('2026-10-25'));
reporting_check($clean[0]['days']['2026-10-25']['tolerance_used'] && $clean[0]['tolerance']['used_days'] === 3, 'Excel normalization preserves day flag and real usage');
$label = $reflection->getMethod('tolerance_label'); $label->setAccessible(true);
reporting_check($label->invoke(null, $clean[0]['tolerance']) === '3 hari bantuan; 0 hari pelanggaran', 'Excel counts assistance and violation days without a blocking quota');
reporting_check($label->invoke(null, null) === 'Penggunaan bantuan belum dapat dimuat', 'Excel missing usage is explicit rather than zero');
$malicious = $daily['rows']; $malicious[0]['tolerance']['used_days'] = '=HYPERLINK("https://example.invalid")';
try { $sanitize->invoke(null, $malicious, array('2026-10-25')); reporting_check(false, 'invalid Excel count rejected'); }
catch (InvalidArgumentException $error) { reporting_check($error->getMessage() === 'EXCEL_INVALID_REPORT', 'invalid Excel count rejected'); }
echo 'PASS tolerance_reporting ' . $reporting_assertions . " assertions\n";
