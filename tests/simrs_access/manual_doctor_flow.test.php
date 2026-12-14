<?php
// PHP 5.3: php tests/simrs_access/manual_doctor_flow.test.php [SIMRS source root]
// Executes the production manual poll/confirm/finalize functions with synthetic
// databases only. No application bootstrap, network or real DB writes.
if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit;
}
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('Asia/Jakarta');
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
session_set_save_handler(
    function () { return true; }, function () { return true; },
    function ($id) { return ''; }, function ($id, $data) { return true; },
    function ($id) { return true; }, function ($max) { return 0; }
);
session_id('manual-doctor-flow-fixture');
session_start();
define('ARSITA_QR_ENTRY', true);
$flow_source = isset($argv[1]) ? $argv[1] : getenv('SIMRS_SOURCE_ROOT');
if (!$flow_source) { $flow_source = '//192.168.1.2/htdocs/nsimrs_dev'; }
$flow_qr_path = $flow_source . '/shared/arsita_qr.php';
$flow_qr_source = file_get_contents($flow_qr_path);
$flow_qr_source = preg_replace('/\bfunction\s+arsita_qr_db\s*\(/', 'function arsita_qr_fixture_real_db_unused(', $flow_qr_source, 1, $flow_db_replacements);
if ($flow_db_replacements !== 1) { throw new Exception('Expected exactly one DB factory injection point.'); }
// Preserve PHP magic-path semantics when evaluating the real file from tests/.
$flow_qr_source = str_replace('__FILE__', var_export($flow_qr_path, true), $flow_qr_source);
$flow_qr_source = preg_replace('/^\s*<\?php/', '', $flow_qr_source, 1, $flow_open_replacements);
if ($flow_open_replacements !== 1) { throw new Exception('Expected production PHP source.'); }
eval($flow_qr_source);
require $flow_source . '/shared/arsita_sso.php';

function arsita_qr_db($number)
{
    $GLOBALS['manual_doctor_db_calls'][] = $number;
    if (!isset($GLOBALS['manual_doctor_databases'][$number])) { throw new Exception('Unexpected synthetic DB number.'); }
    return $GLOBALS['manual_doctor_databases'][$number];
}

// Reuse only the synthetic database classes/helpers, stopping before their tests.
if (defined('MANUAL_DOCTOR_FLOW_HARNESS')) {
    $flow_harness = MANUAL_DOCTOR_FLOW_HARNESS;
} else {
    $flow_harness_path = dirname(__FILE__) . '/doctor_sso_simrs.test.php';
    if (!is_file($flow_harness_path)) { $flow_harness_path = '//192.168.1.5/htdocs/absen_qr_dev/tests/simrs_access/doctor_sso_simrs.test.php'; }
    $flow_harness = file_get_contents($flow_harness_path);
}
$flow_start = strpos($flow_harness, 'class DoctorSsoDatabaseException');
$flow_end = strpos($flow_harness, '$doctor = array(');
if ($flow_start === false || $flow_end === false || $flow_end <= $flow_start) { throw new Exception('Synthetic harness boundary changed.'); }
eval(substr($flow_harness, $flow_start, $flow_end - $flow_start));

class ManualDoctorStatement extends DoctorSsoStatement
{
    public function execute($parameters)
    {
        if (strpos($this->sql, 'UPDATE simrs_access_manual_requests') !== 0) { return parent::execute($parameters); }
        $this->db->queries[] = array($this->sql, $parameters);
        $id = (string)$parameters[':id'];
        if (!isset($this->db->manual[$id])) { return true; }
        $row = $this->db->manual[$id];
        if ($row['login_ref'] !== $parameters[':login_ref']) { return true; }
        if (strpos($this->sql, "SET status = 'consumed'") !== false) {
            if ($this->db->before_manual_claim !== null) {
                $callback = $this->db->before_manual_claim; $this->db->before_manual_claim = null;
                call_user_func($callback);
            }
            if ($row['status'] === 'approved' && $row['consumed_at'] === null &&
                strtotime($row['request_expires_at']) > $this->db->now && strtotime($row['access_expires_at']) > $this->db->now) {
                $this->db->manual[$id]['status'] = 'consumed';
                $this->db->manual[$id]['consumed_at'] = date('Y-m-d H:i:s', $this->db->now);
                $this->db->manual_claims++; $this->affected = 1;
            }
        } elseif (strpos($this->sql, "SET status = 'cancelled'") !== false) {
            if ($row['consumed_at'] === null && in_array($row['status'], array('approved', 'pending'), true)) {
                $this->db->manual[$id]['status'] = 'cancelled'; $this->affected = 1;
            }
        } else { throw new Exception('Unexpected synthetic manual UPDATE.'); }
        return true;
    }
}

