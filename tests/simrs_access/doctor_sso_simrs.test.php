<?php
// php tests/simrs_access/doctor_sso_simrs.test.php [SIMRS source root]
// PHP 5.3-compatible pure fixtures. No application DB config, HTTP calls or real DB writes.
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
session_id('doctor-sso-memory-fixture');
session_start();
define('ARSITA_QR_ENTRY', true);
$sso_source = isset($argv[1]) ? $argv[1] : getenv('SIMRS_SOURCE_ROOT');
if (!$sso_source) { $sso_source = '//192.168.1.2/htdocs/nsimrs_dev'; }
require $sso_source . '/shared/arsita_qr.php';
require $sso_source . '/shared/arsita_sso.php';
if (!class_exists('PDO')) { class PDO { const FETCH_ASSOC = 2; } }
if (!class_exists('PDOException')) { class PDOException extends Exception { public $errorInfo; } }

class DoctorSsoDatabaseException extends PDOException
{
    public function __construct($state, $driver)
    {
        $this->message = 'Synthetic database error';
        $this->code = $state;
        $this->errorInfo = array($state, $driver, 'Synthetic database error');
    }
}

class DoctorSsoStatement
{
    public $db;
    public $sql;
    public $rows = array();
    public $position = 0;
    public $affected = 0;
    public function __construct($db, $sql) { $this->db = $db; $this->sql = preg_replace('/\s+/', ' ', $sql); }
    public function execute($p)
    {
        $this->db->queries[] = array($this->sql, $p);
        $sql = $this->sql;
        if ($this->db->outage) { throw new DoctorSsoDatabaseException('HY000', 2006); }
        if ($this->db->missing && (strpos($sql, 'simrs_login_requests') !== false || strpos($sql, 'simrs_active_sessions') !== false)) {
            throw new DoctorSsoDatabaseException('42S02', 1146);
        }
        if (strpos($sql, ' LIMIT 0') !== false) { return true; }
        if (strpos($sql, 'SELECT DATE_ADD(UTC_TIMESTAMP()') === 0) {
            $this->rows = array(array('now_wib' => date('Y-m-d H:i:s', $this->db->now))); return true;
        }
        if (strpos($sql, 'SELECT GET_LOCK(') === 0) { $this->rows = array(array('lock_acquired' => 1)); return true; }
        if (strpos($sql, 'SELECT RELEASE_LOCK(') === 0) { $this->rows = array(array('lock_released' => 1)); return true; }
        if (strpos($sql, 'SELECT DATE(logged_in_at) AS used_date') === 0) {
            $dates = array();
            foreach ($this->db->registry as $entry) {
                if (isset($entry['login_method'], $entry['logged_in_at']) && in_array($entry['login_method'], array('manual', 'qr'), true)
                    && (string)$entry['pegawai_id_simrs'] === (string)$p[':pegawai']
                    && $entry['logged_in_at'] >= $p[':month_start'] && $entry['logged_in_at'] < $p[':month_end']) {
                    $day = substr($entry['logged_in_at'], 0, 10);
                    if (!isset($dates[$day])) $dates[$day] = array('used_date' => $day, 'has_qr' => 0, 'has_manual' => 0);
                    $dates[$day][$entry['login_method'] === 'qr' ? 'has_qr' : 'has_manual'] = 1;
                }
            }
            ksort($dates); foreach ($dates as $entry) $this->rows[] = $entry;
            return true;
        }
        if (strpos($sql, 'SELECT') === 0 && strpos($sql, 'FROM simrs_access_manual_requests') !== false) {
            foreach ($this->db->manual as $row) {
                $reference = isset($p[':login_ref']) ? $p[':login_ref'] : (isset($p[':ref']) ? $p[':ref'] : null);
                if ((string)$row['id'] === (string)$p[':id'] && $row['login_ref'] === $reference) {
                    $this->rows[] = $row; break;
                }
            }
        } elseif (strpos($sql, 'SELECT') === 0 && strpos($sql, 'FROM simrs_login_requests') !== false) {
            foreach ($this->db->requests as $row) {
                if ($row['login_ref'] === $p[':ref'] && (!isset($p[':hash']) || $row['browser_token_hash'] === $p[':hash'])) {
                    $this->rows[] = $row;
                    break;
                }
            }
        } elseif (strpos($sql, 'SELECT') === 0 && strpos($sql, 'FROM simrs_active_sessions') !== false) {
            foreach ($this->db->registry as $row) {
                $match = isset($p[':pegawai']) ?
                    ((string)$row['pegawai_id_simrs'] === (string)$p[':pegawai'] && (string)$row['active_slot'] === '1') :
                    ((string)$row['id'] === (string)$p[':id'] && $row['session_token_hash'] === $p[':hash']);
                if ($match) { $this->rows[] = $row; break; }
            }
        } elseif (strpos($sql, 'INSERT INTO simrs_login_requests') === 0) {
            foreach ($this->db->requests as $row) {
                if ($row['login_ref'] === $p[':ref']) { throw new DoctorSsoDatabaseException('23000', 1062); }
            }
            $id = (string)$this->db->next_request++;
            $row = doctor_sso_request(array('login_ref' => $p[':ref'], 'secret' => str_repeat('a', 64)), $this->db->user, $p[':mode'], $p[':status']);
            preg_match('/\((.*?)\) VALUES \((.*?)\)/', $sql, $matches);
            $columns = explode(', ', $matches[1]); $values = explode(', ', $matches[2]);
            foreach ($columns as $i => $column) { $row[$column] = $p[$values[$i]]; }
            $row['id'] = $id;
            $this->db->requests[$id] = $row;
            $this->db->inserted_id = $id;
            $this->affected = 1;
        } elseif (strpos($sql, 'INSERT INTO q_nonces_simrs') === 0) {
            $id = (string)(1000 + count($this->db->nonces));
            $this->db->nonces[$id] = array('id' => $id, 'nonce' => $p[':nonce'],
                'created_at' => $p[':created'], 'expired_at' => $p[':expires'], 'used_at' => null);
            $this->db->inserted_id = $id; $this->affected = 1;
        } elseif (strpos($sql, 'UPDATE simrs_login_requests') === 0) {
            foreach ($this->db->requests as $id => $row) {
                if (isset($p[':id']) && (string)$id !== (string)$p[':id']) { continue; }
                if (isset($p[':ref']) && $row['login_ref'] !== $p[':ref']) { continue; }
                if (isset($p[':hash']) && $row['browser_token_hash'] !== $p[':hash']) { continue; }
                if (strpos($sql, "SET error_code = NULL, status = 'approved'") !== false) {
                    if ($row['flow_mode'] !== 'manual' || $row['status'] !== 'finalizing' || (string)$row['simrs_login_id'] !== (string)$p[':login_id']) { continue; }
                    $row['status'] = 'approved'; $row['error_code'] = null;
                } elseif (strpos($sql, 'SET nonce_id =') !== false) {
                    if ($row['status'] !== 'waiting') { continue; }
                    $row['nonce_id'] = $p[':nonce'];
                } elseif (strpos($sql, "SET flow_mode = 'manual'") !== false) {
                    if ($row['status'] !== 'waiting' || $row['flow_mode'] !== 'legacy') { continue; }
                    $row['flow_mode'] = 'manual'; $row['nonce_id'] = null;
                } elseif (strpos($sql, 'SET simrs_login_id =') !== false) {
                    if ($row['status'] !== 'finalizing' || ($row['simrs_login_id'] !== null && (string)$row['simrs_login_id'] !== (string)$p[':existing_id'])) { continue; }
                    $row['simrs_login_id'] = $p[':login_id'];
                } elseif (strpos($sql, "SET status = 'approved'") !== false) {
                    if ($this->db->lose_cas || $row['flow_mode'] !== 'manual' || !in_array($row['status'], array('approved', 'needs_confirmation'), true) || strtotime($row['expires_at']) <= $this->db->now) { continue; }
                    $row['status'] = 'approved'; $row['expected_session_id'] = $p[':expected'];
                    $row['takeover_confirmed'] = $p[':confirmed']; $row['error_code'] = null;
                } elseif (strpos($sql, "SET status = 'finalizing'") !== false) {
                    if ($this->db->lose_cas || $row['status'] !== 'approved' || strtotime($row['expires_at']) <= $this->db->now) { continue; }
                    $row['status'] = 'finalizing'; $row['finalizing_at'] = date('Y-m-d H:i:s', $this->db->now);
                } elseif (strpos($sql, 'SET status = :status') !== false) {
                    $row['status'] = $p[':status']; $row['error_code'] = 'SESSION_CHANGED';
                    $row['expected_session_id'] = $p[':expected']; $row['takeover_confirmed'] = 0;
                } elseif (strpos($sql, "SET status = 'completed'") !== false) {
                    if ($row['status'] !== 'finalizing') { continue; }
                    $row['status'] = 'completed'; $row['active_session_id'] = $p[':active_id'];
                } elseif (strpos($sql, "SET status = 'cancelled'") !== false) {
                    if (!in_array($row['status'], array('waiting', 'claimed', 'approved', 'needs_confirmation'), true)) { continue; }
                    $row['status'] = 'cancelled'; $row['error_code'] = 'BROWSER_CANCELLED';
                } else { throw new Exception('Unexpected synthetic request UPDATE'); }
                $this->db->requests[$id] = $row; $this->affected++;
            }
        } elseif (strpos($sql, 'INSERT INTO simrs_active_sessions') === 0) {
            if ($this->db->fail_activation_driver) {
                $driver = $this->db->fail_activation_driver; $this->db->fail_activation_driver = 0;
                throw new DoctorSsoDatabaseException($driver === 1213 ? '40001' : 'HY000', $driver);
            }
            foreach ($this->db->registry as $row) {
                if (((string)$row['pegawai_id_simrs'] === (string)$p[':pegawai'] && (string)$row['active_slot'] === '1') ||
                    $row['login_ref'] === $p[':ref'] || $row['session_token_hash'] === $p[':hash']) {
                    throw new DoctorSsoDatabaseException('23000', 1062);
                }
            }
            $id = (string)$this->db->next_registry++;
            $row = array('id' => $id, 'login_ref' => $p[':ref'], 'session_token_hash' => $p[':hash'],
                'karyawan_id' => $p[':karyawan'], 'pegawai_id_simrs' => $p[':pegawai'], 'simrs_user_id' => $p[':user_id'],
                'modul_id' => $p[':modul'], 'unit_id' => $p[':unit'], 'ruang_id' => $p[':ruang'],
                'status' => 'active', 'active_slot' => 1, 'expires_at' => $p[':expires'],
                'logged_in_at' => isset($p[':logged_in_at']) ? $p[':logged_in_at'] : date('Y-m-d H:i:s', $this->db->now), 'last_seen_at' => date('Y-m-d H:i:s', $this->db->now),
                'login_method' => $p[':method'], 'simrs_login_id' => $p[':login_id'],
                'logout_reason' => null, 'logout_at' => null, 'replaced_by_login_ref' => null);
            $this->db->registry[$id] = $row; $this->db->inserted_id = $id; $this->affected = 1;
        } elseif (strpos($sql, 'UPDATE simrs_active_sessions') === 0) {
            foreach ($this->db->registry as $id => $row) {
                if ((string)$id !== (string)$p[':id'] || (isset($p[':hash']) && $row['session_token_hash'] !== $p[':hash']) ||
                    (string)$row['active_slot'] !== '1') { continue; }
                if (isset($p[':idle_before']) && strtotime($row['expires_at']) > $this->db->now && strtotime($row['last_seen_at']) > strtotime($p[':idle_before'])) { continue; }
                if (strpos($sql, 'SET last_seen_at') !== false) {
                    if ($row['status'] !== 'active' || strtotime($row['expires_at']) <= $this->db->now) { continue; }
                    $row['last_seen_at'] = date('Y-m-d H:i:s', $this->db->now);
                } else {
                    $row['status'] = 'closed'; $row['active_slot'] = null;
                    $row['logout_at'] = date('Y-m-d H:i:s', $this->db->now);
                    $row['logout_reason'] = isset($p[':reason']) ? $p[':reason'] : 'pindah_pc';
                    if (isset($p[':ref'])) { $row['replaced_by_login_ref'] = $p[':ref']; }
                }
                $this->db->registry[$id] = $row; $this->affected++;
            }
        } elseif (strpos($sql, 'UPDATE q_nonces_simrs') === 0) {
            foreach ($p as $id) {
                if (isset($this->db->nonces[$id]) && $this->db->nonces[$id]['used_at'] === null) {
                    $this->db->nonces[$id]['expired_at'] = date('Y-m-d H:i:s', $this->db->now); $this->affected++;
                }
            }
        } else { throw new Exception('Unexpected synthetic SQL'); }
        return true;
    }
    public function fetch($mode) { return isset($this->rows[$this->position]) ? $this->rows[$this->position++] : false; }
    public function rowCount() { return $this->affected; }
}

