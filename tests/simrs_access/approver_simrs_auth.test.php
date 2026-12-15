<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// Pure auth/router/session mocks. No application bootstrap, network or real database.
define('BASEPATH', __DIR__);
$approver_assertions = 0;
function approver_check($condition, $message) {
    global $approver_assertions; $approver_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
class ApproverRedirect extends Exception {
    public $target;
    public function __construct($target) { parent::__construct('redirect'); $this->target = $target; }
}
class ApproverDenied extends Exception {
    public $status;
    public function __construct($status) { parent::__construct('denied'); $this->status = $status; }
}
function redirect($target) { throw new ApproverRedirect($target); }
function show_error($message, $status = 500, $heading = '') { throw new ApproverDenied($status); }
function approver_redirect($callback, $target, $message) {
    try { $callback(); } catch (ApproverRedirect $redirect) {
        approver_check($redirect->target === $target, $message . ': ' . $redirect->target); return;
    }
    approver_check(false, $message . ': no redirect');
}
function &get_instance() { return $GLOBALS['approver_ci']; }
function approver_user($role = 'approver_simrs') {
    static $password_hash;
    if ($password_hash === null) $password_hash = password_hash('synthetic-password', PASSWORD_BCRYPT);
    return (object) array('id' => 17, 'username' => 'petugas_test', 'fullname' => 'Petugas Test', 'role' => $role,
        'password' => $password_hash, 'token' => str_repeat('a', 64),
        'mfa_enabled' => 1, 'mfa_secret' => 'SYNTHETICSECRET');
}
function approver_session($role = 'approver_simrs') {
    return array('login' => true, 'role' => $role, 'admin_login' => $role === 'admin', 'user_login' => $role === 'user',
        'admin_id' => 17, 'user_id' => 17, 'session_token' => str_repeat('a', 64));
}
class ApproverSession {
    public $values; public $destroyed = false; public $regenerated = 0; public $flash = array();
    public function __construct(array $values) { $this->values = $values; }
    public function userdata($name) { return isset($this->values[$name]) ? $this->values[$name] : null; }
    public function set_userdata($name, $value = null) {
        if (is_array($name)) $this->values = array_merge($this->values, $name);
        else $this->values[$name] = $value;
    }
    public function unset_userdata($name) {
        foreach ((array) $name as $key) {
            unset($this->values[$key]);
        }
    }
    public function sess_destroy() { $this->destroyed = true; $this->values = array(); }
    public function sess_regenerate($destroy = false) { $this->regenerated++; }
    public function set_flashdata($name, $value) { $this->flash[$name] = $value; }
}
class ApproverResult {
    private $user;
    public function __construct($user) { $this->user = $user; }
    public function row() { return $this->user ? clone $this->user : null; }
}
class ApproverDB {
    public $user; public $reads = 0; public $updates = array(); private $where = array();
    public function __construct($user) { $this->user = $user; }
    public function where($name, $value) { $this->where[$name] = $value; return $this; }
    public function get($table) {
        approver_check($table === 'users', 'auth reads only synthetic users'); $this->reads++;
        $matched = $this->user;
        foreach ($this->where as $key => $value) if (!$matched || (string) $matched->$key !== (string) $value) $matched = null;
        $this->where = array(); return new ApproverResult($matched);
    }
    public function update($table, array $values) {
        approver_check($table === 'users' && isset($this->where['id']) && $this->where['id'] === 17,
            'auth mutations limited to selected synthetic user');
        $this->updates[] = $values;
        foreach ($values as $name => $value) $this->user->$name = $value;
        $this->where = array(); return true;
    }
}
class ApproverRouter {
    public $directory; public $controller; public $method;
    public function __construct($directory = 'admin/', $controller = 'simrs_access', $method = 'index') {
        $this->directory = $directory; $this->controller = $controller; $this->method = $method;
    }
    public function fetch_directory() { return $this->directory; }
    public function fetch_class() { return $this->controller; }
    public function fetch_method() { return $this->method; }
}
class ApproverInput {
    public $values = array();
    public function post($name, $filter = false) { return isset($this->values[$name]) ? $this->values[$name] : null; }
    public function get($name, $filter = false) { return null; }
}
class ApproverAuthenticator {
    public $valid = true; public $verifications = array();
    public function verifyCode($secret, $otp, $window) {
        $this->verifications[] = array($secret, $otp, $window); return $this->valid;
    }
    public function createSecret($length) { return 'SYNTHETICNEWSECRET'; }
    public function getQRCodeGoogleUrl($label, $username, $secret) { return 'synthetic-qr'; }
}
class ApproverLoader {
    public $libraries = array(); public $view_name; public $view_data;
    public function library($name) { $this->libraries[] = $name; }
    public function view($name, $data = null) { $this->view_name = $name; $this->view_data = $data; }
}
class CI_Controller {
    public $session; public $db; public $input; public $load; public $googleauthenticator;
    public function __construct() {
        $fixture = $GLOBALS['approver_ci'];
        foreach (array('session', 'db', 'input', 'load', 'googleauthenticator') as $name) $this->$name = $fixture->$name;
    }
}
require __DIR__ . '/../../application/hooks/SingleDevice.php';
require __DIR__ . '/../../application/controllers/admin/Login.php';
require __DIR__ . '/../../application/controllers/admin/Mfa.php';
function approver_fixture($role = 'approver_simrs', $session = null) {
    $fixture = (object) array('db' => new ApproverDB(approver_user($role)),
        'session' => new ApproverSession($session === null ? approver_session($role) : $session),
        'router' => new ApproverRouter(), 'input' => new ApproverInput(), 'load' => new ApproverLoader(),
        'googleauthenticator' => new ApproverAuthenticator());
    $GLOBALS['approver_ci'] = $fixture;
    return $fixture;
}

$routes = array(array('dashboard', 'index'), array('simrs_access', 'index'), array('simrs_access', 'data'),
    array('simrs_access', 'decide'), array('login', 'index'), array('login', 'logout'));
foreach ($routes as $route) {
    approver_check(SingleDevice::approver_route_allowed('admin/', $route[0], $route[1]), 'explicit route allowed: ' . implode('/', $route));
    $fixture = approver_fixture(); $fixture->router = new ApproverRouter('admin/', $route[0], $route[1]);
    (new SingleDevice())->validate();
    approver_check(!$fixture->session->destroyed && $fixture->db->reads === 1 && !$fixture->db->updates,
        'fresh restricted session passes allowed route without writes: ' . implode('/', $route));
}
approver_check(SingleDevice::approver_route_allowed('/ADMIN/', 'SIMRS_ACCESS', 'DATA'), 'router case normalized consistently');
$blocked = array(array('admin/', 'dashboard', 'count_cuti'), array('admin/', 'simrs_access', 'authorize'),
    array('admin/', 'simrs_access', 'admin_session'), array('admin/', 'simrs_access', 'csrf_token'),
    array('admin/', 'simrs_access', '__construct'), array('admin/', 'login', 'proses'), array('admin/', 'login', 'mfa'),
    array('admin/', 'login', 'mfa_proses'), array('admin/', 'mfa', 'force_setup'), array('admin/', 'mfa', 'verify_force_setup'),
    array('', 'simrs_access', 'index'), array('api/', 'Payroll', 'index'), array('api/', 'Auth_admin', 'login'),
    array('api/', 'Tracking', 'history'),
    array('api/', 'Auth_karyawan_', 'login_pin'), array('api/nested/', 'Auth', 'login_pin'),
    array('admin/nested/', 'simrs_access', 'index'));
foreach (array('Users', 'Master', 'Master_Karyawan', 'Liveqr', 'Kiosk_keys', 'Locations', 'Device', 'Fake_gps_logs', 'Jadwal', 'Jadwal_override',
    'Cuti', 'Rekap', 'Rekap_bulanan', 'Rekap_absensi_dokter', 'Simrs_access_monitor', 'Simrs_account_verification', 'Presensi_manual',
    'Slipgaji', 'Slipgaji_pns', 'Slipgaji_thl', 'Upload_slipgaji', 'Tracking', 'Test') as $controller) {
    $blocked[] = array('admin/', $controller, 'index');
}
foreach ($blocked as $route) {
    approver_check(!SingleDevice::approver_route_allowed($route[0], $route[1], $route[2]), 'unlisted route blocked: ' . implode('/', $route));
    $fixture = approver_fixture(); $fixture->router = new ApproverRouter($route[0], $route[1], $route[2]);
    approver_redirect(function () { (new SingleDevice())->validate(); }, 'admin/login',
        'blocked direct URL returns to sign-in before controller method: ' . implode('/', $route));
    approver_check($fixture->session->destroyed && !$fixture->db->updates, 'blocked route ends session without changing account');
}
// Personal phone APIs keep their own PIN/JWT/signed-request authentication.
// The unrelated backend cookie neither authenticates nor blocks those requests.
$personal_routes = array(array('auth', 'login_pin'), array('auth_karyawan', 'login_pin'), array('attendance', 'scan'),
    array('tracking', 'save'), array('tracking', 'save_batch'), array('simrs_access', 'scan'), array('simrs_doctor_login', 'authorize'));
foreach ($personal_routes as $route) {
    approver_check(!SingleDevice::approver_route_allowed('api/', $route[0], $route[1]),
        'personal API does not become a backend-role permission: ' . implode('/', $route));
    foreach (array('valid', 'expired', 'missing') as $cookie_state) {
        $fixture = approver_fixture(); $fixture->router = new ApproverRouter('api/', $route[0], $route[1]);
        if ($cookie_state === 'expired') $fixture->session->values['session_token'] = str_repeat('f', 64);
        if ($cookie_state === 'missing') unset($fixture->session->values['session_token']);
        (new SingleDevice())->validate();
        approver_check(!$fixture->session->destroyed && $fixture->db->reads === 0 && !$fixture->db->updates,
            'personal API reaches independent authentication without backend DB/token processing: ' . implode('/', $route) . ' / ' . $cookie_state);
        approver_check($fixture->session->userdata('role') === 'approver_simrs' && $fixture->session->userdata('admin_login') === false,
            'personal API bypass grants no backend privilege and preserves unrelated cookie');
    }
}
$fixture = approver_fixture(); $fixture->router = new ApproverRouter('/API/', 'ATTENDANCE', 'status_today');
(new SingleDevice())->validate();
approver_check($fixture->db->reads === 0 && !$fixture->session->destroyed, 'independent personal API route normalization matches CI router');
$fixture = approver_fixture('admin'); $fixture->router = new ApproverRouter('api/', 'attendance', 'scan');
(new SingleDevice())->validate();
approver_check($fixture->db->reads === 1 && !$fixture->session->destroyed, 'personal API exception leaves ordinary admin token validation unchanged');
$fixture->db->user->token = 'changed';
approver_redirect(function () { (new SingleDevice())->validate(); }, 'admin/login?msg=logged_elsewhere',
    'ordinary admin with replaced token retains original behavior even on personal API');
approver_check($fixture->session->destroyed, 'personal API exception is restricted to approver cookie');
foreach (array(array('login', false), array('login', 'false'), array('login', 'logged-in'), array('admin_login', true),
    array('admin_login', '0'), array('user_id', 18), array('session_token', null), array('admin_id', null)) as $change) {
    $values = approver_session(); $values[$change[0]] = $change[1]; $fixture = approver_fixture('approver_simrs', $values);
    approver_redirect(function () { (new SingleDevice())->validate(); }, 'admin/login', 'invalid restricted session logs out: ' . $change[0]);
    approver_check($fixture->session->destroyed && !$fixture->db->updates, 'invalid session destroyed without writes: ' . $change[0]);
}
foreach (array(array('role', 'admin'), array('mfa_enabled', 0), array('mfa_secret', '')) as $change) {
    $fixture = approver_fixture(); $fixture->db->user->{$change[0]} = $change[1];
    approver_redirect(function () { (new SingleDevice())->validate(); }, 'admin/login', 'fresh account state invalidates restricted session: ' . $change[0]);
    approver_check($fixture->session->destroyed, 'fresh restricted security change clears session');
}
$fixture = approver_fixture(); $fixture->db->user->token = str_repeat('b', 64);
approver_redirect(function () { (new SingleDevice())->validate(); }, 'admin/login?msg=logged_elsewhere', 'token replaced on another device logs out');
approver_check($fixture->session->destroyed, 'replaced restricted token destroys session');
$fixture = approver_fixture(); $fixture->db->user = null;
approver_redirect(function () { (new SingleDevice())->validate(); }, 'admin/login?msg=logged_elsewhere', 'deleted restricted account logs out');
$fixture = approver_fixture('admin'); $fixture->db->user->role = 'approver_simrs';
approver_redirect(function () { (new SingleDevice())->validate(); }, 'admin/login', 'admin demotion to restricted role invalidates stale privileged session');
approver_check($fixture->session->destroyed, 'stale admin session destroyed after demotion');
$fixture = approver_fixture('user'); $fixture->db->user->role = 'approver_simrs';
$fixture->router = new ApproverRouter('admin/', 'Jadwal', 'index');
approver_redirect(function () { (new SingleDevice())->validate(); }, 'admin/login', 'user changed to restricted role cannot retain stale Jadwal access');
approver_check($fixture->session->destroyed, 'stale general-user session destroyed after restricted-role change');
$fixture = approver_fixture('admin'); $fixture->router = new ApproverRouter('admin/', 'Users', 'index');
(new SingleDevice())->validate();
approver_check(!$fixture->session->destroyed && $fixture->db->reads === 1, 'existing admin keeps normal menu access and token check');
$fixture->db->user->token = 'changed';
approver_redirect(function () { (new SingleDevice())->validate(); }, 'admin/login?msg=logged_elsewhere', 'existing admin single-device behavior retained');
$fixture = approver_fixture('user'); $fixture->router = new ApproverRouter('admin/', 'Jadwal', 'index');
(new SingleDevice())->validate();
approver_check(!$fixture->session->destroyed && $fixture->db->reads === 1, 'existing user keeps menu behavior after fresh-role read');
$fixture->db->user->token = 'changed'; (new SingleDevice())->validate();
approver_check(!$fixture->session->destroyed, 'existing general-user token handling remains unchanged');
$fixture = approver_fixture('user', array()); (new SingleDevice())->validate();
approver_check(!$fixture->session->destroyed && $fixture->db->reads === 0, 'anonymous login/setup routes remain unaffected by hook');

// Regular password + OTP sign-in must authenticate a restricted account without elevating it.
$fixture = approver_fixture('approver_simrs', array());
$fixture->input->values = array('username' => 'petugas_test', 'password' => 'synthetic-password', 'captcha' => 'K7M9Q');
$fixture->session->values['captcha_code'] = 'K7M9Q';
$login = new Login();
approver_redirect(function () use ($login) { $login->proses(); }, 'admin/login/mfa', 'restricted password login still requires MFA');
approver_check($fixture->session->userdata('tmp_user_id') === 17 && !$fixture->session->userdata('login') && !$fixture->db->updates,
    'password verification creates only pending MFA identity');
$fixture->input->values = array('otp' => '123456'); $fixture->googleauthenticator->valid = false;
approver_redirect(function () use ($login) { $login->mfa_proses(); }, 'admin/login/mfa', 'wrong OTP cannot log in restricted account');
approver_check(!$fixture->session->userdata('login') && !$fixture->db->updates && $fixture->session->regenerated === 0,
    'failed OTP creates no token or authenticated session');
$fixture->googleauthenticator->valid = true;
approver_redirect(function () use ($login) { $login->mfa_proses(); }, 'admin/dashboard', 'valid restricted MFA sign-in goes to dashboard');
$values = $fixture->session->values;
approver_check($values['login'] === true && $values['role'] === 'approver_simrs' && $values['admin_login'] === false
    && $values['user_login'] === false && $values['user_id'] === 17 && $values['admin_id'] === 17,
    'normal MFA creates restricted session with no admin or ordinary-user privilege');
approver_check(preg_match('/^[a-f0-9]{64}$/D', $values['session_token']) === 1 && $values['session_token'] === $fixture->db->user->token
    && $values['session_token'] !== str_repeat('a', 64) && $fixture->session->regenerated === 1
    && !isset($values['tmp_user_id']), 'normal MFA rotates token/session and clears pending identity');
approver_check(count($fixture->db->updates) === 1 && array_keys($fixture->db->updates[0]) === array('token'),
    'normal MFA writes only synthetic account token');
(new SingleDevice())->validate();
approver_check(!$fixture->session->destroyed, 'normal MFA-created session satisfies restricted route guard');
approver_redirect(function () use ($login) { $login->index(); }, 'admin/dashboard', 'already authenticated restricted login goes to dashboard');
approver_redirect(function () use ($login) { $login->logout(); }, 'admin/login', 'restricted logout returns to login');
approver_check($fixture->session->destroyed, 'restricted logout clears session');

// First MFA setup uses the same restricted privileges, requires a valid activation token (F6), and issues a session-backed token accepted by the guard.
$fixture = approver_fixture('approver_simrs', array('tmp_setup_mfa' => 17));
$fixture->db->user->mfa_enabled = 0; $fixture->db->user->mfa_secret = '';
$fixture->db->user->mfa_enroll_token_hash = hash('sha256', 'SYNTHETICTOKEN');
$fixture->db->user->mfa_enroll_expires_at = date('Y-m-d H:i:s', time() + 3600);
$mfa = new Mfa(); $mfa->force_setup();
approver_check($fixture->load->view_name === 'admin/mfa_force_setup_view' && empty($fixture->load->view_data['enrollVerified']) && $fixture->db->user->mfa_secret === '',
    'first setup Step 1 requires activation token before exposing any secret');
$fixture->input->values = array('enroll_token' => 'SYNTHETICTOKEN');
approver_redirect(function () use ($mfa) { $mfa->verify_enroll_token(); }, 'admin/mfa/force_setup', 'valid activation token unlocks Step 2');
$mfa->force_setup();
approver_check($fixture->load->view_name === 'admin/mfa_force_setup_view' && !empty($fixture->load->view_data['enrollVerified'])
    && $fixture->load->view_data['qrCodeUrl'] === 'synthetic-qr'
    && $fixture->session->userdata('tmp_setup_mfa_secret') === 'SYNTHETICNEWSECRET' && $fixture->db->user->mfa_secret === '',
    'Step 2 generates synthetic secret in session and opens setup QR view without writing DB');
approver_check(!$fixture->session->userdata('login') && !$fixture->session->userdata('admin_login'), 'setup QR alone grants no login privilege');
$fixture->input->values = array('otp' => '123456'); $fixture->googleauthenticator->valid = false;
$before = count($fixture->db->updates);
approver_redirect(function () use ($mfa) { $mfa->verify_force_setup(); }, 'admin/mfa/force_setup', 'wrong first-setup OTP stays on setup');
approver_check(count($fixture->db->updates) === $before && !$fixture->session->userdata('login'), 'failed setup OTP enables no MFA or login');
$fixture->googleauthenticator->valid = true;
approver_redirect(function () use ($mfa) { $mfa->verify_force_setup(); }, 'admin/dashboard', 'successful restricted first MFA setup goes to dashboard');
approver_check($fixture->db->user->mfa_secret === 'SYNTHETICNEWSECRET', 'verified first setup persists secret only on OTP confirmation');
$values = $fixture->session->values;
approver_check($fixture->db->user->mfa_enabled === 1 && $values['login'] === true && $values['role'] === 'approver_simrs'
    && $values['admin_login'] === false && $values['user_login'] === false && $values['admin_id'] === 17 && $values['user_id'] === 17,
    'first MFA setup creates authenticated restricted session without admin privilege');
approver_check($fixture->session->regenerated === 1 && !isset($values['tmp_setup_mfa'])
    && preg_match('/^[a-f0-9]{64}$/D', $values['session_token']) === 1 && $values['session_token'] === $fixture->db->user->token,
    'first MFA setup rotates token/session and clears setup identity');
(new SingleDevice())->validate();
approver_check(!$fixture->session->destroyed, 'first-setup session satisfies restricted guard');

foreach (array('admin', 'user') as $role) {
    $fixture = approver_fixture($role, array('tmp_user_id' => 17)); $fixture->input->values = array('otp' => '123456');
    $login = new Login();
    approver_redirect(function () use ($login) { $login->mfa_proses(); }, 'admin/dashboard', 'existing ' . $role . ' MFA dashboard redirect retained');
    approver_check($fixture->session->userdata('admin_login') === ($role === 'admin')
        && $fixture->session->userdata('user_login') === ($role === 'user') && $fixture->session->userdata('role') === $role,
        'existing ' . $role . ' normal MFA privileges retained');
    $fixture = approver_fixture($role, array('tmp_setup_mfa' => 17, 'tmp_setup_mfa_verified' => 17, 'tmp_setup_mfa_secret' => 'SYNTHETICNEWSECRET'));
    $fixture->db->user->mfa_enabled = 0;
    $fixture->db->user->mfa_enroll_token_hash = hash('sha256', 'SYNTHETICTOKEN');
    $fixture->db->user->mfa_enroll_expires_at = date('Y-m-d H:i:s', time() + 3600);
    $fixture->input->values = array('otp' => '123456'); $mfa = new Mfa();
    approver_redirect(function () use ($mfa) { $mfa->verify_force_setup(); }, 'admin/dashboard', 'existing ' . $role . ' first setup redirect retained');
    approver_check($fixture->session->userdata('admin_login') === ($role === 'admin')
        && $fixture->session->userdata('user_login') === ($role === 'user')
        && $fixture->session->userdata('role') === $role
        && $fixture->session->userdata('admin_id') === 17,
        'existing ' . $role . ' first-setup session assigns role-scoped privileges');
}
echo 'OK: ' . $approver_assertions . ' restricted role auth assertions; no network or database writes.' . PHP_EOL;
