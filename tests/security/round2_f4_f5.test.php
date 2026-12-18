<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASEPATH', dirname(__DIR__, 2) . '/system/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');
define('FCPATH', dirname(__DIR__, 2) . '/');
define('ENVIRONMENT', 'testing');

function base_url($uri = '') { return 'http://localhost/' . ltrim((string) $uri, '/'); }
function log_message($lvl, $msg) {}

class CI_Controller
{
    public $db;
    public $input;
    public $session;
    public $output;
    public $auth_throttle;
    public $Karyawan_model;
    public $jwt_lib;
    public $employee_auth;
    public $load;
    public $pin_rule;
}

require_once APPPATH . 'libraries/Auth_throttle.php';
require_once APPPATH . 'libraries/Pin_policy.php';
require_once APPPATH . 'controllers/api/Auth.php';

$pass = 0;
$fail = 0;
function r2_assert($cond, $msg)
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$msg}\n");
    }
}

class R2ThrottleFakeDb
{
    public $tables = [
        'pin_login_attempts'   => [],
        'pin_reset_attempts'   => [],
        'admin_login_attempts' => [],
        'user_devices'         => [],
    ];
    private $nextIds = [
        'pin_login_attempts'   => 1,
        'pin_reset_attempts'   => 1,
        'admin_login_attempts' => 1,
    ];
    private $lastInsertId = 0;
    private $where = [];

    public function dropTable($t) { unset($this->tables[$t]); }
    public function table_exists($t) { return isset($this->tables[$t]); }
    public function where($k, $v = null) { $this->where[$k] = $v; return $this; }
    public function insert_id() { return $this->lastInsertId; }

    public function insert($t, $row)
    {
        if (!isset($this->tables[$t])) return false;
        if (isset($this->nextIds[$t])) {
            $id = $this->nextIds[$t]++;
            $row['id'] = $id;
            $this->lastInsertId = $id;
        }
        $this->tables[$t][] = $row;
        return true;
    }

    public function delete($t)
    {
        $w = $this->where;
        $this->where = [];
        if (!isset($this->tables[$t])) return false;
        $this->tables[$t] = array_values(array_filter($this->tables[$t], function ($r) use ($w) {
            foreach ($w as $k => $v) {
                if ((string) ($r[$k] ?? '') !== (string) $v) return true;
            }
            return false;
        }));
        return true;
    }

    public function get_where($t, $where)
    {
        $rows = array_values(array_filter($this->tables[$t] ?? [], function ($r) use ($where) {
            foreach ($where as $k => $v) {
                if ((string) ($r[$k] ?? '') !== (string) $v) return false;
            }
            return true;
        }));
        $objs = array_map(static function ($r) { return (object) $r; }, $rows);
        return new class($objs) {
            private $o;
            public function __construct($o) { $this->o = $o; }
            public function row() { return $this->o[0] ?? null; }
        };
    }

    public function update($t, $data, $where)
    {
        foreach ($this->tables[$t] as &$r) {
            $ok = true;
            foreach ($where as $k => $v) {
                if ((string) ($r[$k] ?? '') !== (string) $v) { $ok = false; break; }
            }
            if ($ok) {
                foreach ($data as $k => $v) $r[$k] = $v;
            }
        }
        return true;
    }

    public function count_all_results($t)
    {
        $w = $this->where;
        $this->where = [];
        $c = 0;
        foreach ($this->tables[$t] ?? [] as $r) {
            $match = true;
            foreach ($w as $k => $v) {
                if (substr($k, -3) === ' >=') {
                    $col = substr($k, 0, -3);
                    if (($r[$col] ?? '') < $v) { $match = false; break; }
                } else {
                    if ((string) ($r[$k] ?? '') !== (string) $v) { $match = false; break; }
                }
            }
            if ($match) $c++;
        }
        return $c;
    }
}

