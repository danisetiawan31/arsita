<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASEPATH', dirname(__DIR__, 2) . '/system/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');
define('VIEWPATH', APPPATH . 'views/');
define('FCPATH', dirname(__DIR__, 2) . '/');
define('ENVIRONMENT', 'testing');

function base_url($uri = '') { return 'http://localhost/' . ltrim((string) $uri, '/'); }
function site_url($uri = '') { return 'http://localhost/index.php/' . ltrim((string) $uri, '/'); }
function redirect($uri = '') { throw new RuntimeException('REDIRECT:' . $uri); }
function show_error($msg = '', $code = 500) { throw new RuntimeException('SHOW_ERROR:' . $code . ':' . $msg); }
function log_message($lvl, $msg) {}

if (!class_exists('CI_Controller', false)) {
    class CI_Controller
    {
        public $session;
        public $db;
        public $input;
        public $load;
        public $output;
        public $security;
        public $router;
        public $googleauthenticator;
        public $auth_throttle;
        public $employee_auth;
        public $jwt_lib;
        public $Karyawan_model;
        public $Auth_karyawan_model;
        public $um;
        public function __construct() {}
    }
}
if (!class_exists('CI_Model', false)) {
    class CI_Model
    {
        public function __construct() {}
    }
}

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

require_once APPPATH . 'libraries/GoogleAuthenticator.php';
require_once APPPATH . 'libraries/Auth_throttle.php';
require_once APPPATH . 'libraries/Slip_signature.php';
require_once APPPATH . 'controllers/admin/Login.php';
require_once APPPATH . 'controllers/admin/Mfa.php';
require_once APPPATH . 'controllers/api/Payroll.php';
require_once APPPATH . 'controllers/api/Attendance.php';
require_once APPPATH . 'controllers/admin/Master_Karyawan.php';
require_once APPPATH . 'models/Users_model.php';
require_once APPPATH . 'third_party/PhpSpreadsheet/vendor/autoload.php';

class R2F6Session
{
    public $store = [];
    public $flash = [];
    public function userdata($k = null) { return $k === null ? $this->store : ($this->store[$k] ?? null); }
    public function set_userdata($k, $v = null)
    {
        if (is_array($k)) {
            foreach ($k as $kk => $vv) $this->store[$kk] = $vv;
        } else {
            $this->store[$k] = $v;
        }
    }
    public function unset_userdata($k)
    {
        foreach ((array) $k as $kk) unset($this->store[$kk]);
    }
    public function flashdata($k) { return $this->flash[$k] ?? null; }
    public function set_flashdata($k, $v) { $this->flash[$k] = $v; }
    public function sess_regenerate($del = false) {}
}

class R2F6Input
{
    public $postMap = [];
    public $methodStr = 'POST';
    public $raw_input_stream = '';
    public function post($k = null, $xss = false) { return $k === null ? $this->postMap : ($this->postMap[$k] ?? null); }
    public function method($upper = false) { return $upper ? strtoupper($this->methodStr) : strtolower($this->methodStr); }
    public function ip_address() { return '198.51.100.10'; }
}

class R2F6Loader
{
    public $viewName;
    public $viewData;
    public function library($n) {}
    public function helper($n) {}
    public function database($n = '', $ret = false) { return null; }
    public function view($n, $d = null) { $this->viewName = $n; $this->viewData = $d; }
}

