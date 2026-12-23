<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Standalone offline tests for Phase 1 public-access controls.
// Uses in-memory fakes; no database, network, or real config secrets.

define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__, 2) . '/application/');

$sec_assertions = 0;
function sec_check($condition, $message)
{
    global $sec_assertions;
    $sec_assertions++;
    if (!$condition) {
        throw new Exception('FAIL: ' . $message);
    }
}

class SecRedirect extends Exception
{
    public $target;
    public function __construct($target)
    {
        parent::__construct('redirect');
        $this->target = $target;
    }
}

class SecShowError extends Exception
{
    public $status;
    public function __construct($message, $status = 500)
    {
        parent::__construct($message);
        $this->status = (int) $status;
    }
}

function redirect($target)
{
    throw new SecRedirect($target);
}

function show_error($message, $status = 500, $heading = '')
{
    throw new SecShowError((string) $message, $status);
}

function show_404()
{
    throw new SecShowError('404', 404);
}

function base_url($path = '')
{
    return 'http://localhost/' . ltrim((string) $path, '/');
}

function site_url($path = '')
{
    return 'http://localhost/index.php/' . ltrim((string) $path, '/');
}

function log_message($level, $message)
{
    $GLOBALS['sec_logs'][] = [$level, $message];
}

function is_https()
{
    return false;
}

class CI_Controller
{
    public $load;
    public $session;
    public $input;
    public $output;
    public $router;
    public $config;
    public $db;
    public $jwt_lib;
    public $signature_lib;
    public $Attendance_model;
    public $um;

    public function __construct()
    {
    }
}

class SecSession
{
    public $values = [];
    public $flash = [];
    public function __construct(array $values = [])
    {
        $this->values = $values;
    }
    public function userdata($key)
    {
        return array_key_exists($key, $this->values) ? $this->values[$key] : null;
    }
    public function set_userdata($k, $v = null)
    {
        if (is_array($k)) {
            $this->values = array_merge($this->values, $k);
        } else {
            $this->values[$k] = $v;
        }
    }
    public function set_flashdata($k, $v)
    {
        $this->flash[$k] = $v;
    }
    public function flashdata($k)
    {
        return array_key_exists($k, $this->flash) ? $this->flash[$k] : null;
    }
}

class SecInput
{
    public $method = 'GET';
    public $headers = [];
    public $raw_input_stream = '';
    public $post = [];
    public $get = [];
    public function method()
    {
        return $this->method;
    }
    public function get_request_header($name, $xss = false)
    {
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return $v;
            }
        }
        return null;
    }
    public function post($key, $xss = false)
    {
        return array_key_exists($key, $this->post) ? $this->post[$key] : null;
    }
    public function get($key, $xss = false)
    {
        return array_key_exists($key, $this->get) ? $this->get[$key] : null;
    }
    public function ip_address()
    {
        return '127.0.0.1';
    }
    public function user_agent()
    {
        return 'SecTestAgent';
    }
}

class SecOutput
{
    public $status = 200;
    public $headers = [];
    public $body = '';
    public function set_status_header($code)
    {
        $this->status = (int) $code;
        return $this;
    }
    public function set_content_type($mime, $charset = null)
    {
        $this->headers['Content-Type'] = $mime;
        return $this;
    }
    public function set_header($line)
    {
        $this->headers[] = $line;
        return $this;
    }
    public function set_output($body)
    {
        $this->body = (string) $body;
        return $this;
    }
}

class SecRouter
{
    public $method = 'index';
    public function __construct($method = 'index')
    {
        $this->method = $method;
    }
    public function fetch_method()
    {
        return $this->method;
    }
}

class SecConfig
{
    public $items = [];
    public function load($name)
    {
    }
    public function item($key)
    {
        return array_key_exists($key, $this->items) ? $this->items[$key] : null;
    }
}

class SecResult
{
    private $rows;
    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }
    public function row()
    {
        return isset($this->rows[0]) ? (object) $this->rows[0] : null;
    }
    public function row_array()
    {
        return isset($this->rows[0]) ? (array) $this->rows[0] : null;
    }
    public function result()
    {
        $out = [];
        foreach ($this->rows as $r) {
            $out[] = (object) $r;
        }
        return $out;
    }
}

