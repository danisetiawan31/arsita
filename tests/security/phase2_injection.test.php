<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Standalone offline tests for Phase 2 injection and sensitive-field exposure fixes.
// Uses in-memory fakes; no database, network, or real config secrets.

define('BASEPATH', __DIR__);
define('FCPATH', dirname(__DIR__, 2) . '/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');

$p2_assertions = 0;
function p2_check($condition, $message)
{
    global $p2_assertions;
    $p2_assertions++;
    if (!$condition) {
        throw new Exception('FAIL: ' . $message);
    }
}

function html_escape($var, $double_encode = TRUE)
{
    if (empty($var) && $var !== '0' && $var !== 0) {
        return $var;
    }
    if (is_array($var)) {
        foreach (array_keys($var) as $key) {
            $var[$key] = html_escape($var[$key], $double_encode);
        }
        return $var;
    }
    return htmlspecialchars((string) $var, ENT_QUOTES, 'UTF-8', $double_encode);
}

function base_url($path = '')
{
    return 'http://localhost/' . ltrim((string) $path, '/');
}

function site_url($path = '')
{
    return 'http://localhost/index.php/' . ltrim((string) $path, '/');
}

function log_message($level, $msg)
{
}

if (!function_exists('cal_days_in_month')) {
    defined('CAL_GREGORIAN') OR define('CAL_GREGORIAN', 0);
    function cal_days_in_month($calendar, $month, $year)
    {
        return (int) date('t', mktime(0, 0, 0, (int) $month, 1, (int) $year));
    }
}

class CI_Controller
{
    public $load;
    public $session;
    public $input;
    public $output;
    public $db;
    public $db_siap;
    public $jwt_lib;
    public $Karyawan_model;
    public $Jadwal_model;
    public function __construct()
    {
    }
}

class CI_Model
{
    public $load;
    public function __construct()
    {
    }
}

class P2Session
{
    public $values = [];
    public $flash = [];
    public function userdata($k)
    {
        return array_key_exists($k, $this->values) ? $this->values[$k] : null;
    }
    public function flashdata($k)
    {
        return array_key_exists($k, $this->flash) ? $this->flash[$k] : null;
    }
    public function set_userdata($k, $v = null)
    {
    }
}

class P2Input
{
    public $headers = [];
    public $raw_input_stream = '';
    public function get_request_header($name, $xss = false)
    {
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return $v;
            }
        }
        return null;
    }
    public function ip_address()
    {
        return '127.0.0.1';
    }
    public function user_agent()
    {
        return 'TestAgent';
    }
}

class P2Result
{
    private $rows;
    public function __construct(array $rows = [])
    {
        $this->rows = $rows;
    }
    public function num_rows()
    {
        return count($this->rows);
    }
    public function row()
    {
        return isset($this->rows[0]) ? (object) $this->rows[0] : null;
    }
    public function result()
    {
        return array_map(function ($r) {
            return (object) $r;
        }, $this->rows);
    }
}

class P2DB
{
    public $selects = [];
    public $inserts = [];
    public function field_exists($field, $table) { return true; }
    public function select($cols, $escape = null)
    {
        $this->selects[] = $cols;
        return $this;
    }
    public function from($table)
    {
        return $this;
    }
    public function join($table, $cond, $type = '')
    {
        return $this;
    }
    public function group_start()
    {
        return $this;
    }
    public function group_end()
    {
        return $this;
    }
    public function where($k, $v = null, $escape = null)
    {
        return $this;
    }
    public function where_in($k, $vals)
    {
        return $this;
    }
    public function or_where($k, $v = null, $escape = null)
    {
        return $this;
    }
    public function like($k, $v)
    {
        return $this;
    }
    public function limit($l, $s = 0)
    {
        return $this;
    }
    public function get($table = '')
    {
        return new P2Result([]);
    }
    public function get_where($table, $where = [], $limit = null)
    {
        return new P2Result([]);
    }
    public function order_by($col, $dir = 'asc')
    {
        return $this;
    }
    public function insert($table, array $data)
    {
        $this->inserts[] = [$table, $data];
        return true;
    }
}

class P2Loader
{
    public function database($group = '', $return = false)
    {
        return new P2DB();
    }
}

class P2Jwt
{
    public $payloads = [];
    public function decode($t)
    {
        return isset($this->payloads[$t]) ? $this->payloads[$t] : false;
    }
}

class P2JadwalModel
{
    public function get_jadwal_harian($id, $tgl)
    {
        return null;
    }
}

$root = dirname(__DIR__, 2);

// ---------------------------------------------------------------------------
// 1. S05: dompdf isRemoteEnabled disabled & PDF templates escape DB text
// ---------------------------------------------------------------------------
$dompdfTargets = [
    'client_web/api/download-slip/index.php',
    'client_web/api/download-slip-pns/index.php',
    'client_web/api/download-slip-thl/index.php',
    'application/controllers/admin/Slipgaji.php',
    'application/controllers/admin/Slipgaji_pns.php',
    'application/controllers/admin/Slipgaji_thl.php',
    'application/controllers/admin/Upload_slipgaji.php',
    'application/controllers/admin/Upload_slipgaji_pns.php',
    'application/controllers/admin/Upload_slipgaji_thl.php',
    'application/views/admin/upload_slipgaji/pdf.php',
    'application/views/admin/upload_slipgaji_pns/pdf_pns.php',
    'application/views/admin/upload_slipgaji_thl/pdf_thl.php',
];

