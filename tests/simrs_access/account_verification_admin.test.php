<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Isolated admin-controller fixtures. No application bootstrap, credentials,
// real database, network request, mapping update or DDL execution is used.
define('BASEPATH', __DIR__);
class CI_Model { public function __construct() {} }
class CI_Controller { public function __construct() {} }
require __DIR__ . '/../../application/models/Simrs_manual_access_model.php';
require __DIR__ . '/../../application/controllers/admin/Simrs_account_verification.php';

$verification_admin_assertions = 0;
$verification_admin_logs = array();
function log_message($level, $message) {
    global $verification_admin_logs; $verification_admin_logs[] = array($level, $message);
}
function va_check($condition, $message) {
    global $verification_admin_assertions; $verification_admin_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
function va_session_values() {
    return array('login' => true, 'admin_login' => true, 'admin_id' => 7, 'user_id' => 7,
        'role' => 'admin', 'session_token' => str_repeat('a', 64),
        'simrs_account_verification_csrf' => str_repeat('b', 64));
}
class VaSession {
    public $values; public $destroyed = false;
    public function __construct() { $this->values = va_session_values(); }
    public function userdata($name) { return array_key_exists($name, $this->values) ? $this->values[$name] : null; }
    public function sess_destroy() { $this->values = array(); $this->destroyed = true; }
    public function set_userdata($name, $value = null) {
        if (is_array($name)) $this->values = array_merge($this->values, $name);
        else $this->values[$name] = $value;
    }
}
class VaInput {
    public $verb = 'GET'; public $query = array(); public $body = array();
    public function method($upper = false) { return $upper ? strtoupper($this->verb) : strtolower($this->verb); }
    public function get($name = null, $clean = false) { return $name === null ? $this->query : (array_key_exists($name, $this->query) ? $this->query[$name] : null); }
    public function post($name = null, $clean = false) { return $name === null ? $this->body : (array_key_exists($name, $this->body) ? $this->body[$name] : null); }
}
class VaOutput {
    public $http = 200; public $body; public $headers = array();
    public function set_content_type($type, $charset = null) { return $this; }
    public function set_status_header($code) { $this->http = $code; return $this; }
    public function set_header($header) { $this->headers[] = $header; return $this; }
    public function set_output($json) { $this->body = json_decode($json, true); return $this; }
}
class VaLoad {
    public $view; public $values;
    public function view($name, $values = array()) { $this->view = $name; $this->values = $values; return $values; }
}
class VaAdminService {
    public $user; public $reads = 0;
    public function __construct() {
        $this->user = array('id' => 7, 'fullname' => 'Admin Fixture', 'role' => 'admin',
            'token' => str_repeat('a', 64), 'mfa_enabled' => 1, 'mfa_configured' => 1);
    }
    public function admin_user($id, $lock = false) { $this->reads++; return $this->user; }
}
class VaVerificationService {
    public $is_ready = true; public $list_calls = array(); public $verify_calls = array(); public $policy_calls = array();
    public $result_status = 'verified'; public $policy_status = 'updated'; public $failure = null;
    public function ready() { return $this->is_ready; }
    public function listing($q = '', $page = 1, $per_page = 20, $status = 'all') {
        if ($this->failure) throw new RuntimeException($this->failure);
        $this->list_calls[] = func_get_args();
        return array('ready' => $this->is_ready, 'setup_message' => $this->is_ready ? '' : 'Kolom NIK belum tersedia.',
            'rows' => array(), 'pagination' => array('page' => $page, 'per_page' => $per_page, 'total' => 0, 'has_more' => false),
            'summary' => array('total' => 0, 'mapped' => 0, 'unmapped' => 0));
    }
    public function verify($id) {
        $normalized = Simrs_manual_access_model::positive_id($id);
        if ($normalized === null) throw new InvalidArgumentException('INVALID_INPUT');
        if (!$this->is_ready) throw new RuntimeException('SCHEMA_MISSING');
        if ($this->failure) throw new RuntimeException($this->failure);
        $this->verify_calls[] = func_get_args();
        return array('status' => $this->result_status, 'message' => 'Hasil fixture.',
            'item' => array('karyawan_id' => $normalized, 'nama' => 'Dokter Fixture', 'nik_masked' => '************2345', 'pegawai_id_simrs' => 123));
    }
    public function update_policy($id, $qr_required, $expected_policy) {
        if ($this->failure) throw new RuntimeException($this->failure);
        $this->policy_calls[] = func_get_args();
        return array('status' => $this->policy_status, 'message' => 'Pengaturan fixture.', 'item' => array('karyawan_id' => (int) $id,
            'qr_required' => $qr_required === 'yes', 'policy_version' => $qr_required === 'yes' ? 'required' : 'bypass',
            'policy_available' => true, 'can_update_policy' => true, 'st_akses_simrs' => $qr_required === 'yes' ? null : 1));
    }
}
class VaController extends Simrs_account_verification {
    public $session; public $input; public $output; public $load; public $manual_access; public $account_verification;
    public function __construct() {
        $this->session = new VaSession(); $this->input = new VaInput(); $this->output = new VaOutput();
        $this->load = new VaLoad(); $this->manual_access = new VaAdminService(); $this->account_verification = new VaVerificationService();
    }
    public function call_action($action, $verb = 'GET', $values = array()) {
        $this->input->verb = $verb; $this->input->query = $verb === 'GET' ? $values : array();
        $this->input->body = $verb === 'POST' ? $values : array(); $this->output = new VaOutput();
        $this->$action(); return $this->output->body;
    }
}
function va_valid_post() {
    return array('csrf_token' => str_repeat('b', 64), 'karyawan_id' => '42');
}

function site_url($path) { return '/absen_qr_dev/index.php/' . $path; }
class VaRedirect extends Exception { public $target; public function __construct($target) { parent::__construct('redirect'); $this->target = $target; } }
function redirect($path) { throw new VaRedirect($path); }
foreach (array('anonymous', 'revoked') as $state) {
    $c = new VaController();
    if ($state === 'anonymous') $c->session->values = array();
    else $c->manual_access->user['token'] = str_repeat('z', 64);
    try { $c->call_action('index'); va_check(false, 'HTML auth failure must leave rejected page'); }
    catch (VaRedirect $redirect) {
        va_check($redirect->target === 'admin/login' && $c->session->destroyed
            && !$c->account_verification->list_calls, 'HTML session ' . $state . ' clears cookie and returns to login');
    }
    $c = new VaController(); $c->session->values = array();
    $result = $c->call_action('data');
    va_check($c->output->http === 401 && $c->session->destroyed
        && $result['data']['login_url'] === site_url('admin/login'), 'JSON auth failure supplies login destination');
}

$controller = new VaController(); $result = $controller->call_action('data');
va_check($controller->output->http === 200 && $result['status'] === true, 'authenticated admin can read data');
va_check($controller->account_verification->list_calls[0] === array('', 1, 20, 'all'), 'listing defaults are explicit and bounded');
va_check($controller->manual_access->reads > 0, 'data authorization reads current users row');
$controller->call_action('index');
va_check($controller->load->view === 'admin/simrs_account_verification', 'index renders isolated verification view');
va_check(count($controller->account_verification->verify_calls) === 0, 'GET page and data never invoke verification');

foreach (array(array('login',false), array('login','false'), array('admin_login',false), array('admin_id',null), array('user_id',8)) as $case) {
    $c = new VaController(); $c->session->values[$case[0]] = $case[1]; $c->call_action('verify', 'POST', va_valid_post());
    va_check($c->output->http === 401 && !$c->account_verification->verify_calls, 'invalid admin session cannot verify: ' . $case[0]);
}
$c = new VaController(); $c->session->values['role'] = 'user'; $c->call_action('verify', 'POST', va_valid_post());
va_check($c->output->http === 403 && !$c->account_verification->verify_calls, 'ordinary session role denied');
foreach (array('role' => 'user', 'token' => str_repeat('c',64), 'mfa_enabled' => 0, 'mfa_configured' => 0) as $field => $invalid) {
    $c = new VaController(); $c->manual_access->user[$field] = $invalid; $c->call_action('verify', 'POST', va_valid_post());
    va_check(in_array($c->output->http, array(401,403), true) && !$c->account_verification->verify_calls, 'fresh DB privilege or security revocation blocks write: ' . $field);
}
$c = new VaController(); $c->manual_access->user = null; $c->call_action('verify', 'POST', va_valid_post());
va_check(in_array($c->output->http, array(401,403), true) && !$c->account_verification->verify_calls, 'deleted admin blocked');
$c = new VaController(); $c->call_action('verify', 'GET', va_valid_post());
va_check($c->output->http === 405 && !$c->account_verification->verify_calls, 'GET cannot change mapping');
$c->call_action('data', 'POST');
va_check($c->output->http === 405 && !$c->account_verification->list_calls, 'listing accepts GET only');

va_check(Simrs_account_verification::csrf_valid(str_repeat('b',64), str_repeat('b',64)), 'own feature CSRF matches');
foreach (array(null, '', array('token'), str_repeat('a',64), str_repeat('b',65)) as $bad) {
    $c = new VaController(); $post = va_valid_post(); $post['csrf_token'] = $bad; $c->call_action('verify', 'POST', $post);
    va_check($c->output->http === 403 && !$c->account_verification->verify_calls, 'missing malformed or forged CSRF rejected before model write');
}
foreach (array(null, '', 0, -1, true, array('42'), '42 OR 1=1', '42.5', '2147483648') as $bad) {
    $c = new VaController(); $post = va_valid_post(); $post['karyawan_id'] = $bad; $c->call_action('verify', 'POST', $post);
    va_check($c->output->http === 400 && !$c->account_verification->verify_calls, 'invalid employee ID never reaches an accepted model verification');
}
$c = new VaController(); $post = va_valid_post(); $post['pegawai_id_simrs'] = 9999; $post['candidate_pegawai_id'] = 9999; $post['nik'] = '9999999999999999'; $post['nip'] = '198001012010011001';
$result = $c->call_action('verify', 'POST', $post);
va_check($result['status'] === true && $result['data']['status'] === 'verified', 'valid protected POST returns model result');
va_check($c->account_verification->verify_calls === array(array('42')), 'only employee ID is forwarded; posted NIK, legacy NIP and target ID never become authority');
va_check(strpos(json_encode($result), str_repeat('a',64)) === false, 'admin session token never returned');
$log_count = count($verification_admin_logs);
va_check($log_count === 1 && strpos($verification_admin_logs[0][1], 'karyawan_id=42') !== false
    && strpos($verification_admin_logs[0][1], 'pegawai_id_simrs=123') !== false
    && strpos($verification_admin_logs[0][1], '9999999999999999') === false
    && strpos($verification_admin_logs[0][1], '198001012010011001') === false
    && strpos($verification_admin_logs[0][1], 'Dokter Fixture') === false, 'audit logs contain IDs without NIK or names');
$c->account_verification->result_status = 'already_mapped'; $result = $c->call_action('verify', 'POST', va_valid_post());
va_check($result['status'] === true && $result['data']['status'] === 'already_mapped', 'same mapping is an idempotent success');
va_check(count($verification_admin_logs) === $log_count, 'idempotent repeat does not create another verified audit event');

foreach (array(
    array('q', array('search')), array('q', "bad\0search"), array('q', str_repeat('x',101)),
    array('page',0), array('page','1.1'), array('page',1000001), array('page',array(1)),
    array('per_page',1000), array('per_page',array(20)), array('status','unknown'), array('status',array('all'))
) as $case) {
    $c = new VaController(); $c->call_action('data', 'GET', array($case[0] => $case[1]));
    va_check($c->output->http === 400 && !$c->account_verification->list_calls, 'invalid filter rejected before query: ' . $case[0]);
}
foreach (array(10,20,50) as $size) {
    $c = new VaController(); $result = $c->call_action('data','GET',array('q'=>'0','page'=>'2','per_page'=>(string)$size,'status'=>'unmapped'));
    va_check($result['status'] && $c->account_verification->list_calls[0] === array('0',2,$size,'unmapped'), 'allowed size and zero text search preserved');
}
$c = new VaController(); $result = $c->call_action('data','GET',array('q'=>str_repeat("\xc3\xa9",100),'status'=>'mapped'));
va_check($result['status'] && count($c->account_verification->list_calls) === 1, '100 UTF8 characters accepted without byte-length confusion');
$c = new VaController(); $c->account_verification->is_ready = false; $result = $c->call_action('data');
va_check($result['status'] && $result['data']['ready'] === false && isset($result['data']['setup_message']), 'missing NIK schema yields a usable disabled listing');
$result = $c->call_action('verify','POST',va_valid_post());
va_check($c->output->http === 503 && !$c->account_verification->verify_calls, 'schema missing prevents verification');
$c = new VaController(); $c->account_verification->failure = 'Unexpected failure with private NIK 012345678901234567';
$result = $c->call_action('verify','POST',va_valid_post());
va_check($c->output->http === 503 && strpos(json_encode($result),'012345678901234567') === false, 'unexpected errors do not expose NIK or database diagnostics');
foreach (array('INVALID_NIK', 'DUPLICATE_NIK') as $code) {
    $c = new VaController(); $c->account_verification->failure = $code;
    $result = $c->call_action('verify', 'POST', va_valid_post());
    va_check($c->output->http === 409 && $result['code'] === $code && !$c->account_verification->verify_calls,
        'NIK validation failure is a safe conflict response: ' . $code);
}
$c = new VaController(); unset($c->session->values['simrs_account_verification_csrf']); $c->call_action('data');
va_check(isset($c->session->values['simrs_account_verification_csrf'])
    && preg_match('/^[a-f0-9]{64}$/D', $c->session->values['simrs_account_verification_csrf']) === 1,
    'missing feature CSRF is generated in the authenticated session');
function base_url($path = '') { return '/absen_qr_dev/' . $path; }
class VaDashboardRenderer {
    public $session;
    public function __construct() { $this->session = new VaSession(); }
    public function render($role) {
        $this->session->values['role'] = $role;
        $user_name = 'Synthetic dashboard user';
        $count_pns = $count_blu = $count_thl = $count_outsourcing = $count_zro = $count_total_karyawan = $count_cuti = 0;
        ob_start(); require __DIR__ . '/../../application/views/admin/dashboard.php'; return ob_get_clean();
    }
}
$dashboard = new VaDashboardRenderer();
$admin_dashboard = $dashboard->render('admin'); $user_dashboard = $dashboard->render('user');
va_check(strpos($admin_dashboard, 'index.php/admin/simrs_account_verification') !== false,
    'actual dashboard renders account verification card for admin');
va_check(strpos($user_dashboard, 'index.php/admin/simrs_account_verification') === false,
    'actual dashboard hides account verification card from ordinary user');
function va_policy_post() { return array_merge(va_valid_post(), array('qr_required' => 'yes', 'expected_policy' => 'bypass')); }
$c = new VaController(); $c->call_action('policy', 'GET', va_policy_post());
va_check($c->output->http === 405 && !$c->account_verification->policy_calls, 'GET cannot change the QR policy');
foreach (array(array('login', false), array('admin_login', false), array('admin_id', null), array('user_id', 8), array('role', 'user')) as $case) {
    $c = new VaController(); $c->session->values[$case[0]] = $case[1]; $c->call_action('policy', 'POST', va_policy_post());
    va_check(in_array($c->output->http, array(401,403), true) && !$c->account_verification->policy_calls, 'policy rejects unauthenticated or non-admin session: ' . $case[0]);
}
foreach (array('role' => 'user', 'token' => str_repeat('c',64), 'mfa_enabled' => 0, 'mfa_configured' => 0) as $field => $invalid) {
    $c = new VaController(); $c->manual_access->user[$field] = $invalid; $c->call_action('policy', 'POST', va_policy_post());
    va_check(in_array($c->output->http, array(401,403), true) && !$c->account_verification->policy_calls && $c->manual_access->reads === 1, 'policy reauthorizes fresh DB role/token/MFA: ' . $field);
}
foreach (array(null, '', array('token'), str_repeat('a',64), str_repeat('b',65)) as $bad) {
    $c = new VaController(); $post = va_policy_post(); $post['csrf_token'] = $bad; $c->call_action('policy', 'POST', $post);
    va_check($c->output->http === 403 && !$c->account_verification->policy_calls, 'policy requires own session-bound CSRF before service call');
}
foreach (array(null, '', 0, -1, true, array('42'), '42 OR 1=1', '2147483648') as $bad) {
    $c = new VaController(); $post = va_policy_post(); $post['karyawan_id'] = $bad; $c->call_action('policy', 'POST', $post);
    va_check($c->output->http === 400 && !$c->account_verification->policy_calls, 'policy rejects invalid employee ID before service');
}
foreach (array(null, '', '1', '0', 1, 0, true, array('yes'), 'YES', 'required') as $bad) {
    $c = new VaController(); $post = va_policy_post(); $post['qr_required'] = $bad; $c->call_action('policy', 'POST', $post);
    va_check($c->output->http === 400 && !$c->account_verification->policy_calls, 'policy accepts only literal yes/no, never raw flag values');
}
foreach (array(null, '', '1', 1, true, array('required'), 'REQUIRED') as $bad) {
    $c = new VaController(); $post = va_policy_post(); $post['expected_policy'] = $bad; $c->call_action('policy', 'POST', $post);
    va_check($c->output->http === 400 && !$c->account_verification->policy_calls, 'policy requires a valid expected current policy for CAS');
}
$c = new VaController(); $post = va_policy_post(); $post['ST_AKSES_SIMRS'] = 1; $post['st_akses_simrs'] = 1;
$post['PEGAWAI_ID_SIMRS'] = 9999; $post['nik'] = '999999999999999999';
$logs_before = count($verification_admin_logs); $result = $c->call_action('policy', 'POST', $post);
va_check($result['status'] && $result['data']['status'] === 'updated' && $result['data']['item']['qr_required'] === true
    && $result['data']['item']['st_akses_simrs'] === null, 'yes remains QR required and NULL in returned DTO');
va_check($c->account_verification->policy_calls === array(array('42', 'yes', 'bypass')) && !$c->account_verification->verify_calls,
    'policy forwards employee ID plus semantic choice/CAS only; posted raw flag, NIK and target ID are ignored');
va_check(count($verification_admin_logs) === $logs_before + 1 && strpos(end($verification_admin_logs)[1], 'admin_id=7') !== false
    && strpos(end($verification_admin_logs)[1], 'karyawan_id=42') !== false && strpos(end($verification_admin_logs)[1], 'qr_required=yes') !== false
    && strpos(end($verification_admin_logs)[1], '999999999999999999') === false, 'policy audit contains admin/employee ID and semantic choice without NIK or name');
$c->account_verification->policy_status = 'unchanged'; $result = $c->call_action('policy', 'POST', va_policy_post());
va_check($result['status'] && $result['data']['status'] === 'unchanged' && count($verification_admin_logs) === $logs_before + 1, 'idempotent policy repeat succeeds without another change audit');
$c = new VaController(); $post = va_policy_post(); $post['qr_required'] = 'no'; $post['expected_policy'] = 'required';
$result = $c->call_action('policy', 'POST', $post);
va_check($result['status'] && $result['data']['item']['qr_required'] === false && $result['data']['item']['st_akses_simrs'] === 1,
    'no remains normal SIMRS login and raw one in returned DTO');
$c = new VaController(); $c->account_verification->is_ready = false; $result = $c->call_action('policy', 'POST', va_policy_post());
va_check($result['status'] && count($c->account_verification->policy_calls) === 1, 'policy is independent of NIK verification readiness');
foreach (array('DATA_CHANGED' => 409, 'POLICY_INVALID' => 409, 'POLICY_SCHEMA_MISSING' => 503, 'NOT_ELIGIBLE' => 409, 'NOT_FOUND' => 404, 'SERVICE_UNAVAILABLE' => 503) as $code => $http) {
    $c = new VaController(); $c->account_verification->failure = $code; $before = count($verification_admin_logs);
    $result = $c->call_action('policy', 'POST', va_policy_post());
    va_check(!$result['status'] && $result['code'] === $code && $c->output->http === $http && count($verification_admin_logs) === $before,
        'policy failure maps to safe HTTP response and no success audit: ' . $code);
}
$c = new VaController(); $c->account_verification->failure = 'Private SQL/NIK 012345678901234567';
$result = $c->call_action('policy', 'POST', va_policy_post());
va_check($c->output->http === 503 && $result['code'] === 'SERVICE_UNAVAILABLE' && strpos(json_encode($result), '012345678901234567') === false,
    'policy unexpected errors hide SQL diagnostics and identifiers');

echo 'OK: ' . $verification_admin_assertions . ' account verification admin assertions; no real database or mapping writes.' . PHP_EOL;
