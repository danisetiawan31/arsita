<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Isolated read-only fixtures: no application bootstrap, configured DB or network.
define('BASEPATH', __DIR__);
date_default_timezone_set('Asia/Jakarta');
class CI_Model { public $db; public function __construct() {} }
require __DIR__ . '/../../application/models/Simrs_access_monitor_model.php';

$monitor_assertions = 0;
function monitor_check($condition, $label) {
    global $monitor_assertions;
    $monitor_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $label);
}
function monitor_invalid($input, $label) {
    try { Simrs_access_monitor_model::normalize_filters($input, '2026-10-24'); }
    catch (InvalidArgumentException $error) { monitor_check($error->getMessage() === 'FILTER_INVALID', $label); return; }
    monitor_check(false, $label);
}
class MonitorResult {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function row_array() { return $this->rows ? $this->rows[0] : null; }
    public function result_array() { return $this->rows; }
}
class MonitorDB {
    public $schema; public $calls = array(); public $fail = null;
    public $summary = array('total_logins' => '3', 'active_sessions' => '1', 'closed_sessions' => '1', 'expired_sessions' => '1');
    public $rows; public $modules = array(array('id' => 4, 'name' => 'Klinik'));
    public function __construct() {
        $this->schema = array(
            'simrs_active_sessions' => array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'modul_id',
                'nama_modul', 'unit_id', 'ruang_id', 'nama_unit', 'nama_ruang', 'login_method', 'client_ip', 'client_user_agent',
                'logged_in_at', 'last_seen_at', 'expires_at', 'logout_at', 'logout_reason', 'status'),
            'simrs_login_requests' => array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'nama_dokter', 'nama_user'),
            'simrs_access_logs' => array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'nama_dokter', 'nama_user', 'nama_lokasi'),
            'simrs_access_manual_requests' => array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id',
                'nama_dokter', 'nama_user', 'decided_by_name', 'decided_at')
        );
        $base = array('id' => '9007199254740993', 'login_ref' => str_repeat('a', 64), 'karyawan_id' => 11,
            'pegawai_id_simrs' => 22, 'simrs_user_id' => 33, 'modul_id' => 4, 'unit_id' => 0, 'ruang_id' => null,
            'nama_dokter' => 'Dokter Contoh', 'nama_user' => 'penyakitdalam', 'nama_modul' => 'Klinik',
            'nama_unit' => 'Penyakit Dalam', 'nama_ruang' => null, 'login_method' => 'qr', 'client_ip' => '192.0.2.10',
            'client_user_agent' => 'Synthetic browser', 'logged_in_at' => '2026-10-24 09:10:11', 'last_seen_at' => '2026-10-24 09:11:00',
            'expires_at' => '2026-10-24 19:10:11', 'logout_at' => null, 'logout_reason' => null, 'status' => 'active',
            'effective_status' => 'active', 'decided_by_name' => null, 'decided_at' => null, 'nama_lokasi' => 'RS');
        $manual = array_merge($base, array('id' => '12', 'login_method' => 'manual', 'decided_by_name' => 'Admin SDM',
            'decided_at' => '2026-10-24 09:00:00', 'status' => 'closed', 'effective_status' => 'closed',
            'logout_at' => '2026-10-24 09:20:00', 'logout_reason' => 'logout_manual'));
        $expired = array_merge($base, array('id' => '11', 'login_method' => 'password', 'expires_at' => '2026-10-24 09:00:00',
            'status' => 'active', 'effective_status' => 'expired'));
        $this->rows = array($base, $manual, $expired);
    }
    public function table_exists($table) { return isset($this->schema[$table]); }
    public function list_fields($table) { return $this->schema[$table]; }
    public function query($sql, $bindings = array()) {
        monitor_check(preg_match('/^SELECT\s/i', $sql) === 1, 'every monitoring query is read-only SELECT');
        $this->calls[] = array('sql' => $sql, 'bindings' => $bindings);
        if (strpos($sql, 'SELECT NOW()') === 0) $kind = 'clock';
        elseif (strpos($sql, 'SELECT COUNT(*)') === 0) $kind = 'summary';
        elseif (strpos($sql, 'SELECT r.id,') === 0) $kind = 'rows';
        elseif (strpos($sql, 'SELECT r.modul_id AS id,') === 0) $kind = 'modules';
        else throw new Exception('Unexpected fixture query');
        if ($kind === $this->fail) return false;
        if ($kind === 'clock') return new MonitorResult(array(array('server_time' => '2026-10-24 12:00:00')));
        if ($kind === 'summary') return new MonitorResult(array($this->summary));
        if ($kind === 'rows') return new MonitorResult($this->rows);
        return new MonitorResult($this->modules);
    }
}
class MonitorHarness extends Simrs_access_monitor_model { public function __construct($db) { $this->db = $db; } }
function monitor_model() { $db = new MonitorDB(); return array(new MonitorHarness($db), $db); }