class R2FakeAuthInput
{
    public $raw_input_stream = '';
    public $ip = '198.51.100.50';
    public function ip_address() { return $this->ip; }
    public function user_agent() { return 'TestAgent/1.0'; }
}

class R2FakeAuthSession { public function set_userdata($d) {} }
class R2FakeOutput
{
    public $statusCode = 200;
    public $body = '';
    public function set_status_header($code) { $this->statusCode = (int) $code; return $this; }
    public function set_output($out) { $this->body = (string) $out; return $this; }
}

class R2FakeKaryawanModel
{
    public $usersByPin = [];
    public $pinHashes = [];
    public $takenPins = [];
    public $pinInUseCalls = 0;
    public $hashLookupCalls = 0;

    public function find_by_pin($pin) { return $this->usersByPin[$pin] ?? null; }
    public function get_tipe_pegawai_by_id($id) { return (object) ['ket_tipe_pegawai' => 'BLU']; }
    public function save_token($id, $tok) {}
    public function get_pin_hash_by_id($id) { $this->hashLookupCalls++; return $this->pinHashes[$id] ?? null; }
    public function pin_in_use($pin) { $this->pinInUseCalls++; return isset($this->takenPins[$pin]); }
    public function reset_pin($id, $sha, $bc, $pin) { return true; }
}

class R2FakeLoader
{
    private $target;
    public function __construct($target) { $this->target = $target; }
    // The real PIN rule with its default of 6 and 6, as the application ships it.
    public function library($name, $params = null, $alias = null)
    {
        if ($name === 'Pin_policy') {
            $this->target->{$alias ?: 'pin_policy'} = new Pin_policy(array('min' => 6, 'max' => 6));
        }
    }
}
class R2FakeJwt { public function encode($p) { return 'jwt.fake.tok'; } }
class R2FakeEmployeeAuth
{
    public $userId = 77;
    public function authenticate($ctrl) { return ['ok' => true, 'user' => ['karyawan_id' => $this->userId], 'http' => 200, 'message' => '']; }
}

class TestableAuth extends Auth
{
    public $sleepSeconds = [];
    protected function throttle_sleep($seconds) { $this->sleepSeconds[] = (int) $seconds; }
}

$makeAuth = static function ($db, $km) {
    $a = (new ReflectionClass('TestableAuth'))->newInstanceWithoutConstructor();
    $a->db = $db;
    $a->input = new R2FakeAuthInput();
    $a->session = new R2FakeAuthSession();
    $a->output = new R2FakeOutput();
    $a->auth_throttle = new Auth_throttle();
    $a->Karyawan_model = $km;
    $a->jwt_lib = new R2FakeJwt();
    $a->employee_auth = new R2FakeEmployeeAuth();
    $a->load = new R2FakeLoader($a);
    return $a;
};

// ---------------------------------------------------------
// F4 Tests
// ---------------------------------------------------------
// 1) Missing table must fail closed with HTTP 503
$dbMissing = new R2ThrottleFakeDb();
$dbMissing->dropTable('pin_login_attempts');
$km = new R2FakeKaryawanModel();
$km->usersByPin['111111'] = (object) [
    'karyawanid' => 1, 'nip' => '1', 'nama' => 'Valid', 'status_pegawai' => 'BLU',
    'jenispegawai' => 'BLU', 'tipe_pegawai_id' => 1, 'jeniskelamin' => 'L', 'user_photo' => null, 'st_aktif' => '1',
];
$authMissing = $makeAuth($dbMissing, $km);
$authMissing->input->raw_input_stream = json_encode(['pin' => '111111', 'device_id' => 'dev-1']);
http_response_code(200);
ob_start();
$authMissing->login_pin();
$outMissing = json_decode(ob_get_clean(), true);
$codeMissing = http_response_code();
r2_assert($codeMissing === 503 && ($outMissing['status'] ?? true) === false, 'F4: returns 503 when pin_login_attempts table missing');