class SecDB
{
    public $tables = [];
    public $writes = [];
    public $reads = [];
    private $wheres = [];
    private $selects = null;
    private $orders = [];
    public function select($cols)
    {
        $this->selects = $cols;
        return $this;
    }
    public function field_exists($field, $table)
    {
        $rows = isset($this->tables[$table]) ? $this->tables[$table] : [];
        return !empty($rows) && array_key_exists($field, $rows[0]);
    }
    public function where($col, $val = null)
    {
        $this->wheres[] = [$col, $val];
        return $this;
    }
    public function order_by($col, $dir = 'asc')
    {
        $this->orders[] = [$col, $dir];
        return $this;
    }
    public function get_where($table, array $where = [], $limit = null)
    {
        foreach ($where as $k => $v) {
            $this->wheres[] = [$k, $v];
        }
        return $this->get($table);
    }
    public function get($table)
    {
        $this->reads[] = $table;
        $rows = isset($this->tables[$table]) ? $this->tables[$table] : [];
        $matched = [];
        foreach ($rows as $row) {
            $ok = true;
            foreach ($this->wheres as $w) {
                list($col, $val) = $w;
                if (strpos($col, 'DATE(') === 0) {
                    $inner = substr($col, 5, -1);
                    $rowVal = isset($row[$inner]) ? substr((string) $row[$inner], 0, 10) : null;
                    if ($rowVal !== (string) $val) {
                        $ok = false;
                        break;
                    }
                    continue;
                }
                if (!array_key_exists($col, $row) || (string) $row[$col] !== (string) $val) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $matched[] = $row;
            }
        }
        $this->wheres = [];
        $this->selects = null;
        $this->orders = [];
        return new SecResult($matched);
    }
    public function insert($table, array $data)
    {
        $this->writes[] = ['insert', $table, $data];
        $this->tables[$table][] = $data;
        return true;
    }
    public function insert_batch($table, array $rows)
    {
        $this->writes[] = ['insert_batch', $table, count($rows)];
        return true;
    }
    public function update($table, array $data)
    {
        $this->writes[] = ['update', $table, $data];
        $this->wheres = [];
        return true;
    }
}

class SecLoader
{
    private $ctrl;
    private $dbDefault;
    private $dbSiap;
    public $views = [];
    public function __construct($ctrl, $dbDefault, $dbSiap)
    {
        $this->ctrl = $ctrl;
        $this->dbDefault = $dbDefault;
        $this->dbSiap = $dbSiap;
    }
    public function library($name)
    {
        if (strtolower($name) === 'jwt_lib' && !$this->ctrl->jwt_lib) {
            $this->ctrl->jwt_lib = new FakeJwtLib();
        }
        if (strtolower($name) === 'signature_lib' && !$this->ctrl->signature_lib) {
            $this->ctrl->signature_lib = new FakeSignatureLib();
        }
    }
    public function database($group = '', $return = false)
    {
        if ($return && $group === 'siap') {
            return $this->dbSiap;
        }
        $this->ctrl->db = $this->dbDefault;
        return $this->dbDefault;
    }
    public function helper($name)
    {
    }
    public function config($name)
    {
    }
    public function model($name, $alias = '')
    {
        $prop = $alias !== '' ? $alias : $name;
        if (!isset($this->ctrl->$prop)) {
            $this->ctrl->$prop = new FakeSlipModel();
        }
    }
    public function view($name, $data = [], $return = false)
    {
        $this->views[] = [$name, $data];
        return '';
    }
}

class FakeJwtLib
{
    public $tokens = [];
    public function decode($jwt)
    {
        return isset($this->tokens[$jwt]) ? $this->tokens[$jwt] : false;
    }
}

class FakeSignatureLib
{
    public function sign($payload)
    {
        return base64_encode(json_encode($payload));
    }
}

class FakeSlipModel
{
    public function get_slip_periode_nip($nip, $periode)
    {
        return null;
    }
    public function get_slip($id)
    {
        return null;
    }
}