class ManualDoctorConnection extends DoctorSsoConnection
{
    public $manual_claims = 0;
    public $before_manual_claim = null;
    public function prepare($sql) { return new ManualDoctorStatement($this, $sql); }
}

class ManualDoctorPrimaryStatement extends DoctorSsoPrimaryStatement
{
    public $rows = array();
    public function execute($parameters)
    {
        if (strpos($this->sql, 'FROM m_app_user u') !== false && strpos($this->sql, 'NAMA_MENU') === false) {
            $this->db->queries[] = array($this->sql, $parameters);
            if ((string)$parameters[':user_id'] === (string)$this->db->user['USER_ID']) { $this->rows[] = $this->db->user; }
            return true;
        }
        return parent::execute($parameters);
    }
    public function fetchAll($mode) { return $this->rows; }
}

class ManualDoctorPrimary extends DoctorSsoPrimary
{
    public $user;
    public function __construct($user) { $this->user = $user; }
    public function prepare($sql) { return new ManualDoctorPrimaryStatement($this, $sql); }
}

class ManualDoctorMappingStatement
{
    public $db; public $sql; public $rows = array();
    public function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    public function execute($parameters)
    {
        if (strpos($this->sql, 'FROM karyawan WHERE PEGAWAI_ID_SIMRS') === false) { throw new Exception('Unexpected mapping SQL.'); }
        $this->db->queries[] = array($this->sql, $parameters);
        if ((string)$parameters[':pegawai_id'] === (string)$this->db->row['PEGAWAI_ID_SIMRS']) { $this->rows[] = $this->db->row; }
        return true;
    }
    public function fetchAll($mode) { return $this->rows; }
}

class ManualDoctorMapping
{
    public $row; public $queries = array();
    public function __construct($user)
    {
        $this->row = array('karyawanid' => '303', 'nama' => 'Fixture Doctor', 'tipe_pegawai_id' => '1',
            'st_aktif' => '1', 'PEGAWAI_ID_SIMRS' => $user['PEGAWAI_ID'], 'ST_AKSES_SIMRS' => null);
    }
    public function prepare($sql) { return new ManualDoctorMappingStatement($this, $sql); }
}

function manual_doctor_setup($active = true)
{
    global $pdo;
    $user = array('USER_ID' => '101', 'NAMA_USER' => 'fixture-doctor', 'PEGAWAI_ID' => '202', 'NAMA_PEGAWAI' => 'Fixture Doctor',
        'KUNCI' => md5('fixture-only'), 'MODUL_ID' => '3', 'UNIT_ID' => '0', 'RUANG_ID' => '77', 'NAMA_MODUL' => 'Fixture Module',
        'NAMA_UNIT' => null, 'NAMA_RUANG' => null, 'KELAS_RAWAT' => null, 'BANGSAL' => null, 'ADMIN' => null, 'EKSEKUTIF' => null,
        'TIPE_PEGAWAI_ID' => '1', 'AKTIF' => '1');
    $browser = array('login_ref' => str_repeat('b', 64), 'secret' => str_repeat('a', 64), 'nonce_ids' => array());
    $pending = array('login_ref' => $browser['login_ref'], 'csrf' => str_repeat('e', 64), 'created_at' => time(),
        'expires_at' => time() + 520, 'user' => $user, 'context' => arsita_qr_context($user),
        'karyawan_id' => 303, 'st_akses_simrs' => null, 'manual_request_id' => '90', 'nonce_ids' => array());
    $db = new ManualDoctorConnection($user);
    $db->requests['10'] = doctor_sso_request($browser, $user, 'manual');
    $db->requests['10']['expires_at'] = date('Y-m-d H:i:s', $pending['expires_at']);
    $db->manual['90'] = doctor_sso_manual_row($pending);
    $primary = new ManualDoctorPrimary($user); $mapping = new ManualDoctorMapping($user); $pdo = $primary;
    $GLOBALS['manual_doctor_databases'] = array(13 => $db, 14 => $mapping); $GLOBALS['manual_doctor_db_calls'] = array();
    $_SESSION = array('ARSITA_QR_PENDING' => $pending, 'ARSITA_SSO_BOUND' => $browser);
    if ($active) { manual_doctor_new_device($db, $user, '40'); }
    return array('db' => $db, 'primary' => $primary, 'mapping' => $mapping, 'pending' => $pending, 'browser' => $browser, 'user' => $user);
}

