<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Isolated controller/auth fixtures. No application bootstrap or real data writes.
define('BASEPATH', __DIR__);
date_default_timezone_set('Asia/Jakarta');
class CI_Model { public function __construct() {} }
class CI_Controller { public function __construct() {} }
require __DIR__ . '/../../application/models/Simrs_manual_access_model.php';
require __DIR__ . '/../../application/models/Rekap_absensi_dokter_model.php';
require __DIR__ . '/../../application/controllers/admin/Rekap_absensi_dokter.php';

$attendance_admin_assertions = 0;
function attendance_admin_check($condition, $message) {
    global $attendance_admin_assertions;
    $attendance_admin_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
class AttendanceAdminSession {
    public $values; public $destroyed = false;
    public function __construct() {
        $this->values = array('login' => true, 'admin_login' => true, 'admin_id' => 7,
            'user_id' => 7, 'role' => 'admin', 'session_token' => str_repeat('a', 64));
    }
    public function userdata($name) { return array_key_exists($name, $this->values) ? $this->values[$name] : null; }
    public function set_userdata($name, $value) { throw new Exception('Attendance reports must not write session state.'); }
    public function sess_destroy() { $this->destroyed = true; $this->values = array(); }
}
class AttendanceAdminRedirect extends RuntimeException {}
function redirect($path) { throw new AttendanceAdminRedirect($path); }
function site_url($path = '') { return '/absen_qr_dev/index.php/' . $path; }
class AttendanceAdminInput {
    public $verb = 'GET'; public $query = array();
    public function method() { return strtolower($this->verb); }
    public function get($name, $filter = false) { return array_key_exists($name, $this->query) ? $this->query[$name] : null; }
    public function post($name, $filter = false) { throw new Exception('Reports must not read mutation parameters.'); }
}
class AttendanceAdminOutput {
    public $http = 200; public $body; public $raw; public $content_type; public $headers = array();
    public function set_content_type($type, $charset = null) { $this->content_type = $type; return $this; }
    public function set_status_header($status) { $this->http = $status; return $this; }
    public function set_header($header) { $this->headers[] = $header; return $this; }
    public function set_output($body) { $this->raw = $body; $this->body = json_decode($body, true); return $this; }
}
class AttendanceAdminLoad {
    public $view; public $values;
    public function view($view, array $values) { $this->view = $view; $this->values = $values; return $values; }
}
class AttendanceAdminAuthService {
    public $reads = array(); public $user;
    public function __construct() {
        $this->user = array('id' => 7, 'fullname' => 'Admin SDM Fixture', 'role' => 'admin',
            'token' => str_repeat('a', 64), 'mfa_enabled' => 1, 'mfa_configured' => 1);
    }
    public function admin_user($id, $lock = false) { $this->reads[] = array($id, $lock); return $this->user; }
}
class AttendanceAdminReadService {
    public $calls = array(); public $failure; public $ready = true; public $handler;
    public function listing($mode, array $filters) {
        $this->calls[] = array('listing', $mode, $filters);
        if ($this->failure) throw new RuntimeException($this->failure);
        if ($this->handler) return call_user_func($this->handler, $mode, $filters);
        return array('ready' => $this->ready, 'mode' => $mode, 'filters' => $filters,
            'rows' => array(), 'setup_message' => $this->ready ? null : 'Data absensi belum tersedia.');
    }
    public function detail($id, $date, array $paging) {
        $this->calls[] = array('detail', $id, $date, $paging);
        if ($this->failure) throw new RuntimeException($this->failure);
        return array('ready' => $this->ready, 'pegawai_id_simrs' => $id, 'date' => $date,
            'rows' => array(), 'pagination' => $paging);
    }
}
class AttendanceAdminController extends Rekap_absensi_dokter {
    public $input; public $output; public $session; public $load; public $manual_access; public $doctor_attendance;
    public $exports = array(); public $export_failure;
    public function __construct() {
        $this->input = new AttendanceAdminInput(); $this->output = new AttendanceAdminOutput();
        $this->session = new AttendanceAdminSession(); $this->load = new AttendanceAdminLoad();
        $this->manual_access = new AttendanceAdminAuthService(); $this->doctor_attendance = new AttendanceAdminReadService();
    }
    public function call_action($action, $verb = 'GET', array $query = array()) {
        $this->input->verb = $verb; $this->input->query = $query; $this->output = new AttendanceAdminOutput();
        try { $this->$action(); }
        catch (AttendanceAdminRedirect $redirect) { $this->output->http = 302; $this->output->headers[] = 'Location: ' . $redirect->getMessage(); }
        return $this->output->body;
    }
    protected function excel_binary($mode, array $report) {
        $this->exports[] = array($mode, $report);
        if ($this->export_failure) throw new RuntimeException($this->export_failure);
        return "PK\x03\x04fixture-workbook";
    }
}
function attendance_admin_query($action) {
    return $action === 'detail' ? array('pegawai_id_simrs' => '22', 'date' => '2026-10-25') : array();
}

foreach (array('index', 'harian', 'bulanan', 'data', 'detail', 'export_excel') as $action) {
    foreach (array('POST', 'PUT', 'DELETE', 'HEAD') as $verb) {
        $controller = new AttendanceAdminController(); $controller->call_action($action, $verb, attendance_admin_query($action));
        attendance_admin_check($controller->output->http === 405 && !$controller->doctor_attendance->calls
            && !$controller->manual_access->reads, $action . ' rejects ' . $verb . ' before reading data');
    }
    foreach (array(array('login', false), array('login', 'false'), array('admin_login', false), array('admin_id', null),
        array('admin_id', array('7')), array('user_id', 8), array('role', 'user'), array('session_token', 'short')) as $case) {
        $controller = new AttendanceAdminController(); $controller->session->values[$case[0]] = $case[1];
        $controller->call_action($action, 'GET', attendance_admin_query($action));
        attendance_admin_check(in_array($controller->output->http, array(401, 403, 302), true) && !$controller->doctor_attendance->calls,
            $action . ' requires full admin authentication: ' . $case[0]);
    }
    foreach (array('role' => 'user', 'token' => str_repeat('z', 64), 'mfa_enabled' => 0, 'mfa_configured' => 0, 'id' => 8) as $field => $invalid) {
        $controller = new AttendanceAdminController(); $controller->manual_access->user[$field] = $invalid;
        $controller->call_action($action, 'GET', attendance_admin_query($action));
        attendance_admin_check(in_array($controller->output->http, array(401, 403, 302), true) && !$controller->doctor_attendance->calls
            && count($controller->manual_access->reads) === 1, $action . ' checks fresh admin security: ' . $field);
    }
    $controller = new AttendanceAdminController(); $controller->manual_access->user = null;
    $controller->call_action($action, 'GET', attendance_admin_query($action));
    attendance_admin_check(in_array($controller->output->http, array(401, 403, 302), true) && !$controller->doctor_attendance->calls,
        $action . ' blocks removed admins');
}

foreach (array('index' => 'harian', 'harian' => 'harian', 'bulanan' => 'bulanan') as $action => $mode) {
    $query = $mode === 'harian' ? array('date' => '2026-10-24', 'q' => '  Dokter Fixture  ', 'page' => '2', 'per_page' => '10') :
        array('month' => '2026-10', 'q' => '  Dokter Fixture  ', 'page' => '2', 'per_page' => '10');
    $controller = new AttendanceAdminController(); $controller->call_action($action, 'GET', $query);
    $filters = Rekap_absensi_dokter::filter_params($mode, $query);
    attendance_admin_check($controller->load->view === 'admin/rekap_absensi_dokter'
        && $controller->load->values['mode'] === $mode && $controller->load->values['admin_name'] === 'Admin SDM Fixture',
        $action . ' renders the correct separate attendance menu');
    attendance_admin_check($controller->doctor_attendance->calls === array(array('listing', $mode, $filters)),
        $action . ' reads a single normalized report');
    attendance_admin_check($controller->manual_access->reads === array(array(7, false)), $action . ' uses no write lock for auth');
}

foreach (array('harian', 'bulanan') as $mode) {
    $query = array('mode' => $mode, 'date' => '2026-10-24', 'month' => '2026-10', 'q' => 'Dokter Fixture', 'per_page' => '50');
    $controller = new AttendanceAdminController(); $response = $controller->call_action('data', 'GET', $query);
    $expected = Rekap_absensi_dokter::filter_params($mode, array_diff_key($query, array('mode' => null)));
    attendance_admin_check($response['status'] === true && $controller->output->http === 200
        && $controller->doctor_attendance->calls === array(array('listing', $mode, $expected)), $mode . ' API passes normalized report filters');
    attendance_admin_check(strpos(json_encode($response), str_repeat('a', 64)) === false && !isset($response['csrf_token']),
        $mode . ' read-only response exposes no session credentials');
}
$controller = new AttendanceAdminController(); $response = $controller->call_action('data');
attendance_admin_check($response['data']['mode'] === 'harian', 'data defaults to the daily menu');
foreach (array('', 'monthly', array('harian'), 1, true) as $mode) {
    $controller = new AttendanceAdminController(); $controller->call_action('data', 'GET', array('mode' => $mode));
    attendance_admin_check($controller->output->http === 400 && !$controller->doctor_attendance->calls, 'invalid report mode rejected');
}
foreach (array(array('date' => '2026-02-29'), array('date' => array('2026-10-24')), array('q' => array('doctor')),
    array('page' => '0'), array('per_page' => '1000')) as $query) {
    $controller = new AttendanceAdminController(); $controller->call_action('harian', 'GET', $query);
    attendance_admin_check($controller->output->http === 400 && !$controller->doctor_attendance->calls, 'daily filter rejected before query');
}
foreach (array(array('month' => '2026-13'), array('month' => array('2026-10'))) as $query) {
    $controller = new AttendanceAdminController(); $controller->call_action('bulanan', 'GET', $query);
    attendance_admin_check($controller->output->http === 400 && !$controller->doctor_attendance->calls, 'monthly filter rejected before query');
}

$detail_query = array('pegawai_id_simrs' => '22', 'date' => '2026-10-24', 'page' => '2', 'per_page' => '10');
$controller = new AttendanceAdminController(); $response = $controller->call_action('detail', 'GET', $detail_query);
attendance_admin_check($response['status'] === true && $controller->doctor_attendance->calls ===
    array(array('detail', '22', '2026-10-24', array('page' => 2, 'per_page' => 10))), 'detail is doctor/date bound and paginated');
foreach (array(array(), array('pegawai_id_simrs' => '22'), array('date' => '2026-10-24'),
    array('pegawai_id_simrs' => '0', 'date' => '2026-10-24'),
    array('pegawai_id_simrs' => '22 OR 1=1', 'date' => '2026-10-24'),
    array('pegawai_id_simrs' => array('22'), 'date' => '2026-10-24'),
    array('pegawai_id_simrs' => '2147483648', 'date' => '2026-10-24'),
    array('pegawai_id_simrs' => '22', 'date' => '2026-02-29'),
    array('pegawai_id_simrs' => '22', 'date' => array('2026-10-24'))) as $query) {
    $controller = new AttendanceAdminController(); $controller->call_action('detail', 'GET', $query);
    attendance_admin_check($controller->output->http === 400 && !$controller->doctor_attendance->calls, 'invalid or absent doctor/date detail rejected');
}

foreach (array('SCHEMA_MISSING' => 503, 'SERVICE_UNAVAILABLE' => 503, 'NOT_FOUND' => 404,
    'Private SQL password fixture-private-value' => 503) as $failure => $status) {
    $controller = new AttendanceAdminController(); $controller->doctor_attendance->failure = $failure;
    $response = $controller->call_action('detail', 'GET', $detail_query);
    attendance_admin_check($controller->output->http === $status && $response['status'] === false && !isset($response['data'])
        && strpos(json_encode($response), 'fixture-private-value') === false, 'model failures use safe bounded responses');
}
$controller = new AttendanceAdminController(); $controller->doctor_attendance->ready = false; $response = $controller->call_action('data');
attendance_admin_check($response['status'] === true && $response['data']['ready'] === false, 'missing data remains explicitly unavailable');
$controller = new AttendanceAdminController(); $controller->call_action('data');
$controller->manual_access->user['token'] = str_repeat('z', 64); $controller->call_action('data');
attendance_admin_check($controller->output->http === 401 && count($controller->manual_access->reads) === 2
    && count($controller->doctor_attendance->calls) === 1, 'refresh rechecks revoked admin session');

$controller = new AttendanceAdminController(); $controller->session->values = array();
$controller->call_action('bulanan');
attendance_admin_check($controller->output->http === 302 && $controller->session->destroyed
    && in_array('Location: admin/login', $controller->output->headers, true) && !$controller->output->raw,
    'expired full-page report session returns to login instead of rendering raw JSON');
$controller = new AttendanceAdminController(); $controller->session->values = array();
$response = $controller->call_action('data');
attendance_admin_check($controller->output->http === 401 && $controller->session->destroyed
    && $response['data']['login_url'] === site_url('admin/login'), 'expired JSON report session supplies login destination');
$controller = new AttendanceAdminController();
$controller->call_action('harian', 'GET', array('date_from' => '2026-10-20', 'date_to' => '2026-10-25'));
attendance_admin_check($controller->doctor_attendance->calls[0][2]['date_from'] === '2026-10-20'
    && $controller->doctor_attendance->calls[0][2]['date_to'] === '2026-10-25', 'daily controller forwards the entire inclusive date range');
$controller = new AttendanceAdminController();
$controller->call_action('detail', 'GET', array('pegawai_id_simrs' => '22', 'date' => '2026-10-25',
    'date_from' => '2026-10-01', 'date_to' => '2026-10-31'));
attendance_admin_check($controller->doctor_attendance->calls[0][2] === '2026-10-25', 'clicked detail date overrides surrounding listing range');

// Export uses the same read-only filters but collects every doctor page before
// creating any workbook or emitting attachment headers.
function attendance_export_part($mode, array $filters, $total = 101, array $summary_changes = array()) {
    $rows = array(); $offset = ($filters['page'] - 1) * 50;
    for ($id = $offset + 1; $id <= min($offset + 50, $total); $id++) {
        $rows[] = array('pegawai_id_simrs' => (string) $id, 'nama_dokter' => 'Dokter Fixture ' . $id,
            'attendance_days' => 0, 'total_sessions' => 0, 'days' => array());
    }
    $first_date = $mode === 'harian' ? $filters['date'] : $filters['month'] . '-01';
    $date = new DateTime($first_date, new DateTimeZone('Asia/Jakarta')); $days = array();
    $number_of_days = $mode === 'harian' ? 1 : (int) $date->format('t');
    for ($i = 0; $i < $number_of_days; $i++) {
        $days[] = array('date' => $date->format('Y-m-d'), 'day' => (int) $date->format('j'),
            'weekday' => (int) $date->format('w'), 'is_future' => false);
        $date->modify('+1 day');
    }
    return array('ready' => true, 'mode' => $mode, 'setup_message' => null, 'rows' => $rows, 'filters' => $filters,
        'roster_available' => true, 'server_time' => '2026-10-25 12:00:00', 'days' => $days,
        'summary' => array_merge(array('total_doctors' => $total, 'present_doctors' => 0,
            'attendance_days' => 0, 'total_sessions' => 0, 'unfinished_days' => 0), $summary_changes),
        'pagination' => array('page' => $filters['page'], 'per_page' => 50, 'total' => $total,
            'total_pages' => max(1, (int) ceil($total / 50)), 'has_previous' => $filters['page'] > 1,
            'has_next' => $filters['page'] * 50 < $total));
}
foreach (array('harian', 'bulanan') as $mode) {
    $controller = new AttendanceAdminController();
    $controller->doctor_attendance->handler = function ($report_mode, $filters) { return attendance_export_part($report_mode, $filters); };
    $query = array('mode' => $mode, 'date' => '2026-10-24', 'month' => '2026-10', 'q' => '  Dokter Fixture  ',
        'page' => array('unsafe-but-ignored'), 'per_page' => '1000000');
    $controller->call_action('export_excel', 'GET', $query);
    attendance_admin_check($controller->output->http === 200 && count($controller->doctor_attendance->calls) === 3,
        $mode . ' export reads all three pages, independently of visible pagination');
    foreach ($controller->doctor_attendance->calls as $index => $call) {
        attendance_admin_check($call[1] === $mode && $call[2]['page'] === $index + 1 && $call[2]['per_page'] === 50
            && $call[2]['q'] === 'Dokter Fixture' && $call[2][$mode === 'harian' ? 'date' : 'month'] === ($mode === 'harian' ? '2026-10-24' : '2026-10'),
            $mode . ' export retains period/name filter and forces bounded page: ' . $index);
    }
    attendance_admin_check(count($controller->exports) === 1 && count($controller->exports[0][1]['rows']) === 101
        && $controller->exports[0][1]['rows'][100]['pegawai_id_simrs'] === '101'
        && $controller->exports[0][1]['filters']['page'] === 1, $mode . ' factory receives every doctor exactly once');
    $period = $mode === 'harian' ? '2026-10-24' : '2026-10';
    attendance_admin_check($controller->output->content_type === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        && in_array('Content-Disposition: attachment; filename="Absensi_Dokter_' . ucfirst($mode) . '_' . $period . '.xlsx"', $controller->output->headers, true)
        && $controller->output->raw === "PK\x03\x04fixture-workbook" && $controller->output->body === null,
        $mode . ' export emits clean XLSX attachment with validated period filename');
    attendance_admin_check($controller->manual_access->reads === array(array(7, false)), $mode . ' export verifies fresh admin/MFA without write lock');
}
$controller = new AttendanceAdminController();
$controller->doctor_attendance->handler = function ($mode, $filters) { return attendance_export_part($mode, $filters, 0); };
$controller->call_action('export_excel', 'GET', array('date_from' => '2026-10-20', 'date_to' => '2026-10-25'));
attendance_admin_check(in_array('Content-Disposition: attachment; filename="Absensi_Dokter_Harian_2026-10-20_sd_2026-10-25.xlsx"',
    $controller->output->headers, true) && $controller->exports[0][1]['filters']['date_to'] === '2026-10-25',
    'daily Excel includes both date limits in filters and filename');
$controller = new AttendanceAdminController();
$controller->doctor_attendance->handler = function ($mode, $filters) { return attendance_export_part($mode, $filters, 0); };
$controller->call_action('export_excel');
attendance_admin_check($controller->output->http === 200 && count($controller->exports) === 1
    && $controller->exports[0][0] === 'harian' && !$controller->exports[0][1]['rows']
    && count($controller->doctor_attendance->calls) === 1, 'empty export is a valid daily workbook with one read');
foreach (array(array('mode' => array('harian')), array('mode' => 'other'), array('date' => '2026-02-29'),
    array('mode' => 'bulanan', 'month' => '2026-13'), array('q' => array('doctor')), array('q' => "bad\0name")) as $query) {
    $controller = new AttendanceAdminController(); $controller->call_action('export_excel', 'GET', $query);
    attendance_admin_check($controller->output->http === 400 && !$controller->doctor_attendance->calls
        && !$controller->exports && !$controller->output->headers, 'invalid export filter emits no attachment');
}
foreach (array('unready' => 503, 'changed_total' => 409, 'changed_summary' => 409, 'short_page' => 409,
    'duplicate' => 409, 'wrong_page' => 409, 'wrong_page_size' => 409, 'missing_data' => 503) as $kind => $http) {
    $controller = new AttendanceAdminController();
    $controller->doctor_attendance->handler = function ($mode, $filters) use ($kind) {
        $part = attendance_export_part($mode, $filters);
        if ($filters['page'] === 2) {
            if ($kind === 'unready') $part['ready'] = false;
            if ($kind === 'changed_total') $part['pagination']['total']++;
            if ($kind === 'changed_summary') $part['summary']['total_sessions']++;
            if ($kind === 'short_page') array_pop($part['rows']);
            if ($kind === 'duplicate') $part['rows'][0]['pegawai_id_simrs'] = '1';
            if ($kind === 'wrong_page') $part['pagination']['page'] = 1;
            if ($kind === 'wrong_page_size') $part['pagination']['per_page'] = 20;
            if ($kind === 'missing_data') unset($part['pagination']);
        }
        return $part;
    };
    $response = $controller->call_action('export_excel', 'GET', array('date' => '2026-10-24'));
    attendance_admin_check($controller->output->http === $http && $response['status'] === false
        && !$controller->exports && !$controller->output->headers && strpos($controller->output->raw, "PK\x03\x04") !== 0,
        'export refuses incomplete or inconsistent pages before binary: ' . $kind);
}
foreach (array(array('harian', 10001, array()), array('harian', 1500, array('attendance_days' => 25000)), array('bulanan', 5000, array()),
    array('bulanan', 1500, array('attendance_days' => 25000))) as $oversize) {
    $controller = new AttendanceAdminController();
    $controller->doctor_attendance->handler = function ($mode, $filters) use ($oversize) {
        return attendance_export_part($mode, $filters, $oversize[1], $oversize[2]);
    };
    $response = $controller->call_action('export_excel', 'GET', array('mode' => $oversize[0], 'date' => '2026-10-24', 'month' => '2026-10'));
    attendance_admin_check($controller->output->http === 413 && $response['code'] === 'EXPORT_TOO_LARGE'
        && count($controller->doctor_attendance->calls) === 1 && !$controller->exports && !$controller->output->headers,
        'oversized export stops after first page before workbook allocation');
}
foreach (array('EXPORT_UNAVAILABLE', 'Private writer password fixture-private-value') as $failure) {
    $controller = new AttendanceAdminController(); $controller->export_failure = $failure;
    $controller->doctor_attendance->handler = function ($mode, $filters) { return attendance_export_part($mode, $filters, 0); };
    $response = $controller->call_action('export_excel', 'GET', array('date' => '2026-10-24'));
    attendance_admin_check($controller->output->http === 503 && $response['status'] === false
        && !$controller->output->headers && strpos($controller->output->raw, 'fixture-private-value') === false
        && strpos($controller->output->raw, "PK\x03\x04") !== 0, 'writer failures return sanitized JSON without a partial workbook');
}

function base_url($path = '') { return '/absen_qr_dev/' . $path; }
class AttendanceAdminDashboard {
    public $session;
    public function __construct() { $this->session = new AttendanceAdminSession(); }
    public function render($role) {
        $this->session->values['role'] = $role; $user_name = 'Dashboard fixture';
        $count_pns = $count_blu = $count_thl = $count_outsourcing = $count_zro = $count_total_karyawan = $count_cuti = 0;
        ob_start(); require __DIR__ . '/../../application/views/admin/dashboard.php'; return ob_get_clean();
    }
}
$dashboard = new AttendanceAdminDashboard(); $admin_html = $dashboard->render('admin'); $user_html = $dashboard->render('user');
foreach (array('harian', 'bulanan') as $mode) {
    $link = 'index.php/admin/rekap_absensi_dokter/' . $mode;
    attendance_admin_check(substr_count($admin_html, $link) === 1, 'admin sees exactly one ' . $mode . ' attendance menu');
    attendance_admin_check(strpos($user_html, $link) === false, 'ordinary user cannot see ' . $mode . ' admin attendance menu');
}
foreach (array('index.php/admin/rekap', 'index.php/admin/rekap_bulanan', 'index.php/admin/simrs_access_monitor',
    'index.php/admin/simrs_account_verification', 'index.php/admin/simrs_access') as $link) {
    attendance_admin_check(strpos($admin_html, 'href="' . base_url($link) . '"') !== false, 'existing admin menu retained: ' . $link);
}
echo 'OK: ' . $attendance_admin_assertions . ' doctor attendance admin assertions; no real database, logins or SDM writes.' . PHP_EOL;