$root = dirname(__DIR__, 2);
require_once $root . '/application/libraries/Slip_signature.php';
require_once $root . '/application/libraries/Liveqr_kiosk_auth.php';
require_once $root . '/application/libraries/Employee_auth.php';
require_once $root . '/application/controllers/api/Payroll.php';
require_once $root . '/application/controllers/admin/Slipgaji.php';
require_once $root . '/application/controllers/admin/Slipgaji_pns.php';
require_once $root . '/application/controllers/admin/Slipgaji_thl.php';
require_once $root . '/application/controllers/admin/Upload_slipgaji.php';
require_once $root . '/application/controllers/admin/Upload_slipgaji_pns.php';
require_once $root . '/application/controllers/admin/Upload_slipgaji_thl.php';
require_once $root . '/application/controllers/admin/Liveqr.php';
require_once $root . '/application/controllers/api/Tracking.php';
require_once $root . '/application/controllers/api/Attendance.php';

// ---------------------------------------------------------------------------
// 1. S01: Slip_signature fail-closed & verification rules
// ---------------------------------------------------------------------------
sec_check(Slip_signature::get_secret() === null, 'S01: empty/undefined SLIP_SECRET_KEY fails closed');
sec_check(Slip_signature::sign('pns', '19900101', '2026-08', time() + 60) === null, 'S01: sign refuses missing SLIP_SECRET_KEY');
sec_check(Slip_signature::sign('pns', '19900101', '2026-08', time() + 60, 'CHANGE_ME_SLIP_KEY') === null, 'S01: sign refuses placeholder SLIP_SECRET_KEY');
sec_check(!Slip_signature::verify('pns', '19900101', '2026-08', time() + 60, 'deadbeef', null, 'CHANGE_ME_SLIP_KEY'), 'S01: verify refuses placeholder SLIP_SECRET_KEY');

define('SLIP_SECRET_KEY', 'test-only-slip-secret-key-not-production');
$now = 1700000000;
$sigPns = Slip_signature::sign('PPPK', '19850101', '2026-08', $now + 60);
sec_check(is_string($sigPns) && strlen($sigPns) === 64, 'S01: PPPK normalizes to pns and signs');
sec_check(Slip_signature::verify('pns', '19850101', '2026-08', $now + 60, $sigPns, $now), 'S01: valid ticket passes');
sec_check(!Slip_signature::verify('pns', '19850101', '2026-08', $now + 60, $sigPns, $now + 61), 'S01: expired ticket rejected');
sec_check(!Slip_signature::verify('pns', '19850102', '2026-08', $now + 60, $sigPns, $now), 'S01: altered NIP rejected');
sec_check(!Slip_signature::verify('pns', '19850101', '2026-09', $now + 60, $sigPns, $now), 'S01: altered periode rejected');
sec_check(!Slip_signature::verify('thl', '19850101', '2026-08', $now + 60, $sigPns, $now), 'S01: cross-type signature rejected');
sec_check(!Slip_signature::verify('blu', '19850101', '2026-08', $now + 60, $sigPns, $now), 'S01: blu rejects pns signature');

// ---------------------------------------------------------------------------
// 2. S01: Payroll::slip_ticket endpoint
// ---------------------------------------------------------------------------
class FakeSlipThrottle
{
    public function begin_slip_attempt($db, $karyawanId)
    {
        return ['available' => true, 'allowed' => true];
    }
    public function release_slip_attempt($db, array $attempt)
    {
    }
}

function make_payroll($headers, $body, $dbDefault, $dbSiap, $tokens = [], $method = 'POST')
{
    $ctrl = new Payroll();
    $ctrl->load = new SecLoader($ctrl, $dbDefault, $dbSiap);
    $ctrl->input = new SecInput();
    $ctrl->input->method = $method;
    $ctrl->input->headers = $headers;
    $ctrl->input->raw_input_stream = $body;
    $ctrl->output = new SecOutput();
    $ctrl->jwt_lib = new FakeJwtLib();
    $ctrl->jwt_lib->tokens = $tokens;
    $ctrl->employee_auth = new Employee_auth();
    $ctrl->slip_signature = new Slip_signature();
    $ctrl->auth_throttle = new FakeSlipThrottle(); // the real limit is tested in slip_pin.test.php
    return $ctrl;
}