class DoctorSsoConnection
{
    public $requests = array(); public $registry = array(); public $nonces = array(); public $manual = array(); public $queries = array();
    public $next_request = 10; public $next_registry = 500; public $inserted_id = '0'; public $now; public $user;
    public $missing = false; public $outage = false; public $lose_cas = false; public $fail_activation_driver = 0;
    public $begun = 0; public $committed = 0; public $rolled_back = 0; public $snapshot = null;
    public function __construct($user) { $this->now = time(); $this->user = $user; }
    public function prepare($sql) { return new DoctorSsoStatement($this, $sql); }
    public function beginTransaction()
    {
        if ($this->snapshot !== null) { throw new Exception('Synthetic nested transaction'); }
        $this->snapshot = array($this->requests, $this->registry, $this->nonces, $this->manual); $this->begun++; return true;
    }
    public function inTransaction() { return $this->snapshot !== null; }
    public function commit() { $this->snapshot = null; $this->committed++; return true; }
    public function rollBack()
    {
        $this->requests = $this->snapshot[0]; $this->registry = $this->snapshot[1]; $this->nonces = $this->snapshot[2]; $this->manual = $this->snapshot[3];
        $this->snapshot = null; $this->rolled_back++; return true;
    }
    public function lastInsertId() { return $this->inserted_id; }
}

class DoctorSsoPrimaryStatement
{
    public $db; public $sql;
    public function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    public function execute($p)
    {
        $this->db->queries[] = array($this->sql, $p);
        if (strpos($this->sql, 'INSERT INTO t_simrs_login') !== false) {
            $this->db->audits++; $this->db->inserted_id = (string)(700 + $this->db->audits);
            if ($this->db->after_audit !== null) { call_user_func($this->db->after_audit); }
        } elseif (strpos($this->sql, 'NAMA_MENU') === false) { throw new Exception('Unexpected synthetic primary SQL'); }
        return true;
    }
    public function fetch($mode) { return false; }
}

class DoctorSsoPrimary
{
    public $audits = 0; public $queries = array(); public $inserted_id = '0'; public $after_audit = null;
    public function prepare($sql) { return new DoctorSsoPrimaryStatement($this, $sql); }
    public function lastInsertId() { return $this->inserted_id; }
}

function doctor_sso_request($browser, $user, $mode = 'doctor', $status = 'approved')
{
    return array('id' => '10', 'login_ref' => $browser['login_ref'], 'browser_token_hash' => arsita_sso_hash($browser['secret']),
        'flow_mode' => $mode, 'status' => $status, 'created_at' => date('Y-m-d H:i:s'), 'expires_at' => date('Y-m-d H:i:s', time() + 600),
        'nonce_id' => 5, 'karyawan_id' => 303, 'pegawai_id_simrs' => $user['PEGAWAI_ID'], 'simrs_user_id' => $user['USER_ID'],
        'modul_id' => $user['MODUL_ID'], 'unit_id' => $user['UNIT_ID'], 'ruang_id' => $user['RUANG_ID'],
        'nama_user' => $user['NAMA_USER'], 'nama_dokter' => $user['NAMA_PEGAWAI'], 'nama_modul' => $user['NAMA_MODUL'],
        'nama_unit' => $user['NAMA_UNIT'], 'nama_ruang' => $user['NAMA_RUANG'], 'st_akses_simrs' => null, 'location_id' => 10,
        'expected_session_id' => null, 'takeover_confirmed' => 0, 'simrs_login_id' => null, 'active_session_id' => null);
}

function doctor_sso_registry($browser, $user, $id = '40')
{
    return array('id' => $id, 'login_ref' => $browser['login_ref'], 'session_token_hash' => arsita_sso_hash($browser['secret']),
        'karyawan_id' => 303, 'pegawai_id_simrs' => $user['PEGAWAI_ID'], 'simrs_user_id' => $user['USER_ID'],
        'modul_id' => $user['MODUL_ID'], 'unit_id' => $user['UNIT_ID'], 'ruang_id' => $user['RUANG_ID'],
        'status' => 'active', 'active_slot' => 1, 'expires_at' => date('Y-m-d H:i:s', time() + 10800),
        'last_seen_at' => date('Y-m-d H:i:s'), 'logout_reason' => null, 'logout_at' => null,
        'replaced_by_login_ref' => null, 'simrs_login_id' => 650, 'login_method' => 'qr');
}

