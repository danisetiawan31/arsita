<?php
// PHP 5.3-compatible pure fixtures; no application DB config or real DB writes.
// php tests/simrs_access/doctor_password_simrs.test.php [SIMRS source root]
if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit;
}
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('Asia/Jakarta');
ini_set('session.use_cookies', '0'); ini_set('session.cache_limiter', '');
session_set_save_handler(function () { return true; }, function () { return true; },
    function ($id) { return ''; }, function ($id, $data) { return true; },
    function ($id) { return true; }, function ($max) { return 0; });
session_id('doctor-password-memory-fixture'); session_start();
define('ARSITA_QR_ENTRY', true);
$password_source = isset($argv[1]) ? $argv[1] : getenv('SIMRS_SOURCE_ROOT');
if (!$password_source) { $password_source = '//192.168.1.2/htdocs/nsimrs_dev'; }
require $password_source . '/shared/arsita_qr.php';
require $password_source . '/shared/arsita_sso.php';
if (!class_exists('PDO')) { class PDO { const FETCH_ASSOC = 2; } }
if (!class_exists('PDOException')) { class PDOException extends Exception { public $errorInfo; } }

class PasswordSimrsDatabaseException extends PDOException
{
    public function __construct($state, $driver)
    {
        $this->message = 'Synthetic database error';
        $this->code = $state;
        $this->errorInfo = array($state, $driver, 'Synthetic database error');
    }
}