$defaults = Simrs_access_monitor_model::normalize_filters(array(), '2026-10-24');
monitor_check($defaults['date_from'] === '2026-10-24' && $defaults['date_to'] === '2026-10-24' && $defaults['per_page'] === 20,
    'defaults are today and twenty results');
date_default_timezone_set('Pacific/Honolulu');
$today = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
monitor_check(Simrs_access_monitor_model::normalize_filters(array())['date_from'] === $today->format('Y-m-d'),
    'default calendar uses Jakarta regardless of host timezone');
date_default_timezone_set('Asia/Jakarta');
$range = Simrs_access_monitor_model::normalize_filters(array('date_from' => '2026-01-01', 'date_to' => '2027-01-01'));
monitor_check($range['date_to'] === '2027-01-01', 'inclusive 366-day maximum is accepted');
monitor_invalid(array('date_from' => '2026-01-01', 'date_to' => '2027-01-02'), 'more than 366 inclusive days is rejected');
monitor_invalid(array('date_from' => '2026-10-25', 'date_to' => '2026-10-24'), 'reversed range is rejected');
monitor_invalid(array('date_from' => '2026-02-29'), 'invalid date cannot normalize into March');
monitor_invalid(array('date_from' => '2026-1-01'), 'date formatting is exact');
monitor_invalid(array('date_from' => '0000-01-01', 'date_to' => '0000-01-01'), 'dates outside MySQL DATETIME range are rejected');
monitor_invalid(array('date_from' => '9999-12-31', 'date_to' => '9999-12-31'), 'exclusive end cannot exceed MySQL DATETIME range');
monitor_invalid(array('date_from' => array()), 'array dates are rejected');
monitor_check(Simrs_access_monitor_model::normalize_filters(array('q' => str_repeat('é', 100)))['q'] === str_repeat('é', 100),
    'search limit counts UTF-8 characters rather than bytes');
monitor_invalid(array('q' => str_repeat('é', 101)), 'oversized Unicode search is rejected');
monitor_invalid(array('q' => "\xFF"), 'invalid UTF-8 is rejected');
monitor_invalid(array('q' => "Dokter\0A"), 'NUL search is rejected even outside the HTTP controller');
monitor_invalid(array('q' => "Dokter\0"), 'trim cannot hide a trailing NUL search');
monitor_invalid(array('q' => array('admin')), 'array search is rejected');
foreach (array('method' => "qr' OR 1=1 --", 'status' => 'any', 'module_id' => '1 OR 1=1',
    'page' => '1; DELETE FROM users', 'per_page' => 999) as $key => $value) {
    monitor_invalid(array($key => $value), 'invalid filter cannot reach SQL: ' . $key);
}
monitor_invalid(array('page' => 1000001), 'page upper bound is enforced');
monitor_invalid(array('module_id' => '2147483648'), 'module overflow is rejected');
monitor_invalid(array('page' => '01'), 'ambiguous paging is rejected');
monitor_invalid(array('per_page' => '20.0'), 'decimal page size is rejected');

