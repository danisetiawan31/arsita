<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Standalone offline tests for Phase 3 authentication, token revocation,
// throttling, PIN hashing, and admin MFA hardening.

define('BASEPATH', __DIR__);
define('FCPATH', dirname(__DIR__, 2) . '/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');

$p3_assertions = 0;
function p3_check($condition, $message)
{
    global $p3_assertions;
    $p3_assertions++;
    if (!$condition) {
        throw new Exception('FAIL: ' . $message);
    }
}

function redirect($uri = '')
{
    throw new RuntimeException('REDIRECT:' . $uri);
}

class P3Config
{
    public $items = [
        'qr_secret'  => 'synthetic-qr-secret-key-0123456789abcdef',
        'jwt_secret' => 'synthetic-jwt-secret-key-fedcba9876543210',
        'pin_pepper' => 'synthetic-pin-pepper-secret-0123456789abcd',
    ];
    public function load($file = '', $use_sections = false) {}
    public function item($key, $index = '')
    {
        return isset($this->items[$key]) ? $this->items[$key] : null;
    }
}

class P3CI
{
    public static $instance;
    public $config;
    public function __construct($config) { $this->config = $config; }
}

function &get_instance()
{
    return P3CI::$instance;
}

if (!class_exists('CI_Model', false)) {
    class CI_Model {}
}
if (!class_exists('CI_Controller', false)) {
    class CI_Controller
    {
        public $session;
        public $db;
        public $input;
        public $load;
        public $googleauthenticator;
        public $auth_throttle;
        public function __construct() {}
    }
}

// ---------------------------------------------------------------------------
// 1. Jwt_lib: separate jwt_secret, mandatory 7-day exp, fail-closed config
// ---------------------------------------------------------------------------
require_once APPPATH . 'libraries/Jwt_lib.php';

$cfg = new P3Config();
P3CI::$instance = new P3CI($cfg);
$jwtLib = new Jwt_lib();

$now = time();
$tok = $jwtLib->encode(['karyawan_id' => 42, 'device_id' => 'dev-1']);
$decoded = $jwtLib->decode($tok);
p3_check(is_array($decoded) && (int) $decoded['karyawan_id'] === 42, 'Jwt_lib encodes and decodes valid payload');
p3_check(isset($decoded['exp']) && $decoded['exp'] >= $now + 604790 && $decoded['exp'] <= $now + 604810,
    'Jwt_lib defaults JWT lifetime to 7 days (604800s)');

// Token signed with qr_secret instead of jwt_secret must fail
$qrOnlyPayload = ['karyawan_id' => 42, 'exp' => time() + 3600];
$b64h = rtrim(strtr(base64_encode('{"alg":"HS256","typ":"JWT"}'), '+/', '-_'), '=');
$b64p = rtrim(strtr(base64_encode(json_encode($qrOnlyPayload)), '+/', '-_'), '=');
$qrSig = hash_hmac('sha256', "$b64h.$b64p", $cfg->items['qr_secret']);
p3_check($jwtLib->decode("$b64h.$b64p.$qrSig") === false, 'Jwt_lib rejects token signed with qr_secret');

// Token signed with jwt_secret but missing exp must fail
$noExpP = rtrim(strtr(base64_encode(json_encode(['karyawan_id' => 42])), '+/', '-_'), '=');
$noExpSig = hash_hmac('sha256', "$b64h.$noExpP", $cfg->items['jwt_secret']);
p3_check($jwtLib->decode("$b64h.$noExpP.$noExpSig") === false, 'Jwt_lib rejects token without exp claim');

// Expired token must fail
$expP = rtrim(strtr(base64_encode(json_encode(['karyawan_id' => 42, 'exp' => time() - 10])), '+/', '-_'), '=');
$expSig = hash_hmac('sha256', "$b64h.$expP", $cfg->items['jwt_secret']);
p3_check($jwtLib->decode("$b64h.$expP.$expSig") === false, 'Jwt_lib rejects expired token');