function doctor_sso_session($browser, $user, $grant, $id = '40')
{
    $_SESSION = array('SES_SIMRS_REG' => $user['KUNCI'], 'SES_SIMRS_TIPE_PEGAWAI' => $user['TIPE_PEGAWAI_ID']);
    foreach (array('USER_ID', 'NAMA_USER', 'PEGAWAI_ID', 'MODUL_ID', 'UNIT_ID', 'RUANG_ID') as $key) { $_SESSION['SES_SIMRS_' . $key] = $user[$key]; }
    $_SESSION['ARSITA_QR_GRANT'] = $grant;
    $_SESSION['ARSITA_SSO_ACTIVE'] = array('id' => $id, 'login_ref' => $browser['login_ref'], 'secret' => $browser['secret']);
}

function doctor_sso_throws($callback, $state = null, $restart = null)
{
    try { call_user_func($callback); return false; }
    catch (ArsitaSsoException $e) { return ($state === null || $e->state === $state) && ($restart === null || $e->restart === $restart); }
}

function doctor_sso_rejected($callback)
{
    try { call_user_func($callback); return false; }
    catch (ArsitaQrException $e) { return true; }
}

function doctor_sso_manual_row($pending, $status = 'approved')
{
    $now = time();
    return array_merge($pending['context'], array('id' => $pending['manual_request_id'], 'login_ref' => $pending['login_ref'],
        'karyawan_id' => $pending['karyawan_id'], 'st_akses_simrs' => $pending['st_akses_simrs'],
        'nama_dokter' => 'Fixture Doctor', 'nama_modul' => 'Fixture Module', 'nama_unit' => null, 'nama_ruang' => null,
        'reason' => 'HP tertinggal.', 'status' => $status, 'requested_at' => date('Y-m-d H:i:s', $now - 30),
        'request_expires_at' => date('Y-m-d H:i:s', $pending['expires_at']), 'decided_by_user_id' => 9,
        'decided_by_name' => 'Fixture SDM', 'decided_at' => date('Y-m-d H:i:s', $now - 120), 'decision_note' => 'Fixture approval.',
        'access_expires_at' => date('Y-m-d H:i:s', $now + 3480), 'consumed_at' => null));
}

function doctor_sso_manual_fixture($browser, $doctor, $pending, $active = true)
{
    $db = new DoctorSsoConnection($doctor);
    $db->requests['10'] = doctor_sso_request($browser, $doctor, 'manual');
    $db->requests['10']['expires_at'] = date('Y-m-d H:i:s', $pending['expires_at']);
    $db->manual[$pending['manual_request_id']] = doctor_sso_manual_row($pending);
    if ($active) {
        $other = array('login_ref' => str_repeat('c', 64), 'secret' => str_repeat('d', 64));
        $db->registry['40'] = doctor_sso_registry($other, $doctor);
        $db->registry['40']['nama_modul'] = 'Fixture Existing Module';
        $db->registry['40']['nama_unit'] = null; $db->registry['40']['nama_ruang'] = null;
        $db->registry['40']['client_ip'] = '192.0.2.40'; $db->registry['40']['client_user_agent'] = 'Fixture browser';
        $db->registry['40']['logged_in_at'] = date('Y-m-d H:i:s', time() - 60);
    }
    $_SESSION = array('ARSITA_QR_PENDING' => $pending, 'ARSITA_SSO_BOUND' => $browser);
    return $db;
}

$doctor = array('USER_ID' => '101', 'NAMA_USER' => 'fixture-doctor', 'PEGAWAI_ID' => '202', 'NAMA_PEGAWAI' => 'Fixture Doctor',
    'KUNCI' => md5('fixture-only'), 'MODUL_ID' => '3', 'UNIT_ID' => '0', 'RUANG_ID' => '77', 'NAMA_MODUL' => 'Fixture Module',
    'NAMA_UNIT' => null, 'NAMA_RUANG' => null, 'KELAS_RAWAT' => null, 'BANGSAL' => null, 'ADMIN' => null, 'EKSEKUTIF' => null,
    'TIPE_PEGAWAI_ID' => '1', 'AKTIF' => '1');
$browser = array('login_ref' => str_repeat('b', 64), 'secret' => str_repeat('a', 64), 'nonce_ids' => array(5));
$other_browser = array('login_ref' => str_repeat('c', 64), 'secret' => str_repeat('d', 64));
$approval = array('id' => '10', 'login_ref' => $browser['login_ref']);
$grant = arsita_qr_grant_data($doctor, $approval);
$checks = array(); $_REQUEST = array(); $_SERVER['REQUEST_METHOD'] = 'GET';

$db = new DoctorSsoConnection($doctor);
$checks['both registry tables required'] = arsita_sso_tables_ready($db) && count($db->queries) === 2;
$db->missing = true;
$checks['missing tables return setup fallback'] = arsita_sso_tables_ready($db) === false;
$db->missing = false; $db->outage = true;
try { arsita_sso_tables_ready($db); $checks['DB outage is not schema fallback'] = false; }
catch (PDOException $e) { $checks['DB outage is not schema fallback'] = true; }
$checks['private browser secret must be 64 hex'] = doctor_sso_throws(function () { arsita_sso_hash('bad'); }, 'expired', true);
$checks['browser stores only hashed ownership in request'] = arsita_sso_hash($browser['secret']) !== $browser['secret'];

$db = new DoctorSsoConnection($doctor); $db->requests['10'] = doctor_sso_request($browser, $doctor);
$owned = arsita_sso_owned_row($db, $browser);
$checks['correct browser can read request'] = $owned['login_ref'] === $browser['login_ref'];
$forged = $browser; $forged['secret'] = str_repeat('e', 64);
$checks['same login ref with wrong browser secret denied'] = doctor_sso_throws(function () use ($db, $forged) { arsita_sso_owned_row($db, $forged); }, 'expired', true);
$checks['empty active slot needs no takeover consent'] = arsita_sso_consent_matches($db->requests['10'], false);
$active = doctor_sso_registry($other_browser, $doctor);
$checks['existing session requires explicit confirmation'] = !arsita_sso_consent_matches($db->requests['10'], $active);
$confirmed = $db->requests['10']; $confirmed['expected_session_id'] = '40'; $confirmed['takeover_confirmed'] = 1;
$checks['confirmation tied to exact active session'] = arsita_sso_consent_matches($confirmed, $active);
$active['id'] = '41';
$checks['confirmation does not cover a newer active session'] = !arsita_sso_consent_matches($confirmed, $active);
$checks['grant snapshot preserves raw zero unit and unresolved room'] = arsita_sso_grant_matches($db->requests['10'], $grant);
$changed_grant = $grant; $changed_grant['context']['ruang_id'] = 78;
$checks['different room cannot activate request'] = !arsita_sso_grant_matches($db->requests['10'], $changed_grant);
$changed_grant = $grant; $changed_grant['login_ref'] = $other_browser['login_ref'];
$checks['different login ref cannot activate request'] = !arsita_sso_grant_matches($db->requests['10'], $changed_grant);

$claimed = arsita_sso_claim_finalization($db, $browser);
$checks['approved request claims durable finalizing before audit'] = $claimed['state'] === 'ready' && $db->requests['10']['status'] === 'finalizing' && $db->committed === 1;
$second = arsita_sso_claim_finalization($db, $browser);
$checks['second poll cannot claim finalizing again'] = $second['state'] === 'finalizing';
$db->requests['10']['status'] = 'approved'; $db->requests['10']['expires_at'] = date('Y-m-d H:i:s', time() - 1);
$checks['expired approval cannot reach primary audit'] = doctor_sso_throws(function () use ($db, $browser) { arsita_sso_claim_finalization($db, $browser); }, 'expired', true);
$db->requests['10'] = doctor_sso_request($browser, $doctor); $db->lose_cas = true;
$checks['lost finalization CAS fails closed'] = doctor_sso_throws(function () use ($db, $browser) { arsita_sso_claim_finalization($db, $browser); }, 'finalizing');