list($model, $db) = monitor_model();
$input = array('date_from' => '2026-10-01', 'date_to' => '2026-10-24', 'q' => "Dokter_100%! O'Reilly",
    'method' => 'manual', 'status' => 'active', 'module_id' => '4', 'page' => 1, 'per_page' => 20);
$data = $model->listing($input);
monitor_check($data['ready'] && $data['setup_message'] === null && count($data['rows']) === 3, 'successful report is ready');
monitor_check($data['summary'] === array('total_logins' => 3, 'active_sessions' => 1, 'closed_sessions' => 1, 'expired_sessions' => 1),
    'summary uses full-result SQL counts, not unique doctors or current page length');
monitor_check($data['server_time'] === '2026-10-24 12:00:00', 'one database clock snapshot is exposed');
monitor_check($data['rows'][0]['id'] === '9007199254740993' && $data['rows'][0]['unit_id'] === '0' &&
    $data['rows'][0]['ruang_id'] === null && $data['rows'][0]['modul_id'] === '4', 'IDs preserve precision, zero and null');
monitor_check($data['rows'][1]['decided_by_name'] === 'Admin SDM' && $data['rows'][1]['logout_reason'] === 'logout_manual',
    'manual administrator and recorded logout are retained');
monitor_check($data['rows'][2]['logout_at'] === null && $data['rows'][2]['status'] === 'active' &&
    $data['rows'][2]['effective_status'] === 'expired', 'effective expiry never invents or overwrites recorded logout');
monitor_check($data['options']['modules'][0]['id'] === '4', 'module option IDs are strings');
$summary = $db->calls[1]; $rows = $db->calls[2];
monitor_check(strpos($summary['sql'], ' FROM simrs_active_sessions r') !== false && strpos($summary['sql'], 'UNION') === false,
    'only real desktop registry rows contribute to monitoring');
foreach (array('rq', 'q', 'm') as $alias) {
    monitor_check(strpos($rows['sql'], $alias . '.id = (SELECT MAX(' . $alias . '_pick.id)') !== false &&
        strpos($rows['sql'], $alias . '_pick.karyawan_id = r.karyawan_id') !== false &&
        strpos($rows['sql'], $alias . '_pick.pegawai_id_simrs = r.pegawai_id_simrs') !== false &&
        strpos($rows['sql'], $alias . '_pick.simrs_user_id = r.simrs_user_id') !== false,
        'snapshot identity is matched and duplicate audits cannot multiply rows: ' . $alias);
}
monitor_check(strpos($rows['sql'], "AND r.login_method = 'qr'") !== false && strpos($rows['sql'], "AND r.login_method = 'manual'") !== false,
    'QR and manual snapshots cannot leak across login methods');
monitor_check(strpos($rows['sql'], "O'Reilly") === false && strpos($rows['sql'], "LIKE ? ESCAPE '!'") !== false,
    'search input remains bound and LIKE escape is explicit');
monitor_check($summary['bindings'] === array('2026-10-24 12:00:00', '2026-10-24 12:00:00',
    '2026-10-01 00:00:00', '2026-10-25 00:00:00', "%Dokter!_100!%!! O'Reilly%", "%Dokter!_100!%!! O'Reilly%",
    "%Dokter!_100!%!! O'Reilly%", 'manual', '4', '2026-10-24 12:00:00'),
    'inclusive date range, literal wildcards and each filter use correctly ordered bound parameters');
monitor_check(strpos($rows['sql'], 'ORDER BY r.logged_in_at DESC, r.id DESC LIMIT 20 OFFSET 0') !== false,
    'server-side pagination has stable date and primary-key order');
monitor_check(strpos($rows['sql'], "CASE WHEN r.status = 'active' AND r.expires_at <= ? THEN 'expired'") !== false &&
    strpos($rows['sql'], 'last_seen_at <=') === false, 'effective expired status uses absolute expiry without a guessed idle timeout');