class PasswordSimrsStatement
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
        if ($this->db->outage) { throw new PasswordSimrsDatabaseException('HY000', 2006); }
        if ($this->db->missing && (strpos($sql, 'simrs_login_requests') !== false || strpos($sql, 'simrs_active_sessions') !== false)) {
            throw new PasswordSimrsDatabaseException('42S02', 1146);
        }
        if (strpos($sql, ' LIMIT 0') !== false) { return true; }
        if (strpos($sql, 'SELECT') === 0 && strpos($sql, 'FROM simrs_login_requests') !== false) {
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
                if ($row['login_ref'] === $p[':ref']) { throw new PasswordSimrsDatabaseException('23000', 1062); }
            }
            $id = (string)$this->db->next_request++;
            $row = password_simrs_request(array('login_ref' => $p[':ref'], 'secret' => str_repeat('a', 64)), $this->db->user, $p[':mode'], $p[':status']);
            preg_match('/\((.*?)\) VALUES \((.*?)\)/', $sql, $matches);
            $columns = explode(', ', $matches[1]); $values = explode(', ', $matches[2]);
            foreach ($columns as $i => $column) { $row[$column] = $p[$values[$i]]; }
            $row['id'] = $id;
            $this->db->requests[$id] = $row;
            $this->db->inserted_id = $id;
            $this->affected = 1;
        } elseif (strpos($sql, 'UPDATE simrs_login_requests') === 0) {
            foreach ($this->db->requests as $id => $row) {
                if (isset($p[':id']) && (string)$id !== (string)$p[':id']) { continue; }
                if (isset($p[':ref']) && $row['login_ref'] !== $p[':ref']) { continue; }
                if (isset($p[':hash']) && $row['browser_token_hash'] !== $p[':hash']) { continue; }
                if (strpos($sql, 'SET simrs_login_id =') !== false) {
                    if ($row['status'] !== 'finalizing' || ($row['simrs_login_id'] !== null && (string)$row['simrs_login_id'] !== (string)$p[':existing_id'])) { continue; }
                    $row['simrs_login_id'] = $p[':login_id'];
                } elseif (strpos($sql, "SET status = 'approved'") !== false) {
                    if ($row['flow_mode'] !== 'password' || !in_array($row['status'], array('needs_confirmation','approved'), true) || strtotime($row['expires_at']) <= $this->db->now) { continue; }
                    $row['status'] = 'approved'; $row['expected_session_id'] = $p[':expected']; $row['takeover_confirmed'] = 1;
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
                throw new PasswordSimrsDatabaseException($driver === 1213 ? '40001' : 'HY000', $driver);
            }
            foreach ($this->db->registry as $row) {
                if (((string)$row['pegawai_id_simrs'] === (string)$p[':pegawai'] && (string)$row['active_slot'] === '1') ||
                    $row['login_ref'] === $p[':ref'] || $row['session_token_hash'] === $p[':hash']) {
                    throw new PasswordSimrsDatabaseException('23000', 1062);
                }
            }
            $id = (string)$this->db->next_registry++;
            $row = array('id' => $id, 'login_ref' => $p[':ref'], 'session_token_hash' => $p[':hash'],
                'karyawan_id' => $p[':karyawan'], 'pegawai_id_simrs' => $p[':pegawai'], 'simrs_user_id' => $p[':user_id'],
                'modul_id' => $p[':modul'], 'unit_id' => $p[':unit'], 'ruang_id' => $p[':ruang'],
                'status' => 'active', 'active_slot' => 1, 'expires_at' => $p[':expires'],
                'logged_in_at' => date('Y-m-d H:i:s', $this->db->now), 'last_seen_at' => date('Y-m-d H:i:s', $this->db->now),
                'nama_modul' => $p[':nama_modul'], 'client_ip' => '10.0.0.1', 'client_user_agent' => 'Fixture Browser',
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

class PasswordSimrsConnection
{
    public $requests = array(); public $registry = array(); public $nonces = array(); public $queries = array();
    public $next_request = 10; public $next_registry = 500; public $inserted_id = '0'; public $now; public $user;
    public $missing = false; public $outage = false; public $lose_cas = false; public $fail_activation_driver = 0;
    public $begun = 0; public $committed = 0; public $rolled_back = 0; public $snapshot = null;
    public function __construct($user) { $this->now = time(); $this->user = $user; }
    public function prepare($sql) { return new PasswordSimrsStatement($this, $sql); }
    public function beginTransaction()
    {
        if ($this->snapshot !== null) { throw new Exception('Synthetic nested transaction'); }
        $this->snapshot = array($this->requests, $this->registry, $this->nonces); $this->begun++; return true;
    }
    public function inTransaction() { return $this->snapshot !== null; }
    public function commit() { $this->snapshot = null; $this->committed++; return true; }
    public function rollBack()
    {
        $this->requests = $this->snapshot[0]; $this->registry = $this->snapshot[1]; $this->nonces = $this->snapshot[2];
        $this->snapshot = null; $this->rolled_back++; return true;
    }
    public function lastInsertId() { return $this->inserted_id; }
}

class PasswordSimrsPrimaryStatement
{
    public $db; public $sql; public $rows = array(); public $position = 0;
    public function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    public function execute($p)
    {
        $this->db->queries[] = array($this->sql, $p);
        if (strpos($this->sql, 'INSERT INTO t_simrs_login') !== false) {
            $this->db->audits++; $this->db->inserted_id = (string)(700 + $this->db->audits);
            if ($this->db->after_audit !== null) { call_user_func($this->db->after_audit); }
        } elseif (strpos($this->sql, 'NAMA_MENU') !== false) {
        } elseif (strpos($this->sql, 'FROM m_app_user') !== false) { $this->rows = $this->db->user ? array($this->db->user) : array();
        } else { throw new Exception('Unexpected synthetic primary SQL'); }
        return true;
    }
    public function fetch($mode) { return isset($this->rows[$this->position]) ? $this->rows[$this->position++] : false; }
    public function fetchAll($mode) { return $this->rows; }
}

class PasswordSimrsPrimary
{
    public $user; public $audits = 0; public $queries = array(); public $inserted_id = '0'; public $after_audit = null;
    public function prepare($sql) { return new PasswordSimrsPrimaryStatement($this, $sql); }
    public function lastInsertId() { return $this->inserted_id; }
}

function password_simrs_request($browser, $user, $mode = 'doctor', $status = 'approved')
{
    return array('id' => '10', 'login_ref' => $browser['login_ref'], 'browser_token_hash' => arsita_sso_hash($browser['secret']),
        'flow_mode' => $mode, 'status' => $status, 'created_at' => date('Y-m-d H:i:s'), 'expires_at' => date('Y-m-d H:i:s', time() + 600),
        'nonce_id' => 5, 'karyawan_id' => 303, 'pegawai_id_simrs' => $user['PEGAWAI_ID'], 'simrs_user_id' => $user['USER_ID'],
        'modul_id' => $user['MODUL_ID'], 'unit_id' => $user['UNIT_ID'], 'ruang_id' => $user['RUANG_ID'],
        'nama_user' => $user['NAMA_USER'], 'nama_dokter' => $user['NAMA_PEGAWAI'], 'nama_modul' => $user['NAMA_MODUL'],
        'nama_unit' => $user['NAMA_UNIT'], 'nama_ruang' => $user['NAMA_RUANG'], 'st_akses_simrs' => null, 'location_id' => 10,
        'expected_session_id' => null, 'takeover_confirmed' => 0, 'simrs_login_id' => null, 'active_session_id' => null);
}

function password_simrs_registry($browser, $user, $id = '40')
{
    return array('id' => $id, 'login_ref' => $browser['login_ref'], 'session_token_hash' => arsita_sso_hash($browser['secret']),
        'karyawan_id' => 303, 'pegawai_id_simrs' => $user['PEGAWAI_ID'], 'simrs_user_id' => $user['USER_ID'],
        'modul_id' => $user['MODUL_ID'], 'unit_id' => $user['UNIT_ID'], 'ruang_id' => $user['RUANG_ID'],
        'status' => 'active', 'active_slot' => 1, 'expires_at' => date('Y-m-d H:i:s', time() + 10800),
        'last_seen_at' => date('Y-m-d H:i:s'), 'logout_reason' => null, 'logout_at' => null,
        'nama_modul' => 'Fixture Module', 'client_ip' => '10.0.0.40', 'client_user_agent' => 'Fixture Browser', 'logged_in_at' => date('Y-m-d H:i:s'),
        'replaced_by_login_ref' => null, 'simrs_login_id' => 650, 'login_method' => 'qr');
}

function password_simrs_session($browser, $user, $grant, $id = '40')
{
    $_SESSION = array('SES_SIMRS_REG' => $user['KUNCI'], 'SES_SIMRS_TIPE_PEGAWAI' => $user['TIPE_PEGAWAI_ID']);
    foreach (array('USER_ID', 'NAMA_USER', 'PEGAWAI_ID', 'MODUL_ID', 'UNIT_ID', 'RUANG_ID') as $key) { $_SESSION['SES_SIMRS_' . $key] = $user[$key]; }
    $_SESSION['ARSITA_QR_GRANT'] = $grant;
    $_SESSION['ARSITA_SSO_ACTIVE'] = array('id' => $id, 'login_ref' => $browser['login_ref'], 'secret' => $browser['secret']);
}

function password_simrs_throws($callback, $state = null, $restart = null)
{
    try { call_user_func($callback); return false; }
    catch (ArsitaSsoException $e) { return ($state === null || $e->state === $state) && ($restart === null || $e->restart === $restart); }
}

class PasswordSimrsPolicyStatement
{
    public $db;
    public function __construct($db) { $this->db = $db; }
    public function execute($parameters)
    {
        $this->db->queries[] = $parameters;
        if ($this->db->outage) { throw new PasswordSimrsDatabaseException('HY000', 2006); }
        return true;
    }
    public function fetchAll($mode) { return $this->db->rows; }
}
class PasswordSimrsPolicy
{
    public $rows; public $queries = array(); public $outage = false;
    public function __construct($flag)
    {
        $this->rows = array(array('karyawanid' => 303, 'nama' => 'Fixture Doctor', 'tipe_pegawai_id' => 1,
            'st_aktif' => '1', 'PEGAWAI_ID_SIMRS' => 202, 'ST_AKSES_SIMRS' => $flag));
    }
    public function prepare($sql) { return new PasswordSimrsPolicyStatement($this); }
}
function password_simrs_environment($user, $flag = 1)
{
    global $pdo;
    $_SESSION = array(); $_REQUEST = array(); $_POST = array(); $_SERVER['REQUEST_METHOD'] = 'GET';
    $pdo = new PasswordSimrsPrimary(); $pdo->user = $user;
    return array(new PasswordSimrsConnection($user), new PasswordSimrsPolicy($flag), $pdo);
}
function password_simrs_rejected($callback, $message = null)
{
    try { call_user_func($callback); return false; }
    catch (Exception $e) { return $message === null || strpos($e->getMessage(), $message) !== false; }
}

$doctor = array('USER_ID' => '101', 'NAMA_USER' => 'fixture-doctor', 'PEGAWAI_ID' => '202', 'NAMA_PEGAWAI' => 'Fixture Doctor',
    'KUNCI' => md5('fixture-only'), 'MODUL_ID' => '3', 'UNIT_ID' => '0', 'RUANG_ID' => '77', 'NAMA_MODUL' => 'Fixture Module',
    'NAMA_UNIT' => null, 'NAMA_RUANG' => null, 'KELAS_RAWAT' => null, 'BANGSAL' => null, 'ADMIN' => null, 'EKSEKUTIF' => null,
    'TIPE_PEGAWAI_ID' => '1', 'AKTIF' => '1');
$old_browser = array('login_ref' => str_repeat('c', 64), 'secret' => str_repeat('d', 64));
$checks = array();

foreach (array(null, 0) as $flag) {
    list($db, $mapping, $primary) = password_simrs_environment($doctor, $flag);
    $_POST['ST_AKSES_SIMRS'] = '1';
    $result = arsita_password_begin($doctor, $db, $mapping, $primary);
    $checks['server flag ' . ($flag === null ? 'NULL' : 'zero') . ' requires QR regardless of posted flag'] =
        $result['state'] === 'qr_required' && $primary->audits === 0 && !isset($_SESSION['SES_SIMRS_REG'], $_SESSION['ARSITA_PASSWORD_PENDING']) && count($db->queries) === 0;
}
list($db, $mapping, $primary) = password_simrs_environment($doctor); $mapping->rows = array();
$checks['unverified doctor receives Admin SDM message before audit'] = password_simrs_rejected(function () use ($doctor, $db, $mapping, $primary) {
    arsita_password_begin($doctor, $db, $mapping, $primary);
}, 'Admin SDM') && $primary->audits === 0;
list($db, $mapping, $primary) = password_simrs_environment($doctor); $mapping->rows[] = $mapping->rows[0];
$checks['ambiguous mapping cannot bypass QR with flag one'] = password_simrs_rejected(function () use ($doctor, $db, $mapping, $primary) {
    arsita_password_begin($doctor, $db, $mapping, $primary);
}) && $primary->audits === 0;
list($db, $mapping, $primary) = password_simrs_environment($doctor); $mapping->rows[0]['st_aktif'] = '0';
$checks['inactive ARSITA doctor cannot use direct login'] = password_simrs_rejected(function () use ($doctor, $db, $mapping, $primary) {
    arsita_password_begin($doctor, $db, $mapping, $primary);
}) && $primary->audits === 0;
$inactive = $doctor; $inactive['AKTIF'] = '0'; list($db, $mapping, $primary) = password_simrs_environment($inactive);
$checks['inactive SIMRS doctor cannot use direct login'] = password_simrs_rejected(function () use ($inactive, $db, $mapping, $primary) {
    arsita_password_begin($inactive, $db, $mapping, $primary);
}) && $primary->audits === 0;
list($db, $mapping, $primary) = password_simrs_environment($doctor); $db->missing = true;
$checks['missing registry tables fail closed before primary audit'] = password_simrs_rejected(function () use ($doctor, $db, $mapping, $primary) {
    arsita_password_begin($doctor, $db, $mapping, $primary);
}, 'belum siap') && $primary->audits === 0 && !isset($_SESSION['SES_SIMRS_REG']);
list($db, $mapping, $primary) = password_simrs_environment($doctor); $db->outage = true;
$checks['registry outage is never a direct-login fallback'] = password_simrs_rejected(function () use ($doctor, $db, $mapping, $primary) {
    arsita_password_begin($doctor, $db, $mapping, $primary);
}) && $primary->audits === 0;

list($db, $mapping, $primary) = password_simrs_environment($doctor);
$result = arsita_password_begin($doctor, $db, $mapping, $primary);
$checks['flag one with valid credentials completes normal login directly'] = $result['state'] === 'approved' && isset($_SESSION['SES_SIMRS_REG']) && $primary->audits === 1;
$checks['direct login records password method and real primary audit ID'] = $db->registry['500']['login_method'] === 'password' && (string)$db->registry['500']['simrs_login_id'] === '701';
$checks['direct request records password mode without QR nonce'] = $db->requests['10']['flow_mode'] === 'password' && $db->requests['10']['nonce_id'] === null && $db->requests['10']['status'] === 'completed';
$checks['private grant binds original account module unit and unresolved room'] = $_SESSION['ARSITA_QR_GRANT']['kind'] === 'password' &&
    $_SESSION['ARSITA_QR_GRANT']['context'] === arsita_qr_context($doctor) && $_SESSION['ARSITA_QR_GRANT']['context']['unit_id'] === 0 && $_SESSION['ARSITA_QR_GRANT']['context']['ruang_id'] === 77;
$checks['direct proof disappears after successful finalization'] = !isset($_SESSION['ARSITA_PASSWORD_PENDING']);
$checks['direct login never writes QR scan or geolocation tables'] = count(array_filter($db->queries, function ($query) {
    return strpos($query[0], 'q_nonces_simrs') !== false || strpos($query[0], 'simrs_access_logs') !== false || strpos($query[0], 'attendance_locations') !== false;
})) === 0;
$checks['private direct grant has three-hour hard bound'] = $_SESSION['ARSITA_QR_GRANT']['expires_at'] - $_SESSION['ARSITA_QR_GRANT']['issued_at'] === 10800;
$checks['direct grant rechecks current active mapping and primary account'] = arsita_qr_grant_valid($mapping, $primary);
$checks['registry accepts valid current password policy'] = arsita_sso_local_registry($db, false, $mapping, $primary);
$before_expiry = $db->registry['500']['expires_at']; arsita_sso_local_registry($db, true, $mapping, $primary);
$checks['password heartbeat does not extend absolute expiry'] = $db->registry['500']['expires_at'] === $before_expiry;
$mapping->rows[0]['ST_AKSES_SIMRS'] = null;
arsita_sso_guard($db, $mapping, $primary);
$checks['flag one to NULL revokes password session on next guard'] = !isset($_SESSION['SES_SIMRS_REG'], $_SESSION['ARSITA_QR_GRANT'], $_SESSION['ARSITA_SSO_ACTIVE']) && !empty($_SESSION['ARSITA_QR_REQUIRED']);
$checks['policy change closes owned registry slot with logout timestamp and reason'] = $db->registry['500']['status'] === 'closed' && $db->registry['500']['active_slot'] === null && $db->registry['500']['logout_at'] !== null && $db->registry['500']['logout_reason'] === 'akses_diubah';
$checks['policy revocation requires fresh login rather than stored-hash auto login'] = !isset($_SESSION['ARSITA_QR_PENDING'], $_SESSION['ARSITA_PASSWORD_PENDING']) && $primary->audits === 1;
$checks['policy change explains fresh QR requirement'] = isset($_SESSION['ARSITA_QR_MESSAGE']) && strpos($_SESSION['ARSITA_QR_MESSAGE'], 'QR') !== false;

list($db, $mapping, $primary) = password_simrs_environment($doctor); arsita_password_begin($doctor, $db, $mapping, $primary);
$primary->user['KUNCI'] = md5('changed-fixture-password');
arsita_sso_guard($db, $mapping, $primary);
$checks['password reset invalidates an existing private direct grant'] = !isset($_SESSION['SES_SIMRS_REG']) && $primary->audits === 1 && !isset($_SESSION['ARSITA_QR_PENDING']);
list($db, $mapping, $primary) = password_simrs_environment($doctor); arsita_password_begin($doctor, $db, $mapping, $primary);
$_SESSION['ARSITA_QR_GRANT']['expires_at'] = time() - 1;
arsita_qr_guard($mapping, $primary);
$checks['expired password grant never enters old stored-KUNCI QR auto-auth path'] = !isset($_SESSION['SES_SIMRS_REG'], $_SESSION['ARSITA_QR_PENDING']) && $primary->audits === 1;
list($db, $mapping, $primary) = password_simrs_environment($doctor); arsita_password_begin($doctor, $db, $mapping, $primary);
$mapping->outage = true; arsita_sso_guard($db, $mapping, $primary);
$checks['policy database outage fails closed for direct session'] = !isset($_SESSION['SES_SIMRS_REG']);
$checks['uncertain database outage is not recorded as a confirmed policy change'] = $db->registry['500']['status'] === 'active' && $db->registry['500']['logout_reason'] === null;

list($db, $mapping, $primary) = password_simrs_environment($doctor); arsita_password_begin($doctor, $db, $mapping, $primary);
$db->registry['500']['status'] = 'closed'; $db->registry['500']['active_slot'] = null; $db->registry['500']['logout_reason'] = 'pindah_pc';
$db->registry['501'] = password_simrs_registry($old_browser, $doctor, '501');
$mapping->rows[0]['ST_AKSES_SIMRS'] = null; arsita_sso_guard($db, $mapping, $primary);
$checks['revoked old PC cannot close the replacement PC after a policy change'] = $db->registry['501']['status'] === 'active' && $db->registry['501']['active_slot'] === 1 && $db->registry['500']['logout_reason'] === 'pindah_pc';

// The private proof must never coexist with another anonymous or credential QR flow.
foreach (array('ARSITA_SSO_PENDING', 'ARSITA_QR_PENDING', 'ARSITA_PASSWORD_PENDING') as $marker) {
    list($db, $mapping, $primary) = password_simrs_environment($doctor); $_SESSION[$marker] = array('fixture' => true);
    $checks['direct mode rejects existing ' . $marker] = password_simrs_rejected(function () use ($doctor, $db, $mapping, $primary) {
        arsita_password_begin($doctor, $db, $mapping, $primary);
    }) && $primary->audits === 0 && count($db->requests) === 0;
}
list($db, $mapping, $primary) = password_simrs_environment($doctor); $_SESSION['ARSITA_PASSWORD_PENDING'] = array('fixture' => true);
$checks['anonymous SSO rejects existing password proof'] = password_simrs_rejected(function () use ($db) { arsita_sso_start($db); }) && count($db->requests) === 0;

// An active session belongs to the person even if it uses a different SIMRS account.
list($db, $mapping, $primary) = password_simrs_environment($doctor);
$db->registry['40'] = password_simrs_registry($old_browser, $doctor); $db->registry['40']['simrs_user_id'] = 909;
$result = arsita_password_begin($doctor, $db, $mapping, $primary); $pending = $_SESSION['ARSITA_PASSWORD_PENDING'];
$checks['existing person session requires inline confirmation without audit'] = $result['state'] === 'confirmation' && $primary->audits === 0 && !isset($_SESSION['SES_SIMRS_REG']) && $db->registry['40']['status'] === 'active';
$checks['credential proof is private and limited to 120 seconds'] = arsita_password_pending_valid($pending) && $pending['expires_at'] - $pending['created_at'] === 120 && strlen($pending['secret']) === 64;
$checks['warning binds exact server-selected active session'] = $pending['expected_session_id'] === '40' && (string)$pending['active_session']['id'] === '40';
$checks['forged CSRF cannot approve desktop takeover'] = password_simrs_rejected(function () use ($db, $mapping, $primary) {
    arsita_password_confirm('bad', '40', $db, $mapping, $primary);
}) && $primary->audits === 0 && $db->registry['40']['status'] === 'active';
$result = arsita_password_confirm($pending['csrf'], '999', $db, $mapping, $primary);
$checks['posted replacement ID cannot silently select a different PC'] = $result['state'] === 'confirmation' && $primary->audits === 0 && $_SESSION['ARSITA_PASSWORD_PENDING']['expected_session_id'] === '40';
$pending = $_SESSION['ARSITA_PASSWORD_PENDING'];
$primary->user['KUNCI'] = md5('reset-after-successful-credentials');
$checks['password reset during confirmation invalidates original credential proof'] = password_simrs_rejected(function () use ($pending, $db, $mapping, $primary) {
    arsita_password_confirm($pending['csrf'], '40', $db, $mapping, $primary);
}, 'password') && $primary->audits === 0;
$primary->user = $doctor; $mapping->rows[0]['ST_AKSES_SIMRS'] = null;
$checks['policy changed to QR during confirmation cannot use stale direct proof'] = password_simrs_rejected(function () use ($pending, $db, $mapping, $primary) {
    arsita_password_confirm($pending['csrf'], '40', $db, $mapping, $primary);
}, 'QR') && $primary->audits === 0;
$mapping->rows[0]['ST_AKSES_SIMRS'] = 1;
$saved = $_SESSION['ARSITA_PASSWORD_PENDING']; $_SESSION['ARSITA_PASSWORD_PENDING']['expires_at'] = time() - 1;
$checks['expired proof requires fresh credentials before takeover'] = password_simrs_rejected(function () use ($saved, $db, $mapping, $primary) {
    arsita_password_confirm($saved['csrf'], '40', $db, $mapping, $primary);
}) && $primary->audits === 0;
$_SESSION['ARSITA_PASSWORD_PENDING'] = $saved;
$db->registry['40']['status'] = 'closed'; $db->registry['40']['active_slot'] = null;
$db->registry['41'] = password_simrs_registry(array('login_ref' => str_repeat('e', 64), 'secret' => str_repeat('f', 64)), $doctor, '41');
$result = arsita_password_confirm($saved['csrf'], '40', $db, $mapping, $primary);
$checks['newer active session produces a fresh warning rather than takeover'] = $result['state'] === 'confirmation' && $primary->audits === 0 && $_SESSION['ARSITA_PASSWORD_PENDING']['expected_session_id'] === '41' && $db->registry['41']['status'] === 'active';
$confirmed = $_SESSION['ARSITA_PASSWORD_PENDING'];
$result = arsita_password_confirm($confirmed['csrf'], '41', $db, $mapping, $primary);
$checks['explicit current-session confirmation completes direct login'] = $result['state'] === 'approved' && $primary->audits === 1 && isset($_SESSION['SES_SIMRS_REG']);
$checks['confirmed takeover closes old PC only after new audit succeeds'] = $db->registry['41']['status'] === 'closed' && $db->registry['41']['logout_reason'] === 'pindah_pc' && $db->registry['500']['login_method'] === 'password';
$checks['only one account of the doctor remains active'] = count(array_filter($db->registry, function ($entry) { return (string)$entry['active_slot'] === '1'; })) === 1;

// A new PC can win after the primary audit. Resume the same durable audit after a fresh warning.
list($db, $mapping, $primary) = password_simrs_environment($doctor);
$primary->after_audit = function () use ($db, $doctor, $old_browser) { $db->registry['40'] = password_simrs_registry($old_browser, $doctor); };
$result = arsita_password_begin($doctor, $db, $mapping, $primary);
$checks['post-audit race returns inline confirmation without granting a session'] = $result['state'] === 'confirmation' && $primary->audits === 1 && !isset($_SESSION['SES_SIMRS_REG']) && $db->requests['10']['status'] === 'needs_confirmation';
$checks['post-audit race persists primary ID and preserves existing PC'] = (string)$db->requests['10']['simrs_login_id'] === '701' && $db->registry['40']['status'] === 'active';
$pending = $_SESSION['ARSITA_PASSWORD_PENDING']; $primary->after_audit = null;
$result = arsita_password_confirm($pending['csrf'], '40', $db, $mapping, $primary);
$checks['desktop reconfirmation reuses primary audit exactly once'] = $result['state'] === 'approved' && $primary->audits === 1 && (string)$db->registry['500']['simrs_login_id'] === '701';

foreach (array(1062, 1205, 1213) as $driver) {
    list($db, $mapping, $primary) = password_simrs_environment($doctor); $db->registry['40'] = password_simrs_registry($old_browser, $doctor);
    arsita_password_begin($doctor, $db, $mapping, $primary); $pending = $_SESSION['ARSITA_PASSWORD_PENDING']; $db->fail_activation_driver = $driver;
    $result = arsita_password_confirm($pending['csrf'], '40', $db, $mapping, $primary);
    $checks['storage race ' . $driver . ' preserves old session and durable audit'] = $result['state'] === 'confirmation' && $primary->audits === 1 && $db->registry['40']['status'] === 'active' && (string)$db->requests['10']['simrs_login_id'] === '701';
    $pending = $_SESSION['ARSITA_PASSWORD_PENDING']; arsita_password_confirm($pending['csrf'], '40', $db, $mapping, $primary);
    $checks['storage race ' . $driver . ' resumes without duplicate primary INSERT'] = $primary->audits === 1 && $db->requests['10']['status'] === 'completed';
}

list($db, $mapping, $primary) = password_simrs_environment($doctor); $db->registry['40'] = password_simrs_registry($old_browser, $doctor);
arsita_password_begin($doctor, $db, $mapping, $primary); $pending = $_SESSION['ARSITA_PASSWORD_PENDING'];
ob_start(); require $password_source . '/shared/arsita_password_card.php'; $card = ob_get_clean();
$checks['same-card warning displays selected PC metadata'] = strpos($card, '10.0.0.40') !== false && strpos($card, 'Pindahkan sesi') !== false;
$checks['card never exposes password hash or private browser secret'] = strpos($card, $pending['secret']) === false && strpos($card, $doctor['KUNCI']) === false;
$checks['card posts only CSRF and expected session context'] = strpos($card, 'name="password_csrf"') !== false && strpos($card, 'name="expected_session_id"') !== false && strpos($card, 'name="ST_AKSES_SIMRS"') === false;
$checks['cancel requires original private CSRF'] = password_simrs_rejected(function () use ($db) { arsita_password_cancel('bad', $db); }) && $db->registry['40']['status'] === 'active';
arsita_password_cancel($pending['csrf'], $db);
$checks['cancel closes only new request and preserves old active session'] = $db->requests['10']['status'] === 'cancelled' && $db->registry['40']['status'] === 'active' && $primary->audits === 0 && !isset($_SESSION['ARSITA_PASSWORD_PENDING']);

list($db, $mapping, $primary) = password_simrs_environment($doctor); $db->registry['40'] = password_simrs_registry($old_browser, $doctor);
arsita_password_begin($doctor, $db, $mapping, $primary);
$_SESSION['SES_SIMRS_REG'] = $doctor['KUNCI']; $_SESSION['SES_SIMRS_MENU'] = '[]';
arsita_qr_guard($mapping, $primary);
$checks['pending confirmation cannot retain application marker or use skip_login'] = !isset($_SESSION['SES_SIMRS_REG'], $_SESSION['SES_SIMRS_MENU']) && !empty($_SESSION['ARSITA_QR_REQUIRED']);
$pending = $_SESSION['ARSITA_PASSWORD_PENDING']; $db->requests['10']['status'] = 'finalizing';
$checks['cancel cannot interrupt already-finalizing request'] = password_simrs_rejected(function () use ($pending, $db) { arsita_password_cancel($pending['csrf'], $db); }) && isset($_SESSION['ARSITA_PASSWORD_PENDING']);

list($db, $mapping, $primary) = password_simrs_environment($doctor);
$checks['forged password grant without successful private credential proof rejected'] = password_simrs_rejected(function () use ($doctor) {
    arsita_qr_grant_data($doctor, array('kind' => 'password', 'id' => 10, 'login_ref' => str_repeat('a', 64), 'karyawan_id' => 303, 'st_akses_simrs' => 1));
});
$staff = $doctor; $staff['TIPE_PEGAWAI_ID'] = '6'; arsita_qr_finish_login($staff);
$checks['ordinary staff retain original normal login and audit behavior'] = $primary->audits === 1 && isset($_SESSION['SES_SIMRS_REG']) && !isset($_SESSION['ARSITA_QR_GRANT'], $_SESSION['ARSITA_SSO_ACTIVE']);
$login_source = file_get_contents($password_source . '/shared/login.php');
$checks['normal credentials are checked before doctor direct policy'] = strpos($login_source, 'arsita_qr_authenticate($nama_user, md5($_POST[\'kunci\']))') < strpos($login_source, 'arsita_password_begin($dat_login)');
$checks['normal login does not accept posted access flags'] = strpos($login_source, '$_POST[\'ST_AKSES_SIMRS\']') === false;
$checks['normal and QR modes retain the same login card'] = strpos($login_source, "'/arsita_password_card.php'") !== false && strpos($login_source, "'/arsita_sso_card.php'") !== false;

session_write_close();
$failed = array(); foreach ($checks as $name => $passed) { if (!$passed) { $failed[] = $name; } }
echo json_encode(array('passed' => count($checks) - count($failed), 'total' => count($checks), 'failed' => $failed)) . PHP_EOL;
exit($failed ? 1 : 0);