// 2) Successful login must NOT erase earlier failures for the same IP + device
$db = new R2ThrottleFakeDb();
$auth = $makeAuth($db, $km);
for ($i = 0; $i < 4; $i++) {
    $auth->input->raw_input_stream = json_encode(['pin' => '999999', 'device_id' => 'dev-1']);
    http_response_code(200);
    ob_start(); $auth->login_pin(); ob_end_clean();
}
$failuresBeforeSuccess = count($db->tables['pin_login_attempts']);
r2_assert($failuresBeforeSuccess === 4, 'F4: 4 wrong attempts recorded');

// Valid PIN login on same IP + device should succeed, remove ONLY its own row, leaving the 4 prior failures!
$auth->input->raw_input_stream = json_encode(['pin' => '111111', 'device_id' => 'dev-1']);
http_response_code(200);
ob_start(); $auth->login_pin(); $resValid = json_decode(ob_get_clean(), true);
r2_assert(($resValid['status'] ?? false) === true, 'F4: 5th attempt with valid PIN succeeds');
r2_assert(count($db->tables['pin_login_attempts']) === 4, 'F4: successful login keeps earlier 4 failures intact');

// Two more wrong guesses must hit the 5/15m device limit (row 5 fails, row 6 -> 429)
$auth->input->raw_input_stream = json_encode(['pin' => '999999', 'device_id' => 'dev-1']);
http_response_code(200); ob_start(); $auth->login_pin(); ob_end_clean();
$auth->input->raw_input_stream = json_encode(['pin' => '999999', 'device_id' => 'dev-1']);
http_response_code(200); ob_start(); $auth->login_pin(); ob_end_clean();
$code6 = http_response_code();
r2_assert($code6 === 429, 'F4: attempt after 5 failures throttles cleanly even after an intervening valid login');

// 3) "Account locked to another device" keeps existing message AND counts as a failure
$dbDev = new R2ThrottleFakeDb();
$kmDev = new R2FakeKaryawanModel();
$kmDev->usersByPin['222222'] = (object) [
    'karyawanid' => 2, 'nip' => '2', 'nama' => 'Victim', 'status_pegawai' => 'BLU',
    'jenispegawai' => 'BLU', 'tipe_pegawai_id' => 1, 'jeniskelamin' => 'L', 'user_photo' => null, 'st_aktif' => '1',
];
$dbDev->tables['user_devices'][] = ['karyawan_id' => 2, 'device_id' => 'victim-phone'];
$authDev = $makeAuth($dbDev, $kmDev);
$otherDevMsg = '';
for ($i = 0; $i < 6; $i++) {
    $authDev->input->raw_input_stream = json_encode(['pin' => '222222', 'device_id' => 'attacker-dev']);
    http_response_code(200);
    ob_start(); $authDev->login_pin(); $resp = json_decode(ob_get_clean(), true);
    $code = http_response_code();
    if ($i === 0) $otherDevMsg = $resp['message'] ?? '';
}
r2_assert(strpos($otherDevMsg, 'dikunci ke perangkat lain') !== false, 'F4: preserves existing device-locked message per user decision');
r2_assert($code === 429, 'F4: repeated other-device replies are counted as failures and trigger 429');

// 4) Daily per-IP cap (150 / 24h) + progressive delay on global alarm (>= 100 / 15m)
$throttle = new Auth_throttle();
$dbCap = new R2ThrottleFakeDb();
$now = 1700000000;
// Spread 150 failures from same IP across >15m windows (e.g. 2h..20h ago) so 15m IP count < 30, but 24h count = 150
for ($i = 0; $i < 150; $i++) {
    $offset = 1200 + ($i * 400); // all within 24h (max ~61,200s < 86,400s), outside 900s window
    $throttle->begin_pin_attempt($dbCap, '198.51.100.77', 'rot-' . $i, $now - $offset);
}
$dailyAttempt = $throttle->begin_pin_attempt($dbCap, '198.51.100.77', 'rot-fresh', $now);
r2_assert(($dailyAttempt['allowed'] ?? true) === false, 'F4: daily per-IP cap (150/24h) blocks 151st attempt even across 15m windows');

