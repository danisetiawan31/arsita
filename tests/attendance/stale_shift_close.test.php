<?php
// A scan that closes a forgotten clock-in (earlier day, over 13 h ago) is not today's clock-out: the
// status stays empty, the answer says to scan again, and the next scan clocks in. Offline: fake database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', __DIR__);
define('APPPATH', dirname(__DIR__, 2) . '/application/');
function log_message($l, $m) {}
class CI_Model { public function __construct() {} }
require APPPATH . 'models/Attendance_model.php';
date_default_timezone_set('Asia/Jakarta');

$n = 0; $fail = 0;
function check($ok, $label) { global $n, $fail; $n++; if (!$ok) { $fail++; echo "FAIL: $label\n"; } }

/** Attendance rows in memory: the query builder calls of the status, and the SQL of one scan. */
class FakeDb {
    public $rows = array(); public $now = 0; public $db_debug = true; public $claimed = null;
    private $tree = array(array()); private $or = array(); private $order = null; private $id = 100;

    function add($at, $status, $reason = null, array $meta = array(), $nonce = null) {
        $this->rows[] = (object) array('id' => ++$this->id, 'karyawan_id' => 10, 'scanned_at' => $at, 'status' => $status,
            'type' => 'auto', 'event_id' => 'loc_1', 'reason' => $reason, 'meta' => json_encode($meta), 'nonce_id' => $nonce);
        return $this;
    }

    // query builder: a group is a list of array(joined by OR, test)
    private function push($or, $test) { $this->tree[count($this->tree) - 1][] = array($or, $test); return $this; }
    private function test($key, $value) {
        if ($key === '1 = 0') return function () { return false; };
        $p = explode(' ', $key); $field = $p[0]; $op = isset($p[1]) ? implode(' ', array_slice($p, 1)) : '=';
        return function ($r) use ($field, $op, $value) {
            if ($op === 'IS NULL') return $r->$field === null;
            if (preg_match('/\ADATE\((\w+)\)\z/', $field, $m)) return substr($r->{$m[1]}, 0, 10) === $value;
            $c = is_numeric($r->$field) ? $r->$field <=> $value : strcmp((string) $r->$field, (string) $value);
            return array('=' => $c === 0, '!=' => $c !== 0, '>' => $c > 0, '>=' => $c >= 0)[$op];
        };
    }
    function where($k, $v = null, $escape = true) { return $this->push(false, $this->test($k, $v)); }
    function or_where($k, $v = null, $escape = true) { return $this->push(true, $this->test($k, $v)); }
    function or_not_like($field, $value, $side) { return $this->push(true, function ($r) use ($field, $value) { return strpos((string) $r->$field, $value) !== 0; }); }
    function group_start() { $this->tree[] = array(); $this->or[] = false; return $this; }
    function or_group_start() { $this->tree[] = array(); $this->or[] = true; return $this; }
    function group_end() { $items = array_pop($this->tree); return $this->push(array_pop($this->or), self::all($items)); }
    private static function all(array $items) {
        return function ($r) use ($items) {
            $ok = false; $term = true;                         // AND binds before OR, as in SQL
            foreach ($items as $i => $item) {
                if ($item[0] && $i > 0) { $ok = $ok || $term; $term = true; }
                $term = $term && $item[1]($r);
            }
            return $ok || $term;
        };
    }
    function order_by($f, $dir) { $this->order = $dir; return $this; }
    function limit($n) { return $this; }
    function get($table) {
        $found = array_values(array_filter($this->rows, self::all($this->tree[0])));
        usort($found, function ($a, $b) { return strcmp($a->scanned_at, $b->scanned_at) ?: $a->id - $b->id; });
        if ($this->order === 'DESC') $found = array_reverse($found);
        $this->tree = array(array()); $this->order = null;
        return new FakeResult($found ? $found[0] : null);
    }

