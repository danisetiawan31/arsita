<?php
// Pure PHP 5.3-compatible fixtures; no application DB config or live DB calls.
// php tests/simrs_access/manual_simrs.test.php [SIMRS source root]
if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit;
}
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('Asia/Jakarta');
define('ARSITA_QR_ENTRY', true);
$manual_source = isset($argv[1]) ? $argv[1] : getenv('SIMRS_SOURCE_ROOT');
if (!$manual_source) {
    $manual_source = '//192.168.1.2/htdocs/nsimrs_dev';
}
require $manual_source . '/shared/arsita_qr.php';
if (!class_exists('PDO')) {
    class PDO { const FETCH_ASSOC = 2; }
}

class ManualSimrsStatement
{
    public $db;
    public $sql;
    public $rows = array();
    public $position = 0;
    public $affected = 0;
    public function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    public function execute($parameters)
    {
        $this->db->queries[] = array('sql' => $this->sql, 'parameters' => $parameters);
        if (strpos($this->sql, 'SELECT DATE_ADD(UTC_TIMESTAMP()') === 0) {
            $this->rows = array(array('now_wib' => date('Y-m-d H:i:s', $this->db->now))); return true;
        }
        if (strpos($this->sql, 'SELECT DATE(logged_in_at) AS used_date') === 0) { $this->rows = array(); return true; }
        if ($this->db->missing_manual_table && strpos($this->sql, 'simrs_access_manual_requests') !== false) {
            throw new Exception('synthetic missing table');
        }
        if ($this->db->fail_cancel && strpos($this->sql, 'SET status = \'cancelled\'') !== false) {
            throw new Exception('synthetic cancel failure');
        }
        if (strpos($this->sql, 'UPDATE q_nonces_simrs') !== false) {
            foreach ($parameters as $id) {
                if (isset($this->db->nonces[$id]) && $this->db->nonces[$id]['used_at'] === null &&
                    strtotime($this->db->nonces[$id]['expired_at']) > $this->db->now) {
                    $this->db->nonces[$id]['expired_at'] = date('Y-m-d H:i:s', $this->db->now);
                    $this->affected++;
                }
            }
        } elseif (strpos($this->sql, 'FROM simrs_access_logs') !== false) {
            $ref = $parameters[':login_ref'];
            $this->rows = isset($this->db->qr_logs[$ref]) ? array($this->db->qr_logs[$ref]) : array();
        } elseif (strpos($this->sql, 'SELECT * FROM simrs_access_manual_requests') !== false) {
            foreach ($this->db->manual as $row) {
                if ($row['login_ref'] === $parameters[':login_ref'] &&
                    (!isset($parameters[':id']) || (string)$row['id'] === (string)$parameters[':id'])) {
                    $this->rows[] = $row;
                    break;
                }
            }
        } elseif (strpos($this->sql, 'INSERT INTO simrs_access_manual_requests') !== false) {
            foreach ($this->db->manual as $row) {
                if ($row['login_ref'] === $parameters[':login_ref']) {
                    throw new Exception('synthetic unique login_ref violation');
                }
            }
            $id = (string)$this->db->next_id++;
            $row = array('id' => $id, 'status' => 'pending', 'decided_by_user_id' => null,
                'decided_by_name' => null, 'decided_at' => null, 'decision_note' => null,
                'access_expires_at' => null, 'consumed_at' => null);
            foreach ($parameters as $key => $value) { $row[substr($key, 1)] = $value; }
            $this->db->manual[$id] = $row;
            $this->db->inserted_id = $id;
            $this->affected = 1;
        } elseif (strpos($this->sql, 'SET status = \'consumed\'') !== false) {
            $id = (string)$parameters[':id'];
            if (!$this->db->force_claim_loss && isset($this->db->manual[$id])) {
                $row = $this->db->manual[$id];
                if ($row['login_ref'] === $parameters[':login_ref'] && $row['status'] === 'approved' &&
                    $row['consumed_at'] === null && strtotime($row['request_expires_at']) > $this->db->now &&
                    strtotime($row['access_expires_at']) > $this->db->now) {
                    $this->db->manual[$id]['status'] = 'consumed';
                    $this->db->manual[$id]['consumed_at'] = date('Y-m-d H:i:s', $this->db->now);
                    $this->affected = 1;
                }
            }
        } elseif (strpos($this->sql, 'SET status = \'cancelled\'') !== false) {
            $id = (string)$parameters[':id'];
            if (isset($this->db->manual[$id])) {
                $row = $this->db->manual[$id];
                if ($row['login_ref'] === $parameters[':login_ref'] && $row['consumed_at'] === null &&
                    in_array($row['status'], array('pending', 'approved'), true)) {
                    $this->db->manual[$id]['status'] = 'cancelled';
                    $this->affected = 1;
                }
            }
        } elseif (strpos($this->sql, 'FROM m_app_user u') !== false) {
            $this->rows = $this->db->user ? array($this->db->user) : array();
        } else {
            throw new Exception('Unexpected synthetic SQL');
        }
        return true;
    }
    public function fetch($mode)
    {
        return isset($this->rows[$this->position]) ? $this->rows[$this->position++] : false;
    }
    public function fetchAll($mode) { return $this->rows; }
    public function rowCount() { return $this->affected; }
}