// Fail closed when jwt_secret is empty or placeholder
$cfg->items['jwt_secret'] = 'CHANGE_ME_JWT_SECRET';
$jwtLibPlaceholder = new Jwt_lib();
$threw = false;
try {
    $jwtLibPlaceholder->encode(['karyawan_id' => 1]);
} catch (RuntimeException $e) {
    $threw = true;
}
p3_check($threw && $jwtLibPlaceholder->decode($tok) === false, 'Jwt_lib fails closed when jwt_secret is placeholder');
$cfg->items['jwt_secret'] = 'synthetic-jwt-secret-key-fedcba9876543210';

// ---------------------------------------------------------------------------
// 2. Employee_auth: header, exp, device, st_aktif, and stored token revocation
// ---------------------------------------------------------------------------
require_once APPPATH . 'libraries/Employee_auth.php';

class P3DbRes
{
    private $row;
    public function __construct($row) { $this->row = $row; }
    public function row_array() { return $this->row; }
}

class P3FakeDb
{
    public $devices = [];
    public $karyawan = [];
    public function select($cols) { return $this; }
    public function get_where($table, $where, $limit = null)
    {
        if ($table === 'user_devices') {
            $id = (int) $where['karyawan_id'];
            return new P3DbRes(isset($this->devices[$id]) ? ['device_id' => $this->devices[$id]] : null);
        }
        if ($table === 'karyawan') {
            $id = (int) $where['karyawanid'];
            return new P3DbRes(isset($this->karyawan[$id]) ? $this->karyawan[$id] : null);
        }
        return new P3DbRes(null);
    }
}

class P3Input
{
    public $headers = [];
    public $postMap = [];
    public $ip = '203.0.113.10';
    public function get_request_header($name, $xss = false)
    {
        return isset($this->headers[$name]) ? $this->headers[$name] : null;
    }
    public function post($name, $xss = false)
    {
        return isset($this->postMap[$name]) ? $this->postMap[$name] : null;
    }
    public function ip_address() { return $this->ip; }
}

$empAuth = new Employee_auth();
$fakeDb = new P3FakeDb();
$fakeDb->devices[42] = 'dev-1';
$fakeDb->karyawan[42] = ['karyawanid' => 42, 'st_aktif' => '1', 'token' => $tok];

$ci = new stdClass();
$ci->jwt_lib = $jwtLib;
$ci->input = new P3Input();
$ci->db = $fakeDb;
$ci->db_siap = $fakeDb;

p3_check($empAuth->authenticate($ci)['http'] === 401, 'Employee_auth rejects missing Authorization header');

$ci->input->headers['Authorization'] = 'Bearer ' . $tok;
$okRes = $empAuth->authenticate($ci);
p3_check(!empty($okRes['ok']) && $okRes['user']['karyawan_id'] === 42, 'Employee_auth accepts matching active session and token');

$fakeDb->karyawan[42]['token'] = null;
$revRes = $empAuth->authenticate($ci);
p3_check(empty($revRes['ok']) && $revRes['error_code'] === 'AUTH_REVOKED' && $revRes['http'] === 401,
    'Employee_auth rejects session after stored token is cleared');

$fakeDb->karyawan[42]['token'] = $tok;
$fakeDb->karyawan[42]['st_aktif'] = '0';
$inactiveRes = $empAuth->authenticate($ci);
p3_check(empty($inactiveRes['ok']) && $inactiveRes['error_code'] === 'NOT_ELIGIBLE' && $inactiveRes['http'] === 403,
    'Employee_auth rejects inactive employee');

