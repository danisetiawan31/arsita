<?php
// The payslip ticket asks for the PIN again. Real controller and throttle, in-memory databases.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__, 2) . '/application/');
define('SLIP_SECRET_KEY', 'test-only-slip-secret-key-not-production');

$pass = 0;
$fail = 0;
function check($cond, $msg)
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$msg}\n");
    }
}
function log_message($level, $message)
{
    $GLOBALS['logs'][] = $message;
}
function base_url($path = '')
{
    return 'http://localhost/' . $path;
}
class CI_Controller
{
}

require APPPATH . 'libraries/Slip_signature.php';
require APPPATH . 'libraries/Auth_throttle.php';
require APPPATH . 'controllers/api/Payroll.php';

class Rows
{
    private $row;
    public function __construct($row)
    {
        $this->row = $row;
    }
    public function row()
    {
        return $this->row === null ? null : (object) $this->row;
    }
    public function row_array()
    {
        return $this->row;
    }
}

/** The attendance database: the attempt table with its own clock, and transactions. */
class AttemptDb
{
    public $rows = [];
    public $now = 1000;
    public $hasTable = true;
    public $failWrite = false;
    public $sql = [];
    private $before = null;

    public function table_exists($t)
    {
        return $this->hasTable && $t === 'android_pin_attempts';
    }
    public function trans_begin()
    {
        $this->before = $this->rows;
    }
    public function trans_commit()
    {
        $this->before = null;
        return true;
    }
    public function trans_rollback()
    {
        $this->rows = $this->before;
        $this->before = null;
    }
    public function query($sql, $bind = [])
    {
        $this->sql[] = $sql;
        if (strpos($sql, 'INSERT INTO android_pin_attempts') === 0) {
            if ($this->failWrite) {
                return false;
            }
            $key = $bind[0];
            if (!isset($this->rows[$key]) || $this->rows[$key]['started_at'] <= $this->now - 900) {
                $this->rows[$key] = ['started_at' => $this->now, 'attempts' => 1];
            } else {
                $this->rows[$key]['attempts']++;
            }
            return true;
        }
        if (strpos($sql, 'SELECT attempts, started_at') === 0) {
            return new Rows(isset($this->rows[$bind[0]]) ? $this->rows[$bind[0]] : null);
        }
        if (strpos($sql, 'UPDATE android_pin_attempts') === 0) {
            list($key, $started) = $bind;
            if (isset($this->rows[$key]) && (string) $this->rows[$key]['started_at'] === $started) {
                $this->rows[$key]['attempts'] = max(0, $this->rows[$key]['attempts'] - 1);
            }
            return true;
        }
        throw new RuntimeException('unexpected statement: ' . $sql);
    }
}

class StaffDb
{
    public $employee;
    public function field_exists($field, $table)
    {
        return true;
    }
    public function select($cols)
    {
        return $this;
    }
    public function get_where($table, $where, $limit = null)
    {
        return new Rows($this->employee);
    }
}

class Loader
{
    private $db;
    private $siap;
    public function __construct($db, $siap)
    {
        $this->db = $db;
        $this->siap = $siap;
    }
    public function library($name)
    {
    }
    public function helper($name)
    {
    }
    public function database($group = '', $return = false)
    {
        return $return ? $this->siap : $this->db;
    }
}

class Input
{
    public $raw_input_stream = '';
    public function method()
    {
        return 'post';
    }
    public function post($key, $xss = false)
    {
        return null;
    }
    public function ip_address()
    {
        return '127.0.0.1';
    }
}

class Output
{
    public $status = 200;
    public $body = '';
    public function set_content_type($a, $b = null)
    {
        return $this;
    }
    public function set_header($a)
    {
        return $this;
    }
    public function set_status_header($code)
    {
        $this->status = $code;
        return $this;
    }
    public function set_output($body)
    {
        $this->body = $body;
        return $this;
    }
}

class Session42
{
    public function authenticate($ci, $siap)
    {
        return ['ok' => true, 'user' => ['karyawan_id' => 42]];
    }
}

$db = new AttemptDb();
$siap = new StaffDb();
$employee = ['karyawanid' => 42, 'nip' => '1999123456', 'status_pegawai' => 'PNS', 'jenispegawai' => 'PNS',
    'st_aktif' => 1, 'slip_verified' => 1, 'pin' => password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4])];
$siap->employee = $employee;

function ticket(array $body)
{
    global $db, $siap;
    $c = new Payroll();
    $c->load = new Loader($db, $siap);
    $c->db = $db;
    $c->input = new Input();
    $c->input->raw_input_stream = json_encode($body + ['periode' => '2026-12']);
    $c->output = new Output();
    $c->employee_auth = new Session42();
    $c->auth_throttle = new Auth_throttle();
    $c->slip_ticket();
    return [$c->output->status, json_decode($c->output->body, true)];
}