class ManualSimrsMemoryConnection
{
    public $now;
    public $nonces = array();
    public $manual = array();
    public $qr_logs = array();
    public $queries = array();
    public $user = null;
    public $next_id = 1;
    public $inserted_id = '0';
    public $begun = 0;
    public $committed = 0;
    public $rolled_back = 0;
    public $active = false;
    public $missing_manual_table = false;
    public $force_claim_loss = false;
    public $fail_cancel = false;
    private $snapshot;
    public function __construct($now) { $this->now = $now; }
    public function prepare($sql) { return new ManualSimrsStatement($this, $sql); }
    public function beginTransaction()
    {
        if ($this->active) { throw new Exception('Nested synthetic transaction'); }
        $this->snapshot = array($this->nonces, $this->manual, $this->qr_logs, $this->next_id);
        $this->active = true;
        $this->begun++;
    }
    public function inTransaction() { return $this->active; }
    public function commit() { $this->active = false; $this->committed++; }
    public function rollBack()
    {
        list($this->nonces, $this->manual, $this->qr_logs, $this->next_id) = $this->snapshot;
        $this->active = false;
        $this->rolled_back++;
    }
    public function lastInsertId() { return $this->inserted_id; }
}

function manual_simrs_rejected($callback)
{
    try { $callback(); } catch (ArsitaQrException $e) { return true; }
    return false;
}
function manual_simrs_row($pending, $now, $status)
{
    return array_merge($pending['context'], array('id' => '1', 'login_ref' => $pending['login_ref'],
        'karyawan_id' => $pending['karyawan_id'], 'nama_dokter' => 'Fixture',
        'nama_modul' => 'Fixture Module', 'nama_unit' => null, 'nama_ruang' => null,
        'st_akses_simrs' => $pending['st_akses_simrs'], 'reason' => 'HP tertinggal di rumah.',
        'status' => $status, 'requested_at' => date('Y-m-d H:i:s', $now - 10),
        'request_expires_at' => date('Y-m-d H:i:s', $pending['expires_at']),
        'source_ip' => '127.0.0.1', 'decided_by_user_id' => 9, 'decided_by_name' => 'Fixture Approver',
        'decided_at' => date('Y-m-d H:i:s', $now - 300), 'decision_note' => null,
        'access_expires_at' => date('Y-m-d H:i:s', $now + 3300), 'consumed_at' => null));
}
function manual_simrs_db($pending, $now, $status)
{
    $db = new ManualSimrsMemoryConnection($now);
    $db->manual['1'] = manual_simrs_row($pending, $now, $status);
    return $db;
}

$manual_now = time();
$manual_user = array('USER_ID' => '101', 'NAMA_USER' => 'fixture', 'PEGAWAI_ID' => '202',
    'NAMA_PEGAWAI' => 'Fixture', 'KUNCI' => md5('fixture-only'), 'MODUL_ID' => '3',
    'UNIT_ID' => '0', 'RUANG_ID' => '77', 'NAMA_MODUL' => 'Fixture Module', 'NAMA_UNIT' => null,
    'NAMA_RUANG' => null, 'KELAS_RAWAT' => null, 'BANGSAL' => null, 'ADMIN' => null,
    'EKSEKUTIF' => null, 'TIPE_PEGAWAI_ID' => '1', 'AKTIF' => '1');