$fakeDb->karyawan[42]['st_aktif'] = '1';
$fakeDb->devices[42] = 'other-dev';
p3_check($empAuth->authenticate($ci)['error_code'] === 'DEVICE_INVALID', 'Employee_auth rejects unbound device');
p3_check($empAuth->verify_active_and_token($ci, 42, $tok) === true, 'verify_active_and_token passes with active matching token');
p3_check($empAuth->verify_active_and_token($ci, 42, 'wrong-token') === false, 'verify_active_and_token rejects mismatched token');

// ---------------------------------------------------------------------------
// 3. Auth_throttle: PIN (device + IP + global alarm) & Admin (identifier + IP)
// ---------------------------------------------------------------------------
require_once APPPATH . 'libraries/Auth_throttle.php';

class P3ThrottleDb
{
    public $tables = ['pin_login_attempts' => [], 'pin_reset_attempts' => [], 'admin_login_attempts' => []];
    private $nextIds = ['pin_login_attempts' => 1, 'pin_reset_attempts' => 1, 'admin_login_attempts' => 1];
    private $lastId = 0;
    private $where = [];
    public function table_exists($t) { return isset($this->tables[$t]); }
    public function where($k, $v = null) { $this->where[$k] = $v; return $this; }
    public function from($t) { return $t; }
    public function insert_id() { return $this->lastId; }
    public function insert($t, $row)
    {
        if (isset($this->nextIds[$t])) {
            $id = $this->nextIds[$t]++;
            $row['id'] = $id;
            $this->lastId = $id;
        }
        $this->tables[$t][] = $row;
        return true;
    }
    public function delete($t)
    {
        $w = $this->where;
        $this->where = [];
        $this->tables[$t] = array_values(array_filter($this->tables[$t], function ($r) use ($w) {
            foreach ($w as $k => $v) {
                if (($r[$k] ?? null) !== $v) return true;
            }
            return false;
        }));
    }
    public function count_all_results($t)
    {
        $w = $this->where;
        $this->where = [];
        $c = 0;
        foreach ($this->tables[$t] as $r) {
            $match = true;
            foreach ($w as $k => $v) {
                if (substr($k, -3) === ' >=') {
                    $col = substr($k, 0, -3);
                    if (($r[$col] ?? '') < $v) { $match = false; break; }
                } else {
                    if (($r[$k] ?? null) !== $v) { $match = false; break; }
                }
            }
            if ($match) $c++;
        }
        return $c;
    }
}

$tDb = new P3ThrottleDb();
$throttle = new Auth_throttle();
$baseNow = 1700000000;
for ($i = 0; $i < 4; $i++) {
    $throttle->record_pin_failure($tDb, '198.51.100.1', 'dev-a', $baseNow);
}
$attempt5 = $throttle->begin_pin_attempt($tDb, '198.51.100.1', 'dev-a', $baseNow + 10);
p3_check($attempt5['allowed'] === true, 'Auth_throttle allows 5th attempt');
$throttle->remove_pin_attempt($tDb, $attempt5['attempt_id']);
p3_check(count($tDb->tables['pin_login_attempts']) === 4,
    'Auth_throttle remove_pin_attempt keeps prior 4 failures intact');
$throttle->record_pin_failure($tDb, '198.51.100.1', 'dev-a', $baseNow + 11);
$chkDev = $throttle->check_pin_allowed($tDb, '198.51.100.1', 'dev-a', $baseNow + 12);
p3_check($chkDev['allowed'] === false && $chkDev['retry_after'] === 900, 'Auth_throttle locks PIN after 5 device failures');

for ($i = 0; $i < 30; $i++) {
    $throttle->record_pin_failure($tDb, '198.51.100.2', 'dev-' . $i, $baseNow);
}
p3_check($throttle->check_pin_allowed($tDb, '198.51.100.2', 'fresh-dev', $baseNow + 10)['allowed'] === false,
    'Auth_throttle locks rotating devices after 30 IP failures');

