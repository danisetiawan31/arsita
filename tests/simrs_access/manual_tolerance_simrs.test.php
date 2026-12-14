<?php
// PHP 5.3-compatible isolated tests. All databases below are synthetic.
if (PHP_SAPI !== 'cli') { header('HTTP/1.1 403 Forbidden'); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('Asia/Jakarta');
define('ARSITA_QR_ENTRY', true);
$tolerance_source = isset($argv[1]) ? $argv[1] : '//192.168.1.2/htdocs/nsimrs_dev';
require $tolerance_source . '/shared/arsita_qr.php';
require $tolerance_source . '/shared/arsita_sso.php';
$harness_path = dirname(__FILE__) . '/doctor_sso_simrs.test.php';
if (!is_file($harness_path)) { $harness_path = '//192.168.1.5/htdocs/absen_qr_dev/tests/simrs_access/doctor_sso_simrs.test.php'; }
$harness = defined('MANUAL_TOLERANCE_SIMRS_HARNESS') ? MANUAL_TOLERANCE_SIMRS_HARNESS : file_get_contents($harness_path);
$start = strpos($harness, 'class DoctorSsoDatabaseException');
$end = strpos($harness, '$doctor = array(');
if ($start === false || $end === false) { throw new Exception('Synthetic harness boundary changed.'); }
eval(substr($harness, $start, $end - $start));

class ToleranceStatement extends DoctorSsoStatement
{
    public function execute($p)
    {
        $sql = $this->sql;
        if (strpos($sql, 'SELECT DATE_ADD(UTC_TIMESTAMP()') === 0) {
            $this->db->queries[] = array($sql, $p); $this->db->events[] = 'clock';
            if ($this->db->policy_failure) { throw new Exception('Synthetic clock outage'); }
            $this->rows = array(array('now_wib' => $this->db->now_wib)); return true;
        }
        if (strpos($sql, 'SELECT DATE(logged_in_at) AS used_date') === 0) {
            $this->db->queries[] = array($sql, $p); $this->db->events[] = 'usage';
            if ($this->db->policy_failure) { throw new Exception('Synthetic registry outage'); }
            $dates = array();
            foreach ($this->db->registry as $row) {
                if ((string)$row['pegawai_id_simrs'] !== (string)$p[':pegawai'] || !in_array($row['login_method'], array('manual', 'qr'), true) ||
                    $row['logged_in_at'] < $p[':month_start'] || $row['logged_in_at'] >= $p[':month_end']) { continue; }
                $day = substr($row['logged_in_at'], 0, 10);
                if (!isset($dates[$day])) $dates[$day] = array('used_date' => $day, 'has_qr' => 0, 'has_manual' => 0);
                $dates[$day][$row['login_method'] === 'qr' ? 'has_qr' : 'has_manual'] = 1;
            }
            ksort($dates); $this->rows = array_values($dates); return true;
        }
        if (strpos($sql, 'SELECT GET_LOCK(') === 0) {
            $this->db->queries[] = array($sql, $p); $this->db->events[] = 'lock';
            if ($this->db->lock_error) { throw new Exception('Synthetic named lock outage'); }
            $this->db->held_lock = $this->db->lock_busy ? null : $p[':lock_name'];
            if (!$this->db->lock_busy && $this->db->on_lock !== null) { call_user_func($this->db->on_lock, $this->db); }
            $this->rows = array(array('lock_acquired' => $this->db->lock_busy ? 0 : 1)); return true;
        }
        if (strpos($sql, 'SELECT RELEASE_LOCK(') === 0) {
            $this->db->queries[] = array($sql, $p); $this->db->events[] = 'unlock';
            if ($this->db->held_lock !== $p[':lock_name']) { throw new Exception('Wrong named lock release'); }
            $this->db->held_lock = null; $this->rows = array(array('lock_released' => 1)); return true;
        }
        if (strpos($sql, 'SELECT id FROM simrs_access_logs') === 0) {
            $this->db->queries[] = array($sql, $p); return true;
        }
        if (strpos($sql, 'UPDATE simrs_access_manual_requests') === 0 && strpos($sql, "SET status = 'consumed'") !== false) {
            $this->db->queries[] = array($sql, $p);
            $id = (string)$p[':id'];
            if (isset($this->db->manual[$id])) {
                $row = $this->db->manual[$id];
                if ($row['login_ref'] === $p[':login_ref'] && $row['status'] === 'approved' && $row['consumed_at'] === null
                    && strtotime($row['request_expires_at']) > time() && strtotime($row['access_expires_at']) > time()) {
                    $this->db->manual[$id]['status'] = 'consumed';
                    $this->db->manual[$id]['consumed_at'] = date('Y-m-d H:i:s'); $this->affected = 1;
                }
            }
            return true;
        }
        if (strpos($sql, 'UPDATE simrs_login_requests SET error_code = NULL, status = \'approved\'') === 0) {
            $this->db->queries[] = array($sql, $p);
            $id = (string)$p[':id'];
            if (isset($this->db->requests[$id]) && $this->db->requests[$id]['status'] === 'finalizing' &&
                $this->db->requests[$id]['flow_mode'] === 'manual' && (string)$this->db->requests[$id]['simrs_login_id'] === (string)$p[':login_id']) {
                $this->db->requests[$id]['status'] = 'approved'; $this->db->requests[$id]['error_code'] = null; $this->affected = 1;
            }
            return true;
        }
        if (strpos($sql, 'INSERT INTO simrs_active_sessions') === 0) {
            $this->db->events[] = 'insert';
            if ($this->db->insert_failure) { throw new Exception('Synthetic insert failure'); }
            if ($this->db->on_insert !== null) { call_user_func($this->db->on_insert, $this->db); }
            $result = parent::execute($p);
            if (isset($p[':logged_in_at'])) { $this->db->registry[$this->db->inserted_id]['logged_in_at'] = $p[':logged_in_at']; }
            return $result;
        }
        if (strpos($sql, 'UPDATE simrs_active_sessions') === 0) { $this->db->events[] = 'close'; }
        return parent::execute($p);
    }
}

class ToleranceConnection extends DoctorSsoConnection
{
    public $now_wib = '2026-10-08 10:00:00';
    public $events = array(); public $held_lock = null;
    public $lock_busy = false; public $lock_error = false; public $policy_failure = false; public $insert_failure = false;
    public $on_lock = null; public $on_insert = null;
    public function prepare($sql) { return new ToleranceStatement($this, $sql); }
    public function beginTransaction() { $this->events[] = 'begin'; return parent::beginTransaction(); }
    public function commit() { $this->events[] = 'commit'; return parent::commit(); }
    public function rollBack() { $this->events[] = 'rollback'; return parent::rollBack(); }
}

function tolerance_fixture($active = false, $kind = 'manual')
{
    $doctor = array('USER_ID' => '101', 'NAMA_USER' => 'fixture-doctor', 'PEGAWAI_ID' => '202', 'NAMA_PEGAWAI' => 'Fixture Doctor',
        'KUNCI' => md5('fixture-only'), 'MODUL_ID' => '3', 'UNIT_ID' => '0', 'RUANG_ID' => '77', 'NAMA_MODUL' => 'Fixture Module',
        'NAMA_UNIT' => null, 'NAMA_RUANG' => null, 'KELAS_RAWAT' => null, 'BANGSAL' => null, 'ADMIN' => null,
        'EKSEKUTIF' => null, 'TIPE_PEGAWAI_ID' => '1', 'AKTIF' => '1');
    $browser = array('login_ref' => str_repeat('b', 64), 'secret' => str_repeat('a', 64), 'nonce_ids' => array());
    $pending = array('login_ref' => $browser['login_ref'], 'csrf' => str_repeat('e', 64), 'created_at' => time(),
        'expires_at' => time() + 520, 'user' => $doctor, 'context' => arsita_qr_context($doctor),
        'karyawan_id' => 303, 'st_akses_simrs' => null, 'manual_request_id' => '90', 'nonce_ids' => array());
    $db = new ToleranceConnection($doctor);
    $mode = $kind === 'qr' ? 'doctor' : $kind;
    $db->requests['10'] = doctor_sso_request($browser, $doctor, $mode, 'finalizing');
    $db->requests['10']['simrs_login_id'] = 701;
    $db->manual['90'] = doctor_sso_manual_row($pending);
    $_SESSION = array('ARSITA_QR_PENDING' => $pending, 'ARSITA_SSO_BOUND' => $browser);
    if ($active) {
        $old = array('login_ref' => str_repeat('c', 64), 'secret' => str_repeat('d', 64));
        $db->registry['40'] = doctor_sso_registry($old, $doctor, '40');
        $db->registry['40']['logged_in_at'] = '2026-10-07 09:00:00';
        $db->registry['40']['login_method'] = 'manual';
        $db->requests['10']['expected_session_id'] = '40'; $db->requests['10']['takeover_confirmed'] = 1;
        $_SESSION['ARSITA_QR_PENDING']['manual_takeover_session'] = '40';
    }
    $grant = array('kind' => $kind, 'login_ref' => $browser['login_ref'], 'context' => arsita_qr_context($doctor), 'expires_at' => time() + 400);
    return array('db' => $db, 'browser' => $browser, 'pending' => $pending, 'grant' => $grant, 'doctor' => $doctor);
}

function tolerance_seed($db, $dates, $method = 'manual', $pegawai = 202)
{
    foreach ($dates as $date) {
        $key = 'history-' . count($db->registry);
        $db->registry[$key] = array('id' => $key, 'pegawai_id_simrs' => $pegawai, 'active_slot' => null,
            'login_method' => $method, 'logged_in_at' => $date . ' 08:00:00', 'login_ref' => $key,
            'session_token_hash' => $key, 'status' => 'closed');
    }
}

function tolerance_error($callback, $code)
{
    try { call_user_func($callback); return false; }
    catch (ArsitaManualToleranceException $e) { return $e->error_code === $code && $e->restart === false; }
}

$checks = array(); $_REQUEST = array(); $_SERVER['REQUEST_METHOD'] = 'GET';
$f = tolerance_fixture(); $db = $f['db'];
tolerance_seed($db, array('2026-10-01', '2026-10-01', '2026-10-01', '2026-10-02'));
tolerance_seed($db, array('2026-10-03'), 'qr'); tolerance_seed($db, array('2026-10-04'), 'password');
tolerance_seed($db, array('2026-10-05'), 'manual', 999);
tolerance_seed($db, array('2026-09-30', '2026-11-01'));
$usage = arsita_manual_tolerance_usage($db, 202);
$checks['multiple manual sessions on one date count one day'] = $usage['used_days'] === 2 && $usage['dates'] === array('2026-10-01', '2026-10-02');
$checks['usage percentage remaining and availability derive from distinct dates'] = $usage['usage_percent'] === 29 && $usage['remaining_days'] === 5 && $usage['manual_allowed'] === true && $usage['today_used'] === false && $usage['period'] === '2026-10';
$checks['only successful canonical registry manual dates for same doctor and month count'] = $usage['used_days'] === 2 && count($db->manual) === 1;
$checks['clock comes from UTC database time with fixed WIB offset'] = strpos($db->queries[0][0], 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL 7 HOUR)') !== false;
$db->now_wib = '2026-11-01 00:00:00'; $usage = arsita_manual_tolerance_usage($db, 202);
$checks['new month re-evaluates calendar range without deleting previous history'] = $usage['period'] === '2026-11' && $usage['used_days'] === 1 && count($db->registry) === 9;
$db->now_wib = '2027-01-01 00:00:00'; $usage = arsita_manual_tolerance_usage($db, 202);
$checks['new year resets usage naturally'] = $usage['used_days'] === 0 && $usage['remaining_days'] === 7;


$seven = array('2026-10-01', '2026-10-02', '2026-10-03', '2026-10-04', '2026-10-05', '2026-10-06', '2026-10-07');
$f = tolerance_fixture(true); $db = $f['db']; tolerance_seed($db, $seven);
$usage = arsita_manual_tolerance_require($db, 202);
$checks['eighth distinct date is allowed without counting before successful login'] = $usage['manual_allowed'] && $usage['used_days'] === 7 && $usage['prospective_day_ordinal'] === 8 && $usage['violation_days'] === 0;
$checks['seven dates reach reporting threshold with bounded progress'] = $usage['remaining_days'] === 0 && $usage['usage_percent'] === 100;
$db->now_wib = '2026-10-07 23:59:59'; $usage = arsita_manual_tolerance_require($db, 202);
$checks['seventh date is tolerance and repeat usage keeps original ordinal'] = $usage['today_used'] && $usage['date_ordinals']['2026-10-07'] === 7 && $usage['date_statuses']['2026-10-07'] === 'within_tolerance';
$db->now_wib = '2026-10-08 00:00:00'; tolerance_seed($db, array('2026-10-08', '2026-10-08'));
$usage = arsita_manual_tolerance_require($db, 202);
$checks['repeated eighth date stays allowed and counts exactly one violation date'] = $usage['used_days'] === 8 && $usage['violation_days'] === 1 && $usage['over_limit_days'] === 1 && $usage['manual_allowed'] && $usage['date_statuses']['2026-10-08'] === 'over_tolerance';
tolerance_seed($db, array('2026-10-08'), 'qr'); $usage = arsita_manual_tolerance_require($db, 202);
$checks['QR on an assisted date overrides the entire day and removes violation'] = $usage['today_qr'] && !$usage['today_used'] && $usage['used_days'] === 7 && $usage['violation_days'] === 0 && $usage['date_statuses']['2026-10-08'] === 'qr' && $usage['prospective_day_ordinal'] === null;
$f = tolerance_fixture(); $db = $f['db']; tolerance_seed($db, array_merge($seven, array('2026-10-08')));
tolerance_seed($db, array('2026-10-01'), 'qr'); $usage = arsita_manual_tolerance_usage($db, 202);
$checks['QR on earlier manual date recomputes following chronological ordinal'] = $usage['used_days'] === 7 && $usage['date_ordinals']['2026-10-08'] === 7 && $usage['date_statuses']['2026-10-08'] === 'within_tolerance';
$db->policy_failure = true;
$checks['registry outage fails closed without misreporting usage'] = tolerance_error(function () use ($db) { arsita_manual_tolerance_require($db, 202); }, 'MANUAL_TOLERANCE_UNAVAILABLE');
$db->policy_failure = false; $db->now_wib = 'invalid-clock';
$checks['invalid clock cannot grant access'] = tolerance_error(function () use ($db) { arsita_manual_tolerance_require($db, 202); }, 'MANUAL_TOLERANCE_UNAVAILABLE');

$f = tolerance_fixture(true); $db = $f['db']; tolerance_seed($db, $seven);
$usage = arsita_sso_activate($db, $f['browser'], 701, $f['grant']);
$checks['eighth-date activation succeeds and records real registry login'] = $db->registry['500']['login_method'] === 'manual' && $db->registry['500']['logged_in_at'] === '2026-10-08 10:00:00' && $db->requests['10']['status'] === 'completed';
$checks['successful eighth-date replacement closes prior session only after consent'] = $db->registry['40']['status'] === 'closed' && $db->registry['40']['logout_reason'] === 'pindah_pc';
$checks['post-commit notice describes actual eighth successful date'] = $usage['used_days'] === 8 && $usage['today_used'] && $usage['prospective_day_ordinal'] === 8 && $usage['violation_days'] === 1;
$checks['named lock acquired before transaction and held through committed activation'] = array_slice($db->events, 0, 2) === array('lock', 'begin') && $db->held_lock === null && array_search('commit', $db->events, true) < array_search('unlock', $db->events, true);
$checks['notice count is read after commit and unlock'] = array_slice($db->events, -3) === array('commit', 'unlock', 'usage');
$f = tolerance_fixture(true); $db = $f['db']; tolerance_seed($db, array_merge($seven, array('2026-10-08')));
$usage = arsita_sso_activate($db, $f['browser'], 701, $f['grant']);
$checks['another successful manual login on eighth date adds no extra violation'] = $usage['used_days'] === 8 && $usage['violation_days'] === 1 && $usage['prospective_day_ordinal'] === 8;
$f = tolerance_fixture(true); $db = $f['db']; tolerance_seed($db, $seven); tolerance_seed($db, array('2026-10-08'), 'qr');
$usage = arsita_sso_activate($db, $f['browser'], 701, $f['grant']);
$checks['manual activation after same-day QR remains green and consumes no assistance date'] = $usage['today_qr'] && !$usage['today_used'] && $usage['used_days'] === 7 && $usage['violation_days'] === 0;
$f = tolerance_fixture(true); $db = $f['db']; tolerance_seed($db, $seven);
$db->on_insert = function ($connection) { tolerance_seed($connection, array('2026-10-08'), 'qr'); };
$usage = arsita_sso_activate($db, $f['browser'], 701, $f['grant']);
$checks['same-day QR committed during manual activation is reflected in post-commit notice'] = $usage['today_qr'] && $usage['used_days'] === 7 && $usage['prospective_day_ordinal'] === null;
$f = tolerance_fixture(true); $db = $f['db']; tolerance_seed($db, $seven);
$db->on_insert = function ($connection) { $connection->policy_failure = true; };
$usage = arsita_sso_activate($db, $f['browser'], 701, $f['grant']);
$checks['notice-only count outage cannot undo successful committed login'] = $usage === null && $db->registry['500']['status'] === 'active' && $db->requests['10']['status'] === 'completed' && $db->registry['40']['status'] === 'closed' && $db->rolled_back === 0 && $db->held_lock === null;

$f = tolerance_fixture(true); $db = $f['db']; tolerance_seed($db, $seven); $db->now_wib = '2026-10-07 23:59:59';
$db->on_insert = function ($connection) { $connection->now_wib = '2026-10-08 00:00:00'; };
$usage = arsita_sso_activate($db, $f['browser'], 701, $f['grant']);
$checks['activation retains exact checked WIB timestamp across midnight'] = $db->registry['500']['logged_in_at'] === '2026-10-07 23:59:59' && $usage['today_used'] && $usage['prospective_day_ordinal'] === 7 && $usage['used_days'] === 7;

$f = tolerance_fixture(true); $db = $f['db']; $db->lock_busy = true;
$checks['busy named lock prevents duplicate activation without beginning registry transaction'] = tolerance_error(function () use ($f) { arsita_sso_activate($f['db'], $f['browser'], 701, $f['grant']); }, 'MANUAL_TOLERANCE_BUSY') && $db->begun === 0 && $db->registry['40']['status'] === 'active';
$checks['busy activation stores private proof of the exact resumable audit'] = isset($_SESSION['ARSITA_QR_PENDING']['manual_tolerance_retry']) && $_SESSION['ARSITA_QR_PENDING']['manual_tolerance_retry']['simrs_login_id'] === 701;
$db->lock_busy = false; $db->manual['90']['status'] = 'consumed'; $db->manual['90']['consumed_at'] = date('Y-m-d H:i:s');
$deadline = arsita_qr_manual_deadline($db->manual['90']);
$_SESSION['ARSITA_QR_PENDING']['manual_grant'] = array_merge($deadline, array('kind' => 'manual', 'id' => '90', 'login_ref' => $f['browser']['login_ref'], 'karyawan_id' => 303, 'st_akses_simrs' => null));
$resumed = arsita_sso_before_manual_claim($_SESSION['ARSITA_QR_PENDING'], $db);
$checks['busy activation resumes original consumed grant and audit without getting stuck finalizing'] = $resumed['state'] === 'ready' && $db->requests['10']['status'] === 'approved' && $db->requests['10']['simrs_login_id'] === 701 && $db->registry['40']['status'] === 'active';
$db->requests['10']['status'] = 'finalizing'; $_SESSION['ARSITA_QR_PENDING']['manual_tolerance_retry']['simrs_login_id'] = 999;
$resumed = arsita_sso_before_manual_claim($_SESSION['ARSITA_QR_PENDING'], $db);
$checks['retry proof for another audit cannot resume an in-flight activation'] = $resumed['state'] === 'finalizing' && $db->requests['10']['status'] === 'finalizing';
$f = tolerance_fixture(true); $db = $f['db']; $db->lock_error = true;
$checks['named lock outage cannot bypass registry serialization'] = tolerance_error(function () use ($f) { arsita_sso_activate($f['db'], $f['browser'], 701, $f['grant']); }, 'MANUAL_TOLERANCE_UNAVAILABLE') && $db->registry['40']['status'] === 'active';
$f = tolerance_fixture(true); $db = $f['db']; $db->insert_failure = true;
$failed = false; try { arsita_sso_activate($db, $f['browser'], 701, $f['grant']); } catch (Exception $e) { $failed = true; }
$checks['failed registry insert restores old active session and releases named lock'] = $failed && $db->registry['40']['status'] === 'active' && $db->held_lock === null && $db->rolled_back === 1;
$f = tolerance_fixture(true); $db = $f['db']; unset($_SESSION['ARSITA_QR_PENDING']['manual_takeover_session']);
$checks['soft threshold cannot substitute for doctor takeover consent'] = doctor_sso_throws(function () use ($f) { arsita_sso_activate($f['db'], $f['browser'], 701, $f['grant']); }, 'needs_confirmation', false) && $db->registry['40']['status'] === 'active' && $db->held_lock === null;
$f = tolerance_fixture(true); $db = $f['db']; $db->policy_failure = true;
$checks['pre-activation count outage preserves previous active session'] = tolerance_error(function () use ($f) { arsita_sso_activate($f['db'], $f['browser'], 701, $f['grant']); }, 'MANUAL_TOLERANCE_UNAVAILABLE') && $db->registry['40']['status'] === 'active' && $db->rolled_back === 1 && $db->held_lock === null;

foreach (array('qr', 'password') as $kind) {
    $f = tolerance_fixture(false, $kind); $db = $f['db']; tolerance_seed($db, $seven); $db->policy_failure = true; $db->lock_busy = true;
    $notice = arsita_sso_activate($db, $f['browser'], 701, $f['grant']);
    $checks[$kind . ' activation never invokes assistance count lock or notification'] = $notice === null && $db->registry['500']['login_method'] === $kind && !in_array('lock', $db->events, true) && !in_array('usage', $db->events, true);
}

$f = tolerance_fixture(true); $db = $f['db']; tolerance_seed($db, $seven); $db->requests['10']['status'] = 'approved';
$preclaim = arsita_sso_before_manual_claim($_SESSION['ARSITA_QR_PENDING'], $db);
$checks['preclaim allows eighth date and leaves approval unconsumed'] = $preclaim['state'] === 'ready' && $db->manual['90']['status'] === 'approved' && $db->registry['40']['status'] === 'active';
$finalization = arsita_sso_claim_finalization($db, $f['browser']);
$checks['finalization preflight accepts eighth date while keeping old session until activation'] = $finalization['state'] === 'ready' && $db->requests['10']['status'] === 'finalizing' && $db->registry['40']['status'] === 'active';
$grant = arsita_qr_manual_claim($_SESSION['ARSITA_QR_PENDING'], $db);
$usage = arsita_manual_tolerance_usage($db, 202);
$checks['manual claim consumes approved grant but not assistance date before activation'] = $grant['kind'] === 'manual' && $db->manual['90']['status'] === 'consumed' && $usage['used_days'] === 7;

$f = tolerance_fixture(false); $db = $f['db']; tolerance_seed($db, array_slice($seven, 0, 6));
$db->on_lock = function ($connection) { tolerance_seed($connection, array('2026-10-07')); };
$usage = arsita_sso_activate($db, $f['browser'], 701, $f['grant']);
$checks['activation rereads newly committed assistance history after acquiring lock without blocking day eight'] = isset($db->registry['500']) && $usage['used_days'] === 8 && $usage['violation_days'] === 1;

$failed = array(); foreach ($checks as $label => $ok) { if (!$ok) { $failed[] = $label; } }
echo json_encode(array('suite' => 'manual_tolerance_simrs', 'runtime' => PHP_VERSION, 'assertions' => count($checks), 'passed' => count($checks) - count($failed), 'failed' => $failed)) . PHP_EOL;
if (count($failed)) { exit(1); }