$manual_pending = array('login_ref' => str_repeat('a', 64), 'csrf' => str_repeat('b', 64),
    'created_at' => $manual_now - 10, 'expires_at' => $manual_now + 590, 'user' => $manual_user,
    'context' => arsita_qr_context($manual_user), 'karyawan_id' => 303, 'st_akses_simrs' => null,
    'nonce_ids' => array(11, 12, 13));
$manual_marked = $manual_pending;
$manual_marked['manual_request_id'] = '1';
$manual_checks = array();
$manual_checks['reason trimmed'] = arsita_qr_manual_reason('  HP tertinggal.  ') === 'HP tertinggal.';
$manual_checks['reason accepts 500 UTF8 characters'] =
    strlen(arsita_qr_manual_reason(str_repeat("\xc3\xa9", 500))) === 1000;
$manual_checks['empty reason rejected'] = manual_simrs_rejected(function () { arsita_qr_manual_reason('   '); });
$manual_checks['array reason rejected'] = manual_simrs_rejected(function () { arsita_qr_manual_reason(array()); });
$manual_checks['overlong reason rejected'] = manual_simrs_rejected(function () { arsita_qr_manual_reason(str_repeat('x', 501)); });
$manual_checks['control character in reason rejected'] = manual_simrs_rejected(function () { arsita_qr_manual_reason("bad\x00reason"); });
$manual_checks['invalid UTF8 reason rejected'] = manual_simrs_rejected(function () { arsita_qr_manual_reason("bad\xffreason"); });

$_SESSION = array('ARSITA_QR_PENDING' => $manual_pending);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_POST = array('source_ip' => '203.0.113.1');
$manual_create = new ManualSimrsMemoryConnection($manual_now);
foreach (array(11, 12, 13) as $manual_nonce_id) {
    $manual_create->nonces[$manual_nonce_id] = array('expired_at' => date('Y-m-d H:i:s', $manual_now + 23),
        'used_at' => $manual_nonce_id === 13 ? date('Y-m-d H:i:s', $manual_now - 1) : null);
}
$manual_result = arsita_qr_manual_create_record($manual_pending, "HP tertinggal; 'fixture'", $manual_create);
$manual_created = $manual_create->manual[$manual_result['id']];
$manual_checks['request inserted once in single transaction'] = !$manual_result['qr_won'] &&
    count($manual_create->manual) === 1 && $manual_create->begun === 1 && $manual_create->committed === 1;
$manual_checks['request switches off all unused tracked QR codes'] =
    strtotime($manual_create->nonces[11]['expired_at']) === $manual_now &&
    strtotime($manual_create->nonces[12]['expired_at']) === $manual_now;
$manual_checks['switch preserves already scanned nonce'] =
    strtotime($manual_create->nonces[13]['expired_at']) === $manual_now + 23;
$manual_create_locks = array_values(array_filter($manual_create->queries, function ($query) {
    return strpos($query['sql'], 'UPDATE q_nonces_simrs') !== false || strpos($query['sql'], 'FROM simrs_access_logs') !== false;
}));
$manual_checks['nonce locks precede latest QR approval lock'] =
    strpos($manual_create_locks[0]['sql'], 'UPDATE q_nonces_simrs') !== false &&
    strpos($manual_create_locks[1]['sql'], 'FROM simrs_access_logs') !== false &&
    strpos($manual_create_locks[1]['sql'], 'FOR UPDATE') !== false;
$manual_checks['manual row uses immutable source account context'] =
    $manual_created['unit_id'] === 0 && $manual_created['ruang_id'] === 77 &&
    $manual_created['simrs_user_id'] === 101 && $manual_created['karyawan_id'] === 303;
$manual_checks['source IP comes from server rather than posted data'] = $manual_created['source_ip'] === '127.0.0.1';
$manual_checks['manual request has no invented QR nonce'] = !array_key_exists('nonce_id', $manual_created);
$manual_checks['manual request does not grant application session'] = !isset($_SESSION['SES_SIMRS_REG']);
$manual_repeat = arsita_qr_manual_create_record($manual_pending, 'Different retry reason.', $manual_create);
$manual_checks['one request per login_ref survives retry'] = $manual_repeat['id'] === $manual_result['id'] &&
    count($manual_create->manual) === 1 && $manual_create->manual[$manual_result['id']]['reason'] === "HP tertinggal; 'fixture'";