    // one scan
    function trans_begin() { return true; }
    function trans_commit() { return true; }
    function trans_rollback() { return true; }
    function affected_rows() { return 1; }
    function insert_id() { return 500; }
    private function last($status, $before = '9999') {
        $found = null;
        foreach ($this->rows as $r) {
            if (($status === null || $r->status === $status) && $r->scanned_at < $before
                && (!$found || strcmp($r->scanned_at, $found->scanned_at) >= 0)) $found = $r;
        }
        return $found;
    }
    function query($sql, $args = array()) {
        $has = function ($s) use ($sql) { return strpos($sql, $s) !== false; };
        $row = null;
        if ($has('FROM user_devices')) $row = (object) array('device_id' => 'phone');
        elseif ($has('q.parent_nonce_id IS NULL') && $has('AS fresh')) $row = (object) array('id' => 1, 'now' => $this->now, 'fresh' => 1);
        elseif ($has('FROM q_nonces WHERE parent_nonce_id')) $row = $this->claimed;
        elseif ($has('SELECT token,st_aktif')) $row = (object) array('token' => 'raw', 'st_aktif' => 1);
        elseif ($has('FROM attendance_locations')) $row = (object) array('name' => 'Uji', 'lat' => 0, 'lng' => 0, 'radius' => 100);
        elseif ($has('UNIX_TIMESTAMP(scanned_at) AS epoch,scanned_at,status,meta')) { $l = $this->last(null); $row = $l ? (object) array('epoch' => strtotime($l->scanned_at), 'scanned_at' => $l->scanned_at, 'status' => $l->status, 'meta' => $l->meta) : null; }
        elseif ($has('UNIX_TIMESTAMP(a.scanned_at) AS epoch')) {
            $in = $this->last('masuk'); $out = $this->last('pulang');
            if ($in && (!$out || $out->scanned_at <= $in->scanned_at)) $row = (object) array('scanned_at' => $in->scanned_at, 'epoch' => strtotime($in->scanned_at));
        }
        elseif ($has('FROM divisi d') || $has('JOIN divisi d')) $row = (object) array('shift1' => '07:30-16:00', 'shift2' => null, 'shift3' => null, 'jumat' => null);
        elseif ($has('SELECT a.status,a.meta,a.scanned_at FROM')) foreach ($this->rows as $r) { if ($r->nonce_id === $args[0]) $row = $r; }
        elseif ($has("status='masuk' AND scanned_at<?")) $row = $this->last('masuk', $args[1]);
        elseif ($has('INSERT INTO attendance(')) $this->add(date('Y-m-d H:i:s', $this->now), $args[2], $args[4], json_decode($args[3], true), $args[5]);
        return new FakeResult($row);
    }
}
class FakeResult { private $r; function __construct($r) { $this->r = $r; } function row() { return $this->r; } }

function model(FakeDb $db) {
    $m = (new ReflectionClass('Attendance_model'))->newInstanceWithoutConstructor();
    $m->db = $db;
    $p = new ReflectionProperty('Attendance_model', 'db_siap'); $p->setAccessible(true); $p->setValue($m, $db);
    return $m;
}
function scan($m, FakeDb $db, $at) {
    $db->now = strtotime($at);
    return $m->claim_live_qr(array('karyawan_id' => 10, 'device_id' => 'phone', '_raw_token' => 'raw'),
        array('location_id' => 1, 'event_id' => 'loc_1', 'nonce' => 'n', 'ts' => $db->now, 'exp' => $db->now + 15),
        array('lat' => 0.0, 'lng' => 0.0, 'accuracy' => 5.0, 'provider' => 'gps', 'is_mock' => false), function () { return 0; });
}
function day($offset) { return date('Y-m-d', strtotime("$offset day")); }
function today(FakeDb $db) { $s = model($db)->get_today_summary(10); return array($s['masuk'], $s['pulang']); }

$closedText = 'Shift sebelumnya otomatis ditutup. Pindai QR baru setelah 10 detik.';
$nothing = array(null, null);

