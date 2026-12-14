<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// Isolated controller fixtures. No application bootstrap, configured credentials,
// real database, live login, SDM decision or session mutation is performed.
define('BASEPATH', __DIR__);
date_default_timezone_set('Asia/Jakarta');
class CI_Model { public function __construct() {} }
class CI_Controller { public function __construct() {} }
require __DIR__ . '/../../application/models/Simrs_manual_access_model.php';
require __DIR__ . '/../../application/controllers/admin/Simrs_access_monitor.php';

$monitor_assertions = 0;
function monitor_check($condition, $message) {
    global $monitor_assertions;
    $monitor_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
function monitor_bad_filter(array $values, $message) {
    try { Simrs_access_monitor::filter_params($values, '2026-10-24'); }
    catch (InvalidArgumentException $exception) {
        monitor_check($exception->getMessage() === 'INVALID_INPUT', $message);
        return;
    }
    monitor_check(false, $message . ' (not rejected)');
}
class MonitorSession {
    public $values; public $destroyed = false;
    public function __construct() {
        $this->values = array('login' => true, 'admin_login' => true, 'admin_id' => 7,
            'user_id' => 7, 'role' => 'admin', 'session_token' => str_repeat('a', 64));
    }
    public function userdata($name) { return array_key_exists($name, $this->values) ? $this->values[$name] : null; }
    public function sess_destroy() { $this->values = array(); $this->destroyed = true; }
    public function set_userdata($name, $value) { throw new Exception('Read-only monitoring must not write session state.'); }
}
class MonitorInput {
    public $verb = 'GET'; public $query = array();
    public function method() { return strtolower($this->verb); }
    public function get($name, $filter = false) { return array_key_exists($name, $this->query) ? $this->query[$name] : null; }
    public function post($name, $filter = false) { throw new Exception('Monitoring must not read mutation parameters.'); }
}
class MonitorOutput {
    public $http = 200; public $body;
    public function set_content_type($type, $charset = null) { return $this; }
    public function set_status_header($http) { $this->http = $http; return $this; }
    public function set_output($json) { $this->body = json_decode($json, true); return $this; }
}
class MonitorLoad {
    public $view; public $values;
    public function view($view, array $values) { $this->view = $view; $this->values = $values; return $values; }
}
class MonitorAdminService {
    public $reads = array(); public $user;
    public function __construct() {
        $this->user = array('id' => 7, 'fullname' => 'Admin SDM Fixture', 'role' => 'admin',
            'token' => str_repeat('a', 64), 'mfa_enabled' => 1, 'mfa_configured' => 1);
    }
    public function admin_user($id, $lock = false) { $this->reads[] = array($id, $lock); return $this->user; }
}
class MonitorReadService {
    public $calls = array(); public $failure; public $ready = true;
    public function listing(array $filters) {
        $this->calls[] = $filters;
        if ($this->failure) throw new RuntimeException($this->failure);
        return array('ready' => $this->ready, 'setup_message' => $this->ready ? null : 'Tabel sesi belum tersedia.',
            'rows' => array(), 'filters' => $filters,
            'summary' => array('total_logins' => 0, 'active_sessions' => 0, 'closed_sessions' => 0, 'expired_sessions' => 0),
            'pagination' => array('page' => 1, 'per_page' => $filters['per_page'], 'total' => 0),
            'options' => array('modules' => array()), 'server_time' => '2026-10-24 10:00:00');
    }
}
class MonitorController extends Simrs_access_monitor {
    public $input; public $output; public $session; public $load; public $manual_access; public $access_monitor;
    public function __construct() {
        $this->input = new MonitorInput(); $this->output = new MonitorOutput(); $this->session = new MonitorSession();
        $this->load = new MonitorLoad(); $this->manual_access = new MonitorAdminService(); $this->access_monitor = new MonitorReadService();
    }
    public function call_action($action, $verb = 'GET', array $query = array()) {
        $this->input->verb = $verb; $this->input->query = $query; $this->output = new MonitorOutput();
        try { $this->$action(); }
        catch (MonitorRedirect $redirect) {
            monitor_check($redirect->target === 'admin/login' && $this->session->destroyed, 'rejected HTML session returns to login');
            $this->output->http = 302;
        }
        return $this->output->body;
    }
}

class MonitorRedirect extends Exception { public $target; public function __construct($target) { parent::__construct('redirect'); $this->target = $target; } }
function redirect($path) { throw new MonitorRedirect($path); }
function site_url($path) { return '/absen_qr_dev/index.php/' . $path; }

$defaults = Simrs_access_monitor::filter_params(array(), '2026-10-24');
monitor_check($defaults === array('date_from' => '2026-10-24', 'date_to' => '2026-10-24', 'q' => '',
    'method' => 'all', 'status' => 'all', 'module_id' => 'all', 'page' => 1, 'per_page' => 20), 'default view is today with bounded pagination');
$nulls = array_fill_keys(array_keys($defaults), null);
monitor_check(Simrs_access_monitor::filter_params($nulls, '2026-10-24') === $defaults, 'absent HTTP query values use defaults');
$leap = Simrs_access_monitor::filter_params(array('date_from' => '2024-02-29', 'date_to' => '2024-03-01'), '2026-10-24');
monitor_check($leap['date_from'] === '2024-02-29' && $leap['date_to'] === '2024-03-01', 'real leap day is valid');
$year = Simrs_access_monitor::filter_params(array('date_from' => '2026-01-01', 'date_to' => '2027-01-01'), '2026-10-24');
monitor_check($year['date_to'] === '2027-01-01', 'inclusive range of 366 days is valid');
foreach (array(
    array('date_from', ''), array('date_from', array('2026-10-24')), array('date_from', '2026-2-03'),
    array('date_from', '2026-02-29'), array('date_from', '0000-01-01'), array('date_from', '0999-12-31'),
    array('date_to', '2026-04-31'), array('date_to', '2026-10-24 00:00:00'),
    array('date_to', '2026-13-01'), array('q', array('doctor')), array('q', "bad\0name"),
    array('q', "\xc3\x28"), array('q', str_repeat('x', 101)), array('q', str_repeat("\xc3\xa9", 101)),
    array('method', array('qr')), array('method', 'QR'), array('method', 'pending'), array('status', array('active')),
    array('status', 'approved'), array('module_id', array('4')), array('module_id', '0'), array('module_id', '-1'),
    array('module_id', '4 OR 1=1'), array('module_id', '2147483648'), array('module_id', true),
    array('page', array('1')), array('page', '0'), array('page', '1.1'), array('page', '01'),
    array('page', '1000001'), array('page', true), array('per_page', '1000'), array('per_page', array('20'))
) as $case) monitor_bad_filter(array($case[0] => $case[1]), 'invalid filter rejected: ' . $case[0]);
monitor_bad_filter(array('date_from' => '2026-10-25', 'date_to' => '2026-10-24'), 'reversed date range is rejected');
monitor_bad_filter(array('date_from' => '2026-01-01', 'date_to' => '2027-01-02'), 'range beyond 366 inclusive days is rejected');
monitor_bad_filter(array('date_from' => '9999-12-30', 'date_to' => '9999-12-31'), 'exclusive end beyond MySQL DATETIME is rejected');
foreach (array('all', 'qr', 'manual', 'password') as $method) {
    $result = Simrs_access_monitor::filter_params(array('method' => $method), '2026-10-24');
    monitor_check($result['method'] === $method, 'allowed access method: ' . $method);
}
foreach (array('all', 'active', 'closed', 'expired') as $status) {
    $result = Simrs_access_monitor::filter_params(array('status' => $status), '2026-10-24');
    monitor_check($result['status'] === $status, 'allowed session status: ' . $status);
}
$result = Simrs_access_monitor::filter_params(array('q' => '  0  ', 'module_id' => 4, 'page' => '2', 'per_page' => '50', 'csrf_token' => 'ignored'), '2026-10-24');
monitor_check($result['q'] === '0' && $result['module_id'] === '4' && $result['page'] === 2 && $result['per_page'] === 50
    && !array_key_exists('csrf_token', $result), 'normalized parameters retain zero text and ignore unrelated fields');
$result = Simrs_access_monitor::filter_params(array('q' => str_repeat("\xc3\xa9", 100)), '2026-10-24');
monitor_check(strlen($result['q']) === 200, '100 Unicode characters are accepted independently of byte length');

foreach (array('index', 'data') as $action) {
    $auth_statuses = $action === 'index' ? array(302) : array(401, 403);
    foreach (array('POST', 'PUT', 'DELETE', 'HEAD') as $verb) {
        $controller = new MonitorController(); $controller->call_action($action, $verb);
        monitor_check($controller->output->http === 405 && !$controller->access_monitor->calls && !$controller->manual_access->reads,
            $action . ' rejects ' . $verb . ' before reading monitoring data');
    }
    foreach (array(array('login', false), array('login', 'false'), array('admin_login', false), array('admin_id', null),
        array('admin_id', array('7')), array('user_id', 8), array('role', 'user'), array('session_token', 'short')) as $case) {
        $controller = new MonitorController(); $controller->session->values[$case[0]] = $case[1]; $controller->call_action($action);
        monitor_check(in_array($controller->output->http, $auth_statuses, true) && $controller->session->destroyed && !$controller->access_monitor->calls,
            $action . ' requires complete authenticated admin session: ' . $case[0]);
    }
    foreach (array('role' => 'user', 'token' => str_repeat('z', 64), 'mfa_enabled' => 0, 'mfa_configured' => 0, 'id' => 8) as $field => $invalid) {
        $controller = new MonitorController(); $controller->manual_access->user[$field] = $invalid; $controller->call_action($action);
        monitor_check(in_array($controller->output->http, $auth_statuses, true) && $controller->session->destroyed && !$controller->access_monitor->calls
            && count($controller->manual_access->reads) === 1, $action . ' checks current DB security: ' . $field);
    }
    $controller = new MonitorController(); $controller->manual_access->user = null; $controller->call_action($action);
    monitor_check(in_array($controller->output->http, $auth_statuses, true) && $controller->session->destroyed && !$controller->access_monitor->calls, $action . ' blocks removed admin');
    $controller = new MonitorController(); $controller->call_action($action, 'GET', array('q' => array('doctor')));
    monitor_check($controller->output->http === 400 && !$controller->access_monitor->calls, $action . ' validates filters before monitor query');
}

$controller = new MonitorController();
$query = array('date_from' => '2026-10-01', 'date_to' => '2026-10-24', 'q' => '  Dokter Fixture  ',
    'method' => 'qr', 'status' => 'closed', 'module_id' => '4', 'page' => '2', 'per_page' => '10');
$response = $controller->call_action('data', 'GET', $query);
$expected = Simrs_access_monitor::filter_params($query, '2026-10-24');
monitor_check($response['status'] === true && $controller->output->http === 200, 'admin can read successful JSON monitoring response');
monitor_check($controller->access_monitor->calls === array($expected), 'data makes exactly one listing call with validated filters');
monitor_check($controller->manual_access->reads === array(array(7, false)), 'data checks fresh admin row without write locks');
monitor_check($response['data']['filters'] === $expected && !isset($response['csrf_token']) && !isset($response['data']['csrf_token'])
    && strpos(json_encode($response), str_repeat('a', 64)) === false, 'read-only response contains no session credential or mutation token');
$controller = new MonitorController(); $controller->call_action('index', 'GET', $query);
monitor_check($controller->load->view === 'admin/simrs_access_monitor' && $controller->load->values['admin_name'] === 'Admin SDM Fixture'
    && $controller->load->values['initial']['filters'] === $expected, 'index renders separate monitoring page with canonical initial data');
monitor_check(count($controller->access_monitor->calls) === 1, 'index performs only one listing call');
$controller = new MonitorController(); $controller->access_monitor->ready = false; $response = $controller->call_action('data');
monitor_check($response['status'] === true && $response['data']['ready'] === false && $response['data']['setup_message'] !== '',
    'missing tables return an explicit unavailable report rather than fake login rows');
foreach (array('SERVICE_UNAVAILABLE', 'SCHEMA_MISSING', 'Private SQL credentials: fixture-private-value') as $failure) {
    $controller = new MonitorController(); $controller->access_monitor->failure = $failure; $response = $controller->call_action('data');
    monitor_check($controller->output->http === 503 && $response['status'] === false && !isset($response['data'])
        && strpos(json_encode($response), 'fixture-private-value') === false, 'failed model call returns safe service error');
}
$controller = new MonitorController(); $controller->call_action('data');
$controller->manual_access->user['token'] = str_repeat('z', 64); $controller->call_action('data');
monitor_check($controller->output->http === 401 && count($controller->manual_access->reads) === 2 && count($controller->access_monitor->calls) === 1,
    'each automatic refresh rechecks security revocation before loading another page');

function base_url($path = '') { return '/absen_qr_dev/' . $path; }
class MonitorDashboard {
    public $session;
    public function __construct() { $this->session = new MonitorSession(); }
    public function render($role) {
        $this->session->values['role'] = $role;
        $user_name = 'Fixture dashboard';
        $count_pns = $count_blu = $count_thl = $count_outsourcing = $count_zro = $count_total_karyawan = $count_cuti = 0;
        ob_start(); require __DIR__ . '/../../application/views/admin/dashboard.php'; return ob_get_clean();
    }
}
$dashboard = new MonitorDashboard();
monitor_check(strpos($dashboard->render('admin'), 'index.php/admin/simrs_access_monitor') !== false, 'admin dashboard exposes separate monitoring menu');
monitor_check(strpos($dashboard->render('user'), 'index.php/admin/simrs_access_monitor') === false, 'ordinary user dashboard hides monitoring menu');
echo 'OK: ' . $monitor_assertions . ' monitoring admin assertions; no real database, login or SDM writes.' . PHP_EOL;
