<?php
// One QR is shared by everyone for a short window, each employee claims once. Offline: fake database, no framework.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__, 2) . '/application/');
function log_message($l, $m) {}
class CI_Model { public function __construct() {} }
require APPPATH . 'models/Attendance_model.php';

$n = 0; $fail = 0;
function check($ok, $label) { global $n, $fail; $n++; if (!$ok) { $fail++; echo "FAIL: $label\n"; } }

/** Records the database calls a scan makes; answers with a forgotten shift when asked to. */
class RaceDb {
    public $events = array(); public $claimable = true; public $insertWorks = true; public $lockAnswer = 1;
    public $lastSql = null; public $lastBinds = null; private $affected = 0; private $attendanceReads = 0; public $rows;
    function __construct($masukAt) { $this->rows = $masukAt; }
    function __call($m, $a) { return $this; }               // where, order_by, group_start ... are chainable
    function get($t = null) { $t = $t ?: 'x'; return new RaceResult($this, $t); }
    function get_where($t, $w = null) { return new RaceResult($this, $t); }
    function readAttendance() { return $this->attendanceReads++ === 0 ? (object) array('id' => 5, 'karyawan_id' => 10, 'status' => 'masuk', 'scanned_at' => $this->rows, 'event_id' => 'loc_1') : null; }
    function trans_begin() { $this->events[] = 'begin'; return true; }
    function trans_status() { return $this->insertWorks; }
    function trans_commit() { $this->events[] = 'commit'; return true; }
    function trans_rollback() { $this->events[] = 'rollback'; return true; }
    function update($t, $d) { if ($t === 'q_nonces') { $this->events[] = 'claim'; $this->affected = $this->claimable ? 1 : 0; } return true; }
    function insert($t, $d) { $this->events[] = 'insert'; $this->affected = $this->insertWorks ? 1 : 0; return true; }
    function affected_rows() { return $this->affected; }
    function query($sql, $binds = array()) { $this->lastSql = $sql; $this->lastBinds = $binds; return new RaceResult($this, 'lock'); }
}
class RaceResult {
    private $db; private $t; function __construct($db, $t) { $this->db = $db; $this->t = $t; }
    function row() {
        if ($this->t === 'attendance') return $this->db->readAttendance();
        if ($this->t === 'karyawan') return (object) array('divisiid' => 1);
        if ($this->t === 'divisi') return (object) array('shift1' => '07:30-16:00', 'shift2' => null, 'shift3' => null, 'jumat' => null);
        if ($this->t === 'lock') return (object) array('got' => $this->db->lockAnswer);
        return null;
    }
}
function model($masukAt, $configure = null) {
    $db = new RaceDb($masukAt); $siap = new RaceDb($masukAt);
    if ($configure) $configure($db);
    $m = (new ReflectionClass('Attendance_model'))->newInstanceWithoutConstructor();
    $m->db = $db;
    $p = new ReflectionProperty('Attendance_model', 'db_siap'); $p->setAccessible(true); $p->setValue($m, $siap);
    return array($m, $db);
}
date_default_timezone_set('Asia/Jakarta');
$forgotten = date('Y-m-d', strtotime('-3 days')) . ' 08:00:00';
$today = date('Y-m-d') . ' 08:00:00';

// a forgotten shift is closed with the QR the employee just scanned
list($m, $db) = model($forgotten);
check($m->auto_close_shifts(10, 'fresh') === true && $db->events === array('begin', 'claim', 'insert', 'commit'), 'closing a forgotten shift uses up the QR in one transaction');
list($m, $db) = model($forgotten, function ($d) { $d->claimable = false; });
check($m->auto_close_shifts(10, 'taken') === 'used' && $db->events === array('begin', 'claim', 'rollback'), 'a QR someone else already used closes nothing');
list($m, $db) = model($forgotten, function ($d) { $d->insertWorks = false; });
check($m->auto_close_shifts(10, 'fresh') === 'failed' && in_array('rollback', $db->events, true) && !in_array('commit', $db->events, true), 'if saving fails the QR is given back');
list($m, $db) = model($forgotten);
check($m->auto_close_shifts(10) === true && $db->events === array('insert'), 'the scheduled job (no QR) still closes shifts as before');
list($m, $db) = model($today);
check(!$m->auto_close_shifts(10, 'fresh') && $db->events === array(), 'nothing to close: the QR is left for the normal scan');

// the per-employee lock
list($m, $db) = model($today);
check($m->lock_employee(10) === true && strpos($db->lastSql, 'GET_LOCK') !== false && $db->lastBinds[0] === 'arsita_att_10' && $db->lastBinds[1] === 5, 'lock is named per employee, waits up to 5 s');
list($m, $db) = model($today, function ($d) { $d->lockAnswer = 0; });
check($m->lock_employee(10) === false, 'a busy employee lock is reported');

// the controller hands the whole claim to the model (one contract for PHP and Rust)
$src = file_get_contents(APPPATH . 'controllers/api/Attendance.php');
check(strpos($src, 'claim_live_qr(') !== false && strpos($src, 'lock_employee') === false, 'scan() leaves the claim to claim_live_qr, with no second lock scheme');
$msrc = file_get_contents(APPPATH . 'models/Attendance_model.php');
$claim = substr($msrc, strpos($msrc, 'public function claim_live_qr'));
$claim = substr($claim, 0, strpos($claim, 'private function qr_success'));
$live  = substr($msrc, strpos($msrc, 'public function live_qr('), strpos($msrc, 'public function live_qr_state') - strpos($msrc, 'public function live_qr('));
// a QR is shared for a short window: every employee claims with a row of their own
check(strpos($claim, 'FROM user_devices WHERE karyawan_id=? FOR UPDATE') !== false, 'a claim locks only the employee\'s own device row');
check(strpos($claim, 'kiosk_active_qr') === false && strpos($claim, 'FOR UPDATE', strpos($claim, 'FOR UPDATE') + 1) === false, 'a claim takes no lock on the QR or on the screen pointer, so scans never wait for each other');
check(strpos($claim, 'INSERT INTO q_nonces(') !== false && strpos($claim, 'parent_nonce_id') !== false && strpos($claim, 'UPDATE q_nonces SET used_at') === false, 'a claim inserts its own row under the shown QR; the shown QR itself is never marked used');
check(strpos($claim, 'qr_live_until') !== false && strpos($claim, 'affected_rows() !== 1') !== false, 'the insert is refused once the QR\'s time is up, and the result is checked');
check(strpos($claim, 'UPDATE kiosk_active_qr') === false && strpos($live, 'UPDATE kiosk_active_qr') !== false, 'a claim never moves the screen pointer; only the screen asking for a code does');
check(preg_match('/const LIVE_QR_TTL = 15;/', $msrc) === 1 && preg_match('/const LIVE_QR_CAP = 10;/', $msrc) === 1 && strpos($msrc, 'LEAST($a.expired_at,COALESCE((SELECT MIN(c.used_at)') !== false, 'a QR lives 15 s, and at most 10 s after its first claim (the countdown is not restarted)');
check(strpos($claim, 'SELECT id,HEX(request_hash) AS h FROM q_nonces WHERE parent_nonce_id=? AND used_by_karyawan_id=?') !== false && strpos($claim, '=== 1062') !== false, 'one employee, one claim per QR: the same request is answered again, a new one is refused');
check(strpos($msrc, 'nonce_id)') !== false && strpos($msrc, '=== 1062') !== false, 'attendance is tied to the QR (nonce_id) and a duplicate is answered as used');

echo $fail ? "$fail of $n failed\n" : "OK: $n QR single-use assertions passed.\n";
exit($fail ? 1 : 0);
