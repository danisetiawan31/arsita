<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// Pure mock tests. No application bootstrap, network, configured credentials or database.
define('BASEPATH', __DIR__);
date_default_timezone_set('Asia/Jakarta');
class CI_Model { public $db; public function __construct() {} }
class CI_Controller { public function __construct() {} }
require __DIR__ . '/../../application/models/Simrs_manual_access_model.php';
require __DIR__ . '/../../application/controllers/admin/Simrs_access.php';

$assertions = 0;
function manual_check($condition, $message) {
    global $assertions; $assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
function manual_error($callback, $code, $message) {
    try { $callback(); } catch (Exception $error) {
        manual_check($error->getMessage() === $code, $message . ' (' . $error->getMessage() . ')'); return;
    }
    manual_check(false, $message . ' (not rejected)');
}
function manual_session() {
    return array('login' => true, 'admin_login' => true, 'admin_id' => 7, 'user_id' => 7,
        'role' => 'admin', 'session_token' => str_repeat('a', 64), 'simrs_manual_csrf' => str_repeat('b', 64));
}
function manual_user() {
    return array('id' => 7, 'fullname' => 'Admin Test', 'role' => 'admin', 'token' => str_repeat('a', 64),
        'mfa_enabled' => 1, 'mfa_configured' => 1);
}
function manual_approver_session() {
    $session = manual_session(); $session['role'] = 'approver_simrs'; $session['admin_login'] = false;
    return $session;
}
function manual_approver_user() {
    $user = manual_user(); $user['role'] = 'approver_simrs'; $user['fullname'] = 'Penyetuju Test';
    return $user;
}
function manual_request() {
    return array('id' => '1', 'login_ref' => str_repeat('c', 64), 'karyawan_id' => 11, 'pegawai_id_simrs' => 22,
        'simrs_user_id' => 33, 'modul_id' => 44, 'nama_user' => 'Akun Dokter', 'nama_dokter' => 'Dokter Test',
        'nama_modul' => 'Rawat Jalan', 'unit_id' => 0, 'ruang_id' => 33, 'nama_unit' => null, 'nama_ruang' => null,
        'st_akses_simrs' => null, 'reason' => 'HP tertinggal', 'status' => 'pending',
        'requested_at' => date('Y-m-d H:i:s'), 'request_expires_at' => date('Y-m-d H:i:s', time() + 600),
        'source_ip' => '127.0.0.1', 'decided_by_user_id' => null, 'decided_by_name' => null,
        'decided_at' => null, 'decision_note' => null, 'access_expires_at' => null, 'consumed_at' => null);
}
function manual_doctor() {
    return array('karyawanid' => 11, 'PEGAWAI_ID_SIMRS' => 22, 'st_aktif' => 1, 'tipe_pegawai_id' => 1, 'ST_AKSES_SIMRS' => null);
}
class ManualResult {
    private $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function row_array() { return $this->rows ? $this->rows[0] : null; }
    public function result_array() { return $this->rows; }
}
class ManualDB {
    public $tolerance_dates = array(); public $qr_dates = array(); public $tolerance_available = true; public $tolerance_clock = null;
    public $request; public $user; public $qr = null; public $schema = true; public $fail_update = false;
    public $registry = false; public $browser = null; public $active = null; public $active_reads = 0;
    public $mutations = 0; public $transactions = 0; public $rollbacks = 0; public $commits = 0;
    public $locks = array(); private $snapshot; private $where = array(); private $affected = 0;
    public function __construct() { $this->request = manual_request(); $this->user = manual_user(); }
    public function table_exists($table) { return $this->schema; }
    public function list_fields($table) {
        if ($table === 'simrs_active_sessions') return array('active_slot','session_token_hash','pegawai_id_simrs','login_method','logged_in_at');
        if ($this->registry && $table === 'simrs_login_requests') return array('browser_token_hash','flow_mode','expected_session_id','takeover_confirmed');
        if ($this->registry && $table === 'simrs_active_sessions') return array('active_slot','session_token_hash');
        return array_keys(manual_request());
    }
    public function query($sql, array $binds) {
        if (strpos($sql, 'SELECT DATE_ADD(UTC_TIMESTAMP()') === 0) return new ManualResult(array(array('server_time' => $this->tolerance_clock ?: date('Y-m-d H:i:s'))));
        if (strpos($sql, 'AS tolerance_date') !== false) {
            if (!$this->tolerance_available) return false;
            $rows = array();
            foreach (array_unique(array_merge($this->tolerance_dates, $this->qr_dates)) as $date) $rows[] = array(
                'pegawai_id_simrs' => $this->request['pegawai_id_simrs'], 'tolerance_date' => $date,
                'has_manual' => in_array($date, $this->tolerance_dates, true) ? 1 : 0,
                'has_qr' => in_array($date, $this->qr_dates, true) ? 1 : 0);
            return new ManualResult($rows);
        }
        if (strpos($sql, 'FROM users') !== false) {
            if (strpos($sql, 'FOR UPDATE') !== false) $this->locks[] = 'admin';
            return new ManualResult($this->user ? array($this->user) : array());
        }
        if (strpos($sql, 'FROM simrs_access_logs') !== false) return new ManualResult($this->qr ? array($this->qr) : array());
        if (strpos($sql, 'FROM simrs_login_requests') !== false) {
            manual_check(strpos($sql, 'FOR UPDATE') !== false, 'browser request locked before approval');
            return new ManualResult($this->browser ? array($this->browser) : array());
        }
        if (strpos($sql, 'FROM simrs_active_sessions') !== false) {
            $this->active_reads++;
            return new ManualResult($this->active ? array($this->active) : array());
        }
        if (strpos($sql, 'FROM simrs_access_manual_requests') !== false) {
            manual_check(strpos($sql, 'FOR UPDATE') !== false, 'request row locked before a decision');
            $this->locks[] = 'request';
            return new ManualResult($this->request && (string) $binds[0] === $this->request['id'] ? array($this->request) : array());
        }
        throw new Exception('Unexpected mock query');
    }
    public function trans_begin() { $this->transactions++; $this->snapshot = array($this->request, $this->browser); return true; }
    public function trans_rollback() { $this->rollbacks++; list($this->request, $this->browser) = $this->snapshot; $this->where = array(); return true; }
    public function trans_status() { return true; }
    public function trans_commit() { $this->commits++; return true; }
    public function where($field, $value = null, $escape = null) { $this->where[$field] = $value; return $this; }
    public function update($table, $values) {
        manual_check(in_array($table, array('simrs_access_manual_requests', 'simrs_login_requests'), true), 'manual decision never writes QR, active sessions, attendance or users');
        if ($table === 'simrs_login_requests') {
            $this->affected = 0;
            if ($this->browser && $this->browser['id'] === (string) $this->where['id'] && $this->browser['status'] === $this->where['status']
                && $this->browser['expires_at'] > $this->where['expires_at >']) {
                $this->browser = array_merge($this->browser, $values); $this->affected = 1;
            }
            $this->where = array(); return true;
        }
        if ($this->fail_update) return false;
        $this->affected = 0;
        if ($this->request['id'] === (string) $this->where['id'] && $this->request['status'] === 'pending'
            && $this->request['request_expires_at'] > $this->where['request_expires_at >']) {
            $this->request = array_merge($this->request, $values); $this->affected = 1; $this->mutations++;
        }
        $this->where = array(); return true;
    }
    public function affected_rows() { return $this->affected; }
}
class ManualSiap {
    public $rows;
    public function __construct() { $this->rows = array(manual_doctor()); }
    public function select($fields) { return $this; }
    public function get_where($table, $where, $limit = null) { return new ManualResult($this->rows); }
}
function manual_model($db = null, $siap = null) {
    $db = $db ?: new ManualDB(); $siap = $siap ?: new ManualSiap();
    $reflection = new ReflectionClass('Simrs_manual_access_model'); $model = $reflection->newInstanceWithoutConstructor();
    $model->db = $db; $property = $reflection->getProperty('db_siap'); $property->setAccessible(true); $property->setValue($model, $siap);
    return array($model, $db, $siap);
}
function manual_browser(ManualDB $db) {
    $db->registry = true;
    $db->browser = array_merge($db->request, array('id' => '9', 'flow_mode' => 'manual', 'status' => 'waiting',
        'expires_at' => date('Y-m-d H:i:s', time() + 600), 'expected_session_id' => '81', 'takeover_confirmed' => 1));
    $db->active = array('id' => '82', 'status' => 'active', 'session_token_hash' => 'unchanged', 'active_slot' => 1);
}

$session = manual_session(); $user = manual_user();
manual_check(Simrs_manual_access_model::authorize($session, $user)['id'] === 7, 'normal MFA admin session accepted');
foreach (array('login' => false, 'admin_login' => false, 'admin_id' => null, 'user_id' => 8, 'login' => 'false') as $field => $invalid) {
    $changed = $session; $changed[$field] = $invalid;
    manual_error(function () use ($changed, $user) { Simrs_manual_access_model::authorize($changed, $user); }, 'AUTH_REQUIRED', 'session identity required: ' . $field);
}
$changed = $session; $changed['role'] = 'user';
manual_error(function () use ($changed, $user) { Simrs_manual_access_model::authorize($changed, $user); }, 'FORBIDDEN', 'ordinary role cannot reach approval');
foreach (array('role' => 'user', 'token' => str_repeat('d', 64), 'mfa_enabled' => 0, 'mfa_configured' => 0) as $field => $invalid) {
    $changed = $user; $changed[$field] = $invalid;
    manual_error(function () use ($session, $changed) { Simrs_manual_access_model::authorize($session, $changed); },
        $field === 'role' ? 'FORBIDDEN' : 'AUTH_CHANGED', 'fresh DB security state checked: ' . $field);
}
manual_check(Simrs_manual_access_model::authorize_approval($session, $user)['id'] === 7, 'admin keeps manual approval access');
$approver_session = manual_approver_session(); $approver_user = manual_approver_user();
manual_check(Simrs_manual_access_model::authorize_approval($approver_session, $approver_user) === array('id' => 7, 'name' => 'Penyetuju Test'),
    'restricted MFA approver accepted only in approval scope');
manual_error(function () use ($approver_session, $approver_user) { Simrs_manual_access_model::authorize($approver_session, $approver_user); },
    'AUTH_REQUIRED', 'restricted approver has no shared admin authorization');
$changed = $approver_session; $changed['admin_login'] = true;
manual_error(function () use ($changed, $approver_user) { Simrs_manual_access_model::authorize($changed, $approver_user); },
    'FORBIDDEN', 'forged admin flag cannot widen restricted role to other SIMRS menus');
foreach (array(array('login', false), array('login', 'false'), array('admin_login', true), array('admin_login', '1'),
    array('admin_login', null), array('admin_id', null), array('user_id', 8)) as $invalid) {
    $changed = $approver_session; $changed[$invalid[0]] = $invalid[1];
    manual_error(function () use ($changed, $approver_user) { Simrs_manual_access_model::authorize_approval($changed, $approver_user); },
        'AUTH_REQUIRED', 'restricted approval identity required: ' . $invalid[0]);
}
foreach (array('role' => 'admin', 'token' => str_repeat('d', 64), 'id' => 8, 'mfa_enabled' => 0, 'mfa_configured' => 0) as $field => $invalid) {
    $changed = $approver_user; $changed[$field] = $invalid;
    manual_error(function () use ($approver_session, $changed) { Simrs_manual_access_model::authorize_approval($approver_session, $changed); },
        $field === 'role' ? 'FORBIDDEN' : 'AUTH_CHANGED', 'restricted approval checks fresh DB security state: ' . $field);
}
manual_error(function () use ($session, $approver_user) { Simrs_manual_access_model::authorize_approval($session, $approver_user); },
    'FORBIDDEN', 'stale admin session cannot impersonate fresh restricted role');
$changed = $session; $changed['role'] = 'user';
manual_error(function () use ($changed, $user) { Simrs_manual_access_model::authorize_approval($changed, $user); },
    'FORBIDDEN', 'ordinary backend role never enters approval scope');
manual_check(Simrs_access::csrf_valid(str_repeat('b', 64), str_repeat('b', 64)), 'matching own CSRF accepted');
foreach (array(null, '', array('token'), str_repeat('a', 64), str_repeat('b', 65)) as $bad_csrf) {
    manual_check(!Simrs_access::csrf_valid($bad_csrf, str_repeat('b', 64)), 'missing malformed or forged CSRF rejected');
}
list($model, $db, $siap) = manual_model();
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Identitas diperiksa', false, $session); }, 'IDENTITY_REQUIRED', 'approval requires explicit identity confirmation');
manual_check($db->transactions === 0, 'missing identity rejected before any transaction');
foreach (array(null, '', '   ', str_repeat('x', 501), array('note')) as $bad_note) {
    manual_error(function () use ($model, $session, $bad_note) { $model->decide('1', 'reject', $bad_note, false, $session); }, 'NOTE_REQUIRED', 'decision note required and bounded');
}
manual_check(Simrs_manual_access_model::note(str_repeat("\xc3\xa9", 500)) === str_repeat("\xc3\xa9", 500), 'note limit measured in UTF8 characters');
$result = $model->decide('1', 'approve', 'Identitas dokter diperiksa langsung.', true, $session);
manual_check($result['status'] === 'approved' && $db->commits === 1, 'valid decision commits once');
manual_check(strtotime($result['access_expires_at']) - strtotime($result['decided_at']) === 3600, 'access deadline exactly one hour from decision');
manual_check($result['decided_by_user_id'] === 7 && $result['decided_by_name'] === 'Admin Test', 'approver ID and name snapshot from fresh users row');
manual_check($db->locks === array('admin', 'request'), 'fresh admin and request locked in consistent order');
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Ulang', true, $session); }, 'REQUEST_NOT_PENDING', 'replayed approval fails closed');
manual_error(function () use ($model, $session) { $model->decide('1', 'reject', 'Ulang', false, $session); }, 'REQUEST_NOT_PENDING', 'approval cannot be overwritten by rejection');
manual_check($db->mutations === 1, 'replays never create another update');

foreach (array('approve', 'reject') as $decision) {
    list($model, $db) = manual_model(); manual_browser($db); $old_active = $db->active; $db->user = manual_approver_user();
    $result = $model->decide('1', $decision, 'Identitas diperiksa oleh kepala ruangan.', $decision === 'approve', $approver_session);
    manual_check($result['status'] === ($decision === 'approve' ? 'approved' : 'rejected') && $db->commits === 1,
        'restricted role may ' . $decision . ' a manual request');
    manual_check($result['decided_by_user_id'] === 7 && $result['decided_by_name'] === 'Penyetuju Test', 'restricted decision snapshots fresh approver identity');
    manual_check($db->active === $old_active && $db->active_reads === 0 && $db->browser['expected_session_id'] === null
        && $db->browser['takeover_confirmed'] === 0, 'restricted decision leaves doctor device choice and active session intact');
}
list($model, $db) = manual_model(); $db->user = manual_approver_user(); $db->user['role'] = 'user';
manual_error(function () use ($model, $approver_session) { $model->decide('1', 'approve', 'Identitas diperiksa.', true, $approver_session); },
    'FORBIDDEN', 'restricted role rechecked inside decision transaction');
manual_check($db->mutations === 0 && $db->rollbacks === 1 && $db->commits === 0, 'revoked restricted role changes no request');

list($model, $db) = manual_model(); $db->request['request_expires_at'] = date('Y-m-d H:i:s', time() - 1);
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'REQUEST_EXPIRED', 'expired request cannot be approved');
manual_check($db->mutations === 0 && $db->rollbacks === 1, 'expired request remains untouched');
list($model, $db) = manual_model(); $db->request['reason'] = '  ';
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'REASON_REQUIRED', 'request must carry doctor reason');
list($model, $db) = manual_model(); $db->qr = array('id' => 9);
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'QR_ALREADY_APPROVED', 'existing QR approval blocks manual approval');
manual_check($db->mutations === 0, 'QR conflict does not create manual grant');
list($model, $db, $siap) = manual_model(); $siap->rows[] = manual_doctor();
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'DOCTOR_CHANGED', 'ambiguous mapping blocks approval');
foreach (array('st_aktif' => 0, 'tipe_pegawai_id' => 2, 'karyawanid' => 12, 'ST_AKSES_SIMRS' => 1) as $field => $invalid) {
    list($model, $db, $siap) = manual_model(); $siap->rows[0][$field] = $invalid;
    manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'DOCTOR_CHANGED', 'current doctor state checked: ' . $field);
}
list($model, $db, $siap) = manual_model(); $siap->rows = array();
$result = $model->decide('1', 'reject', 'Identitas belum dapat dipastikan.', false, $session);
manual_check($result['status'] === 'rejected' && $result['access_expires_at'] === null, 'rejection grants no access and does not require positive identity');
list($model, $db) = manual_model(); $db->user['role'] = 'user';
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'FORBIDDEN', 'role rechecked inside transaction');
manual_check($db->mutations === 0, 'revoked admin cannot mutate request');
list($model, $db) = manual_model(); $db->schema = false;
manual_check(!$model->ready() && $model->history(11) === array(), 'missing DDL handled without breaking own history');
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'SCHEMA_MISSING', 'missing schema disables decisions');
manual_check($db->transactions === 0, 'missing schema never starts mutation');
list($model, $db) = manual_model(); $db->fail_update = true;
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'SERVICE_UNAVAILABLE', 'database failure rolls decision back');
manual_check($db->request['status'] === 'pending' && $db->rollbacks === 1 && $db->commits === 0, 'failed update leaves no grant');