function manual_doctor_new_device($db, $user, $id)
{
    foreach ($db->registry as $key => $row) {
        if ((string)$row['active_slot'] === '1') { $db->registry[$key]['active_slot'] = null; $db->registry[$key]['status'] = 'closed'; }
    }
    $other = array('login_ref' => str_repeat('c', 64), 'secret' => str_repeat('d', 64));
    $db->registry[$id] = doctor_sso_registry($other, $user, $id);
    $db->registry[$id]['nama_modul'] = 'Fixture Existing Module'; $db->registry[$id]['nama_unit'] = null;
    $db->registry[$id]['nama_ruang'] = null; $db->registry[$id]['client_ip'] = '192.0.2.' . $id;
    $db->registry[$id]['logged_in_at'] = date('Y-m-d H:i:s', time() - 60);
}

// Optional isolated API probes use the real JSON/exit behavior. The guarded
// runtime runner may define this constant before evaluating this fixture.
if (defined('MANUAL_DOCTOR_FLOW_API_CASE')) {
    $api_fixture = manual_doctor_setup();
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = array('arsita_qr_action' => 'manual_confirm', 'csrf' => $api_fixture['pending']['csrf'],
        'expected_session_id' => '40', 'takeover_confirmed' => '1');
    switch (MANUAL_DOCTOR_FLOW_API_CASE) {
        case 'bad_csrf': $_POST['csrf'] = 'wrong-fixture-csrf'; break;
        case 'missing_csrf': unset($_POST['csrf']); break;
        case 'missing_confirmation': unset($_POST['takeover_confirmed']); break;
        case 'malformed_session': $_POST['expected_session_id'] = array('40'); break;
        case 'stale_session': $_POST['expected_session_id'] = '39'; break;
        case 'confirm': break;
        default: throw new Exception('Unknown synthetic API case.');
    }
    register_shutdown_function(function () use ($api_fixture) {
        echo PHP_EOL . json_encode(array('fixture_metrics' => array('bridge_calls' => count($GLOBALS['manual_doctor_db_calls']),
            'consumed' => $api_fixture['db']->manual_claims, 'audits' => $api_fixture['primary']->audits,
            'old_active' => $api_fixture['db']->registry['40']['status'] === 'active',
            'has_application_session' => isset($_SESSION['SES_SIMRS_REG'])))) . PHP_EOL;
    });
    arsita_qr_api();
}

$checks = array(); $_REQUEST = array();
$f = manual_doctor_setup();
$state = arsita_qr_manual_poll($f['db']);
$checks['SDM approval poll waits for doctor with exact prior device'] = $state['state'] === 'needs_confirmation' && (string)$state['active_session']['id'] === '40';
$checks['waiting poll neither consumes nor writes primary login nor closes prior device'] = $f['db']->manual_claims === 0 && $f['primary']->audits === 0 && $f['db']->registry['40']['status'] === 'active' && !isset($_SESSION['SES_SIMRS_REG']);
$state = arsita_qr_manual_confirm('40', '1', $f['db']);
$checks['doctor confirmation runs actual poll claim audit activation and redirect'] = $state['state'] === 'approved' && $state['redirect'] === 'index.php' && $f['db']->manual_claims === 1 && $f['primary']->audits === 1 && $f['db']->requests['10']['status'] === 'completed';
$checks['same-day successful QR suppresses assisted-login notification after actual finalization'] = !isset($state['manual_usage']);
$checks['successful manual login records original source approval and closes prior device'] = $f['db']->registry['500']['login_method'] === 'manual' && $f['db']->registry['40']['status'] === 'closed' && $f['db']->registry['40']['logout_reason'] === 'pindah_pc' && isset($_SESSION['SES_SIMRS_REG']) && $_SESSION['ARSITA_QR_GRANT']['kind'] === 'manual' && (string)$_SESSION['ARSITA_QR_GRANT']['approval_id'] === '90';
$checks['successful login removes pending approval and cannot invent QR log'] = !isset($_SESSION['ARSITA_QR_PENDING']) && count(array_filter($f['db']->queries, function ($q) { return strpos($q[0], 'simrs_access_logs') !== false; })) === 0;