$manual_qr_winner = new ManualSimrsMemoryConnection($manual_now);
$manual_qr_winner->qr_logs[$manual_pending['login_ref']] = array('id' => 5);
$manual_qr_won = arsita_qr_manual_create_record($manual_pending, 'HP tertinggal.', $manual_qr_winner);
$manual_checks['existing QR winner prevents manual request'] = $manual_qr_won['qr_won'] && count($manual_qr_winner->manual) === 0;
$manual_missing = new ManualSimrsMemoryConnection($manual_now);
$manual_missing->missing_manual_table = true;
$manual_missing->nonces[11] = array('expired_at' => date('Y-m-d H:i:s', $manual_now + 23), 'used_at' => null);
try { arsita_qr_manual_create_record($manual_pending, 'HP tertinggal.', $manual_missing); } catch (Exception $e) {}
$manual_checks['missing optional table rolls back QR expiry'] = $manual_missing->rolled_back === 1 &&
    strtotime($manual_missing->nonces[11]['expired_at']) === $manual_now + 23 && count($manual_missing->manual) === 0;
$manual_qr_cancel = new ManualSimrsMemoryConnection($manual_now);
$manual_qr_cancel->missing_manual_table = true;
arsita_qr_cancel_pending($manual_pending, $manual_qr_cancel);
$manual_checks['ordinary QR cancellation never queries optional manual table'] =
    count($manual_qr_cancel->queries) === 1 && strpos($manual_qr_cancel->queries[0]['sql'], 'q_nonces_simrs') !== false;
arsita_qr_cancel_pending(array('nonce_ids' => array()));
$manual_checks['empty QR cancellation needs no bridge connection'] = true;

$manual_approved = manual_simrs_db($manual_pending, $manual_now, 'approved');
$manual_grant = arsita_qr_manual_claim($manual_marked, $manual_approved, $manual_now);
$manual_checks['approved manual permission consumed atomically'] = $manual_approved->manual['1']['status'] === 'consumed' &&
    $manual_approved->manual['1']['consumed_at'] !== null && $manual_approved->committed === 1;
$manual_checks['manual grant retains absolute approval deadline'] = $manual_grant['kind'] === 'manual' &&
    $manual_grant['expires_at'] === $manual_now + 3300;
$manual_claim_queries = array_values(array_filter($manual_approved->queries, function ($query) {
    return strpos($query['sql'], 'simrs_access_manual_requests') !== false;
}));
$manual_checks['manual claim locks request before conditional update'] =
    strpos($manual_claim_queries[0]['sql'], 'FOR UPDATE') !== false &&
    strpos($manual_claim_queries[1]['sql'], 'consumed_at IS NULL') !== false &&
    strpos($manual_claim_queries[1]['sql'], 'access_expires_at > NOW()') !== false;