$dbDef = new SecDB();
$dbDef->tables['user_devices'] = [
    ['karyawan_id' => 42, 'device_id' => 'dev-42'],
];
$dbSiap = new SecDB();
$dbSiap->tables['karyawan'] = [
    ['karyawanid' => 42, 'nip' => '1999123456', 'status_pegawai' => 'BLU', 'jenispegawai' => 'BLU', 'st_aktif' => 1, 'slip_verified' => 1, 'token' => 'tok-ok',
        'pin' => password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4])],
    ['karyawanid' => 43, 'nip' => '1999000000', 'status_pegawai' => 'PNS', 'jenispegawai' => 'PNS', 'st_aktif' => 0, 'slip_verified' => 1, 'token' => 'tok-inactive'],
];

// No token -> 401
$p1 = make_payroll([], json_encode(['periode' => '2026-08']), $dbDef, $dbSiap);
$p1->slip_ticket();
sec_check($p1->output->status === 401, 'S01: slip_ticket rejects missing Bearer token with 401');

// Mismatched device -> 401
$p2 = make_payroll(
    ['Authorization' => 'Bearer tok-bad-dev'],
    json_encode(['periode' => '2026-08']),
    $dbDef,
    $dbSiap,
    ['tok-bad-dev' => ['karyawan_id' => 42, 'device_id' => 'wrong-dev', 'exp' => time() + 3600]]
);
$p2->slip_ticket();
sec_check($p2->output->status === 401, 'S01: slip_ticket rejects mismatched device with 401');

// Inactive employee -> 403
$dbDef->tables['user_devices'][] = ['karyawan_id' => 43, 'device_id' => 'dev-43'];
$p3 = make_payroll(
    ['Authorization' => 'Bearer tok-inactive'],
    json_encode(['periode' => '2026-08']),
    $dbDef,
    $dbSiap,
    ['tok-inactive' => ['karyawan_id' => 43, 'device_id' => 'dev-43', 'exp' => time() + 3600]]
);
$p3->slip_ticket();
sec_check($p3->output->status === 403, 'S01: slip_ticket rejects inactive employee with 403');

// Valid employee: client tries to pass another nip in JSON; server ignores it and uses karyawan.nip
$p4 = make_payroll(
    ['Authorization' => 'Bearer tok-ok'],
    json_encode(['periode' => '2026-08', 'pin' => '123456', 'nip' => 'ATTACKER_TARGET_NIP']),
    $dbDef,
    $dbSiap,
    ['tok-ok' => ['karyawan_id' => 42, 'device_id' => 'dev-42', 'exp' => time() + 3600]]
);
$p4->slip_ticket();
$resp4 = json_decode($p4->output->body, true);
sec_check($p4->output->status === 200 && !empty($resp4['status']), 'S01: slip_ticket issues ticket for valid employee');
sec_check(strpos($resp4['url'], 'download-slip/index.php?') !== false, 'S01: BLU routes to download-slip/index.php');
$parts = parse_url($resp4['url']);
parse_str($parts['query'], $qs);
sec_check($qs['nip'] === '1999123456', 'S01: ticket uses server-side NIP, ignoring client-supplied NIP');
sec_check(Slip_signature::verify('blu', $qs['nip'], $qs['periode'], $qs['exp'], $qs['sig']), 'S01: issued ticket verifies cleanly');

// Check standalone download-slip* scripts verify before opening DB
foreach ([
    'client_web/api/download-slip/index.php' => "'blu'",
    'client_web/api/download-slip-thl/index.php' => "'thl'",
    'client_web/api/download-slip-pns/index.php' => "'pns'",
] as $rel => $typeLit) {
    $src = file_get_contents($root . '/' . $rel);
    $verifyPos = strpos($src, 'Slip_signature::verify(' . $typeLit);
    $dbPos = strpos($src, 'database.php');
    sec_check($verifyPos !== false && $dbPos !== false && $verifyPos < $dbPos, "S01: {$rel} verifies signature before loading database.php");
    sec_check(strpos($src, 'http_response_code(403)') !== false, "S01: {$rel} returns 403 on invalid/missing ticket");
}