$bucket = hash('sha256', 'slip:42'); // what the Android API computes for the same employee
$used = function () use (&$db, $bucket) {
    return isset($db->rows[$bucket]) ? $db->rows[$bucket]['attempts'] : 0;
};

// No PIN, or an impossible one: refused before anything is counted.
foreach ([[], ['pin' => ''], ['pin' => str_repeat('1', 73)], ['pin' => ['123456']]] as $body) {
    list($status, $json) = ticket($body);
    check($status === 400 && !isset($json['url']), 'PIN missing or unusable is 400 without a ticket');
}
check($db->rows === [], 'unusable PINs are not counted');

// Right PIN: a ticket, and the reservation is given back.
list($status, $json) = ticket(['pin' => '123456']);
check($status === 200 && strpos($json['url'], 'download-slip-pns') !== false, 'right PIN gives a ticket');
check($used() === 0, 'a correct PIN does not use up the quota');

// Wrong PIN: 403 (the web app logs out on 401), counted, no ticket.
list($status, $json) = ticket(['pin' => '000000']);
check($status === 403 && !isset($json['url']), 'wrong PIN is 403 without a ticket');
check(($json['code'] ?? '') === 'PIN_INVALID', 'a wrong PIN is marked, so the page keeps the PIN form open');
check($used() === 1, 'a wrong PIN stays counted under the shared bucket');

ticket(['pin' => '123456']);
check($used() === 1, 'success keeps the earlier failure');

// Five failures, then even the right PIN is refused.
for ($i = 0; $i < 4; $i++) {
    ticket(['pin' => '000000']);
}
check($used() === 5, 'five failures counted');
list($status, $json) = ticket(['pin' => '123456']);
check($status === 429 && !isset($json['url']), 'the sixth attempt is 429, right PIN or not');
check($used() === 5, 'a refused attempt is rolled back');

// The window passes; refused attempts did not extend it.
$db->now += 900;
list($status) = ticket(['pin' => '123456']);
check($status === 200 && $used() === 0, 'allowed again after 15 minutes');

// An employee without a stored hash cannot pass.
$siap->employee = ['pin' => ''] + $employee;
list($status) = ticket(['pin' => '123456']);
check($status === 403, 'no stored PIN hash is refused');
$siap->employee = $employee;

// Eligibility is only reported to someone who knows the PIN.
$siap->employee = ['slip_verified' => 0] + $employee;
list($status, $json) = ticket(['pin' => '000000']);
check($status === 403 && strpos($json['message'], 'PIN') === 0, 'wrong PIN says nothing about verification');
list($status, $json) = ticket(['pin' => '123456']);
check($status === 403 && strpos($json['message'], 'verifikasi') !== false, 'right PIN, unverified: the verification message');
check(!isset($json['code']), 'that refusal is not marked as a PIN error');
$siap->employee = $employee;

// Fail closed.
$db->rows = [];
$db->hasTable = false;
list($status, $json) = ticket(['pin' => '123456']);
check($status === 503 && !isset($json['url']), 'missing table: 503, no ticket');
$db->hasTable = true;
$db->failWrite = true;
list($status, $json) = ticket(['pin' => '123456']);
check($status === 503 && !isset($json['url']), 'failed write: 503, no ticket');
$db->failWrite = false;

// The counting statement matches the Android API: database clock, attempts assigned before started_at.
$insert = '';
foreach ($db->sql as $s) {
    if (strpos($s, 'INSERT INTO') === 0) {
        $insert = $s;
    }
}
check(strpos($insert, 'ON DUPLICATE KEY UPDATE attempts = IF(') !== false
    && strpos($insert, 'attempts = IF(') < strpos($insert, 'started_at = IF('), 'attempts is assigned first');
check(substr_count($insert, 'INTERVAL 900 SECOND') === 2 && strpos($insert, 'NOW()') !== false, '900 s window on the database clock');

// The page sends the PIN and never stores it.
$html = file_get_contents(dirname(__DIR__, 2) . '/client_web/scan.html');
$pinStep = strpos($html, 'id="slipPinStep"');
check($pinStep !== false && strpos($html, 'id="slipPin"') > $pinStep, 'the PIN field is on its own step, not in the period menu');
check(strpos($html, 'JSON.stringify({ periode: periode, pin: arsitaSlipPin })') !== false, 'scan.html sends the PIN');
check(preg_match('/(localStorage|sessionStorage)\.setItem\([^)]*SlipPin/i', $html) === 0, 'the PIN is not stored');

echo $fail === 0 ? "OK: {$pass} assertions passed\n" : "FAILED: {$fail} of " . ($pass + $fail) . "\n";
exit($fail === 0 ? 0 : 1);