class R2F6AdminDb
{
    public $users = [];
    public $tables = ['pin_login_attempts' => [], 'pin_reset_attempts' => [], 'admin_login_attempts' => []];
    private $where = [];
    public function table_exists($t) { return isset($this->tables[$t]); }
    public function where($k, $v = null) { $this->where[$k] = $v; return $this; }
    public function from($t) { return $t; }
    public function insert($t, $row) { $this->tables[$t][] = $row; return true; }
    public function delete($t) { $this->where = []; return true; }
    public function get($t)
    {
        $w = $this->where;
        $this->where = [];
        $found = null;
        foreach ($this->users as $u) {
            $ok = true;
            foreach ($w as $k => $v) {
                $val = is_object($u) ? ($u->$k ?? null) : ($u[$k] ?? null);
                if ((string) $val !== (string) $v) { $ok = false; break; }
            }
            if ($ok) { $found = $u; break; }
        }
        return new class($found) {
            private $u;
            public function __construct($u) { $this->u = $u; }
            public function row() { return $this->u; }
            public function row_array() { return $this->u ? (array) $this->u : null; }
        };
    }
    public function get_where($t, $w)
    {
        foreach ($w as $k => $v) $this->where($k, $v);
        return $this->get($t);
    }
    public function count_all_results($t)
    {
        $w = $this->where;
        $this->where = [];
        if (isset($this->tables[$t])) {
            $c = 0;
            foreach ($this->tables[$t] as $r) {
                $ok = true;
                foreach ($w as $k => $v) {
                    if (substr($k, -3) === ' >=') {
                        if (($r[substr($k, 0, -3)] ?? '') < $v) { $ok = false; break; }
                    } else {
                        if ((string) ($r[$k] ?? '') !== (string) $v) { $ok = false; break; }
                    }
                }
                if ($ok) $c++;
            }
            return $c;
        }
        $c = 0;
        foreach ($this->users as $u) {
            $ok = true;
            foreach ($w as $k => $v) {
                if ((int) ($u->$k ?? 0) !== (int) $v) $ok = false;
            }
            if ($ok) $c++;
        }
        return $c;
    }
    public function update($t, $data)
    {
        $w = $this->where;
        $this->where = [];
        foreach ($this->users as $u) {
            if ((int) ($u->id ?? 0) === (int) ($w['id'] ?? 0)) {
                foreach ($data as $k => $v) {
                    if (is_object($u)) $u->$k = $v;
                }
                return true;
            }
        }
        return false;
    }
}

// =========================================================
// F6 TESTS: No MFA secret before activation code checked, no zero-admin bypass, missing columns fail-closed
// =========================================================
$ga = new GoogleAuthenticator();

// Case A: zero users have MFA enabled (post-reset state!), user WITHOUT enroll_token tries Login::proses() -> MUST REFUSE!
$unissuedAdminZeroCount = (object) [
    'id' => 10, 'username' => 'firstadmin', 'fullname' => 'First Admin',
    'password' => password_hash('pass-10', PASSWORD_BCRYPT), 'role' => 'admin',
    'mfa_enabled' => 0, 'mfa_secret' => null, 'token' => null,
    'last_otp_step' => null, 'mfa_enroll_token_hash' => null, 'mfa_enroll_expires_at' => null,
];
$f6Db = new R2F6AdminDb();
$f6Db->users = [$unissuedAdminZeroCount];

