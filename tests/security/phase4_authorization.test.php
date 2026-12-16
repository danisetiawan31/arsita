<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Standalone offline tests for Phase 4 authorization, S12 verification UI,
// S13 POST-only mutations / CSRF / field whitelisting, and S15 nonce race transaction.

define('BASEPATH', __DIR__);
define('FCPATH', dirname(__DIR__, 2) . '/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');

$p4_assertions = 0;
function p4_check($condition, $message)
{
    global $p4_assertions;
    $p4_assertions++;
    if (!$condition) {
        throw new Exception('FAIL: ' . $message);
    }
}

class P4HttpError extends RuntimeException
{
    public $status;
    public function __construct($msg, $status)
    {
        parent::__construct($msg);
        $this->status = $status;
    }
}

function show_error($msg, $status = 500)
{
    throw new P4HttpError((string) $msg, (int) $status);
}

function redirect($uri = '') {}
function log_message($level, $msg) {}

if (!class_exists('CI_Model', false)) {
    class CI_Model { public function __construct() {} }
}
if (!class_exists('CI_Controller', false)) {
    class CI_Controller
    {
        public $input;
        public $session;
        public $load;
        public $um;
        public $jadwal;
        public $Device_model;
        public $Karyawan_model;
        public $Jadwal_model;
        public $db;
        public function __construct() {}
    }
}

// ---------------------------------------------------------------------------
// 1. S12: Name mismatch detection & UI surface
// ---------------------------------------------------------------------------
require_once APPPATH . 'models/Simrs_account_verification_model.php';

p4_check(Simrs_account_verification_model::names_mismatch('dr. Budi Santoso', 'dr. Budi Santoso, Sp.PD') === false,
    'S12: Matching doctor name with medical titles does not falsely flag mismatch');
p4_check(Simrs_account_verification_model::names_mismatch('Budi Santoso', 'dr. Andi Wijaya') === true,
    'S12: Distinct ARSITA and SIMRS names trigger mismatch flag');
p4_check(Simrs_account_verification_model::names_mismatch('Siti Aminah', '') === false,
    'S12: Empty SIMRS candidate name returns false (no crash)');

$verifViewSrc = file_get_contents(FCPATH . 'application/views/admin/simrs_account_verification.php');
p4_check(strpos($verifViewSrc, 'candidate_nama') !== false && strpos($verifViewSrc, 'name_mismatch') !== false,
    'S12: simrs_account_verification view displays candidate_nama and highlights name_mismatch');

// ---------------------------------------------------------------------------
// 2. S13: config CSRF enabled, field whitelists, POST-only deletes
// ---------------------------------------------------------------------------
$config = [];
include APPPATH . 'config/config.php';
p4_check(($config['csrf_protection'] ?? false) === true, 'S13: config.php enables csrf_protection');
p4_check(is_array($config['csrf_exclude_uris'] ?? null) && in_array('api/.*', $config['csrf_exclude_uris'], true),
    'S13: config.php excludes stateless api/.* from CSRF form tokens');

// Users_model::update_user field whitelist
require_once APPPATH . 'models/Users_model.php';

class P4UsersDb
{
    public $updated = null;
    public function get_where($t, $w)
    {
        if ($t === 'users') {
            return new class {
                public function row_array() { return ['id' => 9, 'role' => 'user']; }
            };
        }
        return new class {
            public function row_array() { return ['karyawanid' => 5, 'nama' => 'Operator Test']; }
        };
    }
    public function where($k, $v) { return $this; }
    public function update($t, $data) { $this->updated = $data; return true; }
}

$umRef = new ReflectionClass('Users_model');
$um = $umRef->newInstanceWithoutConstructor();
$uDb = new P4UsersDb();
$refSiap = new ReflectionProperty('Users_model', 'db_siap');
$refSiap->setAccessible(true);
$refSiap->setValue($um, $uDb);
$refAbsen = new ReflectionProperty('Users_model', 'db_absen');
$refAbsen->setAccessible(true);
$refAbsen->setValue($um, $uDb);