for ($i = 0; $i < 70; $i++) {
    $throttle->record_pin_failure($tDb, '198.51.100.' . (10 + ($i % 50)), 'gdev-' . $i, $baseNow);
}
p3_check($throttle->check_pin_allowed($tDb, '198.51.100.99', 'new-dev', $baseNow + 10)['global_alarm'] === true,
    'Auth_throttle triggers global_alarm at 100 failures within window');

for ($i = 0; $i < 5; $i++) {
    $throttle->record_admin_failure($tDb, '198.51.100.5', 'admin', 'password', $baseNow);
}
p3_check($throttle->check_admin_allowed($tDb, '198.51.100.5', 'admin', 'password', $baseNow + 10) === false,
    'Auth_throttle blocks admin password login after 5 failures');
p3_check($throttle->check_admin_allowed($tDb, '198.51.100.5', 'admin', 'otp', $baseNow + 10) === true,
    'Auth_throttle tracks admin password and OTP limits independently');

// ---------------------------------------------------------------------------
// 4. Karyawan_model: pin_hmac lookup, legacy migration, pin_in_use, reset_pin
// ---------------------------------------------------------------------------
require_once APPPATH . 'models/Karyawan_model.php';

class P3KmQuery
{
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function result() { return $this->rows; }
    public function row() { return isset($this->rows[0]) ? $this->rows[0] : null; }
}

class P3KmDb
{
    public $rows = [];
    public $hasHmac = true;
    private $wheres = [];
    private $selects = '*';
    public $lastUpdate = null;

    public function field_exists($col, $table) { return $this->hasHmac && $col === 'pin_hmac'; }
    public function select($cols) { $this->selects = $cols; return $this; }
    public function from($table) { return $this; }
    public function where($k, $v = null) { $this->wheres[$k] = $v; return $this; }
    public function limit($n) { return $this; }
    public function get($table = null)
    {
        $w = $this->wheres;
        $this->wheres = [];
        $matched = array_values(array_filter($this->rows, function ($r) use ($w) {
            foreach ($w as $k => $v) {
                if ($k === 'karyawanid !=' && (int) $r->karyawanid === (int) $v) return false;
                if ($k !== 'karyawanid !=' && (!isset($r->$k) || (string) $r->$k !== (string) $v)) return false;
            }
            return true;
        }));
        return new P3KmQuery($matched);
    }
    public function count_all_results($table = null)
    {
        return count($this->get($table)->result());
    }
    public function update($table, $data)
    {
        $w = $this->wheres;
        $this->wheres = [];
        $this->lastUpdate = $data;
        foreach ($this->rows as $r) {
            if ((int) $r->karyawanid === (int) ($w['karyawanid'] ?? 0)) {
                foreach ($data as $k => $v) $r->$k = $v;
                return true;
            }
        }
        return false;
    }
}

$kmRef = new ReflectionClass('Karyawan_model');
$km = $kmRef->newInstanceWithoutConstructor();
$km->config = $cfg;
$kmDb = new P3KmDb();
$refKm = new ReflectionProperty('Karyawan_model', 'db_siap');
$refKm->setAccessible(true);
$refKm->setValue($km, $kmDb);

$hmacPin = $km->pin_hmac('123456');
p3_check(is_string($hmacPin) && strlen($hmacPin) === 64 && $hmacPin !== hash('sha256', '123456'),
    'Karyawan_model::pin_hmac computes keyed 64-hex digest distinct from bare SHA-256');

$legacyRow = (object) [
    'karyawanid' => 11,
    'pin' => password_hash('654321', PASSWORD_BCRYPT),
    'pin_sha256' => hash('sha256', '654321'),
    'pin_hmac' => null,
    'mpin' => '654321',
    'st_aktif' => '1',
    'token' => 'old-jwt-token',
];
$kmDb->rows = [$legacyRow];
$foundLegacy = $km->find_by_pin('654321');
p3_check($foundLegacy && (int) $foundLegacy->karyawanid === 11 && $legacyRow->pin_hmac === $km->pin_hmac('654321'),
    'find_by_pin upgrades legacy pin_sha256 row to pin_hmac on login');

