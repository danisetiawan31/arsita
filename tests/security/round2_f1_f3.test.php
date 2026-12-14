<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(__DIR__, 2) . '/system/');
}
if (!defined('APPPATH')) {
    define('APPPATH', dirname(__DIR__, 2) . '/application/');
}
if (!defined('VIEWPATH')) {
    define('VIEWPATH', APPPATH . 'views/');
}
if (!defined('FCPATH')) {
    define('FCPATH', dirname(__DIR__, 2) . '/');
}
if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', 'testing');
}

function base_url($uri = '')
{
    return 'http://localhost/' . ltrim((string) $uri, '/');
}

function site_url($uri = '')
{
    return 'http://localhost/index.php/' . ltrim((string) $uri, '/');
}

function redirect($uri = '') {}
function show_error($msg = '', $code = 500) { throw new RuntimeException($msg, (int) $code); }

class CI_Controller
{
    public $load;
    public $input;
    public $session;
    public $db;
    public $security;
    public $router;
    public $uri;
}

class R2FakeResult
{
    private $rows;
    public function __construct(array $rows = []) { $this->rows = $rows; }
    public function result() { return $this->rows; }
    public function row() { return $this->rows[0] ?? null; }
}

class R2FakeQueryBuilder
{
    public $wheres = [];
    public $rawWheres = [];
    public $orderBys = [];
    public $limits = [];
    private $rowsToReturn = [];

    public function setRows(array $rows) { $this->rowsToReturn = $rows; }
    public function reset()
    {
        $this->wheres = [];
        $this->rawWheres = [];
        $this->orderBys = [];
        $this->limits = [];
    }
    public function select($s = '*') { return $this; }
    public function from($t) { return $this; }
    public function join($t, $c, $type = '') { return $this; }
    public function group_start() { return $this; }
    public function group_end() { return $this; }
    public function like($f, $v = '') { return $this; }
    public function or_like($f, $v = '') { return $this; }
    public function where($k, $v = null, $escape = null)
    {
        if ($escape === false) {
            $this->rawWheres[] = (string) $k;
        } else {
            $this->wheres[] = [$k, $v];
        }
        return $this;
    }
    public function order_by($col, $dir = '')
    {
        $this->orderBys[] = [(string) $col, (string) $dir];
        return $this;
    }
    public function limit($l, $o = 0)
    {
        $this->limits[] = [$l, $o];
        return $this;
    }
    public function count_all_results($t = '') { return count($this->rowsToReturn); }
    public function get($t = '') { return new R2FakeResult($this->rowsToReturn); }
}

class R2FakeInput
{
    public $getMap = [];
    public $postMap = [];
    public function get($k = null) { return $k === null ? $this->getMap : ($this->getMap[$k] ?? null); }
    public function post($k = null) { return $k === null ? $this->postMap : ($this->postMap[$k] ?? null); }
}

class R2FakeSession
{
    public $data = ['role' => 'admin', 'login' => true, 'admin_login' => true];
    public function userdata($k = null) { return $k === null ? $this->data : ($this->data[$k] ?? null); }
    public function flashdata($k = null) { return null; }
}

class R2FakeLoader
{
    public $views = [];
    public $dbs = [];
    public function __construct($dbSiap) { $this->dbs['siap'] = $dbSiap; }
    public function model($name, $alias = '') {}
    public function library($name) {}
    public function database($name, $return = false) { return $return ? ($this->dbs[$name] ?? null) : null; }
    public function view($name, $data = []) { $this->views[] = [$name, $data]; }
}

class R2FakeRouter { public function fetch_method() { return 'get_ajax_detail'; } }
class R2FakeSecurity
{
    public function get_csrf_token_name() { return 'csrf_test'; }
    public function get_csrf_hash() { return 'deadbeef'; }
}
class R2FakeUri { public function segment($n) { return '01-2026'; } }

// Load target controllers
require_once APPPATH . 'controllers/admin/Jadwal.php';
require_once APPPATH . 'controllers/admin/Upload_slipgaji.php';
require_once APPPATH . 'controllers/admin/Upload_slipgaji_pns.php';
require_once APPPATH . 'controllers/admin/Upload_slipgaji_thl.php';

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