$um->update_user(9, [
    'karyawan_id' => 5,
    'username'    => 'op_new',
    'role'        => 'user',
    'mfa_enabled' => 0,
    'mfa_secret'  => 'ATTACKER',
    'token'       => 'forged-token',
    'last_otp_step' => 1,
]);
p4_check($uDb->updated !== null
    && array_keys($uDb->updated) === ['karyawan_id', 'username', 'fullname', 'role']
    && !array_key_exists('mfa_enabled', $uDb->updated)
    && !array_key_exists('mfa_secret', $uDb->updated)
    && !array_key_exists('token', $uDb->updated),
    'S13: Users_model::update_user ignores unwhitelisted columns');

// Master_Karyawan whitelist_karyawan_post
require_once APPPATH . 'controllers/admin/Master_Karyawan.php';
$mkRef = new ReflectionClass('Master_Karyawan');
$mk = $mkRef->newInstanceWithoutConstructor();
$wlMethod = new ReflectionMethod('Master_Karyawan', 'whitelist_karyawan_post');
$wlMethod->setAccessible(true);
$filteredMk = $wlMethod->invoke($mk, [
    'nama'             => 'Pegawai Test',
    'nip'              => '1999',
    'karyawanid'       => 999,
    'PEGAWAI_ID_SIMRS' => 1,
    'ST_AKSES_SIMRS'   => 1,
    'pin'              => 'attacker-hash',
    'pin_hmac'         => 'attacker-hmac',
    'token'            => 'attacker-tok',
]);
p4_check($filteredMk === ['nama' => 'Pegawai Test', 'nip' => '1999'],
    'S13: Master_Karyawan whitelist strips sensitive/SIMRS/identity columns');

// Test GET requests return 405 on state-changing admin methods
class P4Input
{
    public $meth = 'GET';
    public function method($upper = false) { return $upper ? strtoupper($this->meth) : strtolower($this->meth); }
}

foreach ([
    ['Users.php', 'Users', 'delete', [1]],
    ['Device.php', 'Device', 'reset', [1]],
    ['Fake_gps_logs.php', 'Fake_gps_logs', 'unblock', [1]],
    ['Jadwal.php', 'Jadwal', 'delete', []],
    ['Jadwal_override.php', 'Jadwal_override', 'delete', [1]],
    ['Master_Karyawan.php', 'Master_Karyawan', 'hapus', [1]],
    ['Master_Karyawan.php', 'Master_Karyawan', 'delete_permanent', [1]],
    ['Upload_slipgaji.php', 'Upload_slipgaji', 'delete', [1]],
    ['Upload_slipgaji_pns.php', 'Upload_slipgaji_pns', 'delete', [1]],
    ['Upload_slipgaji_thl.php', 'Upload_slipgaji_thl', 'delete', [1]],
] as $spec) {
    list($file, $cls, $fn, $args) = $spec;
    require_once APPPATH . 'controllers/admin/' . $file;
    $ref = new ReflectionClass($cls);
    $inst = $ref->newInstanceWithoutConstructor();
    $inst->input = new P4Input();
    $status = 0;
    try {
        call_user_func_array([$inst, $fn], $args);
    } catch (P4HttpError $e) {
        $status = $e->status;
    }
    p4_check($status === 405, "S13: {$cls}::{$fn} refuses GET with HTTP 405");
}