// --- the status the apps read
$db = (new FakeDb)->add(day(-3) . ' 20:33:00', 'masuk')->add(day(0) . ' 12:34:00', 'pulang');
check(today($db) === $nothing, 'a plain clock-out that closes a 3-day-old clock-in is not today\'s clock-out');
$db = (new FakeDb)->add(day(-3) . ' 08:00:00', 'masuk')->add(day(0) . ' 12:34:00', 'pulang', 'Auto pulang shift lupa absen', array('expired' => true));
check(today($db) === $nothing, 'nor is an auto-closed one');
$db = (new FakeDb)->add(day(-1) . ' 18:30:00', 'masuk')->add(day(0) . ' 12:00:00', 'pulang');
check(today($db) === $nothing, 'nor is one that closes yesterday evening\'s clock-in after 17.5 h');
$db->add(day(0) . ' 12:35:00', 'masuk');
check(today($db) === array(day(0) . ' 12:35:00', null), 'after clocking in again the day shows the new clock-in only');
$db = (new FakeDb)->add(day(0) . ' 08:00:00', 'masuk')->add(day(0) . ' 16:00:00', 'pulang');
check(today($db) === array(day(0) . ' 08:00:00', day(0) . ' 16:00:00'), 'an ordinary day still shows both times');
$db = (new FakeDb)->add(day(-1) . ' 22:00:00', 'masuk');
check(today($db) === array(day(-1) . ' 22:00:00', null), 'a night shift still open shows its clock-in');

// --- the answer of the closing scan, and the scan after it
foreach (array('outside every window' => array('20:33:00', null), 'auto-close' => array('08:00:00', 'Auto pulang shift lupa absen')) as $case => $c) {
    $db = (new FakeDb)->add(day(-3) . ' ' . $c[0], 'masuk');
    $m = model($db);
    $first = scan($m, $db, day(0) . ' 12:34:00');
    check($first['message'] === $closedText, "$case: the closing scan says to scan again");
    check(end($db->rows)->status === 'pulang' && end($db->rows)->reason === $c[1], "$case: the stored row and its reason are unchanged");
    check(today($db) === $nothing, "$case: today is still empty");
    $db->claimed = (object) array('id' => 500, 'h' => hash('sha256', json_encode(array('lat' => 0.0, 'lng' => 0.0, 'accuracy' => 5.0, 'provider' => 'gps', 'is_mock' => false), JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS)));
    check(scan($m, $db, day(0) . ' 12:34:05')['message'] === $closedText, "$case: a retry of that scan gets the same answer");
    $db->claimed = null;
    $early = scan($m, $db, day(0) . ' 12:34:09');
    check(($early['code'] ?? null) === 'SCAN_COOLDOWN' && $early['retry_after_seconds'] === 1, "$case: 9 s after closing is too soon");
    check(scan($m, $db, day(0) . ' 12:34:10')['message'] === 'Absen masuk berhasil', "$case: 10 s after closing clocks in");
    check(today($db) === array(day(0) . ' 12:34:10', null), "$case: today shows that clock-in");
    $again = scan($m, $db, day(0) . ' 12:34:20');
    check(($again['code'] ?? null) === 'SCAN_COOLDOWN' && $again['retry_after_seconds'] === 20, "$case: after an ordinary scan the wait is still 30 s");
}

// --- where the line is
foreach (array(
    array(day(-1) . ' 22:00:00', day(0) . ' 06:00:00', false, 'a night shift of 8 h is an ordinary clock-out'),
    array(day(-1) . ' 23:00:00', day(0) . ' 12:00:00', false, 'exactly 13 h is still an ordinary clock-out'),
    array(day(-1) . ' 23:00:00', day(0) . ' 12:00:01', true, 'over 13 h from an earlier day closes it'),
    array(day(0) . ' 00:10:00', day(0) . ' 20:00:00', false, 'a long shift on one day is an ordinary clock-out'),
) as $c) {
    $db = (new FakeDb)->add($c[0], 'masuk');
    $m = model($db);
    check(scan($m, $db, $c[1])['message'] === ($c[2] ? $closedText : 'Absen pulang berhasil'), $c[3]);
}

echo $fail ? "$fail of $n failed\n" : "OK: $n stale shift assertions passed.\n";
exit($fail ? 1 : 0);