$loginCtrl = (new ReflectionClass('Login'))->newInstanceWithoutConstructor();
$loginCtrl->db = $f6Db;
$loginCtrl->session = new R2F6Session();
$loginCtrl->input = new R2F6Input();
$loginCtrl->input->postMap = ['username' => 'firstadmin', 'password' => 'pass-10'];
$loginCtrl->load = new R2F6Loader();
$loginCtrl->auth_throttle = new Auth_throttle();
$redir = '';
try { $loginCtrl->proses(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
r2_assert($redir === 'REDIRECT:admin/login' && !$loginCtrl->session->userdata('tmp_setup_mfa'),
    'F6: Login::proses refuses "nobody enrolled yet" web bypass when user has no activation code');

// Case B: user missing mfa_enroll_token_hash column -> MUST REFUSE (no fallback)!
$missingColsUser = (object) [
    'id' => 11, 'username' => 'nocols', 'fullname' => 'No Cols',
    'password' => password_hash('pass-11', PASSWORD_BCRYPT), 'role' => 'admin',
    'mfa_enabled' => 0, 'mfa_secret' => null,
];
$f6Db2 = new R2F6AdminDb();
$f6Db2->users = [$missingColsUser];
$mfaMissing = (new ReflectionClass('Mfa'))->newInstanceWithoutConstructor();
$mfaMissing->db = $f6Db2;
$mfaMissing->session = new R2F6Session();
$mfaMissing->session->set_userdata('tmp_setup_mfa', 11);
$mfaMissing->input = new R2F6Input();
$mfaMissing->load = new R2F6Loader();
$mfaMissing->googleauthenticator = $ga;
$mfaMissing->auth_throttle = new Auth_throttle();
$redir = '';
try { $mfaMissing->force_setup(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
r2_assert($redir === 'REDIRECT:admin/login' && $missingColsUser->mfa_secret === null,
    'F6: force_setup refuses when mfa_enroll_token_hash column is missing');

// Case C: user HAS a valid activation token, opens force_setup BEFORE entering code -> NO secret created, NO otpauth URL shown!
$rawCode = 'BOOT1234CODE5678';
$issuedUser = (object) [
    'id' => 12, 'username' => 'secadmin', 'fullname' => 'Sec Admin',
    'password' => password_hash('pass-12', PASSWORD_BCRYPT), 'role' => 'admin',
    'mfa_enabled' => 0, 'mfa_secret' => null, 'token' => null,
    'last_otp_step' => null,
    'mfa_enroll_token_hash' => hash('sha256', $rawCode),
    'mfa_enroll_expires_at' => date('Y-m-d H:i:s', time() + 3600),
];
$f6Db3 = new R2F6AdminDb();
$f6Db3->users = [$issuedUser];
$mfa = (new ReflectionClass('Mfa'))->newInstanceWithoutConstructor();
$mfa->db = $f6Db3;
$mfa->session = new R2F6Session();
$mfa->session->set_userdata('tmp_setup_mfa', 12);
$mfa->input = new R2F6Input();
$mfa->load = new R2F6Loader();
$mfa->googleauthenticator = $ga;
$mfa->auth_throttle = new Auth_throttle();

$mfa->force_setup();
r2_assert($issuedUser->mfa_secret === null, 'F6: force_setup does NOT persist mfa_secret before activation code is verified');
r2_assert(empty($mfa->load->viewData['qrCodeUrl']), 'F6: force_setup passes NO qrCodeUrl before activation code is verified');
r2_assert(($mfa->load->viewData['enrollVerified'] ?? true) === false, 'F6: view enters step-1 activation code mode');

// Check CLI bootstrap script exists and refuses wrong usage or non-cli cleanly
r2_assert(is_file(dirname(__DIR__, 2) . '/.agents/tools/mfa_bootstrap.php'), 'F6: CLI mfa_bootstrap.php script exists');

// Case D: verify wrong activation code fails & reveals nothing, then valid code creates fresh secret
if (method_exists($mfa, 'verify_enroll_token')) {
    $mfa->input->postMap = ['enroll_token' => 'WRONG-TOKEN'];
    $redir = '';
    try { $mfa->verify_enroll_token(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
    r2_assert($redir === 'REDIRECT:admin/mfa/force_setup' && $issuedUser->mfa_secret === null,
        'F6: wrong enroll_token keeps secret uncreated');

    $mfa->input->postMap = ['enroll_token' => $rawCode];
    $redir = '';
    try { $mfa->verify_enroll_token(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
    $mfa->force_setup();
    $shownUrl = (string) ($mfa->load->viewData['qrCodeUrl'] ?? '');
    r2_assert(strpos($shownUrl, 'otpauth://totp/') === 0, 'F6: QR secret shown ONLY after valid activation code verified');
    parse_str(parse_url($shownUrl, PHP_URL_QUERY) ?? '', $qrParams);
    $freshSecret = $qrParams['secret'] ?? '';
    r2_assert(strlen($freshSecret) >= 16, 'F6: fresh secret generated for this enrolment');

    $validOtp = $ga->getCode($freshSecret);
    $mfa->input->postMap = ['otp' => $validOtp];
    $redir = '';
    try { $mfa->verify_force_setup(); } catch (RuntimeException $e) { $redir = $e->getMessage(); }
    r2_assert($redir === 'REDIRECT:admin/dashboard' && (int) $issuedUser->mfa_enabled === 1 && $issuedUser->mfa_secret === $freshSecret && $issuedUser->mfa_enroll_token_hash === null,
        'F6: verify_force_setup completes activation with fresh secret and clears activation token');
} else {
    r2_assert(false, 'F6: Mfa::verify_enroll_token() method missing');
}

// =========================================================
// F7 TESTS: Shared formula-safe text writer keeps "=1+1" as TYPE_STRING while keeping numeric counts numeric
// =========================================================
r2_assert(is_file(APPPATH . 'libraries/Spreadsheet_safe.php'), 'F7: shared Spreadsheet_safe helper exists');
if (is_file(APPPATH . 'libraries/Spreadsheet_safe.php')) {
    require_once APPPATH . 'libraries/Spreadsheet_safe.php';
    $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $ws = $book->getActiveSheet();
    Spreadsheet_safe::text($ws, 'A1', '=1+1');
    Spreadsheet_safe::text($ws, 'B1', "+CMD|' /C calc'!A0");
    Spreadsheet_safe::textByColRow($ws, 3, 1, '-2+3');
    Spreadsheet_safe::textByColRow($ws, 4, 1, '@SUM(1,1)');
    Spreadsheet_safe::number($ws, 'E1', 42);

    $typeString = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
    $typeNum    = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC;
    r2_assert($ws->getCell('A1')->getDataType() === $typeString && $ws->getCell('A1')->getValue() === '=1+1', 'F7: =1+1 stored explicitly as TYPE_STRING');
    r2_assert($ws->getCell('B1')->getDataType() === $typeString, 'F7: leading + stored as TYPE_STRING');
    r2_assert($ws->getCell('C1')->getDataType() === $typeString, 'F7: leading - stored as TYPE_STRING');
    r2_assert($ws->getCell('D1')->getDataType() === $typeString, 'F7: leading @ stored as TYPE_STRING');
    r2_assert($ws->getCell('E1')->getDataType() === $typeNum && (int) $ws->getCell('E1')->getValue() === 42, 'F7: integer counts stay numeric');
    Spreadsheet_safe::textByColRow($ws, 6, 1, 9);
    r2_assert($ws->getCell('F1')->getDataType() === $typeNum, 'F7: an integer written through textByColRow stays numeric');

    foreach (['Cuti.php', 'Rekap.php', 'Rekap_bulanan.php'] as $expFile) {
        $src = file_get_contents(APPPATH . 'controllers/admin/' . $expFile);
        r2_assert(stripos($src, 'Spreadsheet_safe::') !== false && !preg_match('/\$sheet->setCellValue(ByColumnAndRow)?\(/', $src),
            "F7 {$expFile}: all exports route through Spreadsheet_safe without raw setCellValue()");
    }
}

// =========================================================
// F8 TESTS: Employee can edit nip/status_pegawai, but resets slip_verified=0; Payroll requires slip_verified=1
// =========================================================
putenv('SLIP_SECRET_KEY=round2-test-slip-secret-key-0123456789abcdef');
if (!defined('SLIP_SECRET_KEY')) {
    define('SLIP_SECRET_KEY', 'round2-test-slip-secret-key-0123456789abcdef');
}

class R2F8Output
{
    public $statusCode = 200;
    public $body = '';
    public function set_content_type($t, $c = '') { return $this; }
    public function set_header($h) { return $this; }
    public function set_status_header($code) { $this->statusCode = (int) $code; return $this; }
    public function set_output($body) { $this->body = (string) $body; return $this; }
}

class R2F8SiapDb
{
    public $hasSlipVerified = true;
    public $row = [
        'karyawanid' => 9, 'nip' => '111', 'status_pegawai' => 'BLU', 'jenispegawai' => 'BLU',
        'st_aktif' => '1', 'slip_verified' => 0, 'slip_verified_at' => null, 'slip_verified_by' => null,
    ];
    public $lastUpdate = null;
    public function field_exists($col, $table) { return $this->hasSlipVerified && $col === 'slip_verified'; }
    public function select($cols) { return $this; }
    public function where($k, $v = null) { return $this; }
    public function get_where($t, $w, $lim = null)
    {
        $r = $this->row;
        return new class($r) {
            private $r;
            public function __construct($r) { $this->r = $r; }
            public function row_array() { return $this->r; }
            public function row() { return (object) $this->r; }
        };
    }
    public function count_all_results($t) { return 0; }
    public function update($t, $data)
    {
        $this->lastUpdate = $data;
        foreach ($data as $k => $v) $this->row[$k] = $v;
        return true;
    }
}

$payDbSiap = new R2F8SiapDb();
$payDbSiap->row['pin'] = password_hash('123456', PASSWORD_BCRYPT, ['cost' => 4]);
$payroll = (new ReflectionClass('Payroll'))->newInstanceWithoutConstructor();
$payroll->input = new R2F6Input();
$payroll->input->raw_input_stream = json_encode(['periode' => '2026-12', 'pin' => '123456']);
$payroll->auth_throttle = new class { // the PIN limit itself is tested in slip_pin.test.php
    public function begin_slip_attempt($db, $id) { return ['available' => true, 'allowed' => true]; }
    public function release_slip_attempt($db, array $attempt) {}
};
$payroll->db = null;
$payroll->output = new R2F8Output();
$payroll->load = new class($payDbSiap) {
    private $s;
    public function __construct($s) { $this->s = $s; }
    public function library($n) {}
    public function helper($n) {}
    public function database($n = '', $ret = false) { return $ret ? $this->s : null; }
};
$payroll->employee_auth = new class {
    public function authenticate($c, $db) { return ['ok' => true, 'user' => ['karyawan_id' => 9]]; }
};

// Unverified slip -> 403
$payroll->slip_ticket();
r2_assert($payroll->output->statusCode === 403, 'F8: Payroll::slip_ticket refuses unverified NIP/status_pegawai (slip_verified=0)');

// Missing schema column -> 503 fail closed
$payDbSiap->hasSlipVerified = false;
$payroll->output = new R2F8Output();
$payroll->slip_ticket();
r2_assert($payroll->output->statusCode === 503, 'F8: Payroll::slip_ticket fails closed (503) when slip_verified schema missing');

// Verified -> 200 ticket URL
$payDbSiap->hasSlipVerified = true;
$payDbSiap->row['slip_verified'] = 1;
$payroll->output = new R2F8Output();
$payroll->slip_ticket();
$payRes = json_decode($payroll->output->body, true);
r2_assert($payroll->output->statusCode === 200 && ($payRes['status'] ?? false) === true && !empty($payRes['url']),
    'F8: Payroll::slip_ticket succeeds when slip_verified=1');

// Use real Attendance::update_profile directly via employee_auth + output mocks
$attDb = new R2F8SiapDb();
$attDb->row = [
    'karyawanid' => 9, 'nama' => 'Budi', 'nama_asli' => 'Budi', 'email' => '', 'telpon' => '',
    'jabatan' => 'Staff', 'nip' => '111', 'tgllahir' => null, 'jeniskelamin' => 'L',
    'status_pegawai' => 'BLU', 'divisiid' => null, 'tipe_pegawai_id' => null, 'user_photo' => null,
    'nomor_sip' => null, 'sip_berlaku_sampai' => null, 'nik' => null,
    'slip_verified' => 1, 'slip_verified_at' => '2026-12-01 00:00:00', 'slip_verified_by' => 1,
];
$att = (new ReflectionClass('Attendance'))->newInstanceWithoutConstructor();
$att->input = new R2F6Input();
$att->input->raw_input_stream = json_encode(['nama' => 'Budi', 'nip' => 'TARGET_UNASSIGNED_NIP']);
$att->session = new R2F6Session();
$att->output = new R2F8Output();
$att->employee_auth = new class {
    public function authenticate($c, $db) { return ['ok' => true, 'user' => ['karyawan_id' => 9]]; }
};
$att->db = $f6Db3;
$attDbProp = new ReflectionProperty('Attendance', 'db_siap');
$attDbProp->setAccessible(true);
$attDbProp->setValue($att, $attDb);
$att->Karyawan_model = new class { public function get_tipe_pegawai_by_id($id) { return null; } };
$att->jwt_lib = new class { public function encode($p) { return 'tok'; } };

ob_start();
$att->update_profile();
$attOut = json_decode(ob_get_clean(), true);
r2_assert(($attOut['status'] ?? false) === true && ($attDb->lastUpdate['nip'] ?? '') === 'TARGET_UNASSIGNED_NIP',
    'F8: update_profile keeps nip employee-editable per user decision');
r2_assert(array_key_exists('slip_verified', (array) $attDb->lastUpdate) && (int) $attDb->lastUpdate['slip_verified'] === 0,
    'F8: changing nip resets slip_verified=0 until admin re-verifies');

// M3 TESTS: Master_Karyawan::edit must NOT set slip_verified=1 unless nip or status_pegawai changes in that save
require_once APPPATH . 'controllers/admin/Master_Karyawan.php';
$mkDbSiap = new R2F8SiapDb();
$mkDbSiap->row = [
    'karyawanid' => 9, 'nip' => 'TARGET_UNASSIGNED_NIP', 'nama' => 'Budi', 'nama_asli' => 'Budi',
    'status_pegawai' => 'BLU', 'tipe_pegawai_id' => 3, 'st_aktif' => 1, 'slip_verified' => 0,
];
require_once APPPATH . 'models/master/Master_karyawan_model.php'; // for the status list; the model object is faked below
$mkCtrl = (new ReflectionClass('Master_Karyawan'))->newInstanceWithoutConstructor();
$mkCtrl->session = new R2F6Session();
$mkCtrl->session->set_userdata('admin_id', 77);
$mkCtrl->input = new R2F6Input();
$mkSiapProp = new ReflectionProperty('Master_Karyawan', 'db_siap'); $mkSiapProp->setAccessible(true); $mkSiapProp->setValue($mkCtrl, $mkDbSiap);
$mkModelState = (object) ['row' => (object) $mkDbSiap->row, 'lastUpdate' => null];
$mkCtrl->Karyawan_model = new class($mkModelState) {
    private $st;
    public function __construct($st) { $this->st = $st; }
    public function get_by_id($id) { return $this->st->row; }
    public function normalisasi_tipe_pegawai($v) { return $v; }
    public function tipe_pegawai_exists($id) { return true; }
    public function update($id, $data) { $this->st->lastUpdate = $data; return true; }
};

// Admin edits unrelated field ('nama') while employee is slip_verified=0 -> MUST NOT set slip_verified=1!
$mkCtrl->input->postMap = ['nama' => 'Budi Santoso', 'nip' => 'TARGET_UNASSIGNED_NIP', 'status_pegawai' => 'BLU', 'st_aktif' => '1'];
try { $mkCtrl->edit(9); } catch (RuntimeException $e) {}
r2_assert(is_array($mkModelState->lastUpdate) && !array_key_exists('slip_verified', $mkModelState->lastUpdate),
    'M3: Master_Karyawan::edit leaves slip_verified untouched when only unrelated fields change');

// Admin edits nip (or status_pegawai) -> sets slip_verified=1
$mkModelState->lastUpdate = null;
$mkCtrl->input->postMap = ['nama' => 'Budi Santoso', 'nip' => '199988887777666655', 'status_pegawai' => 'BLU', 'st_aktif' => '1'];
try { $mkCtrl->edit(9); } catch (RuntimeException $e) {}
r2_assert(is_array($mkModelState->lastUpdate) && (int) ($mkModelState->lastUpdate['slip_verified'] ?? 0) === 1
    && (int) ($mkModelState->lastUpdate['slip_verified_by'] ?? 0) === 77,
    'M3: Master_Karyawan::edit sets slip_verified=1 when admin changes nip or status_pegawai');

// =========================================================
// F9 TESTS: Users_model::update_user clears users.token on role or password change, keeps on name/username edit
// =========================================================
class R2F9UsersDb
{
    public $existing;
    public $lastUpdate;
    public function get_where($t, $w)
    {
        $row = ($t === 'users') ? $this->existing : ['nama' => 'Admin Updated'];
        return new class($row) {
            private $r;
            public function __construct($r) { $this->r = $r; }
            public function row_array() { return $this->r; }
        };
    }
    public function where($k, $v) { return $this; }
    public function update($t, $data)
    {
        $this->lastUpdate = $data;
        foreach ($data as $k => $v) $this->existing[$k] = $v;
        return true;
    }
}

$uDb = new R2F9UsersDb();
$uDb->existing = [
    'id' => 5, 'karyawan_id' => 10, 'username' => 'adm', 'fullname' => 'Old Name',
    'role' => 'admin', 'token' => 'active-session-token-xyz',
];
$um = (new ReflectionClass('Users_model'))->newInstanceWithoutConstructor();
$pSiap = new ReflectionProperty('Users_model', 'db_siap'); $pSiap->setAccessible(true); $pSiap->setValue($um, $uDb);
$pAbs  = new ReflectionProperty('Users_model', 'db_absen'); $pAbs->setAccessible(true); $pAbs->setValue($um, $uDb);

// Edit only username/fullname with SAME role and NO password -> keeps token!
$um->update_user(5, ['karyawan_id' => 10, 'username' => 'adm_new', 'role' => 'admin', 'password' => '']);
r2_assert(!array_key_exists('token', $uDb->lastUpdate) && $uDb->existing['token'] === 'active-session-token-xyz',
    'F9: editing only name/username preserves active admin session token');

// Demote role ('admin' -> 'user') -> MUST clear token!
$um->update_user(5, ['karyawan_id' => 10, 'username' => 'adm_new', 'role' => 'user', 'password' => '']);
r2_assert(array_key_exists('token', $uDb->lastUpdate) && $uDb->lastUpdate['token'] === null,
    'F9: role change clears users.token immediately');

// Change password -> MUST clear token!
$uDb->existing['token'] = 'another-active-token';
$um->update_user(5, ['karyawan_id' => 10, 'username' => 'adm_new', 'role' => 'user', 'password' => 'new-strong-password']);
r2_assert(array_key_exists('token', $uDb->lastUpdate) && $uDb->lastUpdate['token'] === null,
    'F9: password change clears users.token immediately');

echo "OK: {$pass} F6-F9 assertions passed\n";
if ($fail > 0) {
    fwrite(STDERR, "FAILED: {$fail} F6-F9 assertions\n");
    exit(1);
}