$scanHtml = file_get_contents($root . '/client_web/scan.html');
sec_check(strpos($scanHtml, 'payroll/slip_ticket') !== false, 'S01: scan.html requests payroll/slip_ticket');
sec_check(strpos($scanHtml, 'urlDownload = "https://rsup-drsitanala.net/absen_qr/client_web/api/download-slip') === false, 'S01: scan.html no longer constructs unsigned download-slip URLs');

// ---------------------------------------------------------------------------
// 3. S02: Admin slip routes & hardcoded literal removal
// ---------------------------------------------------------------------------
foreach (['Upload_slipgaji.php', 'Upload_slipgaji_pns.php', 'Upload_slipgaji_thl.php'] as $f) {
    $src = file_get_contents($root . '/application/controllers/admin/' . $f);
    sec_check(strpos($src, 'RSUP_DRSITANALA_SECRET_2026') === false, "S02: {$f} has no hardcoded secret literal");
    sec_check(strpos($src, "\$allowUser = ['pdf_slip'];") !== false, "S02: {$f} only exempts pdf_slip");
    sec_check(strpos($src, 'unlink($file)') !== false, "Upload cleanup: {$f} deletes uploaded Excel file after import");
}

// Verify Upload_slipgaji* constructors refuse anonymous generate_url, pdf_pns, pdf_thl
foreach ([
    ['Upload_slipgaji', 'generate_url'],
    ['Upload_slipgaji_pns', 'generate_url'],
    ['Upload_slipgaji_pns', 'pdf_pns'],
    ['Upload_slipgaji_thl', 'generate_url'],
    ['Upload_slipgaji_thl', 'pdf_thl'],
] as $pair) {
    list($cls, $method) = $pair;
    $ref = new ReflectionClass($cls);
    $inst = $ref->newInstanceWithoutConstructor();
    $inst->router = new SecRouter($method);
    $inst->session = new SecSession([]); // anonymous
    $inst->load = new SecLoader($inst, $dbDef, $dbSiap);
    $blocked = false;
    try {
        $inst->__construct();
    } catch (SecRedirect $e) {
        $blocked = ($e->target === 'admin/login');
    }
    sec_check($blocked, "S02: anonymous {$cls}::{$method} redirected to admin/login");

    // Non-admin user session also blocked with 403
    $inst2 = $ref->newInstanceWithoutConstructor();
    $inst2->router = new SecRouter($method);
    $inst2->session = new SecSession(['login' => true, 'admin_login' => false]);
    $inst2->load = new SecLoader($inst2, $dbDef, $dbSiap);
    $denied = false;
    try {
        $inst2->__construct();
    } catch (SecShowError $e) {
        $denied = ($e->status === 403);
    }
    sec_check($denied, "S02: non-admin {$cls}::{$method} denied with 403");
}

// Verify pdf_slip rejects signature made with old hardcoded literal
$refUp = new ReflectionClass('Upload_slipgaji');
$up = $refUp->newInstanceWithoutConstructor();
$up->router = new SecRouter('pdf_slip');
$up->session = new SecSession([]);
$up->load = new SecLoader($up, $dbDef, $dbSiap);
$up->input = new SecInput();
$expFuture = time() + 120;
$forgedOldLiteral = hash_hmac('sha256', '1999123456|2026-08|' . $expFuture, 'RSUP_DRSITANALA_SECRET_2026');
$up->input->get = ['nip' => '1999123456', 'periode' => '2026-08', 'exp' => (string) $expFuture, 'sig' => $forgedOldLiteral];
$up->__construct();
$rejectedOld = false;
try {
    $up->pdf_slip();
} catch (SecShowError $e) {
    $rejectedOld = ($e->status === 403);
}
sec_check($rejectedOld, 'S02: pdf_slip rejects signature forged with old hardcoded literal');