// Verify active admin views with method="post" or AJAX include CSRF token calls
$adminViews = [
    'application/views/admin/login_view.php',
    'application/views/admin/mfa_login_view.php',
    'application/views/admin/mfa_force_setup_view.php',
    'application/views/admin/live_qr_kiosk_login_view.php',
    'application/views/admin/device_table.php',
    'application/views/admin/Jadwal_override.php',
    'application/views/admin/users/index.php',
    'application/views/admin/master/karyawan/index.php',
    'application/views/admin/upload_slipgaji/index.php',
    'application/views/admin/upload_slipgaji/detail.php',
    'application/views/admin/upload_slipgaji_pns/index.php',
    'application/views/admin/upload_slipgaji_pns/detail.php',
    'application/views/admin/upload_slipgaji_thl/index.php',
    'application/views/admin/upload_slipgaji_thl/detail.php',
    'application/views/admin/fake_gps_logs.php',
    'application/views/admin/jadwal.php',
    'application/views/admin/permohonan_cuti.php',
    'application/views/admin/presensi_manual.php',
    'application/views/admin/simrs_access.php',
    'application/views/admin/simrs_account_verification.php',
];
foreach ($adminViews as $rel) {
    $viewSrc = file_get_contents(FCPATH . $rel);
    p4_check(strpos($viewSrc, 'get_csrf_token_name') !== false && strpos($viewSrc, 'get_csrf_hash') !== false,
        "S13: {$rel} injects CI CSRF token");
}

// ---------------------------------------------------------------------------
// 3. S15: Attendance_model::insert_qr_attendance_with_nonce claims nonce first
// ---------------------------------------------------------------------------
require_once APPPATH . 'models/Attendance_model.php';

class P4AttDb
{
    public $events = [];
    public $nonceMarked = false;
    public $nonceAvailable = true;
    public $attendanceInserted = false;
    public $rolledBack = false;
    public $committed = false;
    private $lastAffected = 0;

    public function trans_begin() { $this->events[] = 'trans_begin'; return true; }
    public function trans_status() { return true; }
    public function trans_rollback() { $this->events[] = 'trans_rollback'; $this->rolledBack = true; return true; }
    public function trans_commit() { $this->events[] = 'trans_commit'; $this->committed = true; return true; }

    public function where($k, $v = null, $esc = null) { return $this; }
    public function order_by($a, $b = null) { return $this; }
    public function limit($n) { return $this; }
    public function get($t = null)
    {
        return new class {
            public function row() { return null; }
        };
    }
    public function update($table, $data)
    {
        if ($table === 'q_nonces') {
            $this->events[] = 'mark_nonce_used';
            if ($this->nonceAvailable && !$this->nonceMarked) {
                $this->nonceMarked = true;
                $this->lastAffected = 1;
            } else {
                $this->lastAffected = 0;
            }
        }
        return true;
    }
    public function insert($table, $data)
    {
        if ($table === 'attendance') {
            $this->events[] = 'insert_attendance';
            $this->attendanceInserted = true;
            $this->lastAffected = 1;
        }
        return true;
    }
    public function affected_rows() { return $this->lastAffected; }
}

$amRef = new ReflectionClass('Attendance_model');
$am = $amRef->newInstanceWithoutConstructor();
$attDb = new P4AttDb();
$am->db = $attDb;

// Case A: Nonce already claimed (race loser) -> rollback, NO attendance insert!
$attDb->nonceAvailable = false;
$raceFail = $am->insert_qr_attendance_with_nonce(10, 'loc_1', 'masuk', [], '2026-12-14 08:00:00', 'used-nonce');
p4_check($raceFail['status'] === false
    && $attDb->rolledBack === true
    && $attDb->attendanceInserted === false,
    'S15: Replay/concurrent scan failing nonce claim rolls back without inserting attendance');

// Case B: Fresh nonce -> trans_begin -> mark_nonce_used BEFORE insert_attendance -> trans_commit
$attDb2 = new P4AttDb();
$am->db = $attDb2;
$raceOk = $am->insert_qr_attendance_with_nonce(10, 'loc_1', 'masuk', [], '2026-12-14 08:00:00', 'fresh-nonce');
p4_check($raceOk['status'] === true
    && $attDb2->committed === true
    && $attDb2->events === ['trans_begin', 'mark_nonce_used', 'insert_attendance', 'trans_commit'],
    'S15: Valid scan claims nonce BEFORE inserting attendance inside one DB transaction');

p4_check(strpos(file_get_contents(FCPATH . 'application/controllers/api/Attendance.php'), 'claim_live_qr(') !== false,
    'S15: Attendance::scan hands the whole claim to Attendance_model::claim_live_qr');

echo "OK: {$p4_assertions} Phase 4 assertions passed.\n";