foreach ($dompdfTargets as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    p2_check(strpos($src, "'isRemoteEnabled', true") === false && strpos($src, '"isRemoteEnabled", true') === false,
        "S05: {$rel} does not enable dompdf remote loading");
    p2_check(strpos($src, "'isRemoteEnabled', false") !== false,
        "S05: {$rel} explicitly disables dompdf remote loading");
}

// Verify HTML output of PDF templates escapes <b>x</b> literally
$slip = (object) [
    'nama_asli' => '<b>x</b><script>alert(1)</script>',
    'jabatan' => '<i>Dokter</i>',
    'jabat' => '<i>Dokter</i>',
    'nip' => '19900101',
    'golongan' => 'III/a',
    'tgl_perhitungan' => '2026-08-01',
    'bulan' => 8,
    'tahun' => 2026,
    'gapok_p3k' => 1000000,
    'uang_makan' => 0,
    'tunjangan_bpjs_kesehatan' => 0,
    'tunjangan_bpjs_tk' => 0,
    'tunjangan_beras' => 0,
    'insentif' => 0,
    'bruto' => 1000000,
    'pembayaran_bpjs_kesehatan' => 0,
    'pembayaran_bpjs_tk' => 0,
    'pajak' => 0,
    'dplk_bri' => 0,
    'sewa_lahan_asset' => 0,
    'pajak_insertif' => 0,
];
foreach ([
    'application/views/admin/upload_slipgaji/pdf.php',
    'application/views/admin/upload_slipgaji_thl/pdf_thl.php',
] as $pdfTpl) {
    $src = file_get_contents($root . '/' . $pdfTpl);
    // Extract HTML section before Dompdf instantiation
    $cut = strpos($src, '$html = ob_get_clean();');
    p2_check($cut !== false, "S05: {$pdfTpl} has output buffer split");
    $snippet = preg_replace('/^\s*use\s+Dompdf\\\\[^;]+;\s*$/m', '', substr($src, 0, $cut));
    $snippet = preg_replace('/<\?php\s*$/', '', $snippet);
    $runner = "<?php\n"
        . "define('BASEPATH', " . var_export($root, true) . ");\n"
        . "define('FCPATH', " . var_export($root . '/', true) . ");\n"
        . "\$slip = json_decode(" . var_export(json_encode($slip), true) . ");\n"
        . "ob_start();\n"
        . "?>\n"
        . $snippet
        . "\n<?php echo ob_get_clean();\n";
    $proc = proc_open('php', [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fwrite($pipes[0], $runner);
    fclose($pipes[0]);
    $rendered = stream_get_contents($pipes[1]);
    $errOut = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);
    p2_check($exitCode === 0 && $errOut === '', "S05: {$pdfTpl} rendered cleanly: {$errOut}");
    p2_check(strpos($rendered, 'data:image/png;base64,') !== false, "S05: {$pdfTpl} embeds logo as data URI");
    p2_check(strpos($rendered, '&lt;b&gt;x&lt;/b&gt;') !== false, "S05: {$pdfTpl} escapes nama_asli literally");
    p2_check(strpos($rendered, '<b>x</b>') === false && strpos($rendered, '<script>') === false,
        "S05: {$pdfTpl} does not render unescaped HTML tags");
    p2_check(strpos($rendered, '&lt;i&gt;Dokter&lt;/i&gt;') !== false, "S05: {$pdfTpl} escapes jabatan literally");
}

// ---------------------------------------------------------------------------
// 2. S06: Admin views escape DB values & JS JSON flags + input validation
// ---------------------------------------------------------------------------
// Test jadwal_table.php
$ctrlJadwal = new CI_Controller();
$ctrlJadwal->Jadwal_model = new P2JadwalModel();
$renderJadwal = function () use ($root, $ctrlJadwal) {
    $bulan = 8;
    $tahun = 2026;
    $page = 1;
    $limit = 10;
    $total_karyawan = 1;
    $karyawan = [
        (object) [
            'karyawanid' => 1,
            'nama_asli' => '<img src=x onerror=alert(1)>',
            'cuti' => [
                (object) [
                    'tgl_mulai' => '2026-08-05',
                    'tgl_selesai' => '2026-08-05',
                    'tipe_cuti' => 'Sakit" onmouseover="alert(1)',
                    'alasan' => '<script>xss()</script>',
                ],
            ],
        ],
    ];
    ob_start();
    $thisObj = $ctrlJadwal;
    // jadwal_table.php calls $this->Jadwal_model->get_jadwal_harian(...)
    $fn = Closure::bind(function () use ($root, $bulan, $tahun, $page, $limit, $total_karyawan, $karyawan) {
        include $root . '/application/views/admin/jadwal_table.php';
    }, $thisObj);
    $fn();
    return ob_get_clean();
};
$jadwalHtml = $renderJadwal();
p2_check(strpos($jadwalHtml, '<img src=x') === false && strpos($jadwalHtml, '&lt;img src=x') !== false,
    'S06: jadwal_table.php escapes nama_asli');
p2_check(strpos($jadwalHtml, '<script>xss()</script>') === false && strpos($jadwalHtml, 'onmouseover="alert') === false,
    'S06: jadwal_table.php escapes tipe_cuti and alasan in title attribute');

// Test Jadwal_override.php escaping
$jadwalOverrideSrc = file_get_contents($root . '/application/views/admin/Jadwal_override.php');
p2_check(strpos($jadwalOverrideSrc, 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT') !== false,
    'S06: Jadwal_override.php uses JSON_HEX_* flags');
p2_check(strpos($jadwalOverrideSrc, '${p.nama_asli}') === false && strpos($jadwalOverrideSrc, '${d.namadiv}') === false,
    'S06: Jadwal_override.php builds <option> via .text() instead of template HTML');

// Test fake_gps_logs.php & users/index.php escaping
$fakeGpsSrc = file_get_contents($root . '/application/views/admin/fake_gps_logs.php');
p2_check(strpos($fakeGpsSrc, 'html_escape($b->device_id)') !== false
    && strpos($fakeGpsSrc, 'html_escape($b->reason)') !== false
    && strpos($fakeGpsSrc, 'html_escape($blacklist_map') !== false,
    'S06: fake_gps_logs.php escapes blacklist columns');

$usersViewSrc = file_get_contents($root . '/application/views/admin/users/index.php');
p2_check(strpos($usersViewSrc, 'data-username="<?= htmlspecialchars((string) $u[\'username\'], ENT_QUOTES, \'UTF-8\') ?>"') !== false
    && strpos($usersViewSrc, 'data-fullname="<?= htmlspecialchars((string) $u[\'fullname\'], ENT_QUOTES, \'UTF-8\') ?>"') !== false,
    'S06: users/index.php escapes data attributes');

// Test Auth::login_pin rejects malicious device_id before DB lookup
require_once $root . '/application/controllers/api/Auth.php';
$refAuth = new ReflectionClass('Auth');
$auth = $refAuth->newInstanceWithoutConstructor();
$auth->input = new P2Input();
$auth->input->raw_input_stream = json_encode(['pin' => '123456', 'device_id' => '<script>alert(1)</script>']);
// Mock php://input via checking source or testing Attendance::cuti_submit via reflection?
// Auth::login_pin reads php://input directly, so assert regex validation in Auth.php source
$authSrc = file_get_contents($root . '/application/controllers/api/Auth.php');
p2_check(strpos($authSrc, '/^[A-Za-z0-9._:-]{1,100}$/D') !== false,
    'S06: Auth::login_pin validates device_id format and length');

// Test Attendance::cuti_submit input validation
$attSrc = file_get_contents($root . '/application/controllers/api/Attendance.php');
p2_check(strpos($attSrc, "['Tahunan', 'Melahirkan', 'Sakit', 'Izin', 'Haji', 'Umroh', 'Dinas Luar']") !== false,
    'S06: Attendance::cuti_submit restricts tipe_cuti to fixed allowlist');
p2_check(strpos($attSrc, 'checkdate(') !== false && strpos($attSrc, '> 500') !== false,
    'S06: Attendance::cuti_submit enforces strict YYYY-MM-DD dates and reason length limit');

// ---------------------------------------------------------------------------
// 3. S07: master/Karyawan_model omits mpin, pin, pin_sha256, token
// ---------------------------------------------------------------------------
require_once $root . '/application/models/master/Master_karyawan_model.php';
$refKm = new ReflectionClass('Master_karyawan_model');
$km = $refKm->newInstanceWithoutConstructor();
$kmDb = new P2DB();
$kmProp = $refKm->getProperty('db_siap');
$kmProp->setAccessible(true);
$kmProp->setValue($km, $kmDb);

$km->get_karyawan();
$km->get_karyawan_nonaktif();
$km->get_by_id(1);
p2_check(count($kmDb->selects) === 3, 'S07: all 3 Karyawan_model query methods issue explicit select()');
foreach ($kmDb->selects as $idx => $sel) {
    p2_check(strpos($sel, '*') === false, "S07: select #{$idx} has no wildcard *");
    $projected = preg_replace('/CASE\s+WHEN\s+.*?\s+END\s+AS\s+has_pin/i', 'has_pin', $sel);
    p2_check(!preg_match('/\b(mpin|pin|pin_sha256|token)\b/i', $projected),
        "S07: select #{$idx} does not project mpin, pin, pin_sha256, or token");
}

$masterViewSrc = file_get_contents($root . '/application/views/admin/master/karyawan/index.php');
p2_check(strpos($masterViewSrc, 'substr($mpin') === false && strpos($masterViewSrc, 'data.mpin') === false,
    'S07: master/karyawan/index.php does not render mpin substrings');

echo "OK: {$p2_assertions} Phase 2 security assertions; no network or real database.\n";