// Verify Slipgaji*.php generate_url refuses non-admin session
foreach (['Slipgaji', 'Slipgaji_pns', 'Slipgaji_thl'] as $cls) {
    $ref = new ReflectionClass($cls);
    $inst = $ref->newInstanceWithoutConstructor();
    $inst->router = new SecRouter('generate_url');
    $inst->session = new SecSession(['login' => true, 'admin_login' => false]);
    $inst->load = new SecLoader($inst, $dbDef, $dbSiap);
    $inst->input = new SecInput();
    $inst->output = new SecOutput();
    $inst->__construct();
    ob_start();
    $inst->generate_url();
    $out = ob_get_clean();
    $json = json_decode($out, true);
    sec_check($inst->output->status === 403 && $json['status'] === false, "S02: {$cls}::generate_url refuses non-admin backend role");
}

// ---------------------------------------------------------------------------
// 4. S03: Liveqr kiosk auth & no web PIN backfill
// ---------------------------------------------------------------------------
$qrSecret = 'test-only-qr-secret';
$rawKioskKey = 'K7M9QX2A';
$kioskHash = Liveqr_kiosk_auth::hash_kiosk_key($rawKioskKey, $qrSecret);
$kioskCookie = Liveqr_kiosk_auth::issue_cookie_value(7, $kioskHash, $qrSecret, $now + 3600);
sec_check(is_string($kioskCookie) && Liveqr_kiosk_auth::verify_cookie_value($kioskCookie, $qrSecret, $now) !== null, 'S03: valid kiosk cookie verifies');
sec_check(Liveqr_kiosk_auth::verify_cookie_value($kioskCookie, $qrSecret, $now + 3601) === null, 'S03: expired kiosk cookie fails');
sec_check(Liveqr_kiosk_auth::verify_cookie_value($kioskCookie . 'x', $qrSecret, $now) === null, 'S03: tampered kiosk cookie fails');

if (!class_exists('Attendance_model')) {
    // Stands in for the real model: the controller only asks it for the live QR state.
    class Attendance_model {
        const LIVE_QR_TTL = 15;
        public $issued = 0;
        function qr_schema_ready() { return true; }
        function live_qr($location) {
            $this->issued++;
            return array('http' => 200, 'status' => true, 'qr' => (object) array('ts' => time(), 'nonce' => 'a1b2c3d4e5f6a1b2c3d4e5f6', 'remaining_ms' => 14000));
        }
        function live_qr_state($nonce) { return array('http' => 200, 'status' => true, 'used' => false, 'expired' => false); }
    }
}

function make_liveqr($sessionData, $cookieVal, $dbDefault, $qrSecret = 'test-only-qr-secret')
{
    $_COOKIE = [];
    if ($cookieVal !== null) {
        $_COOKIE[Liveqr_kiosk_auth::COOKIE_NAME] = $cookieVal;
    }
    $ref = new ReflectionClass('Liveqr');
    $ctrl = $ref->newInstanceWithoutConstructor();
    $ctrl->session = new SecSession($sessionData);
    $ctrl->config = new SecConfig();
    $ctrl->config->items = ['qr_secret' => $qrSecret, 'qr_ttl_seconds' => 5, 'liveqr_require_key' => true];
    $ctrl->db = $dbDefault;
    $ctrl->input = new SecInput();
    $ctrl->output = new SecOutput();
    $ctrl->signature_lib = new FakeSignatureLib();
    $ctrl->Attendance_model = new Attendance_model();
    $ctrl->load = new SecLoader($ctrl, $dbDefault, new SecDB());
    return $ctrl;
}

$dbLiveqr = new SecDB();
$dbLiveqr->tables['attendance_locations'] = [
    ['id' => 1, 'name' => 'Lobby', 'is_active' => 1],
];
$dbLiveqr->tables['liveqr_kiosks'] = [
    ['id' => 7, 'name' => 'Lobby Screen', 'location_id' => 1, 'key_hash' => $kioskHash, 'is_active' => 1],
    ['id' => 8, 'name' => 'Disabled Screen', 'location_id' => 1, 'key_hash' => Liveqr_kiosk_auth::hash_kiosk_key('DEACTV88', $qrSecret), 'is_active' => 0],
];