$db = new DoctorSsoConnection($doctor); $db->requests['10'] = doctor_sso_request($browser, $doctor);
$db->registry['40'] = doctor_sso_registry($other_browser, $doctor);
$checks['preaudit takeover without consent requests confirmation'] = doctor_sso_throws(function () use ($db, $browser) { arsita_sso_claim_finalization($db, $browser); }, 'needs_confirmation', false);
$checks['preaudit conflict preserves old active session'] = $db->registry['40']['status'] === 'active' && $db->requests['10']['status'] === 'needs_confirmation' && $db->requests['10']['simrs_login_id'] === null;
$db->requests['10'] = doctor_sso_request($browser, $doctor, 'legacy');
$checks['legacy QR cannot silently displace another PC'] = doctor_sso_throws(function () use ($db, $browser) { arsita_sso_claim_finalization($db, $browser); }, 'expired', true) && $db->requests['10']['status'] === 'failed';
$db->requests['10'] = doctor_sso_request($browser, $doctor, 'manual');
$checks['manual conflict requests doctor confirmation without replacing old session'] = doctor_sso_throws(function () use ($db, $browser) { arsita_sso_claim_finalization($db, $browser); }, 'needs_confirmation', false) && $db->registry['40']['status'] === 'active' && $db->requests['10']['status'] === 'needs_confirmation';

// A PC appears between the precheck and the primary audit callback.
$db = new DoctorSsoConnection($doctor); $db->requests['10'] = doctor_sso_request($browser, $doctor); $_SESSION = array();
arsita_sso_claim_finalization($db, $browser);
$pdo = new DoctorSsoPrimary();
$pdo->after_audit = function () use ($db, $other_browser, $doctor) { $db->registry['40'] = doctor_sso_registry($other_browser, $doctor); };
$activate = function ($id, $data) use ($db, $browser) { arsita_sso_activate($db, $browser, $id, $data); };
$checks['postaudit conflict requests confirmation without full session'] = doctor_sso_throws(function () use ($doctor, $approval, $activate) { arsita_qr_finish_login_internal($doctor, $approval, $activate); }, 'needs_confirmation', false) && !isset($_SESSION['SES_SIMRS_REG']);
$checks['primary audit ID survives registry conflict'] = $pdo->audits === 1 && (string)$db->requests['10']['simrs_login_id'] === '701' && $db->registry['40']['status'] === 'active';
// The phone confirms the new exact session. Resume with the persisted primary ID.
$db->requests['10']['status'] = 'approved'; $db->requests['10']['expected_session_id'] = '40'; $db->requests['10']['takeover_confirmed'] = 1;
$resumed = arsita_sso_claim_finalization($db, $browser); $pdo->after_audit = null;
arsita_qr_finish_login_internal($doctor, $approval, $activate, $resumed['row']['simrs_login_id']);
$checks['reconfirmation resumes without duplicate primary audit'] = $pdo->audits === 1 && (string)$db->requests['10']['simrs_login_id'] === '701';
$checks['approved takeover closes old session with reason'] = $db->registry['40']['status'] === 'closed' && $db->registry['40']['active_slot'] === null && $db->registry['40']['logout_reason'] === 'pindah_pc';
$checks['old session records replacement reference'] = $db->registry['40']['replaced_by_login_ref'] === $browser['login_ref'];
$checks['new registry and request link same primary audit'] = $db->requests['10']['status'] === 'completed' && (string)$db->registry['500']['simrs_login_id'] === '701' && (string)$db->requests['10']['active_session_id'] === '500';
$checks['full application session begins only after registry success'] = isset($_SESSION['SES_SIMRS_REG'], $_SESSION['ARSITA_SSO_ACTIVE']) && $_SESSION['SES_SIMRS_USER_ID'] === $doctor['USER_ID'];
$checks['private token is hashed in registry'] = $db->registry['500']['session_token_hash'] === arsita_sso_hash($browser['secret']) && $db->registry['500']['session_token_hash'] !== $browser['secret'];
$checks['one person active across accounts'] = count(array_filter($db->registry, function ($row) { return (string)$row['active_slot'] === '1'; })) === 1;
$replayed = arsita_sso_claim_finalization($db, $browser);
$checks['completed request cannot be claimed for another audit'] = $replayed['state'] === 'completed';
$checks['registry accepts matching session context'] = arsita_sso_local_registry($db);
$_SESSION['ARSITA_SSO_PENDING'] = $browser;
$completed_cancel = arsita_sso_cancel($db);
$checks['cancel after completed login redirects to owned active session'] = $completed_cancel['state'] === 'approved' && $db->requests['10']['status'] === 'completed' && $db->registry['500']['status'] === 'active';
unset($_SESSION['SES_SIMRS_REG']); $_SESSION['ARSITA_SSO_PENDING'] = $browser;
$checks['cancel cannot report success after completed login loses local session'] = doctor_sso_throws(function () use ($db) { arsita_sso_cancel($db); }, 'expired', true) && $db->requests['10']['status'] === 'completed';
$_SESSION['SES_SIMRS_REG'] = $doctor['KUNCI']; unset($_SESSION['ARSITA_SSO_PENDING']);
$db->registry['500']['last_seen_at'] = date('Y-m-d H:i:s', time() - 60);
$absolute_expiry = $db->registry['500']['expires_at']; arsita_sso_local_registry($db, true);
$checks['heartbeat refreshes last seen only'] = strtotime($db->registry['500']['last_seen_at']) >= time() - 1 && $db->registry['500']['expires_at'] === $absolute_expiry;
$_SESSION['SES_SIMRS_RUANG_ID'] = '78';
$tamper_db = clone $db;
$checks['session room tampering rejected by registry guard'] = !arsita_sso_local_registry($tamper_db);
$checks['invalid context closes only its matched registry token'] = $tamper_db->registry['500']['active_slot'] === null && $db->registry['500']['status'] === 'active';
$_SESSION['SES_SIMRS_RUANG_ID'] = '77'; $_SESSION['ARSITA_SSO_ACTIVE']['secret'] = str_repeat('e', 64);
$checks['copied registry ID without private token rejected'] = !arsita_sso_local_registry($db);
$_SESSION['ARSITA_SSO_ACTIVE']['secret'] = $browser['secret'];
arsita_sso_logout('logout', $db);
$checks['explicit logout closes only owned token with canonical reason'] = $db->registry['500']['status'] === 'closed' && $db->registry['500']['logout_reason'] === 'logout_manual';
$checks['old PC token fails on its next request'] = !arsita_sso_local_registry($db);

// Retryable storage races must not strand a request after its primary audit exists.
foreach (array(1062, 1205, 1213) as $driver) {
    $race = new DoctorSsoConnection($doctor); $race->requests['10'] = doctor_sso_request($browser, $doctor, 'doctor', 'finalizing');
    $race->registry['40'] = doctor_sso_registry($other_browser, $doctor);
    $race->requests['10']['expected_session_id'] = '40'; $race->requests['10']['takeover_confirmed'] = 1;
    $race->fail_activation_driver = $driver; $_SESSION = array();
    $checks['activation concurrency ' . $driver . ' becomes resumable confirmation'] = doctor_sso_throws(function () use ($race, $browser, $grant) { arsita_sso_activate($race, $browser, 701, $grant); }, 'needs_confirmation', false) &&
        $race->requests['10']['status'] === 'needs_confirmation' && (string)$race->requests['10']['simrs_login_id'] === '701';
    $checks['activation concurrency ' . $driver . ' rolls back old PC closure'] = $race->registry['40']['status'] === 'active' && !isset($race->registry['500']) && !isset($_SESSION['ARSITA_SSO_ACTIVE']);
}
$race = new DoctorSsoConnection($doctor); $race->requests['10'] = doctor_sso_request($browser, $doctor, 'legacy', 'finalizing'); $race->fail_activation_driver = 1062;
$checks['legacy storage race fails without silent takeover'] = doctor_sso_throws(function () use ($race, $browser, $grant) { arsita_sso_activate($race, $browser, 701, $grant); }, 'expired', true) && $race->requests['10']['status'] === 'failed';