list($model, $db) = manual_model(); manual_browser($db); $old_active = $db->active;
$result = $model->decide('1', 'approve', 'Identitas diperiksa langsung.', true, $session);
manual_check($result['status'] === 'approved' && $db->browser['status'] === 'approved', 'SDM approves identity despite another active device');
manual_check($db->browser['expected_session_id'] === null && $db->browser['takeover_confirmed'] === 0, 'SDM approval clears stale takeover consent for the doctor to decide');
manual_check($db->active === $old_active && $db->active_reads === 0, 'SDM neither inspects nor closes an active device session');
foreach (array(array('82', true), array('forged-id', true), array(array('82'), true)) as $forged) {
    list($model, $db) = manual_model(); manual_browser($db);
    $model->decide('1', 'approve', 'Identitas diperiksa.', true, $session, $forged[0], $forged[1]);
    manual_check($db->browser['expected_session_id'] === null && $db->browser['takeover_confirmed'] === 0, 'legacy model arguments cannot record admin takeover consent');
}
list($model, $db) = manual_model(); manual_browser($db); $db->browser['simrs_user_id'] = 99;
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'REQUEST_RECREATE', 'browser account context must still match before SDM approval');
manual_check($db->request['status'] === 'pending' && $db->browser['status'] === 'waiting', 'context mismatch grants no access');
list($model, $db) = manual_model(); manual_browser($db); $db->fail_update = true;
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa', true, $session); }, 'SERVICE_UNAVAILABLE', 'manual approval failure rolls back browser update');
manual_check($db->request['status'] === 'pending' && $db->browser['status'] === 'waiting', 'browser and manual approval remain atomic');

