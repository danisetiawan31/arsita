<?php
// The QR claim runs under READ COMMITTED, or simultaneous scans fail on MariaDB 11.6+. Offline: fake database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__, 2) . '/application/');
function log_message($l, $m) {}
class CI_Model { public function __construct() {} }
require APPPATH . 'models/Attendance_model.php';

$n = 0; $fail = 0;
function check($ok, $label) { global $n, $fail; $n++; if (!$ok) { $fail++; echo "FAIL: $label\n"; } }

class IsoResult { private $r; function __construct($r) { $this->r = $r; } function row() { return $this->r; } }
class IsoDb {
    public $db_debug = true; public $events = array(); public $logBin = 0; public $format = 'MIXED';
    public $setFails = false;
    function query($sql, $bind = array()) {
        if (strpos($sql, '@@global.log_bin') !== false) return new IsoResult((object) array('log_bin' => $this->logBin, 'format' => $this->format));
        if (strpos($sql, 'SET TRANSACTION') === 0) { $this->events[] = $sql; return $this->setFails ? false : true; }
        return new IsoResult(null);
    }
    function error() { return array('code' => 1193); }
    function trans_begin() { $this->events[] = 'begin'; return true; }
    function trans_commit() { $this->events[] = 'commit'; return true; }
    function trans_rollback() { $this->events[] = 'rollback'; return true; }
}

const SET_RC = 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED';

/** Runs one transaction; the work fails with each code in $errors, then commits. */
function run(array $errors, $readCommitted, $configure = null) {
    $db = new IsoDb();
    if ($configure) $configure($db);
    $m = (new ReflectionClass('Attendance_model'))->newInstanceWithoutConstructor();
    $m->db = $db;
    $p = new ReflectionProperty('Attendance_model', 'db_siap'); $p->setAccessible(true); $p->setValue($m, new IsoDb());
    $t = new ReflectionMethod('Attendance_model', 'qr_transaction'); $t->setAccessible(true);
    $result = $t->invoke($m, function () use (&$errors) {
        if ($errors) throw new RuntimeException('db', array_shift($errors));
        return array('commit' => true, 'http' => 200);
    }, $readCommitted);
    return array($result['http'], $db->events);
}

list($http, $e) = run(array(), true);
check($http === 200 && $e === array(SET_RC, 'begin', 'commit'), 'the level is set right before the transaction starts');
foreach (array(1020, 1213) as $code) {
    list($http, $e) = run(array($code), true);
    check($http === 200 && $e === array(SET_RC, 'begin', 'rollback', SET_RC, 'begin', 'commit'), "error $code is retried, with the level set again");
}
list($http, $e) = run(array(1020, 1020, 1020), true);
check($http === 503 && count(array_keys($e, 'begin')) === 3 && !in_array('commit', $e, true), 'three attempts, then 503');
list($http, $e) = run(array(1062), true);
check($http === 503 && $e === array(SET_RC, 'begin', 'rollback'), 'another error is not retried');
list($http, $e) = run(array(), false);
check($http === 200 && $e === array('begin', 'commit'), 'without the flag the level is left alone');
list($http, $e) = run(array(), true, function ($d) { $d->logBin = 1; $d->format = 'STATEMENT'; });
check($http === 200 && $e === array('begin', 'commit'), 'statement binary log: not set, or every write would fail');
foreach (array(array(0, 'STATEMENT'), array(1, 'ROW'), array(1, 'MIXED')) as $case) {
    list($http, $e) = run(array(), true, function ($d) use ($case) { list($d->logBin, $d->format) = $case; });
    check($e[0] === SET_RC, "set with log_bin={$case[0]}, format {$case[1]}");
}
list($http, $e) = run(array(), true, function ($d) { $d->setFails = true; });
check($http === 503 && $e === array(SET_RC), 'if the level cannot be set, no transaction starts');

// Only the claim asks for it: the screen's transaction keeps gap locks for a location's first QR.
$src = str_replace("\r", '', file_get_contents(APPPATH . 'models/Attendance_model.php'));
$from = function ($a, $b) use ($src) { $i = strpos($src, $a); return substr($src, $i, strpos($src, $b) - $i); };
check(strpos($from('public function claim_live_qr', 'private function qr_success'), "}, true);\n    }") !== false, 'the claim uses READ COMMITTED');
check(strpos($from('public function live_qr(', 'public function live_qr_state'), '}, true);') === false, 'the screen token does not');

echo $fail ? "$fail of $n failed\n" : "OK: $n QR isolation assertions passed.\n";
exit($fail ? 1 : 0);