// Anonymous token -> 401
$lqAnon = make_liveqr([], null, $dbLiveqr);
$lqAnon->token(1);
$anonOut = json_decode($lqAnon->output->body, true);
sec_check($lqAnon->output->status === 401 && $anonOut['status'] === false, 'S03: anonymous Liveqr::token returns 401');

// Keys off (the default) -> anonymous token succeeds
$lqOpen = make_liveqr([], null, $dbLiveqr);
unset($lqOpen->config->items['liveqr_require_key']);
$lqOpen->token(1);
$openOut = json_decode($lqOpen->output->body, true);
sec_check($lqOpen->output->status === 200 && $openOut['status'] === true, 'S03: with screen keys off, anonymous Liveqr::token succeeds');

// Anonymous check_nonce -> 401
$lqAnon2 = make_liveqr([], null, $dbLiveqr);
$lqAnon2->check_nonce('abc');
$anonOut2 = json_decode($lqAnon2->output->body, true);
sec_check($lqAnon2->output->status === 401 && $anonOut2['status'] === false, 'S03: anonymous Liveqr::check_nonce returns 401');

// Anonymous index -> kiosk login view, no DB writes
$lqAnon3 = make_liveqr([], null, $dbLiveqr);
$lqAnon3->index();
sec_check(count($lqAnon3->load->views) === 1 && $lqAnon3->load->views[0][0] === 'admin/live_qr_kiosk_login_view', 'S03: anonymous Liveqr::index renders kiosk login view');
sec_check(empty($dbLiveqr->writes), 'S03: Liveqr::index performs no DB writes');

// Provisioned active kiosk cookie -> token succeeds
$liveCookie = Liveqr_kiosk_auth::issue_cookie_value(7, $kioskHash, $qrSecret, time() + 3600);
$lqKiosk = make_liveqr([], $liveCookie, $dbLiveqr, $qrSecret);
$lqKiosk->token(1);
$kioskOut = json_decode($lqKiosk->output->body, true);
sec_check($lqKiosk->output->status === 200 && $kioskOut['status'] === true && !empty($kioskOut['nonce']), 'S03: active kiosk screen rotates QR tokens');

// Disabled kiosk cookie -> rejected 401
$disabledCookie = Liveqr_kiosk_auth::issue_cookie_value(8, Liveqr_kiosk_auth::hash_kiosk_key('DEACTV88', $qrSecret), $qrSecret, time() + 3600);
$lqDisabled = make_liveqr([], $disabledCookie, $dbLiveqr, $qrSecret);
$lqDisabled->token(1);
$disabledOut = json_decode($lqDisabled->output->body, true);
sec_check($lqDisabled->output->status === 401 && $disabledOut['status'] === false, 'S03: deactivated kiosk cookie returns 401');

// Admin session -> token succeeds
$lqAdmin = make_liveqr(['login' => true, 'admin_login' => true, 'admin_name' => 'Admin'], null, $dbLiveqr, $qrSecret);
$lqAdmin->token(1);
$adminOut = json_decode($lqAdmin->output->body, true);
sec_check($lqAdmin->output->status === 200 && $adminOut['status'] === true, 'S03: admin_login still rotates QR tokens');

$liveqrSrc = file_get_contents($root . '/application/controllers/admin/Liveqr.php');
sec_check(strpos($liveqrSrc, 'karyawan') === false, 'S03: Liveqr.php no longer touches karyawan table');

// ---------------------------------------------------------------------------
// 5. S04: Tracking::history auth, no display_errors/exception leak, batch cap
// ---------------------------------------------------------------------------
function make_tracking($sessionData, $body, $dbDefault)
{
    $ref = new ReflectionClass('Tracking');
    $ctrl = $ref->newInstanceWithoutConstructor();
    $ctrl->session = new SecSession($sessionData);
    $ctrl->db = $dbDefault;
    $ctrl->input = new SecInput();
    $ctrl->input->raw_input_stream = $body;
    $ctrl->output = new SecOutput();
    $ctrl->jwt_lib = new FakeJwtLib();
    return $ctrl;
}