$manual_checks['consumed permission cannot be replayed'] = manual_simrs_rejected(function () use ($manual_marked, $manual_approved, $manual_now) {
    arsita_qr_manual_claim($manual_marked, $manual_approved, $manual_now);
});
foreach (array('pending', 'rejected', 'cancelled', 'consumed') as $manual_bad_status) {
    $manual_db = manual_simrs_db($manual_pending, $manual_now, $manual_bad_status);
    $manual_checks[$manual_bad_status . ' request cannot create a grant'] = manual_simrs_rejected(function () use ($manual_marked, $manual_db, $manual_now) {
        arsita_qr_manual_claim($manual_marked, $manual_db, $manual_now);
    });
}
foreach (array('simrs_user_id', 'pegawai_id_simrs', 'karyawan_id', 'modul_id', 'unit_id', 'ruang_id') as $manual_bad_field) {
    $manual_db = manual_simrs_db($manual_pending, $manual_now, 'approved');
    $manual_db->manual['1'][$manual_bad_field] = 999;
    $manual_checks['different ' . $manual_bad_field . ' rejected'] = manual_simrs_rejected(function () use ($manual_marked, $manual_db, $manual_now) {
        arsita_qr_manual_claim($manual_marked, $manual_db, $manual_now);
    });
}
$manual_flag_change = manual_simrs_db($manual_pending, $manual_now, 'approved');
$manual_flag_change->manual['1']['st_akses_simrs'] = 1;
$manual_checks['different location-bypass flag rejected'] = manual_simrs_rejected(function () use ($manual_marked, $manual_flag_change, $manual_now) {
    arsita_qr_manual_claim($manual_marked, $manual_flag_change, $manual_now);
});
$manual_expired_pending = $manual_marked;
$manual_expired_pending['expires_at'] = $manual_now - 1;
$manual_db = manual_simrs_db($manual_pending, $manual_now, 'approved');
$manual_checks['expired browser login cannot consume approval'] = manual_simrs_rejected(function () use ($manual_expired_pending, $manual_db, $manual_now) {
    arsita_qr_manual_claim($manual_expired_pending, $manual_db, $manual_now);
});
foreach (array('request_expires_at', 'access_expires_at') as $manual_expiry_field) {
    $manual_db = manual_simrs_db($manual_pending, $manual_now, 'approved');
    $manual_db->manual['1'][$manual_expiry_field] = date('Y-m-d H:i:s', $manual_now - 1);
    $manual_checks['expired ' . $manual_expiry_field . ' rejected'] = manual_simrs_rejected(function () use ($manual_marked, $manual_db, $manual_now) {
        arsita_qr_manual_claim($manual_marked, $manual_db, $manual_now);
    });
}
$manual_future = manual_simrs_db($manual_pending, $manual_now, 'approved');
$manual_future->manual['1']['decided_at'] = date('Y-m-d H:i:s', $manual_now + 16);
$manual_checks['approval beyond 15-second clock tolerance cannot grant access'] = manual_simrs_rejected(function () use ($manual_marked, $manual_future, $manual_now) {
    arsita_qr_manual_claim($manual_marked, $manual_future, $manual_now);
});
$manual_drift_grants = array();
foreach (array(1, 3, 15) as $manual_ahead) {
    $manual_drift = manual_simrs_db($manual_pending, $manual_now, 'approved');
    $manual_drift->manual['1']['decided_at'] = date('Y-m-d H:i:s', $manual_now + $manual_ahead);
    $manual_absolute_expiry = $manual_now + $manual_ahead + 3600;
    $manual_drift->manual['1']['access_expires_at'] = date('Y-m-d H:i:s', $manual_absolute_expiry);
    $manual_drift_claim = arsita_qr_manual_claim($manual_marked, $manual_drift, $manual_now);
    $manual_drift_grants[$manual_ahead] = arsita_qr_grant_data($manual_user, $manual_drift_claim, $manual_now);
    $manual_checks['approval clock ahead by ' . $manual_ahead . ' seconds can be consumed once'] =
        $manual_drift->manual['1']['status'] === 'consumed' && $manual_drift->committed === 1;
    $manual_checks['clock tolerance preserves absolute deadline for ahead ' . $manual_ahead] =
        $manual_drift_claim['approved_at'] === $manual_now + $manual_ahead &&
        $manual_drift_claim['expires_at'] === $manual_absolute_expiry &&
        $manual_drift_grants[$manual_ahead]['expires_at'] === $manual_absolute_expiry;
}
$manual_checks['clock tolerance accepts exactly 15 seconds and rejects 16'] =
    arsita_qr_manual_approval_started($manual_now + 15, $manual_now) &&
    !arsita_qr_manual_approval_started($manual_now + 16, $manual_now);
