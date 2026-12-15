<?php
// One QR, one employee; one scan at a time per employee. Offline: fake database, no framework.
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

// the controller uses both, in the right order
$src = file_get_contents(APPPATH . 'controllers/api/Attendance.php');
$lock = strpos($src, 'lock_employee($user_id)');
check($lock !== false && $lock < strpos($src, 'BLACKLIST') && $lock < strpos($src, 'auto_close_shifts('), 'scan() takes the employee lock before it reads anything');
check(strpos($src, 'auto_close_shifts($user_id, $nonce)') !== false && strpos($src, "=== 'used'") !== false && strpos($src, "=== 'failed'") !== false, 'scan() hands the QR to the shift closing and handles both failures');
check(strpos($src, "'QR sudah digunakan'") < strpos($src, 'if ($auto_closed) {'), 'a lost race is answered before the success message');

echo $fail ? "$fail of $n failed\n" : "OK: $n QR single-use assertions passed.\n";
exit($fail ? 1 : 0);