// Guard updates history when absolute or idle deadlines elapse.
foreach (array('kedaluwarsa', 'timeout') as $reason) {
    $expired_db = new DoctorSsoConnection($doctor); $expired_db->registry['40'] = doctor_sso_registry($browser, $doctor);
    doctor_sso_session($browser, $doctor, $grant);
    if ($reason === 'kedaluwarsa') { $expired_db->registry['40']['expires_at'] = date('Y-m-d H:i:s', time() - 1); }
    else { $expired_db->registry['40']['last_seen_at'] = date('Y-m-d H:i:s', time() - 10801); }
    arsita_sso_guard($expired_db);
    $checks['guard records ' . $reason . ' and clears full session'] = $expired_db->registry['40']['logout_reason'] === $reason && $expired_db->registry['40']['active_slot'] === null && !isset($_SESSION['SES_SIMRS_REG'], $_SESSION['ARSITA_QR_GRANT'], $_SESSION['ARSITA_SSO_ACTIVE']);
}
$guard_db = new DoctorSsoConnection($doctor);
doctor_sso_session($browser, $doctor, $grant); unset($_SESSION['ARSITA_SSO_ACTIVE']);
arsita_sso_guard($guard_db);
$checks['unregistered doctor grant cannot bypass new registry'] = !isset($_SESSION['SES_SIMRS_REG']) && !empty($_SESSION['ARSITA_QR_REQUIRED']);
$guard_db->missing = true; doctor_sso_session($browser, $doctor, $grant); unset($_SESSION['ARSITA_SSO_ACTIVE']); arsita_sso_guard($guard_db);
$checks['old QR fallback remains when tables are absent'] = isset($_SESSION['SES_SIMRS_REG']);
$guard_db->outage = true; $guard_db->missing = false; arsita_sso_guard($guard_db);
$checks['registry outage fails closed for doctor'] = !isset($_SESSION['SES_SIMRS_REG']);
$_SESSION = array('SES_SIMRS_REG' => 'fixture-staff', 'SES_SIMRS_TIPE_PEGAWAI' => '6'); $before = count($guard_db->queries); arsita_sso_guard($guard_db);
$checks['ordinary staff login does not query registry'] = isset($_SESSION['SES_SIMRS_REG']) && count($guard_db->queries) === $before;

// Manual registry bridge keeps the original deadline and consent policy.
$manual_db = new DoctorSsoConnection($doctor); $_SESSION = array();
$pending = array('login_ref' => $browser['login_ref'], 'csrf' => str_repeat('e', 64), 'created_at' => time(),
    'expires_at' => time() + 520, 'user' => $doctor, 'context' => arsita_qr_context($doctor),
    'karyawan_id' => 303, 'st_akses_simrs' => null, 'manual_request_id' => '90');
$manual_db->beginTransaction(); arsita_sso_manual_bridge($pending, $manual_db); $manual_db->commit();
$checks['manual bridge created inside caller transaction'] = count($manual_db->requests) === 1 && $manual_db->requests['10']['flow_mode'] === 'manual' && strtotime($manual_db->requests['10']['expires_at']) === $pending['expires_at'];
$checks['manual bridge retains authoritative account unit room'] = (string)$manual_db->requests['10']['simrs_user_id'] === '101' && $manual_db->requests['10']['unit_id'] === 0 && $manual_db->requests['10']['ruang_id'] === 77;
$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
$manual_choice = arsita_sso_before_manual_claim($pending, $manual_db);
$checks['manual approval waits for doctor choice when another session is active'] = $manual_choice['state'] === 'needs_confirmation' && $manual_db->registry['40']['status'] === 'active';
$checks['waiting for doctor leaves SDM approval unconsumed and no application session'] = $manual_db->manual['90']['status'] === 'approved' && $manual_db->manual['90']['consumed_at'] === null && !isset($_SESSION['SES_SIMRS_REG']);
$checks['manual confirmation exposes public prior device without private tokens'] = isset($manual_choice['active_session']['id'], $manual_choice['active_session']['client_ip']) && (string)$manual_choice['active_session']['id'] === '40' && !isset($manual_choice['active_session']['session_token_hash'], $manual_choice['active_session']['browser_token_hash']);
$manual_lock_queries = array_values(array_filter($manual_db->queries, function ($query) { return strpos($query[0], 'FOR UPDATE') !== false; }));
$checks['manual preclaim locks approval before owned browser and active slot'] = count($manual_lock_queries) >= 3 && strpos($manual_lock_queries[0][0], 'simrs_access_manual_requests') !== false && strpos($manual_lock_queries[1][0], 'simrs_login_requests') !== false && strpos($manual_lock_queries[2][0], 'simrs_active_sessions') !== false;

// Only an explicit doctor action in this browser may authorize manual takeover.
$manual_choice = arsita_sso_before_manual_claim($_SESSION['ARSITA_QR_PENDING'], $manual_db, '40', false);
$checks['session ID without explicit confirmation cannot replace session'] = $manual_choice['state'] === 'needs_confirmation' && (string)$manual_db->requests['10']['takeover_confirmed'] === '0';
$manual_choice = arsita_sso_before_manual_claim($_SESSION['ARSITA_QR_PENDING'], $manual_db, '40', true);
$checks['doctor exact session consent makes manual approval ready'] = $manual_choice['state'] === 'ready' && (string)$manual_db->requests['10']['expected_session_id'] === '40' && (string)$manual_db->requests['10']['takeover_confirmed'] === '1' && isset($_SESSION['ARSITA_QR_PENDING']['manual_takeover_session']) && (string)$_SESSION['ARSITA_QR_PENDING']['manual_takeover_session'] === '40';
$checks['doctor confirmation alone does not close session consume permission or create audit'] = $manual_db->registry['40']['status'] === 'active' && $manual_db->manual['90']['status'] === 'approved' && $manual_db->requests['10']['simrs_login_id'] === null && !isset($_SESSION['SES_SIMRS_REG']);
$manual_choice = arsita_sso_before_manual_claim($_SESSION['ARSITA_QR_PENDING'], $manual_db);
$checks['later poll retains doctor consent for the exact same device'] = $manual_choice['state'] === 'ready' && $manual_db->registry['40']['status'] === 'active';
unset($_SESSION['ARSITA_QR_PENDING']['manual_takeover_session']);
$checks['manual finalization rechecks private doctor consent rather than SDM row alone'] = doctor_sso_throws(function () use ($manual_db, $browser) { arsita_sso_claim_finalization($manual_db, $browser); }, 'needs_confirmation', false) && $manual_db->registry['40']['status'] === 'active' && $manual_db->requests['10']['simrs_login_id'] === null;

$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
$manual_db->requests['10']['expected_session_id'] = '40'; $manual_db->requests['10']['takeover_confirmed'] = 1;
$manual_choice = arsita_sso_before_manual_claim($pending, $manual_db);
$checks['previous SDM checkbox cannot substitute for doctor desktop consent'] = $manual_choice['state'] === 'needs_confirmation' && (string)$manual_db->requests['10']['takeover_confirmed'] === '0' && $manual_db->registry['40']['status'] === 'active';

$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
arsita_sso_before_manual_claim($pending, $manual_db);
$manual_db->registry['40']['active_slot'] = null; $manual_db->registry['40']['status'] = 'closed';
$manual_db->registry['41'] = doctor_sso_registry($other_browser, $doctor, '41');
$manual_choice = arsita_sso_before_manual_claim($_SESSION['ARSITA_QR_PENDING'], $manual_db, '40', true);
$checks['changed active session refreshes warning instead of accepting stale click'] = $manual_choice['state'] === 'needs_confirmation' && (string)$manual_choice['active_session']['id'] === '41' && (string)$manual_db->requests['10']['takeover_confirmed'] === '0' && $manual_db->registry['41']['status'] === 'active' && $manual_db->manual['90']['status'] === 'approved';
$manual_choice = arsita_sso_before_manual_claim($_SESSION['ARSITA_QR_PENDING'], $manual_db, '41', true);
$checks['fresh doctor choice can confirm the newer exact session'] = $manual_choice['state'] === 'ready' && (string)$manual_db->requests['10']['expected_session_id'] === '41' && $manual_db->registry['41']['status'] === 'active';

$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending, false);
$manual_choice = arsita_sso_before_manual_claim($pending, $manual_db);
$checks['SDM approved manual login without active device needs no takeover prompt'] = $manual_choice['state'] === 'ready' && $manual_db->manual['90']['consumed_at'] === null;
$manual_db->requests['10']['status'] = 'finalizing';
$manual_choice = arsita_sso_before_manual_claim($_SESSION['ARSITA_QR_PENDING'], $manual_db);
$checks['manual poll cannot claim a second finalization'] = $manual_choice['state'] === 'finalizing' && $manual_db->requests['10']['status'] === 'finalizing';