// Assistance is not locked after the threshold; approval itself consumes no date.
list($model, $db) = manual_model();
$db->tolerance_clock = date('Y-m-') . '15 12:00:00';
for ($day = 1; $day <= 7; $day++) $db->tolerance_dates[] = date('Y-m-') . sprintf('%02d', $day);
$result = $model->decide('1', 'approve', 'Periksa identitas.', true, $session);
manual_check($result['status'] === 'approved' && $db->mutations === 1 && count($db->tolerance_dates) === 7,
    'SDM may approve an eighth date without counting it before successful SIMRS activation');
list($model, $db) = manual_model();
$db->tolerance_clock = date('Y-m-') . '15 12:00:00';
for ($day = 1; $day <= 7; $day++) $db->tolerance_dates[] = date('Y-m-') . sprintf('%02d', $day);
$db->tolerance_dates[6] = date('Y-m-') . '15';
$result = $model->decide('1', 'approve', 'Periksa identitas.', true, $session);
manual_check($result['status'] === 'approved' && count($db->tolerance_dates) === 7, 'seven used dates allow another approval on the same used date');
list($model, $db) = manual_model(); $db->tolerance_available = false;
manual_error(function () use ($model, $session) { $model->decide('1', 'approve', 'Periksa identitas.', true, $session); },
    'MANUAL_TOLERANCE_UNAVAILABLE', 'approval fails closed when tolerance cannot be counted');