// --- F1 tests ---
$dbDefault = new R2FakeQueryBuilder();
$dbSiap    = new R2FakeQueryBuilder();
$emp = new stdClass();
$emp->karyawanid = 42;
$dbSiap->setRows([$emp]);

$jadwal = (new ReflectionClass('Jadwal'))->newInstanceWithoutConstructor();
$jadwal->db = $dbDefault;
$jadwal->input = new R2FakeInput();
$jadwal->session = new R2FakeSession();
$jadwal->load = new R2FakeLoader($dbSiap);
$refDbSiap = new ReflectionProperty('Jadwal', 'db_siap');
$refDbSiap->setAccessible(true);
$refDbSiap->setValue($jadwal, $dbSiap);

// Hostile SQLi in bulan, tahun, page, divisi, pegawai
$jadwal->input->getMap = [
    'bulan'   => "1 OR SLEEP(5)",
    'tahun'   => "2026' UNION SELECT 1-- ",
    'page'    => "-5; DROP TABLE cuti",
    'divisi'  => "1 OR 1=1",
    'pegawai' => "2; SELECT 1",
];
$jadwal->ajax_list();

r2_assert(empty($dbDefault->rawWheres), 'F1: ajax_list uses no raw unescaped WHERE string');
$serializedQueries = json_encode([$dbDefault->wheres, $dbSiap->wheres]);
r2_assert(stripos($serializedQueries, 'SLEEP') === false && stripos($serializedQueries, 'UNION') === false, 'F1: hostile bulan/tahun never reach DB queries');
r2_assert(in_array('tgl_mulai <=', array_column($dbDefault->wheres, 0), true), 'F1: parameterised tgl_mulai <= bound');
r2_assert(in_array('tgl_selesai >=', array_column($dbDefault->wheres, 0), true), 'F1: parameterised tgl_selesai >= bound');

// Check boundary dates for leap Feb 2024 vs valid month 2026-02
$dbDefault->reset();
$jadwal->input->getMap = ['bulan' => '2', 'tahun' => '2024', 'page' => '0'];
$jadwal->ajax_list();
$whereMap = [];
foreach ($dbDefault->wheres as $w) {
    $whereMap[$w[0]] = $w[1];
}
r2_assert(($whereMap['tgl_mulai <='] ?? '') === '2024-02-29', 'F1: overlap upper bound is leap last day 2024-02-29');
r2_assert(($whereMap['tgl_selesai >='] ?? '') === '2024-02-01', 'F1: overlap lower bound is first day 2024-02-01');
r2_assert(empty($dbSiap->limits) === false && $dbSiap->limits[count($dbSiap->limits) - 1][1] === 0, 'F1: page < 1 clamps offset to >= 0');

// F1 index() validation as well
$jadwal->load->views = [];
$jadwal->input->getMap = ['bulan' => '99', 'tahun' => '1800', 'page' => '-3', 'divisi' => '1);alert(1)//', 'pegawai' => 'abc'];
$jadwal->index();
$viewData = $jadwal->load->views[0][1] ?? [];
r2_assert(($viewData['bulan'] ?? null) >= 1 && ($viewData['bulan'] ?? null) <= 12, 'F1: index() constrains bulan to 1..12');
r2_assert(($viewData['tahun'] ?? null) >= 2000 && ($viewData['tahun'] ?? null) <= 2100, 'F1: index() constrains tahun to 2000..2100');
r2_assert(($viewData['page'] ?? null) === 1, 'F1: index() clamps page >= 1');
r2_assert($viewData['selected_divisi'] === null || is_int($viewData['selected_divisi']), 'F1/F3: index() sanitizes selected_divisi');
r2_assert($viewData['selected_pegawai'] === null, 'F1/F3: index() sanitizes non-numeric selected_pegawai to null');