monitor_check(!preg_match('/SELECT\s+\*|session_token_hash|browser_token_hash|\bKUNCI\b|\bNIK\b|\bNIP\b/i', $rows['sql']),
    'explicit projection omits credentials, session secrets and identity numbers');

list($model, $db) = monitor_model(); $db->summary['total_logins'] = '201'; $db->summary['active_sessions'] = '199';
$data = $model->listing(array('page' => 999999));
monitor_check($data['pagination']['page'] === 11 && $data['filters']['page'] === 11 && $data['pagination']['total_pages'] === 11 &&
    $data['pagination']['has_previous'] && !$data['pagination']['has_more'], 'large page is clamped to last actual page');
monitor_check(strpos($db->calls[2]['sql'], 'LIMIT 20 OFFSET 200') !== false, 'clamped offset is computed server-side');

list($model, $db) = monitor_model(); $db->schema = array('simrs_active_sessions' => $db->schema['simrs_active_sessions']);
$data = $model->listing(); $sql = $db->calls[2]['sql'];
monitor_check($data['ready'] && strpos($sql, "CONCAT('Dokter #', r.pegawai_id_simrs) AS nama_dokter") !== false &&
    strpos($sql, "CONCAT('Akun #', r.simrs_user_id) AS nama_user") !== false && strpos($sql, 'LEFT JOIN') === false,
    'missing optional identity tables keeps registry report with valid fallback SQL');
monitor_check(strpos($sql, 'NULL AS decided_by_name, NULL AS decided_at, NULL AS nama_lokasi') !== false,
    'unavailable optional audits do not fabricate approval or GPS details');
list($model, $db) = monitor_model(); $db->schema['simrs_access_logs'] = array('id');
$data = $model->listing();
monitor_check($data['ready'] && strpos($db->calls[2]['sql'], 'LEFT JOIN simrs_access_logs') === false,
    'optional partial schema is skipped safely');
list($model, $db) = monitor_model(); unset($db->schema['simrs_active_sessions']);
$data = $model->listing();
monitor_check(!$data['ready'] && $data['setup_message'] && !$db->calls, 'missing registry is unavailable, not a false empty report');
list($model, $db) = monitor_model(); $db->schema['simrs_active_sessions'] = array('id');
monitor_check(!$model->listing()['ready'] && !$db->calls, 'partial required schema is unavailable');
foreach (array('clock', 'summary', 'rows', 'modules') as $failure) {
    list($model, $db) = monitor_model(); $db->fail = $failure; $data = $model->listing();
    monitor_check(!$data['ready'] && $data['setup_message'] && !$data['rows'] && $data['summary']['total_logins'] === 0,
        'failed query returns an explicit failure without partial success: ' . $failure);
}
list($model, $db) = monitor_model(); $db->summary = array('total_logins' => '0', 'active_sessions' => '0', 'closed_sessions' => '0', 'expired_sessions' => '0');
$db->rows = array(); $db->modules = array(); $data = $model->listing();
monitor_check($data['ready'] && !$data['rows'] && $data['pagination']['page'] === 1 && $data['pagination']['total_pages'] === 1 &&
    !$data['pagination']['has_more'], 'successful empty result is distinguishable from unavailable data');
$source = file_get_contents(__DIR__ . '/../../application/models/Simrs_access_monitor_model.php');
monitor_check(!preg_match('/\b(INSERT\s+INTO|UPDATE\s+simrs|DELETE\s+FROM|ALTER\s+TABLE|CREATE\s+TABLE|FOR\s+UPDATE)\b/i', $source),
    'monitor model has no persistence or lock operation');
monitor_check(strpos($source, "database('simrs'") === false && strpos($source, "database('siap'") === false,
    'monitor has no cross-server or employee-database dependency');
echo 'PASS ' . $monitor_assertions . " monitoring model assertions\n";
