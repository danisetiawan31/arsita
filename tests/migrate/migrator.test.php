<?php
// Fake databases; no framework, server or network.
define('BASEPATH', true);
define('APPPATH', dirname(__DIR__, 2) . '/application/');
require APPPATH . 'libraries/Sql_migrator.php';

$n = 0; $fail = 0;
function check($ok, $label) { global $n, $fail; $n++; if (!$ok) { $fail++; echo "FAIL: $label\n"; } }

class FakeResult { private $r; function __construct($r) { $this->r = $r; } function row() { return $this->r[0]; } function result() { return $this->r; } }
class FakeDb {
    public $ran = array(); public $done = array(); public $hasTable = false; public $failOn = null; public $locked = false;
    function table_exists($t) { return $this->hasTable; }
    function error() { return array('message' => 'boom'); }
    function query($sql, $bind = array()) {
        if (strpos($sql, 'GET_LOCK') !== false) return new FakeResult(array((object) array('ok' => $this->locked ? 0 : 1)));
        if (strpos($sql, 'RELEASE_LOCK') !== false) return true;
        if (strpos($sql, 'SET SESSION lock_wait_timeout') === 0) { $this->timeouts = (isset($this->timeouts) ? $this->timeouts : 0) + 1; return true; }
        if (strpos($sql, 'CREATE TABLE IF NOT EXISTS schema_migrations') === 0) { $this->hasTable = true; return true; }
        if (strpos($sql, 'SELECT name, checksum') === 0) return new FakeResult($this->done);
        if (strpos($sql, 'INSERT INTO schema_migrations') === 0) { $this->done[] = (object) array('name' => $bind[0], 'checksum' => $bind[1]); return true; }
        if ($this->failOn !== null && strpos($sql, $this->failOn) !== false) return false;
        $this->ran[] = $sql; return true;
    }
}

foreach (array('DROP TABLE karyawan', 'TRUNCATE karyawan', 'DELETE FROM karyawan WHERE 1', 'UPDATE karyawan SET a = 1',
    'ALTER TABLE karyawan DROP COLUMN nip', 'ALTER TABLE karyawan ADD COLUMN IF NOT EXISTS a INT, DROP COLUMN nip',
    'ALTER TABLE karyawan MODIFY COLUMN nip INT', 'ALTER TABLE karyawan RENAME TO x', 'ALTER TABLE karyawan ADD COLUMN a INT',
    'CREATE TABLE IF NOT EXISTS x (a INT) SELECT * FROM karyawan', 'CREATE USER a', 'USE other', 'SET GLOBAL x = 1') as $bad) {
    check(Sql_migrator::refusal($bad) !== null, "refused: $bad");
}
foreach (array("ALTER TABLE t ADD COLUMN IF NOT EXISTS a DECIMAL(10,2) NOT NULL DEFAULT 0, ADD INDEX IF NOT EXISTS i (a, b)",
    "ALTER TABLE t ALTER COLUMN a SET DEFAULT 0", "UPDATE t SET a = 'x, y' WHERE b = 0", 'CREATE TABLE IF NOT EXISTS t (a INT, b INT)') as $good) {
    check(Sql_migrator::refusal($good) === null, "accepted: $good");
}

// The files that ship must all be accepted, and target a known database.
$a = new FakeDb(); $s = new FakeDb();
$real = new Sql_migrator(array('dbs' => array('default' => $a, 'siap' => $s)));
$log = array(); $say = function ($l) use (&$log) { $log[] = $l; };
check(array_column($real->status('before_switch'), 'state') === array('pending', 'pending', 'pending', 'pending', 'pending', 'pending', 'pending'), 'seven pending at first');
check($a->hasTable === false && $a->ran === array(), 'status changes nothing');
check($real->run('before_switch', $say) === true, 'shipped before_switch files run: ' . implode(' / ', $log));
check(count($a->ran) >= 7 && count($s->ran) === 2 && count($a->done) === 7, 'each database got its own statements');
check(isset($a->timeouts) && isset($s->timeouts), 'statements run with a short lock wait, so a busy table is not queued behind');
$before = count($a->ran) + count($s->ran);
check($real->run('before_switch', $say) === true && count($a->ran) + count($s->ran) === $before, 'second run does nothing');
check($real->run('after_switch', $say) === true && strpos(end($s->ran), 'slip_verified = 1') !== false, 'after_switch approves employees');
$ran = count($s->ran); $real->run('after_switch', $say);
check(count($s->ran) === $ran, 'employees are approved once only');

// One bad statement anywhere: nothing runs at all.
$tmp = sys_get_temp_dir() . '/mig_' . getmypid();
mkdir("$tmp/before_switch/default", 0700, true);
file_put_contents("$tmp/before_switch/default/1_ok.sql", "CREATE TABLE IF NOT EXISTS a (x INT);");
file_put_contents("$tmp/before_switch/default/2_bad.sql", "-- note; with semicolon\nDROP TABLE users;");
$a = new FakeDb();
$m = new Sql_migrator(array('dir' => $tmp, 'dbs' => array('default' => $a)));
check($m->run('before_switch', $say) === false && $a->ran === array() && $a->hasTable === false, 'refusal is all or nothing');

// A failing statement stops the run and is not recorded.
file_put_contents("$tmp/before_switch/default/2_bad.sql", "CREATE TABLE IF NOT EXISTS b (x INT);");
$a = new FakeDb(); $a->failOn = 'EXISTS b';
$m = new Sql_migrator(array('dir' => $tmp, 'dbs' => array('default' => $a)));
check($m->run('before_switch', $say) === false && count($a->done) === 1, 'failed file stays pending');
check($m->status('before_switch')[1]['state'] === 'pending', 'and is offered again');
$a->locked = true;
check($m->run('before_switch', $say) === false, 'second runner is turned away');
file_put_contents("$tmp/before_switch/default/1_ok.sql", "CREATE TABLE IF NOT EXISTS a (x INT, y INT);");
check($m->status('before_switch')[0]['state'] === 'changed', 'edited file is reported');
array_map('unlink', glob("$tmp/before_switch/default/*"));
rmdir("$tmp/before_switch/default"); rmdir("$tmp/before_switch"); rmdir($tmp);

check(strpos(file_get_contents(APPPATH . 'controllers/Migrate.php'), "if (!is_cli()) {\n            show_404();") !== false
    || strpos(str_replace("\r", '', file_get_contents(APPPATH . 'controllers/Migrate.php')), 'show_404();') !== false, 'web requests are refused');

echo $fail ? "$fail of $n failed\n" : "OK: $n migrator assertions passed.\n";
exit($fail ? 1 : 0);