foreach (array('pending', 'rejected', 'cancelled') as $manual_bad_status) {
    $manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
    $manual_db->manual['90']['status'] = $manual_bad_status;
    $checks['manual ' . $manual_bad_status . ' approval cannot be confirmed'] = doctor_sso_rejected(function () use ($pending, $manual_db) { arsita_sso_before_manual_claim($pending, $manual_db, '40', true); }) && $manual_db->registry['40']['status'] === 'active' && $manual_db->manual['90']['consumed_at'] === null;
}
foreach (array('request_expires_at', 'access_expires_at') as $manual_deadline_field) {
    $manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
    $manual_db->manual['90'][$manual_deadline_field] = date('Y-m-d H:i:s', time() - 1);
    $checks['expired manual ' . $manual_deadline_field . ' denies doctor confirmation'] = doctor_sso_rejected(function () use ($pending, $manual_db) { arsita_sso_before_manual_claim($pending, $manual_db, '40', true); }) && $manual_db->registry['40']['status'] === 'active';
}
$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
$_SESSION['ARSITA_SSO_BOUND']['secret'] = str_repeat('f', 64);
$checks['manual confirmation cannot use another private browser token'] = doctor_sso_rejected(function () use ($pending, $manual_db) { arsita_sso_before_manual_claim($pending, $manual_db, '40', true); }) && $manual_db->registry['40']['status'] === 'active';
$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
$checks['manual confirmation rejects malformed session ID'] = doctor_sso_rejected(function () use ($pending, $manual_db) { arsita_sso_before_manual_claim($pending, $manual_db, array('40'), true); }) && $manual_db->registry['40']['status'] === 'active';
$checks['manual confirmation rejects nonboolean internal consent'] = doctor_sso_rejected(function () use ($pending, $manual_db) { arsita_sso_before_manual_claim($pending, $manual_db, '40', 'true'); }) && $manual_db->registry['40']['status'] === 'active';
foreach (array('simrs_user_id', 'pegawai_id_simrs', 'karyawan_id', 'modul_id', 'unit_id', 'ruang_id', 'nama_user') as $manual_identity_field) {
    $manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
    $manual_db->manual['90'][$manual_identity_field] = $manual_identity_field === 'nama_user' ? 'Other account' : 999;
    $checks['manual confirmation rejects different approval ' . $manual_identity_field] = doctor_sso_rejected(function () use ($pending, $manual_db) { arsita_sso_before_manual_claim($pending, $manual_db, '40', true); }) && $manual_db->registry['40']['status'] === 'active';
}
$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
$manual_db->requests['10']['unit_id'] = 999;
$checks['manual confirmation rejects a changed browser request account context'] = doctor_sso_rejected(function () use ($pending, $manual_db) { arsita_sso_before_manual_claim($pending, $manual_db, '40', true); }) && $manual_db->registry['40']['status'] === 'active';
$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
$manual_db->lose_cas = true;
$checks['manual lost doctor consent CAS fails without closing old session'] = doctor_sso_rejected(function () use ($pending, $manual_db) { arsita_sso_before_manual_claim($pending, $manual_db, '40', true); }) && $manual_db->registry['40']['status'] === 'active' && $manual_db->manual['90']['status'] === 'approved';

// A consumed approval can resume only with its original private browser grant.
$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
arsita_sso_before_manual_claim($pending, $manual_db, '40', true);
$saved_pending = $_SESSION['ARSITA_QR_PENDING'];
$saved_deadline = arsita_qr_manual_deadline($manual_db->manual['90']);
$saved_pending['manual_grant'] = array_merge($saved_deadline, array('kind' => 'manual', 'id' => '90', 'login_ref' => $pending['login_ref'], 'karyawan_id' => 303, 'st_akses_simrs' => null));
$manual_db->manual['90']['status'] = 'consumed'; $manual_db->manual['90']['consumed_at'] = date('Y-m-d H:i:s');
$_SESSION['ARSITA_QR_PENDING'] = $saved_pending;
$manual_choice = arsita_sso_before_manual_claim($saved_pending, $manual_db);
$checks['same consumed manual approval can resume its exact saved browser grant'] = $manual_choice['state'] === 'ready' && $manual_db->manual['90']['status'] === 'consumed' && $saved_pending['manual_grant']['expires_at'] === $saved_deadline['expires_at'];
$unsaved_pending = $saved_pending; unset($unsaved_pending['manual_grant']); $_SESSION['ARSITA_QR_PENDING'] = $unsaved_pending;
$checks['consumed approval without saved private grant cannot be replayed'] = doctor_sso_rejected(function () use ($unsaved_pending, $manual_db) { arsita_sso_before_manual_claim($unsaved_pending, $manual_db); }) && $manual_db->registry['40']['status'] === 'active';
$forged_pending = $saved_pending; $forged_pending['manual_grant']['id'] = '91'; $_SESSION['ARSITA_QR_PENDING'] = $forged_pending;
$checks['consumed approval rejects a different saved approval ID'] = doctor_sso_rejected(function () use ($forged_pending, $manual_db) { arsita_sso_before_manual_claim($forged_pending, $manual_db); }) && $manual_db->registry['40']['status'] === 'active';
$forged_pending = $saved_pending; $forged_pending['manual_grant']['expires_at']++;
$_SESSION['ARSITA_QR_PENDING'] = $forged_pending;
$checks['consumed approval resume cannot renew original grant deadline'] = doctor_sso_rejected(function () use ($forged_pending, $manual_db) { arsita_sso_before_manual_claim($forged_pending, $manual_db); }) && $manual_db->registry['40']['status'] === 'active';

$manual_db = doctor_sso_manual_fixture($browser, $doctor, $pending);
arsita_sso_before_manual_claim($pending, $manual_db);
$manual_db->beginTransaction(); arsita_sso_cancel_bound($pending, $manual_db); $manual_db->commit();
$checks['doctor can cancel takeover while previous active device stays signed in'] = $manual_db->requests['10']['status'] === 'cancelled' && $manual_db->registry['40']['status'] === 'active' && $manual_db->manual['90']['consumed_at'] === null;
$manual_approval = array('kind' => 'manual', 'id' => '90', 'login_ref' => $browser['login_ref'], 'approved_at' => time() - 120,
    'access_expires_at' => time() + 3480, 'expires_at' => time() + 3480);
$manual_grant = arsita_qr_grant_data($doctor, $manual_approval);
$manual_db = new DoctorSsoConnection($doctor); $manual_db->requests['10'] = doctor_sso_request($browser, $doctor, 'manual', 'finalizing'); $_SESSION = array();
arsita_sso_activate($manual_db, $browser, 701, $manual_grant);
$checks['manual registry expires at approval deadline not consumption plus hour'] = $manual_db->registry['500']['login_method'] === 'manual' && strtotime($manual_db->registry['500']['expires_at']) === $manual_approval['access_expires_at'];
$checks['manual success uses registry without fabricated QR log'] = count(array_filter($manual_db->queries, function ($query) { return strpos($query[0], 'simrs_access_logs') !== false; })) === 0;

// A device can appear after consumption or after the primary-server audit.
// Manual approval must then return to the doctor instead of silently replacing it.
$manual_db = new DoctorSsoConnection($doctor);
$manual_db->requests['10'] = doctor_sso_request($browser, $doctor, 'manual'); $_SESSION = array();
arsita_sso_claim_finalization($manual_db, $browser);
$pdo = new DoctorSsoPrimary();
$pdo->after_audit = function () use ($manual_db, $other_browser, $doctor) { $manual_db->registry['40'] = doctor_sso_registry($other_browser, $doctor); };
$manual_activate = function ($id, $data) use ($manual_db, $browser) { arsita_sso_activate($manual_db, $browser, $id, $data); };
$checks['manual device appearing after audit asks doctor without granting session'] = doctor_sso_throws(function () use ($doctor, $manual_approval, $manual_activate) { arsita_qr_finish_login_internal($doctor, $manual_approval, $manual_activate); }, 'needs_confirmation', false) && !isset($_SESSION['SES_SIMRS_REG']) && $manual_db->registry['40']['status'] === 'active';
$checks['manual post-audit conflict preserves original primary audit ID'] = $pdo->audits === 1 && (string)$manual_db->requests['10']['simrs_login_id'] === '701' && $manual_db->requests['10']['status'] === 'needs_confirmation';
$manual_db->requests['10']['status'] = 'approved'; $manual_db->requests['10']['expected_session_id'] = '40'; $manual_db->requests['10']['takeover_confirmed'] = 1;
$_SESSION['ARSITA_QR_PENDING'] = $pending; $_SESSION['ARSITA_QR_PENDING']['manual_takeover_session'] = '40';
$manual_resumed = arsita_sso_claim_finalization($manual_db, $browser); $pdo->after_audit = null;
arsita_qr_finish_login_internal($doctor, $manual_approval, $manual_activate, $manual_resumed['row']['simrs_login_id']);
$checks['doctor manual reconfirmation resumes without duplicate primary audit'] = $pdo->audits === 1 && $manual_db->requests['10']['status'] === 'completed' && $manual_db->registry['500']['login_method'] === 'manual' && (string)$manual_db->registry['500']['simrs_login_id'] === '701';
$checks['manual confirmed activation alone closes previous device and records replacement'] = $manual_db->registry['40']['status'] === 'closed' && $manual_db->registry['40']['logout_reason'] === 'pindah_pc' && $manual_db->registry['40']['replaced_by_login_ref'] === $browser['login_ref'] && isset($_SESSION['SES_SIMRS_REG']);