$f = manual_doctor_setup(false);
$state = arsita_qr_manual_poll($f['db']);
$checks['SDM approval without other device still logs in automatically'] = $state['state'] === 'approved' && $f['db']->manual_claims === 1 && $f['primary']->audits === 1 && isset($_SESSION['SES_SIMRS_REG']);
$checks['actual completed manual poll returns post-commit tolerance notification usage'] = isset($state['manual_usage'])
    && $state['manual_usage']['today_used'] && !$state['manual_usage']['today_qr'] && $state['manual_usage']['used_days'] === 1
    && $state['manual_usage']['prospective_day_ordinal'] === 1 && $state['manual_usage']['violation_days'] === 0;
$checks['manual session retains SDM absolute access deadline'] = strtotime($f['db']->registry['500']['expires_at']) === strtotime($f['db']->manual['90']['access_expires_at']);

$f = manual_doctor_setup();
arsita_qr_manual_poll($f['db']); manual_doctor_new_device($f['db'], $f['user'], '41');
$state = arsita_qr_manual_confirm('40', '1', $f['db']);
$checks['stale doctor choice returns newest device without consuming approval'] = $state['state'] === 'needs_confirmation' && (string)$state['active_session']['id'] === '41' && $f['db']->manual_claims === 0 && $f['primary']->audits === 0 && $f['db']->registry['41']['status'] === 'active';
$state = arsita_qr_manual_confirm('41', '1', $f['db']);
$checks['fresh exact doctor choice can replace the newer device'] = $state['state'] === 'approved' && $f['db']->manual_claims === 1 && $f['db']->registry['41']['status'] === 'closed' && $f['primary']->audits === 1;

$f = manual_doctor_setup(false);
$f['primary']->after_audit = function () use ($f) { manual_doctor_new_device($f['db'], $f['user'], '40'); };
$state = arsita_qr_manual_poll($f['db']);
$checks['actual manual poll recovers device appearing after consumption and primary audit'] = $state['state'] === 'needs_confirmation' && $f['db']->manual['90']['status'] === 'consumed' && $f['db']->manual_claims === 1 && $f['primary']->audits === 1 && $f['db']->registry['40']['status'] === 'active' && !isset($_SESSION['SES_SIMRS_REG']);
$checks['recoverable poll preserves private original grant and primary audit ID'] = isset($_SESSION['ARSITA_QR_PENDING']['manual_grant']) && (string)$_SESSION['ARSITA_QR_PENDING']['manual_grant']['id'] === '90' && (string)$f['db']->requests['10']['simrs_login_id'] === '701';
$saved_deadline = $_SESSION['ARSITA_QR_PENDING']['manual_grant']['expires_at'];
$f['primary']->after_audit = null;
$state = arsita_qr_manual_confirm('40', '1', $f['db']);
$checks['actual consumed-grant reconfirmation finishes without duplicate consume or audit'] = $state['state'] === 'approved' && $f['db']->manual_claims === 1 && $f['primary']->audits === 1 && (string)$f['db']->registry['500']['simrs_login_id'] === '701' && $f['db']->registry['40']['status'] === 'closed';
$checks['actual retry keeps original deadline and permission ID'] = $_SESSION['ARSITA_QR_GRANT']['expires_at'] === $saved_deadline && (string)$_SESSION['ARSITA_QR_GRANT']['approval_id'] === '90';