$manual_too_future = $manual_drift_grants[15];
$manual_too_future['approved_at'] = $manual_now + 16;
$manual_checks['grant construction rejects approval beyond bounded clock drift'] = manual_simrs_rejected(function () use ($manual_user, $manual_too_future, $manual_now) {
    arsita_qr_grant_data($manual_user, $manual_too_future, $manual_now);
});
try {
    arsita_qr_manual_deadline($manual_future->manual['1'], $manual_now);
    $manual_checks['large future clock error is distinct from actual expiry'] = false;
} catch (ArsitaQrException $manual_clock_error) {
    $manual_checks['large future clock error is distinct from actual expiry'] = $manual_clock_error->restart &&
        strpos($manual_clock_error->getMessage(), 'sinkronisasi waktu') !== false;
}
foreach (array('request_expires_at', 'access_expires_at') as $manual_expiry_field) {
    $manual_drift_expired = manual_simrs_db($manual_pending, $manual_now, 'approved');
    $manual_drift_expired->manual['1']['decided_at'] = date('Y-m-d H:i:s', $manual_now + 3);
    $manual_drift_expired->manual['1'][$manual_expiry_field] = date('Y-m-d H:i:s', $manual_now);
    $manual_checks['future-clock allowance does not extend ' . $manual_expiry_field] = manual_simrs_rejected(function () use ($manual_marked, $manual_drift_expired, $manual_now) {
        arsita_qr_manual_claim($manual_marked, $manual_drift_expired, $manual_now);
    }) && $manual_drift_expired->manual['1']['status'] === 'approved';
}
$manual_no_actor = manual_simrs_db($manual_pending, $manual_now, 'approved');
$manual_no_actor->manual['1']['decided_by_user_id'] = null;
$manual_checks['approval without decision actor rejected'] = manual_simrs_rejected(function () use ($manual_marked, $manual_no_actor, $manual_now) {
    arsita_qr_manual_claim($manual_marked, $manual_no_actor, $manual_now);
});
$manual_race = manual_simrs_db($manual_pending, $manual_now, 'approved');
$manual_race->force_claim_loss = true;
$manual_checks['failed one-use conditional update grants nothing'] = manual_simrs_rejected(function () use ($manual_marked, $manual_race, $manual_now) {
    arsita_qr_manual_claim($manual_marked, $manual_race, $manual_now);
}) && $manual_race->manual['1']['status'] === 'approved' && $manual_race->rolled_back === 1;
$manual_long = manual_simrs_db($manual_pending, $manual_now, 'approved');
$manual_long->manual['1']['access_expires_at'] = date('Y-m-d H:i:s', $manual_now + 7200);
$manual_capped = arsita_qr_manual_claim($manual_marked, $manual_long, $manual_now);
$manual_checks['server caps overlong approval at 60 minutes from decision'] = $manual_capped['expires_at'] === $manual_now + 3300;
class ManualSimrsPolicyStatement
{
    public function execute($parameters) { return true; }
    public function fetchAll($mode)
    {
        return array(array('karyawanid' => 303, 'nama' => 'Fixture', 'tipe_pegawai_id' => 1,
            'st_aktif' => '1', 'PEGAWAI_ID_SIMRS' => 202, 'ST_AKSES_SIMRS' => null));
    }
}
class ManualSimrsPolicyConnection
{
    public function prepare($sql) { return new ManualSimrsPolicyStatement(); }
}
$manual_policy = new ManualSimrsPolicyConnection();
$manual_session_grant = arsita_qr_grant_data($manual_user, $manual_grant, $manual_now);
$manual_checks['session grant never restarts the 60-minute clock'] = $manual_session_grant['expires_at'] === $manual_now + 3300;
$manual_qr_grant = arsita_qr_grant_data($manual_user, array('id' => 5, 'login_ref' => $manual_pending['login_ref']), $manual_now);
$manual_checks['normal QR grant keeps original three-hour lifetime'] = $manual_qr_grant['kind'] === 'qr' &&
    $manual_qr_grant['expires_at'] === $manual_now + 10800;

$_SESSION = array('SES_SIMRS_USER_ID' => '101', 'SES_SIMRS_NAMA_USER' => 'fixture',
    'SES_SIMRS_PEGAWAI_ID' => '202', 'SES_SIMRS_MODUL_ID' => '3', 'SES_SIMRS_UNIT_ID' => '0',
    'SES_SIMRS_RUANG_ID' => '77', 'ARSITA_QR_GRANT' => $manual_session_grant);
$manual_checks['valid bounded manual session accepted'] = arsita_qr_grant_valid($manual_policy);
$manual_original_session = $_SESSION;
foreach ($manual_drift_grants as $manual_ahead => $manual_drift_grant) {
    $_SESSION = $manual_original_session;
    $_SESSION['ARSITA_QR_GRANT'] = $manual_drift_grant;
    $manual_checks['session validation accepts bounded approval clock ahead ' . $manual_ahead] = arsita_qr_grant_valid($manual_policy);
}
$_SESSION = $manual_original_session;
$_SESSION['ARSITA_QR_GRANT']['approved_at'] = time() + 60;
$manual_checks['session validation rejects far-future approval clock'] = !arsita_qr_grant_valid($manual_policy);
$_SESSION = $manual_original_session;
$_SESSION['ARSITA_QR_GRANT']['expires_at'] = $manual_now + 7200;
$manual_checks['overextended manual session rejected'] = !arsita_qr_grant_valid($manual_policy);
$_SESSION['ARSITA_QR_GRANT'] = $manual_session_grant;
$_SESSION['ARSITA_QR_GRANT']['expires_at'] = $manual_now - 1;
$manual_checks['expired manual session rejected'] = !arsita_qr_grant_valid($manual_policy);