p3_check($km->pin_in_use('654321') === true, 'pin_in_use detects existing PIN already assigned');
p3_check($km->pin_in_use('000000') === false, 'pin_in_use allows unused PIN');

// The loader and the Android session helper are CodeIgniter's job; stand-ins record the call.
$km->load = new class {
    public function library($name)
    {
    }
};
$km->android_sessions = new class {
    public $revoked = [];
    public function revoke($id)
    {
        $this->revoked[] = $id;
        return 1;
    }
};

$km->reset_pin(11, hash('sha256', '778899'), password_hash('778899', PASSWORD_BCRYPT), '778899');
p3_check($legacyRow->pin_hmac === $km->pin_hmac('778899')
    && $legacyRow->mpin === '778899'
    && $legacyRow->token === null,
    'reset_pin updates pin_hmac, keeps mpin per D8, and clears stored token');
p3_check($km->android_sessions->revoked === [11],
    'reset_pin also ends that employee\'s Android sessions');

// ---------------------------------------------------------------------------
// 5. GoogleAuthenticator & Admin Login / Mfa hardening
// ---------------------------------------------------------------------------
require_once APPPATH . 'libraries/GoogleAuthenticator.php';

$ga = new GoogleAuthenticator();
$secret = 'JBSWY3DPEHPK3PXP';
$uri = $ga->getQRCodeGoogleUrl('Arsita', 'admin', $secret);
p3_check(strpos($uri, 'otpauth://totp/Arsita:admin?') === 0 && strpos($uri, 'qrserver.com') === false,
    'GoogleAuthenticator returns local otpauth:// URI without third-party qrserver URL');

$slice = (int) floor(time() / 30);
$codeNow = $ga->getCode($secret, $slice);
$codeStep2 = $ga->getCode($secret, $slice + 2);
p3_check($ga->verifyCodeWithStep($secret, $codeStep2, 1, null) === false,
    'GoogleAuthenticator rejects +/-2 clock skew when discrepancy is tightened to 1');
$matchedStep = $ga->verifyCodeWithStep($secret, $codeNow, 1, null);
p3_check($matchedStep === $slice, 'GoogleAuthenticator accepts current TOTP code and returns step');
p3_check($ga->verifyCodeWithStep($secret, $codeNow, 1, $matchedStep) === false,
    'GoogleAuthenticator blocks TOTP replay on same step');

// Test Login + Mfa enrolment gate + role scoping
class P3Session
{
    public $data = [];
    public $flash = [];
    public $regenerated = 0;
    public function userdata($k) { return isset($this->data[$k]) ? $this->data[$k] : null; }
    public function set_userdata($arr) { foreach ($arr as $k => $v) $this->data[$k] = $v; }
    public function unset_userdata($k) { foreach ((array) $k as $key) unset($this->data[$key]); }
    public function set_flashdata($k, $v) { $this->flash[$k] = $v; }
    public function flashdata($k) { return isset($this->flash[$k]) ? $this->flash[$k] : null; }
    public function sess_regenerate($destroy = false) { $this->regenerated++; }
}

class P3Loader
{
    public $viewName;
    public $viewData;
    public function library($n) {}
    public function view($n, $d = null) { $this->viewName = $n; $this->viewData = $d; }
}