$f = manual_doctor_setup(); arsita_qr_manual_poll($f['db']);
$f['db']->before_manual_claim = function () use ($f) { manual_doctor_new_device($f['db'], $f['user'], '41'); };
$state = arsita_qr_manual_confirm('40', '1', $f['db']);
$checks['device changing between preflight and claim is caught before primary audit'] = $state['state'] === 'needs_confirmation' && (string)$state['active_session']['id'] === '41' && $f['db']->manual_claims === 1 && $f['primary']->audits === 0 && $f['db']->registry['41']['status'] === 'active';
$state = arsita_qr_manual_confirm('41', '1', $f['db']);
$checks['preaudit race resumes consumed grant exactly once after doctor confirms'] = $state['state'] === 'approved' && $f['db']->manual_claims === 1 && $f['primary']->audits === 1;

$f = manual_doctor_setup(); arsita_qr_manual_poll($f['db']);
$before_calls = count($GLOBALS['manual_doctor_db_calls']);
$checks['missing explicit consent flag fails before database access'] = doctor_sso_rejected(function () use ($f) { arsita_qr_manual_confirm('40', false, $f['db']); }) && count($GLOBALS['manual_doctor_db_calls']) === $before_calls && $f['db']->manual_claims === 0 && $f['db']->registry['40']['status'] === 'active';
$checks['array session ID fails before database access'] = doctor_sso_rejected(function () use ($f) { arsita_qr_manual_confirm(array('40'), '1', $f['db']); }) && count($GLOBALS['manual_doctor_db_calls']) === $before_calls && $f['primary']->audits === 0;
$f['mapping']->row['ST_AKSES_SIMRS'] = '1';
$checks['changed access mapping cannot confirm or consume old SDM approval'] = doctor_sso_rejected(function () use ($f) { arsita_qr_manual_confirm('40', '1', $f['db']); }) && $f['db']->manual_claims === 0 && $f['primary']->audits === 0 && $f['db']->registry['40']['status'] === 'active';

foreach (array('request_expires_at', 'access_expires_at') as $field) {
    $f = manual_doctor_setup(); $f['db']->manual['90'][$field] = date('Y-m-d H:i:s', time() - 1);
    $checks['poll rejects expired ' . $field . ' without consuming'] = doctor_sso_rejected(function () use ($f) { arsita_qr_manual_poll($f['db']); }) && $f['db']->manual_claims === 0 && $f['primary']->audits === 0 && $f['db']->registry['40']['status'] === 'active';
}

foreach (array('missing', 'approval_id', 'deadline', 'expired') as $proof_failure) {
    $f = manual_doctor_setup(false);
    $f['primary']->after_audit = function () use ($f) { manual_doctor_new_device($f['db'], $f['user'], '40'); };
    arsita_qr_manual_poll($f['db']); $f['primary']->after_audit = null;
    if ($proof_failure === 'missing') { unset($_SESSION['ARSITA_QR_PENDING']['manual_grant']); }
    elseif ($proof_failure === 'approval_id') { $_SESSION['ARSITA_QR_PENDING']['manual_grant']['id'] = '91'; }
    elseif ($proof_failure === 'deadline') { $_SESSION['ARSITA_QR_PENDING']['manual_grant']['expires_at']++; }
    else { $f['db']->manual['90']['access_expires_at'] = date('Y-m-d H:i:s', time() - 1); }
    $checks['actual resume rejects ' . $proof_failure . ' grant proof while retaining old device'] = doctor_sso_rejected(function () use ($f) { arsita_qr_manual_confirm('40', '1', $f['db']); }) && $f['db']->manual_claims === 1 && $f['primary']->audits === 1 && $f['db']->registry['40']['status'] === 'active' && !isset($_SESSION['SES_SIMRS_REG']);
}

$f = manual_doctor_setup(); arsita_qr_manual_poll($f['db']);
arsita_qr_cancel_pending($_SESSION['ARSITA_QR_PENDING'], $f['db']);
$checks['actual cancellation closes pending approval and browser without logging out prior device'] = $f['db']->manual['90']['status'] === 'cancelled' && $f['db']->requests['10']['status'] === 'cancelled' && $f['db']->registry['40']['status'] === 'active' && $f['db']->manual_claims === 0 && $f['primary']->audits === 0;

session_write_close();
$failed = array(); foreach ($checks as $name => $passed) { if (!$passed) { $failed[] = $name; } }
echo json_encode(array('passed' => count($checks) - count($failed), 'total' => count($checks), 'failed' => $failed)) . PHP_EOL;
exit($failed ? 1 : 0);
