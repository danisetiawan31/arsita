<?php
// In-memory stand-ins for the framework, shared by the screen and key-page tests.
define('BASEPATH', true);
class Stop extends Exception {}
function redirect($to) { throw new Stop($to); }
function show_404() { throw new Stop('404'); }
function log_message($l, $m) {}
function base_url($p = '') { return 'https://example.test/absen_qr/' . ltrim($p, '/'); }
function html_escape($v) { return htmlspecialchars((string) $v); }

class FakeSession {
    public $data; public $flash = array(); public $destroyed = false;
    function __construct($d = array()) { $this->data = $d; }
    function userdata($k) { return isset($this->data[$k]) ? $this->data[$k] : null; }
    function set_userdata($k, $v = null) { foreach (is_array($k) ? $k : array($k => $v) as $a => $b) $this->data[$a] = $b; }
    function unset_userdata($k) { foreach ((array) $k as $a) unset($this->data[$a]); }
    function set_flashdata($k, $v) { $this->flash[$k] = $v; }
    function flashdata($k) { return isset($this->flash[$k]) ? $this->flash[$k] : null; }
    function sess_destroy() { $this->destroyed = true; $this->data = array(); }
}
class FakeInput {
    public $verb = 'post'; public $post = array(); public $get = array(); public $ip = '10.0.0.5';
    function method() { return $this->verb; }
    function post($k, $x = false) { return isset($this->post[$k]) ? $this->post[$k] : null; }
    function get($k, $x = false) { return isset($this->get[$k]) ? $this->get[$k] : null; }
    function ip_address() { return $this->ip; }
}
class FakeConfig {
    public $items = array('qr_secret' => 'test-secret', 'qr_ttl_seconds' => 5);
    function item($k) { return isset($this->items[$k]) ? $this->items[$k] : null; }
    function load() {}
}
class FakeOutput {
    public $type; public $headers = array(); public $body; public $status = 200;
    function set_content_type($t, $c = null) { $this->type = $t; return $this; }
    function set_header($h) { $this->headers[] = $h; return $this; }
    function set_status_header($c) { $this->status = $c; return $this; }
    function set_output($b) { $this->body = $b; return $this; }
}
class FakeLoad {
    public $views = array();
    function library($n) {} function config($n) {} function database() {} function helper($n) {}
    function view($v, $d = array()) { $this->views[] = array($v, $d); }
    function model($n) {}
}
class FakeSecurity {
    function get_csrf_token_name() { return 'csrf_test_name'; }
    function get_csrf_hash() { return 'hash123'; }
}
class FakeThrottle {
    public $fails = array();
    function check_admin_allowed($db, $ip, $id, $step = 'password') { return count(array_filter($this->fails, function ($f) use ($id, $step) { return $f === "$step|$id"; })) < 5; }
    function record_admin_failure($db, $ip, $id, $step = 'password') { $this->fails[] = "$step|$id"; }
    function clear_admin_failures($db, $ip, $id, $step = 'password') { $this->fails = array_values(array_filter($this->fails, function ($f) use ($id, $step) { return $f !== "$step|$id"; })); }
}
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
class FakeSignature { function sign($p) { return 'signed.' . $p['location_id']; } }
class FakeResult {
    private $rows; function __construct($r) { $this->rows = $r; }
    function row() { return $this->rows ? $this->rows[0] : null; }
    function result() { return $this->rows; }
}
class FakeDb {
    public $tables = array(); public $writes = array(); private $where = array(); private $order = null;
    function __construct(array $tables = array()) { foreach ($tables as $t => $rows) foreach ($rows as $r) $this->tables[$t][(int) $r['id']] = (object) $r; }
    function field_exists($f, $t) { $first = isset($this->tables[$t]) ? reset($this->tables[$t]) : null; return $first ? property_exists($first, $f) : false; }
    function where($k, $v = null) { $this->where[$k] = $v; return $this; }
    function order_by($c, $d = 'asc') { $this->order = array($c, strtolower($d)); return $this; }
    function insert($t, $row) { $row['id'] = count(isset($this->tables[$t]) ? $this->tables[$t] : array()) + 1; $this->tables[$t][$row['id']] = (object) $row; $this->writes[] = array($t, $row); return true; }
    function insert_id() { return $this->writes ? end($this->writes)[1]['id'] : 0; }
    function update($t, $set) { foreach ($this->match($t) as $r) foreach ($set as $k => $v) $r->$k = $v; $this->where = array(); }
    function get_where($t, $w) { $this->where = array_merge($this->where, $w); return $this->get($t); }
    function get($t) {
        $rows = $this->match($t);
        if ($this->order) { list($c, $d) = $this->order; usort($rows, function ($a, $b) use ($c, $d) { return $d === 'desc' ? $b->$c <=> $a->$c : $a->$c <=> $b->$c; }); }
        $this->where = array(); $this->order = null;
        return new FakeResult(array_values($rows));
    }
    private function match($t) {
        $out = array();
        foreach (isset($this->tables[$t]) ? $this->tables[$t] : array() as $r) {
            $ok = true; foreach ($this->where as $k => $v) $ok = $ok && property_exists($r, $k) && (string) $r->$k === (string) $v;
            if ($ok) $out[] = $r;
        }
        return $out;
    }
}
class CI_Controller { public $session; public $input; public $db; public $config; public $output; public $load; public $security; public $auth_throttle; public $signature_lib; function __construct() {} }

$n = 0; $fail = 0;
function check($ok, $label) { global $n, $fail; $n++; if (!$ok) { $fail++; echo "FAIL: $label\n"; } }
function go($c, $method, $arg = null) { try { $arg === null ? $c->$method() : $c->$method($arg); } catch (Stop $s) { return $s->getMessage(); } return null; }
function done($what) { global $n, $fail; echo $fail ? "$fail of $n failed\n" : "OK: $n $what assertions passed.\n"; exit($fail ? 1 : 0); }