class P3AdminDb
{
    public $users = [];
    private $where = [];
    public function where($k, $v) { $this->where[$k] = $v; return $this; }
    public function get($table)
    {
        $w = $this->where;
        $this->where = [];
        $found = null;
        foreach ($this->users as $u) {
            if ((isset($w['username']) && $u->username === $w['username'])
                || (isset($w['id']) && (int) $u->id === (int) $w['id'])) {
                $found = $u;
                break;
            }
        }
        return new class($found) {
            private $u;
            public function __construct($u) { $this->u = $u; }
            public function row() { return $this->u; }
        };
    }
    public function count_all_results($table)
    {
        $w = $this->where;
        $this->where = [];
        $cnt = 0;
        foreach ($this->users as $u) {
            $ok = true;
            foreach ($w as $k => $v) {
                if ((int) ($u->$k ?? 0) !== (int) $v) $ok = false;
            }
            if ($ok) $cnt++;
        }
        return $cnt;
    }
    public function update($table, $data)
    {
        $w = $this->where;
        $this->where = [];
        foreach ($this->users as $u) {
            if ((int) $u->id === (int) ($w['id'] ?? 0)) {
                foreach ($data as $k => $v) $u->$k = $v;
                return true;
            }
        }
        return false;
    }
}

require_once APPPATH . 'controllers/admin/Login.php';
require_once APPPATH . 'controllers/admin/Mfa.php';

$adminExisting = (object) [
    'id' => 1, 'username' => 'sysadmin', 'fullname' => 'Sys Admin',
    'password' => password_hash('pass-1', PASSWORD_BCRYPT), 'role' => 'admin',
    'mfa_enabled' => 1, 'mfa_secret' => $secret, 'token' => null,
    'last_otp_step' => null, 'mfa_enroll_token_hash' => null, 'mfa_enroll_expires_at' => null,
];
$unissuedOperator = (object) [
    'id' => 2, 'username' => 'op_user', 'fullname' => 'Operator User',
    'password' => password_hash('pass-2', PASSWORD_BCRYPT), 'role' => 'user',
    'mfa_enabled' => 0, 'mfa_secret' => null, 'token' => null,
    'last_otp_step' => null, 'mfa_enroll_token_hash' => null, 'mfa_enroll_expires_at' => null,
];

$loginRef = new ReflectionClass('Login');
$login = $loginRef->newInstanceWithoutConstructor();
$login->db = new P3AdminDb();
$login->db->users = [$adminExisting, $unissuedOperator];
$login->session = new P3Session();
$login->input = new P3Input();
$login->load = new P3Loader();
$login->auth_throttle = new Auth_throttle();
$login->auth_throttle_db = new P3ThrottleDb();

// Attempting first-time MFA setup without an admin-issued token when an admin already has MFA must fail
$login->input->postMap = ['username' => 'op_user', 'password' => 'pass-2'];
$redir = '';