manual_check($db->mutations === 0, 'unavailable tolerance grants no manual access');
$result = $model->decide('1', 'reject', 'Identitas belum sesuai.', false, $session);
manual_check($result['status'] === 'rejected', 'reject remains available when tolerance service is unavailable');

class ManualInput {
    public $verb = 'POST'; public $post = array();
    public function method() { return $this->verb; }
    public function post($name, $filter = false) { return isset($this->post[$name]) ? $this->post[$name] : null; }
}
class ManualSession {
    public $values; public $destroyed = false;
    public function __construct() { $this->values = manual_session(); }
    public function userdata($name) { return isset($this->values[$name]) ? $this->values[$name] : null; }
    public function set_userdata($name, $value) { $this->values[$name] = $value; }
    public function sess_destroy() { $this->destroyed = true; $this->values = array(); }
}
class ManualRedirect extends Exception {}
function redirect($path) { throw new ManualRedirect($path); }
class ManualOutput {
    public $status = 200; public $body;
    public function set_content_type($type, $charset = null) { return $this; }
    public function set_status_header($status) { $this->status = $status; return $this; }
    public function set_output($body) { $this->body = json_decode($body, true); return $this; }
}
class ManualLoader {
    public $view_name; public $values;
    public function view($name, array $values) { $this->view_name = $name; $this->values = $values; return $this; }
}
class ManualControllerHarness extends Simrs_access {
    public $input; public $session; public $output; public $manual_access; public $load;
    public function __construct($model) { $this->input = new ManualInput(); $this->session = new ManualSession(); $this->output = new ManualOutput(); $this->manual_access = $model; $this->load = new ManualLoader(); }
}
class ManualListingHarness extends Simrs_manual_access_model {
    public $user; public $reads = 0;
    public function __construct($user) { $this->user = $user; }
    public function admin_user($id, $lock = false) { return $this->user; }
    public function ready() { return true; }
    public function listing() { $this->reads++; return array('requests' => array(array('id' => '1')), 'history' => array(array('id' => '2'))); }
}
foreach (array('index', 'data') as $method) {
    $listing = new ManualListingHarness(manual_approver_user()); $controller = new ManualControllerHarness($listing);
    $controller->session->values = $approver_session; $controller->input->verb = 'GET'; $controller->$method();
    $values = $method === 'index' ? $controller->load->values : $controller->output->body['data'];
    manual_check($listing->reads === 1 && $values['requests'][0]['id'] === '1' && $values['history'][0]['id'] === '2',
        'restricted role can open ' . $method . ' and read pending requests plus approval history');
    manual_check($method !== 'index' || ($controller->load->view_name === 'admin/simrs_access' && $values['admin_name'] === 'Penyetuju Test'),
        'restricted approval page uses fresh approver name');
    $listing->user['role'] = 'user';
    if ($method === 'index') {
        try { $controller->$method(); manual_check(false, 'revoked page must redirect'); }
        catch (ManualRedirect $redirect) { manual_check($redirect->getMessage() === 'admin/login', 'revoked page redirects directly to login'); }
    } else {
        $controller->$method();
        manual_check($controller->output->status === 403 && $controller->output->body['code'] === 'FORBIDDEN'
            && $controller->output->body['data']['login_url'] === site_url('admin/login'), 'revoked data response supplies login destination');
    }
    manual_check($controller->session->destroyed && $listing->reads === 1, 'revoked role destroys stale session before ' . $method . ' can list any request');
}
list($model, $db) = manual_model(); $controller = new ManualControllerHarness($model);
$controller->input->post = array('csrf_token' => str_repeat('b', 64), 'request_id' => '1', 'decision' => 'approve',
    'decision_note' => 'Identitas diperiksa.', 'identity_confirmed' => '1');