foreach (array(1062, 1205, 1213) as $manual_driver) {
    $manual_race = new DoctorSsoConnection($doctor);
    $manual_race->requests['10'] = doctor_sso_request($browser, $doctor, 'manual', 'finalizing');
    $manual_race->registry['40'] = doctor_sso_registry($other_browser, $doctor);
    $manual_race->requests['10']['expected_session_id'] = '40'; $manual_race->requests['10']['takeover_confirmed'] = 1;
    $manual_race->fail_activation_driver = $manual_driver; $_SESSION = array('ARSITA_QR_PENDING' => $pending);
    $_SESSION['ARSITA_QR_PENDING']['manual_takeover_session'] = '40';
    $checks['manual activation storage race ' . $manual_driver . ' preserves audit and asks doctor'] = doctor_sso_throws(function () use ($manual_race, $browser, $manual_grant) { arsita_sso_activate($manual_race, $browser, 701, $manual_grant); }, 'needs_confirmation', false) && $manual_race->requests['10']['status'] === 'needs_confirmation' && (string)$manual_race->requests['10']['simrs_login_id'] === '701';
    $checks['manual activation storage race ' . $manual_driver . ' rolls back prior device closure'] = $manual_race->registry['40']['status'] === 'active' && !isset($manual_race->registry['500']) && !isset($_SESSION['SES_SIMRS_REG']) && !isset($_SESSION['ARSITA_SSO_ACTIVE']);
}

// SDM/PHP and the shared DB can be a few seconds ahead of the SIMRS clock.
// The tolerated future decision must retain the original absolute deadline.
$manual_clock_now = time();
foreach (array(1, 3, 15) as $manual_clock_ahead) {
    $manual_clock_deadline = $manual_clock_now + $manual_clock_ahead + 3600;
    $manual_clock_approval = array('kind' => 'manual', 'id' => '90', 'login_ref' => $browser['login_ref'],
        'approved_at' => $manual_clock_now + $manual_clock_ahead, 'expires_at' => $manual_clock_deadline,
        'access_expires_at' => $manual_clock_deadline);
    $manual_clock_grant = arsita_qr_grant_data($doctor, $manual_clock_approval, $manual_clock_now);
    $manual_clock_db = new DoctorSsoConnection($doctor);
    $manual_clock_db->requests['10'] = doctor_sso_request($browser, $doctor, 'manual', 'finalizing');
    $_SESSION = array();
    arsita_sso_activate($manual_clock_db, $browser, 701, $manual_clock_grant);
    $checks['manual bridge accepts bounded approval clock ahead ' . $manual_clock_ahead] =
        $manual_clock_db->requests['10']['status'] === 'completed' && $manual_clock_db->registry['500']['login_method'] === 'manual';
    $checks['manual bridge never renews deadline for clock ahead ' . $manual_clock_ahead] =
        strtotime($manual_clock_db->registry['500']['expires_at']) === $manual_clock_deadline;
}
$manual_clock_approval['approved_at'] = $manual_clock_now + 16;
try {
    arsita_qr_grant_data($doctor, $manual_clock_approval, $manual_clock_now);
    $checks['manual bridge cannot receive grant beyond 15-second clock tolerance'] = false;
} catch (ArsitaQrException $manual_clock_failure) {
    $checks['manual bridge cannot receive grant beyond 15-second clock tolerance'] = $manual_clock_failure->restart;
}

// Cancel updates only browser-owned requests and expires unconsumed nonce IDs.
$cancel_db = new DoctorSsoConnection($doctor); $cancel_db->requests['10'] = doctor_sso_request($browser, $doctor, 'doctor', 'claimed');
$cancel_db->nonces[5] = array('expired_at' => date('Y-m-d H:i:s', time() + 23), 'used_at' => null);
$_SESSION = array('ARSITA_SSO_PENDING' => $browser);
$cancelled = arsita_sso_cancel($cancel_db);
$checks['cancelled browser request cannot later finalize'] = $cancelled['state'] === 'cancelled' && $cancel_db->requests['10']['status'] === 'cancelled' && !isset($_SESSION['ARSITA_SSO_PENDING']);
$checks['cancel expires nonce without claiming a phone scan'] = strtotime($cancel_db->nonces[5]['expired_at']) <= time() && $cancel_db->nonces[5]['used_at'] === null;
$cancel_db->requests['10']['status'] = 'finalizing'; $_SESSION = array('ARSITA_SSO_PENDING' => $browser);
$checks['cancel cannot interrupt durable finalization'] = doctor_sso_throws(function () use ($cancel_db) { arsita_sso_cancel($cancel_db); }, 'finalizing') && $cancel_db->requests['10']['status'] === 'finalizing';
$cancel_db->requests['10']['status'] = 'approved'; $_SESSION['ARSITA_SSO_BOUND'] = $browser;
$cancel_db->beginTransaction(); arsita_sso_cancel_bound($pending, $cancel_db); $cancel_db->commit();
$checks['legacy manual cancel closes its owned bridge'] = $cancel_db->requests['10']['status'] === 'cancelled';
$cancel_db->requests['10']['status'] = 'approved'; $_SESSION['ARSITA_SSO_BOUND'] = $other_browser;
$cancel_db->beginTransaction(); arsita_sso_cancel_bound($pending, $cancel_db); $cancel_db->commit();
$checks['cancel cannot close another browser bridge'] = $cancel_db->requests['10']['status'] === 'approved';

// Compact password-bound QR shares the seven-field doctor protocol. All names,
// account permissions and module context remain in the owned server request.
$compact_now = time();
$compact_token = arsita_sso_qr_token($browser['login_ref'], 12345, str_repeat('b', 24), $compact_now, $compact_now + 23, str_repeat('a', 64));
$compact_parts = explode('.', $compact_token);
$compact_json = base64_decode(strtr($compact_parts[0], '-_', '+/'));
$compact_payload = json_decode($compact_json, true);
$checks['compact QR has exactly the same seven fields as doctor login'] = array_keys($compact_payload) === array('v', 'purpose', 'login_ref', 'nonce_id', 'nonce', 'iat', 'exp') && $compact_payload['purpose'] === 'simrs_doctor_login';
$checks['compact QR preserves signature and original 23 second deadline'] = $compact_parts[1] === hash_hmac('sha256', $compact_json, str_repeat('a', 64)) && $compact_payload['exp'] === $compact_now + 23;
$checks['compact QR excludes account and module names'] = strpos($compact_json, 'nama_user') === false && strpos($compact_json, 'karyawan_id') === false && strpos($compact_json, 'modul_id') === false;
$rich = array_merge($compact_payload, array('session_exp' => $compact_now + 600, 'karyawan_id' => 303,
    'pegawai_id_simrs' => 202, 'simrs_user_id' => 101, 'nama_user' => 'fixture-doctor', 'nama_dokter' => 'Fixture Doctor',
    'modul_id' => 3, 'nama_modul' => 'Fixture Module', 'unit_id' => 0, 'nama_unit' => '', 'ruang_id' => 77,
    'nama_ruang' => '', 'location_id' => 10));
$rich_json = json_encode($rich);
$rich_token = rtrim(strtr(base64_encode($rich_json), '+/', '-_'), '=') . '.' . str_repeat('a', 64);
$checks['compact QR has fewer modules than prior rich token'] = count(arsita_qr_matrix($compact_token)) < count(arsita_qr_matrix($rich_token));
$checks['compact QR rejects unconfigured signature secret'] = doctor_sso_throws(function () use ($browser, $compact_now) { arsita_sso_qr_token($browser['login_ref'], 1, str_repeat('b', 24), $compact_now, $compact_now + 23, ''); });

$bound_pending = array('login_ref' => $browser['login_ref'], 'csrf' => str_repeat('e', 64), 'created_at' => time(),
    'expires_at' => time() + 520, 'user' => $doctor, 'context' => arsita_qr_context($doctor),
    'karyawan_id' => 303, 'st_akses_simrs' => null, 'last_issue_at' => 0, 'nonce_ids' => array());