// The captcha is compared on the server, and each picture is good for one attempt
foreach (['' => 'no code', 'AB' => 'two characters', 'ZZZZZ' => 'a wrong code', 'K7M' => 'part of the code'] as $typed => $what) {
    $login->session = new P3Session();
    $login->session->data['captcha_code'] = 'K7M9Q';
    $login->input->postMap['captcha'] = $typed;
    try { $login->proses(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
    p3_check($redir === 'REDIRECT:admin/login' && ($login->session->flash['error'] ?? '') === 'Kode captcha salah'
        && !$login->session->userdata('captcha_code'), "Login::proses rejects {$what} and discards the picture's code");
}
$login->session = new P3Session();
$login->input->postMap['captcha'] = '';
try { $login->proses(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
p3_check(($login->session->flash['error'] ?? '') === 'Kode captcha salah', 'Login::proses rejects a session that never loaded a picture');

$login->session = new P3Session();
$login->session->data['captcha_code'] = 'K7M9Q';
$login->input->postMap['captcha'] = ' k7m9q ';   // case and stray spaces are forgiven
try { $login->proses(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
p3_check($redir === 'REDIRECT:admin/login' && !$login->session->userdata('tmp_setup_mfa'),
    'Login::proses refuses self-enrolment when admin has not issued an MFA enrolment token');

// Issue enrolment token and verify Mfa::verify_force_setup enforces it and sets role='user' flags properly
$rawEnroll = 'ABCD1234EFGH5678';
$unissuedOperator->mfa_enroll_token_hash = hash('sha256', $rawEnroll);
$unissuedOperator->mfa_enroll_expires_at = date('Y-m-d H:i:s', time() + 3600);
$unissuedOperator->mfa_secret = $secret;

$login->session = new P3Session();
$login->session->data['captcha_code'] = 'K7M9Q';
try { $login->proses(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
p3_check($redir === 'REDIRECT:admin/mfa/force_setup' && $login->session->userdata('tmp_setup_mfa') === 2,
    'Login::proses proceeds to force_setup with valid admin-issued enrolment token');

$mfaRef = new ReflectionClass('Mfa');
$mfa = $mfaRef->newInstanceWithoutConstructor();
$mfa->db = $login->db;
$mfa->session = $login->session;
$mfa->input = new P3Input();
$mfa->load = new P3Loader();
$mfa->googleauthenticator = $ga;
$mfa->auth_throttle = new Auth_throttle();

// Wrong enrolment token rejected without generating secret
$mfa->input->postMap = ['enroll_token' => 'WRONG'];
try { $mfa->verify_enroll_token(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
p3_check($redir === 'REDIRECT:admin/mfa/force_setup' && !$mfa->session->userdata('tmp_setup_mfa_secret'),
    'Mfa::verify_enroll_token rejects invalid admin enrolment token before generating secret');

// Valid enrolment token creates fresh secret in session; then verify_force_setup activates MFA cleanly
$mfa->input->postMap = ['enroll_token' => $rawEnroll];
try { $mfa->verify_enroll_token(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
$freshSecret = (string) $mfa->session->userdata('tmp_setup_mfa_secret');
p3_check($redir === 'REDIRECT:admin/mfa/force_setup' && strlen($freshSecret) >= 16,
    'Mfa::verify_enroll_token generates fresh secret only after valid activation code');

$codeForFresh = $ga->getCode($freshSecret);
$mfa->input->postMap = ['otp' => $codeForFresh];
try { $mfa->verify_force_setup(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
p3_check($redir === 'REDIRECT:admin/dashboard'
    && (int) $unissuedOperator->mfa_enabled === 1
    && $unissuedOperator->mfa_secret === $freshSecret
    && $unissuedOperator->mfa_enroll_token_hash === null
    && $unissuedOperator->last_otp_step !== null
    && $mfa->session->userdata('admin_login') === false
    && $mfa->session->userdata('user_login') === true
    && $mfa->session->userdata('role') === 'user',
    'Mfa::verify_force_setup activates MFA, clears enroll token, locks OTP step, and scopes role=user privileges');

// ---------------------------------------------------------------------------
// 6. Source wiring checks across controllers/views
// ---------------------------------------------------------------------------
$mfaViewSrc = file_get_contents(FCPATH . 'application/views/admin/mfa_force_setup_view.php');
p3_check(strpos($mfaViewSrc, 'api.qrserver.com') === false && strpos($mfaViewSrc, 'assets/vendor/qrcode/qrcode.min.js') !== false,
    'mfa_force_setup_view uses vendored local qrcode.min.js and removes api.qrserver.com');

foreach (['Auth.php', 'Payroll.php', 'Tracking.php', 'Attendance.php', 'Simrs_access.php', 'Simrs_doctor_login.php'] as $ctrl) {
    $src = file_get_contents(FCPATH . 'application/controllers/api/' . $ctrl);
    p3_check(stripos($src, 'employee_auth') !== false, $ctrl . ' uses Employee_auth');
}
p3_check(strpos(file_get_contents(FCPATH . 'application/controllers/admin/Device.php'), 'clear_token') !== false,
    'Device::reset clears karyawan stored token');
p3_check(strpos(file_get_contents(FCPATH . 'application/controllers/admin/Master_Karyawan.php'), 'pin_hmac') !== false,
    'Master_Karyawan computes pin_hmac when creating/updating PIN');

echo "OK: {$p3_assertions} Phase 3 assertions passed.\n";