$trAnon = make_tracking([], '', $dbDef);
ob_start();
$trAnon->history(42);
$trAnonOut = json_decode(ob_get_clean(), true);
sec_check($trAnon->output->status === 401 && $trAnonOut['status'] === false, 'S04: anonymous Tracking::history returns 401');

$trNonAdmin = make_tracking(['login' => true, 'admin_login' => false], '', $dbDef);
ob_start();
$trNonAdmin->history(42);
$trNonAdminOut = json_decode(ob_get_clean(), true);
sec_check($trNonAdmin->output->status === 401 && $trNonAdminOut['status'] === false, 'S04: non-admin Tracking::history returns 401');

$trAdmin = make_tracking(['login' => true, 'admin_login' => true], '', $dbDef);
ob_start();
$trAdmin->history(42);
$trAdminOut = json_decode(ob_get_clean(), true);
sec_check($trAdmin->output->status === 200 && $trAdminOut['status'] === true, 'S04: admin Tracking::history succeeds');

$trackingSrc = file_get_contents($root . '/application/controllers/api/Tracking.php');
sec_check(strpos($trackingSrc, 'display_errors') === false, 'S04: Tracking.php removes display_errors');
sec_check(strpos($trackingSrc, "\$e->getMessage()\n") === false && strpos($trackingSrc, "'error' => \$e->getMessage()") === false, 'S04: Tracking.php does not return exception text');
sec_check(strpos($trackingSrc, 'count($json[\'data\']) > 100') !== false, 'S04: Tracking.php caps save_batch size');

// ---------------------------------------------------------------------------
// 6. Extras: Attendance::manual disabled, Cron CLI-only, dead files removed, server rules
// ---------------------------------------------------------------------------
$refAtt = new ReflectionClass('Attendance');
$att = $refAtt->newInstanceWithoutConstructor();
$att->output = new SecOutput();
$att->manual();
$attOut = json_decode($att->output->body, true);
sec_check($att->output->status === 403 && $attOut['status'] === false, 'Extra: Attendance::manual returns 403 disabled');

$cronSrc = file_get_contents($root . '/application/controllers/Cron.php');
sec_check(strpos($cronSrc, 'is_cli()') !== false, 'Extra: Cron.php checks is_cli()');

foreach ([
    'application/controllers/api/Auth_admin.php',
    'application/controllers/api/Auth_karyawan.php',
    'application/controllers/api/Auth_karyawan_.php',
    'application/controllers/admin/Test.php',
    'application/controllers/Welcome.php',
    'application/controllers/User.php.example',
    'application/views/show_hash.php',
] as $dead) {
    sec_check(!file_exists($root . '/' . $dead), "Extra: dead entry point removed: {$dead}");
}

$htaccess = file_get_contents($root . '/.htaccess');
sec_check(strpos($htaccess, 'RedirectMatch 403 ^/(application|system|vendor|tests)/') === false, 'Extra: broken root-anchored RedirectMatch removed');
foreach (['database', 'tests', 'vendor', '.claude', 'uploads/slipgaji', 'latest_', 'xlsx'] as $token) {
    sec_check(strpos($htaccess, $token) !== false, "Extra: .htaccess blocks {$token}");
}
sec_check(file_exists($root . '/database/.htaccess'), 'Extra: database/.htaccess exists');
sec_check(file_exists($root . '/tests/.htaccess'), 'Extra: tests/.htaccess exists');
sec_check(file_exists($root . '/uploads/slipgaji/.htaccess'), 'Extra: uploads/slipgaji/.htaccess exists');

$nginxConf = file_get_contents($root . '/.agents/docker/nginx/default.conf');
foreach (['tests', 'database', 'vendor', 'latest_', 'xlsx', 'md|bak'] as $token) {
    sec_check(strpos($nginxConf, $token) !== false, "Extra: docker nginx blocks {$token}");
}

echo "OK: {$sec_assertions} Phase 1 security assertions; no network or real database.\n";