$controller->input->verb = 'GET'; $controller->decide();
manual_check($controller->output->status === 405 && $db->transactions === 0, 'GET cannot approve');
$controller->input->verb = 'POST'; $controller->input->post['csrf_token'] = str_repeat('f', 64); $controller->decide();
manual_check($controller->output->status === 403 && $controller->output->body['code'] === 'CSRF_INVALID' && $db->transactions === 0, 'forged POST CSRF rejected before decision');
$controller->input->post['csrf_token'] = str_repeat('b', 64); unset($controller->input->post['identity_confirmed']); $controller->decide();
manual_check($controller->output->body['code'] === 'IDENTITY_REQUIRED' && $db->transactions === 0, 'server rejects missing checkbox independently of browser validation');
$controller->input->post['identity_confirmed'] = '1'; $controller->decide();
manual_check($controller->output->body['status'] && $db->mutations === 1, 'valid protected POST approves');
manual_check(!isset($controller->output->body['data']['login_ref']) && !isset($controller->output->body['data']['token']), 'decision response does not expose login ref or session token');

list($model, $db) = manual_model(); manual_browser($db); $controller = new ManualControllerHarness($model);
$controller->input->post = array('csrf_token' => str_repeat('b', 64), 'request_id' => '1', 'decision' => 'approve',
    'decision_note' => 'Identitas diperiksa', 'identity_confirmed' => '1', 'expected_session_id' => '82', 'takeover_confirmed' => '1');