// --- F2 tests (all 3 Upload_slipgaji controllers) ---
$slipSpecs = [
    ['Upload_slipgaji', 'payroll_p3k.nip', 'payroll_p3k.id'],
    ['Upload_slipgaji_pns', 'payroll_pns.nip', 'payroll_pns.id'],
    ['Upload_slipgaji_thl', 'payroll_thl.nip', 'payroll_thl.id'],
];
foreach ($slipSpecs as [$cls, $expectedCol3, $expectedDefaultCol]) {
    $qDb = new R2FakeQueryBuilder();
    $ctrl = (new ReflectionClass($cls))->newInstanceWithoutConstructor();
    $ctrl->input = new R2FakeInput();
    $pDb = new ReflectionProperty($cls, 'db_siap');
    $pDb->setAccessible(true);
    $pDb->setValue($ctrl, $qDb);

    $mQuery = new ReflectionMethod($cls, '_get_datatables_query_detail');
    $mQuery->setAccessible(true);

    // Hostile SQLi payload as order column & direction
    $ctrl->input->postMap = [
        'order' => [['column' => '(SELECT SLEEP(5))', 'dir' => 'desc; DROP TABLE users']],
    ];
    $mQuery->invoke($ctrl);
    $lastOrder = $qDb->orderBys[count($qDb->orderBys) - 1] ?? [];
    r2_assert(($lastOrder[0] ?? '') === $expectedDefaultCol, "F2 {$cls}: hostile order column falls back to default {$expectedDefaultCol}");
    r2_assert(stripos(json_encode($qDb->orderBys), 'SLEEP') === false, "F2 {$cls}: no SQLi payload in order_by");

    // Non-sortable column index 0 (No) falls back to default
    $qDb->reset();
    $ctrl->input->postMap = [
        'order' => [['column' => '0', 'dir' => 'asc']],
    ];
    $mQuery->invoke($ctrl);
    $lastOrder0 = $qDb->orderBys[count($qDb->orderBys) - 1] ?? [];
    r2_assert(($lastOrder0[0] ?? '') === $expectedDefaultCol, "F2 {$cls}: non-sortable col 0 falls back to default");

    // Valid visible column index 3 (NIP) sorts properly with ASC/DESC allowlist
    $qDb->reset();
    $ctrl->input->postMap = [
        'order' => [['column' => '3', 'dir' => 'asc']],
    ];
    $mQuery->invoke($ctrl);
    $lastOrder3 = $qDb->orderBys[count($qDb->orderBys) - 1] ?? [];
    r2_assert(($lastOrder3[0] ?? '') === $expectedCol3 && strtoupper($lastOrder3[1] ?? '') === 'ASC', "F2 {$cls}: visible column 3 maps to {$expectedCol3} ASC");
}

// --- F3 tests (jadwal.php XSS defense-in-depth even with unvalidated strings) ---
$renderJadwal = static function ($divVal, $pegVal) {
    $karyawan = [];
    $bulan = 12;
    $tahun = 2026;
    $page = 1;
    $limit = 10;
    $total_karyawan = 0;
    $selected_divisi = $divVal;
    $selected_pegawai = $pegVal;
    $CI = new stdClass();
    $security = new R2FakeSecurity();
    ob_start();
    // Scope $this->security if used in template via helper closure
    $renderer = function () use (&$karyawan, &$bulan, &$tahun, &$page, &$limit, &$total_karyawan, &$selected_divisi, &$selected_pegawai, $security) {
        $this->security = $security;
        include APPPATH . 'views/admin/jadwal.php';
    };
    $scope = new class { public $security; public $session; };
    $scope->security = $security;
    $scope->session = new R2FakeSession();
    $bound = $renderer->bindTo($scope, $scope);
    $bound();
    return ob_get_clean();
};

$xssPayload = "1);alert('XSS');//</script><script>alert(1)";
$htmlOut = $renderJadwal($xssPayload, "2);alert('XSS2')");
r2_assert(strpos($htmlOut, "alert('XSS')") === false && strpos($htmlOut, "alert('XSS2')") === false, 'F3: hostile strings never rendered into jadwal.php script');
r2_assert(strpos($htmlOut, 'initDivisi(null);') !== false && strpos($htmlOut, 'initPegawai(null, null);') !== false, 'F3: non-numeric values render as null');

$htmlOutValid = $renderJadwal(12, 34);
r2_assert(strpos($htmlOutValid, 'initDivisi(12);') !== false && strpos($htmlOutValid, 'initPegawai(12, 34);') !== false, 'F3: valid integer filter IDs still render properly');

echo "OK: {$pass} F1-F3 assertions passed\n";
if ($fail > 0) {
    fwrite(STDERR, "FAILED: {$fail} F1-F3 assertions\n");
    exit(1);
}