$bound_db = new DoctorSsoConnection($doctor);
$_SESSION = array('ARSITA_QR_PENDING' => $bound_pending);
$bound_qr = arsita_sso_bound_issue($bound_pending, array('karyawanid' => 303, 'ST_AKSES_SIMRS' => null), $bound_db);
$bound_browser = $_SESSION['ARSITA_SSO_BOUND'];
$bound_pending = $_SESSION['ARSITA_QR_PENDING'];
$checks['bound issue keeps full account snapshot on server'] = $bound_db->requests['10']['flow_mode'] === 'legacy' && $bound_db->requests['10']['status'] === 'waiting' && (string)$bound_db->requests['10']['simrs_user_id'] === '101' && $bound_db->requests['10']['unit_id'] === 0 && $bound_db->requests['10']['ruang_id'] === 77;
$checks['bound issue creates one pending request and unused nonce'] = count($bound_db->requests) === 1 && count($bound_db->nonces) === 1 && $bound_db->nonces['1000']['used_at'] === null && $bound_db->requests['10']['nonce_id'] === 1000;
$checks['bound issue exposes no names in QR response'] = isset($bound_qr['matrix']) && !isset($bound_qr['nama_user'], $bound_qr['nama_dokter']) && $bound_qr['state'] === 'pending';
$checks['bound issue preserves deadline and marks only QR pending session'] = $bound_qr['session_expires_at'] === $bound_pending['expires_at'] && !empty($bound_pending['sso_bound']) && !isset($_SESSION['ARSITA_SSO_PENDING'], $_SESSION['SES_SIMRS_REG']);
$checks['bound row uses private browser hash instead of secret'] = $bound_db->requests['10']['browser_token_hash'] === arsita_sso_hash($bound_browser['secret']) && $bound_db->requests['10']['browser_token_hash'] !== $bound_browser['secret'];
// Matrix encoding over the network share may itself outlast the two-second
// issuance interval. Exercise the rate limiter with a fresh fixture timestamp.
$bound_pending['last_issue_at'] = time();
$checks['bound rate limit rolls back without extra nonce or request'] = doctor_sso_throws(function () use ($bound_pending, $bound_db) { arsita_sso_bound_issue($bound_pending, array('karyawanid' => 303, 'ST_AKSES_SIMRS' => null), $bound_db); }) && count($bound_db->nonces) === 1 && count($bound_db->requests) === 1 && !$bound_db->inTransaction();
$bound_state = arsita_sso_bound_poll($bound_pending, $bound_db);
$checks['unclaimed bound QR remains pending without login'] = $bound_state['state'] === 'pending' && !isset($_SESSION['SES_SIMRS_REG']);
$bound_db->requests['10']['status'] = 'claimed';
$bound_state = arsita_sso_bound_issue($bound_pending, array('karyawanid' => 303, 'ST_AKSES_SIMRS' => null), $bound_db);
$checks['claimed bound QR stops rotation and preserves original nonce'] = $bound_state['state'] === 'claimed' && !isset($bound_state['matrix']) && count($bound_db->nonces) === 1;
$bound_db->beginTransaction(); $manual_lost = arsita_sso_bound_prepare_manual($bound_pending, $bound_db); $bound_db->commit();
$checks['claimed compact QR wins against manual switch without conversion'] = !$manual_lost && $bound_db->requests['10']['flow_mode'] === 'legacy';
$bound_changed = $bound_pending; $bound_changed['context']['simrs_user_id'] = 102;
$checks['bound QR cannot change password validated account'] = doctor_sso_throws(function () use ($bound_changed, $bound_db) { arsita_sso_bound_poll($bound_changed, $bound_db); }, 'expired', true);
$_SESSION['ARSITA_SSO_BOUND']['secret'] = str_repeat('f', 64);
$checks['bound QR cannot be polled with another private browser token'] = doctor_sso_throws(function () use ($bound_pending, $bound_db) { arsita_sso_bound_poll($bound_pending, $bound_db); }, 'expired', true);
$_SESSION['ARSITA_SSO_BOUND'] = $bound_browser;
$bound_db->requests['10']['status'] = 'waiting';
$bound_db->beginTransaction(); $manual_ready = arsita_sso_bound_prepare_manual($bound_pending, $bound_db);
arsita_sso_manual_bridge($bound_pending, $bound_db); $bound_db->commit();
$checks['unclaimed compact QR can switch to same manual request safely'] = $manual_ready && $bound_db->requests['10']['flow_mode'] === 'manual' && $bound_db->requests['10']['nonce_id'] === null && count($bound_db->requests) === 1;
$bound_db->beginTransaction(); $manual_retry = arsita_sso_bound_prepare_manual($bound_pending, $bound_db);
arsita_sso_manual_bridge($bound_pending, $bound_db); $bound_db->commit();
$checks['manual bridge retry remains idempotent after compact QR conversion'] = $manual_retry && count($bound_db->requests) === 1 && $bound_db->requests['10']['flow_mode'] === 'manual';

// Both claim and actual activation compare the exact prior active-session ID.
$bound_db = new DoctorSsoConnection($doctor);
$bound_db->requests['10'] = doctor_sso_request($browser, $doctor, 'legacy');
$bound_db->requests['10']['device_id'] = 'fixture-phone';
$bound_db->requests['10']['claim_expires_at'] = date('Y-m-d H:i:s', time() + 300);
$bound_db->registry['40'] = doctor_sso_registry($other_browser, $doctor);
$_SESSION = array();
$checks['compact bound takeover without consent requests ARSITA confirmation'] = doctor_sso_throws(function () use ($bound_db, $browser) { arsita_sso_claim_finalization($bound_db, $browser); }, 'needs_confirmation', false);
$checks['compact bound conflict leaves old session active and no audit'] = $bound_db->requests['10']['status'] === 'needs_confirmation' && $bound_db->registry['40']['status'] === 'active' && $bound_db->requests['10']['simrs_login_id'] === null && !isset($_SESSION['SES_SIMRS_REG']);
$bound_db->requests['10']['status'] = 'approved'; $bound_db->requests['10']['takeover_confirmed'] = 1;
$bound_db->requests['10']['expected_session_id'] = '39';
$checks['compact bound stale takeover consent cannot revoke newer session'] = doctor_sso_throws(function () use ($bound_db, $browser) { arsita_sso_claim_finalization($bound_db, $browser); }, 'needs_confirmation', false) && $bound_db->registry['40']['status'] === 'active';
$bound_db->requests['10']['status'] = 'approved'; $bound_db->requests['10']['takeover_confirmed'] = 1;
$bound_db->requests['10']['expected_session_id'] = '40';
$bound_ready = arsita_sso_claim_finalization($bound_db, $browser);
$checks['compact bound exact takeover consent can finalize without closing old early'] = $bound_ready['state'] === 'ready' && $bound_db->registry['40']['status'] === 'active';
arsita_sso_activate($bound_db, $browser, 701, $grant);
$checks['compact bound activation replaces old session only after consent'] = $bound_db->registry['40']['status'] === 'closed' && $bound_db->registry['40']['logout_reason'] === 'pindah_pc' && $bound_db->requests['10']['status'] === 'completed' && $bound_db->registry['500']['status'] === 'active';
$bound_db = new DoctorSsoConnection($doctor); $bound_db->requests['10'] = doctor_sso_request($browser, $doctor, 'legacy', 'finalizing');
$bound_db->requests['10']['device_id'] = 'fixture-phone'; $bound_db->requests['10']['claim_expires_at'] = date('Y-m-d H:i:s', time() + 300);
$bound_db->requests['10']['expected_session_id'] = '40'; $bound_db->requests['10']['takeover_confirmed'] = 1;
$bound_db->registry['40'] = doctor_sso_registry($other_browser, $doctor); $bound_db->fail_activation_driver = 1213;
$_SESSION = array();
$checks['compact bound activation race preserves interactive recovery and old PC'] = doctor_sso_throws(function () use ($bound_db, $browser, $grant) { arsita_sso_activate($bound_db, $browser, 701, $grant); }, 'needs_confirmation', false) && $bound_db->registry['40']['status'] === 'active' && $bound_db->requests['10']['status'] === 'needs_confirmation' && !isset($_SESSION['SES_SIMRS_REG']);

$index = file_get_contents($sso_source . '/index.php');
$checks['registry guard precedes all skip_login dispatch'] = strpos($index, 'arsita_sso_guard();') < strpos($index, '$skip_login = false;') && strpos($index, 'arsita_sso_guard();') < strpos($index, "include('shared/ajax_request.php')");
$checks['legacy QR gate remains after registry guard'] = strpos($index, 'arsita_sso_guard();') < strpos($index, 'arsita_qr_guard();');
$checks['heartbeat present without third party endpoint'] = strpos($index, 'arsita_sso_action=heartbeat') !== false && strpos($index, '15000') !== false;

session_write_close();
$failed = array(); foreach ($checks as $name => $passed) { if (!$passed) { $failed[] = $name; } }
echo json_encode(array('passed' => count($checks) - count($failed), 'total' => count($checks), 'failed' => $failed)) . PHP_EOL;
exit($failed ? 1 : 0);