// Global alarm delay >= 100 in 15m (use current time() since login_pin() uses current wall clock)
$dbAlarm = new R2ThrottleFakeDb();
$liveNow = time();
for ($i = 0; $i < 100; $i++) {
    $throttle->begin_pin_attempt($dbAlarm, '198.51.10.' . ($i % 50), 'g-' . $i, $liveNow - 60);
}
$authAlarm = $makeAuth($dbAlarm, $kmDev);
$authAlarm->input->raw_input_stream = json_encode(['pin' => '999999', 'device_id' => 'brand-new']);
http_response_code(200);
ob_start(); $authAlarm->login_pin(); ob_end_clean();
r2_assert(!empty($authAlarm->sleepSeconds) && $authAlarm->sleepSeconds[0] > 0, 'F4: triggers delay when global 15m volume reaches alarm threshold');

// ---------------------------------------------------------
// F5 Tests (reset_pin: 3 attempts / 24h per employee, counts ALL outcomes, stops BEFORE lookup)
// ---------------------------------------------------------
$dbReset = new R2ThrottleFakeDb();
$kmReset = new R2FakeKaryawanModel();
$kmReset->pinHashes[77] = (object) ['pin' => password_hash('111111', PASSWORD_BCRYPT)];
$kmReset->takenPins['222222'] = true;
$kmReset->takenPins['333333'] = true;
$kmReset->takenPins['444444'] = true;
$authReset = $makeAuth($dbReset, $kmReset);

// 1: wrong old_pin (counts!)
$authReset->input->raw_input_stream = json_encode(['old_pin' => '000000', 'pin' => '222222']);
$authReset->reset_pin();
r2_assert($authReset->output->statusCode === 403, 'F5: attempt 1 wrong old_pin returns 403');

// 2 & 3: probing candidate taken PINs (counts!)
$authReset->input->raw_input_stream = json_encode(['old_pin' => '111111', 'pin' => '222222']);
$authReset->reset_pin();
$r2Out = json_decode($authReset->output->body, true);
r2_assert(strpos($r2Out['message'] ?? '', 'PIN tidak dapat digunakan') !== false, 'F5: attempt 2 keeps existing message');

$authReset->input->raw_input_stream = json_encode(['old_pin' => '111111', 'pin' => '333333']);
$authReset->reset_pin();
r2_assert($kmReset->pinInUseCalls === 2, 'F5: 2 pin_in_use lookups performed across attempts 2 and 3');

// 4: fourth attempt MUST return 429 BEFORE get_pin_hash_by_id or pin_in_use is called!
$hashBefore4 = $kmReset->hashLookupCalls;
$inUseBefore4 = $kmReset->pinInUseCalls;
$authReset->input->raw_input_stream = json_encode(['old_pin' => '111111', 'pin' => '444444']);
$authReset->reset_pin();
r2_assert($authReset->output->statusCode === 429, 'F5: 4th reset_pin attempt in 24h returns 429');
r2_assert($kmReset->hashLookupCalls === $hashBefore4 && $kmReset->pinInUseCalls === $inUseBefore4, 'F5: 4th attempt rejected BEFORE any PIN or hash lookup');

// F5 fail-closed when pin_reset_attempts missing
$dbNoReset = new R2ThrottleFakeDb();
$dbNoReset->dropTable('pin_reset_attempts');
$authNoReset = $makeAuth($dbNoReset, $kmReset);
$authNoReset->input->raw_input_stream = json_encode(['old_pin' => '111111', 'pin' => '555555']);
$authNoReset->reset_pin();
r2_assert($authNoReset->output->statusCode === 503, 'F5: missing pin_reset_attempts table fails closed with 503');

echo "OK: {$pass} F4-F5 assertions passed\n";
if ($fail > 0) {
    fwrite(STDERR, "FAILED: {$fail} F4-F5 assertions\n");
    exit(1);
}