$controller->decide();
manual_check($controller->output->body['status'] && $db->browser['status'] === 'approved', 'protected POST approves while leaving device decision to doctor');
manual_check($db->browser['expected_session_id'] === null && $db->browser['takeover_confirmed'] === 0, 'forged POST takeover fields are not accepted as doctor consent');

foreach (array('approve', 'reject') as $decision) {
    list($model, $db) = manual_model(); $db->user = manual_approver_user(); $controller = new ManualControllerHarness($model);
    $controller->session->values = $approver_session;
    $controller->input->post = array('csrf_token' => str_repeat('f', 64), 'request_id' => '1', 'decision' => $decision,
        'decision_note' => 'Identitas diperiksa oleh kepala ruangan.', 'identity_confirmed' => '1');
    $controller->decide();
    manual_check($controller->output->status === 403 && $controller->output->body['code'] === 'CSRF_INVALID' && $db->transactions === 0,
        'restricted ' . $decision . ' still requires own CSRF');
    $controller->input->post['csrf_token'] = str_repeat('b', 64); $controller->decide();
    manual_check($controller->output->body['status'] && $db->mutations === 1
        && $db->request['decided_by_name'] === 'Penyetuju Test', 'restricted role can submit protected ' . $decision . ' POST');
}

// Render with hostile fixtures to check PHP boundaries; dynamic rows use textContent.
function base_url($path) { return '/absen_qr_dev/' . $path; }
function site_url($path) { return '/absen_qr_dev/index.php/' . $path; }
$ready = false; $requests = array(array('nama_dokter' => '</script><script>bad()</script>')); $history = array();
$csrf_token = str_repeat('b', 64); $server_time = time(); $admin_name = '<img src=x onerror=bad()>';
class ManualViewHarness {
    public $session;
    public function __construct() { $this->session = new ManualSession(); }
    public function render(array $values) {
        extract($values); ob_start(); require __DIR__ . '/../../application/views/admin/simrs_access.php'; return ob_get_clean();
    }
}
$view = new ManualViewHarness();
$html = $view->render(compact('ready', 'requests', 'history', 'csrf_token', 'server_time', 'admin_name'));
manual_check(strpos($html, '<img src=x onerror=bad()>') === false && strpos($html, '&lt;img') !== false, 'admin name escaped in HTML');
manual_check(strpos($html, '</script><script>bad()') === false, 'bootstrap JSON cannot close script element');
manual_check(strpos($html, 'database/simrs_access_manual_requests.sql') !== false, 'missing schema banner identifies manual SQL file');
manual_check(strpos($html, 'innerHTML') === false && strpos($html, 'textContent') !== false, 'dynamic request content uses text nodes');
manual_check(strpos($html, 'takeoverConfirmed') === false && strpos($html, 'expected_session_id') === false, 'SDM form contains no takeover control or consent fields');
manual_check(strpos($html, 'dokter yang mengonfirmasi pemindahan akses') !== false, 'SDM receives a clear explanation of the doctor device decision');
echo 'OK: ' . $assertions . ' manual admin assertions; no network or database writes.' . PHP_EOL;