$manual_cancel = manual_simrs_db($manual_pending, $manual_now, 'approved');
$manual_cancel->nonces[11] = array('expired_at' => date('Y-m-d H:i:s', $manual_now + 23), 'used_at' => null);
arsita_qr_cancel_pending($manual_marked, $manual_cancel);
$manual_checks['cancel closes manual permission and QR together'] = $manual_cancel->manual['1']['status'] === 'cancelled' &&
    strtotime($manual_cancel->nonces[11]['expired_at']) === $manual_now && $manual_cancel->begun === 1;
$manual_cancel_replay = manual_simrs_db($manual_pending, $manual_now, 'consumed');
$manual_cancel_replay->manual['1']['consumed_at'] = date('Y-m-d H:i:s', $manual_now);
arsita_qr_cancel_pending($manual_marked, $manual_cancel_replay);
$manual_checks['cancel cannot erase consumed manual audit'] = $manual_cancel_replay->manual['1']['status'] === 'consumed';
$manual_cancel_fail = manual_simrs_db($manual_pending, $manual_now, 'approved');
$manual_cancel_fail->fail_cancel = true;
$manual_cancel_fail->nonces[11] = array('expired_at' => date('Y-m-d H:i:s', $manual_now + 23), 'used_at' => null);
try { arsita_qr_cancel_pending($manual_marked, $manual_cancel_fail); } catch (Exception $e) {}
$manual_checks['failed cancel restores QR and manual state atomically'] = $manual_cancel_fail->manual['1']['status'] === 'approved' &&
    strtotime($manual_cancel_fail->nonces[11]['expired_at']) === $manual_now + 23 && $manual_cancel_fail->rolled_back === 1;

$_SESSION = array('ARSITA_QR_PENDING' => $manual_marked);
$manual_checks['manual waiting mode cannot issue another QR'] = manual_simrs_rejected(function () { arsita_qr_issue(); });
$pdo = new ManualSimrsMemoryConnection($manual_now);
$pdo->user = $manual_user;
$pdo->user['AKTIF'] = '0';
$_SESSION = array('ARSITA_QR_PENDING' => $manual_pending);
$manual_checks['manual submission revalidates current active SIMRS account'] = manual_simrs_rejected(function () {
    arsita_qr_manual_request('HP tertinggal.');
}) && count($pdo->queries) === 1;
$manual_waiting_db = manual_simrs_db($manual_pending, $manual_now, 'approved');
$_SESSION = array('ARSITA_QR_PENDING' => $manual_marked);
$manual_checks['manual consumption revalidates active SIMRS account first'] = manual_simrs_rejected(function () use ($manual_waiting_db) {
    arsita_qr_manual_poll($manual_waiting_db);
}) && $manual_waiting_db->manual['1']['status'] === 'approved' && $manual_waiting_db->begun === 0;
$manual_rejected_db = manual_simrs_db($manual_pending, $manual_now, 'rejected');
$manual_rejected_db->manual['1']['decision_note'] = '<script>fixture only</script>';
$manual_rejected_state = arsita_qr_manual_poll($manual_rejected_db);
$manual_checks['rejection is shown without creating a session'] = $manual_rejected_state['state'] === 'manual_rejected' &&
    !isset($_SESSION['SES_SIMRS_REG']) && $manual_rejected_db->manual['1']['status'] === 'rejected';
$manual_failed = array();
foreach ($manual_checks as $manual_name => $manual_passed) {
    if (!$manual_passed) { $manual_failed[] = $manual_name; }
}
echo json_encode(array('passed' => count($manual_checks) - count($manual_failed),
    'total' => count($manual_checks), 'failed' => $manual_failed)) . PHP_EOL;
exit($manual_failed ? 1 : 0);
