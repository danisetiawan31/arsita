<?php
// Synthetic, read-only collaborators only. No application DB config or bootstrap.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', __DIR__);
date_default_timezone_set('Asia/Jakarta');
class CI_Model { public $db; public function __construct() {} }
class CI_Controller { public function __construct() {} }
require __DIR__ . '/../../application/libraries/Simrs_access_token.php';
require __DIR__ . '/../../application/models/Simrs_access_model.php';
require __DIR__ . '/../../application/controllers/api/Simrs_access.php';
$history_assertions = 0;
function history_check($condition, $message) {
    global $history_assertions; $history_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
class HistoryPageResult {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function row_array() { return isset($this->rows[0]) ? $this->rows[0] : null; }
    public function result_array() { return $this->rows; }
}
class HistoryPageDB {
    public $qr = array(); public $manual = array(); public $registry = array(); public $queries = array();
    public $has_manual = true; public $has_registry = true;
    public function table_exists($table) {
        return $table === 'simrs_access_manual_requests' ? $this->has_manual : ($table === 'simrs_active_sessions' && $this->has_registry);
    }
    private function find($rows, $reference, $owner) {
        foreach ($rows as $row) if ($row['login_ref'] === $reference && $row['karyawan_id'] === $owner) return $row;
        return null;
    }
    private function source($source, $owner) {
        $rows = array();
        $input = $source === 'qr' ? $this->qr : ($source === 'manual' ? $this->manual : $this->registry);
        foreach ($input as $row) {
            if ($row['karyawan_id'] !== $owner) continue;
            if ($source !== 'registry' && $this->has_registry && $this->find($this->registry, $row['login_ref'], $owner)) continue;
            if ($source === 'manual' && ($row['status'] !== 'consumed' || $row['consumed_at'] === null)) continue;
            $out = array('id' => $row['id'], 'nama_modul' => $row['nama_modul'], 'nama_unit' => $row['nama_unit'], 'nama_ruang' => $row['nama_ruang'],
                'history_source' => $source, 'session_status' => null, 'client_ip' => null, 'client_user_agent' => null,
                'last_seen_at' => null, 'session_expires_at' => null, 'logout_at' => null, 'logout_reason' => null, 'decided_by_name' => null);
            if ($source === 'registry') {
                $qr = $this->find($this->qr, $row['login_ref'], $owner);
                $manual = $this->has_manual ? $this->find($this->manual, $row['login_ref'], $owner) : null;
                $is_manual = $row['login_method'] === 'manual'; $is_password = $row['login_method'] === 'password';
                $out['login_at'] = $row['logged_in_at']; $out['access_method'] = $is_password ? 'password' : ($is_manual ? 'manual' : 'qr');
                $out['nama_user'] = $qr ? $qr['nama_user'] : ($manual ? $manual['nama_user'] : 'Akun ' . $row['simrs_user_id']);
                $out['st_akses_simrs'] = $is_password ? 1 : ($is_manual ? ($manual ? $manual['st_akses_simrs'] : null) : ($qr ? $qr['st_akses_simrs'] : null));
                $out['nama_lokasi'] = $qr ? $qr['nama_lokasi'] : null;
                $out['decided_by_name'] = $manual ? $manual['decided_by_name'] : null;
                foreach (array('client_ip', 'client_user_agent', 'last_seen_at', 'logout_at', 'logout_reason') as $field) $out[$field] = $row[$field];
                $out['session_status'] = $row['status']; $out['session_expires_at'] = $row['expires_at'];
            } else {
                $out['login_at'] = $source === 'manual' ? $row['consumed_at'] : $row['login_at'];
                $out['nama_user'] = $row['nama_user']; $out['st_akses_simrs'] = $row['st_akses_simrs'];
                $out['nama_lokasi'] = $source === 'manual' ? null : $row['nama_lokasi']; $out['access_method'] = $source;
                if ($source === 'manual') $out['decided_by_name'] = $row['decided_by_name'];
            }
            $rows[] = $out;
        }
        return $rows;
    }
    public function query($sql, $bindings) {
        $this->queries[] = array($sql, $bindings);
        history_check(preg_match('/^\s*SELECT\b/i', $sql), 'history performs SELECT only');
        history_check(!preg_match('/session_token_hash|browser_token_hash|password|KUNCI|device_id/', str_replace("'password'", "'method'", $sql)), 'history selects no credentials or session secrets');
        foreach ($bindings as $owner) history_check($owner === 11, 'every source is bound to authenticated owner');
        history_check(!$this->has_manual ? strpos($sql, 'simrs_access_manual_requests') === false : true, 'missing manual table is never referenced');
        history_check(!$this->has_registry ? strpos($sql, 'simrs_active_sessions') === false : true, 'missing registry table is never referenced');
        if (strpos($sql, 'SELECT COUNT(*) AS total') === 0) {
            $source = strpos($sql, ' FROM simrs_access_logs q') !== false ? 'qr' : (strpos($sql, ' FROM simrs_access_manual_requests m') !== false ? 'manual' : 'registry');
            $alias = $source === 'qr' ? 'q' : ($source === 'manual' ? 'm' : 'r');
            history_check(strpos($sql, ' WHERE ' . $alias . '.karyawan_id = ?') !== false, 'count has a direct owner predicate');
            if ($source === 'manual') history_check(strpos($sql, "m.status = 'consumed' AND m.consumed_at IS NOT NULL") !== false, 'pending approvals cannot count as manual logins');
            if ($source !== 'registry' && $this->has_registry) history_check(strpos($sql, 'NOT EXISTS') !== false, 'registry replaces duplicate audit row');
            return new HistoryPageResult(array(array('total' => count($this->source($source, $bindings[0])))));
        }
        history_check(strpos($sql, 'ORDER BY login_at DESC, CAST(id AS UNSIGNED) DESC') !== false, 'database orders the complete merged history before pagination');
        $rows = $this->source('qr', $bindings[0]);
        if ($this->has_manual) $rows = array_merge($rows, $this->source('manual', $bindings[0]));
        if ($this->has_registry) $rows = array_merge($rows, $this->source('registry', $bindings[0]));
        usort($rows, function ($left, $right) {
            $time = strcmp($right['login_at'], $left['login_at']);
            if ($time) return $time;
            $id = strnatcmp((string) $right['id'], (string) $left['id']);
            return $id ? $id : strcmp($left['history_source'], $right['history_source']);
        });
        preg_match('/LIMIT ([0-9]+) OFFSET ([0-9]+)/', $sql, $limit);
        history_check(isset($limit[2]), 'bounded SQL pagination uses limit and offset');
        return new HistoryPageResult(array_slice($rows, (int) $limit[2], (int) $limit[1]));
    }
}
function history_audit($id, $manual = false, $owner = 11) {
    $row = array('id' => $id, 'login_ref' => hash('sha256', ($manual ? 'manual' : 'qr') . $id), 'karyawan_id' => $owner,
        'nama_user' => 'Synthetic account', 'nama_modul' => 'Synthetic module', 'nama_unit' => null, 'nama_ruang' => null,
        'st_akses_simrs' => $manual ? null : 1, 'nama_lokasi' => 'Synthetic location');
    if ($manual) { $row['status'] = 'consumed'; $row['consumed_at'] = '2026-10-20 09:00:00'; $row['decided_by_name'] = 'Synthetic admin'; }
    else $row['login_at'] = '2026-10-21 08:' . str_pad((string) ($id - 1), 2, '0', STR_PAD_LEFT) . ':00';
    return $row;
}
function history_session($id, $audit, $time, $manual = false) {
    return array('id' => $id, 'login_ref' => $audit['login_ref'], 'karyawan_id' => $audit['karyawan_id'], 'simrs_user_id' => 99,
        'nama_modul' => $audit['nama_modul'], 'nama_unit' => $audit['nama_unit'], 'nama_ruang' => $audit['nama_ruang'],
        'login_method' => $manual ? 'manual' : 'qr', 'logged_in_at' => $time, 'last_seen_at' => $time,
        'expires_at' => '2026-10-21 12:00:00', 'status' => 'closed', 'logout_at' => '2026-10-21 10:00:00',
        'logout_reason' => 'takeover', 'client_ip' => '192.0.2.10', 'client_user_agent' => 'Synthetic PC');
}
$db = new HistoryPageDB();
for ($id = 1; $id <= 45; $id++) $db->qr[] = history_audit($id);
for ($id = 100; $id < 107; $id++) $db->manual[] = history_audit($id, true);
$db->registry[] = history_session('18446744073709551614', $db->qr[44], '2026-10-21 09:30:00');
$db->registry[] = history_session('2', $db->manual[0], '2026-10-21 09:31:00', true);
$db->registry[] = history_session('3', $db->qr[43], '2026-10-21 09:32:00');
$db->registry[2]['status'] = 'active'; $db->registry[2]['logout_at'] = null; $db->registry[2]['logout_reason'] = null;
$db->qr[] = history_audit(900, false, 99); $db->manual[] = history_audit(901, true, 99);
$db->registry[] = history_session('902', $db->qr[45], '2026-10-21 09:59:00');
$pending = history_audit(903, true); $pending['status'] = 'approved'; $db->manual[] = $pending;
$unconsumed = history_audit(904, true); $unconsumed['consumed_at'] = null; $db->manual[] = $unconsumed;
$reflection = new ReflectionClass('Simrs_access_model'); $model = $reflection->newInstanceWithoutConstructor(); $model->db = $db;
$all = array();
for ($page = 1; $page <= 3; $page++) {
    $data = $model->history(11, array('page' => $page, 'page_size' => 20));
    history_check($data['page'] === $page && $data['total'] === 52, 'page metadata includes all owned records without duplicate registry audits');
    history_check(count($data['items']) === ($page < 3 ? 20 : 12), 'records older than latest twenty remain accessible');
    history_check($data['has_more'] === ($page < 3), 'has_more follows full history, not source fetch cap');
    $all = array_merge($all, $data['items']);
}
history_check(count(array_unique(array_column($all, 'history_key'))) === 52, 'three pages contain no repeated history identities');
history_check($all[0]['history_source'] === 'registry' && $all[0]['session_status'] === 'active', 'registry supplies actual active-session state');
history_check($all[1]['access_method'] === 'manual' && $all[1]['location_required'] === false && $all[1]['st_akses_simrs'] === null, 'manual registry entry preserves location flag without asserting GPS');
history_check($all[2]['id'] === '18446744073709551614' && $all[2]['logout_reason'] === 'takeover' && $all[2]['client_ip'] === '192.0.2.10', 'large registry ID and logout metadata retained without credential values');
$last = $model->history(11, array('page' => 999999, 'page_size' => 20));
history_check($last['page'] === 3 && !$last['has_more'], 'oversized page clamps to last owned page');
$db->has_manual = false; $db->has_registry = false; $db->queries = array();
$qr_only = $model->history(11, array('page' => 2, 'page_size' => 20));
history_check($qr_only['total'] === 45 && count($qr_only['items']) === 20, 'missing optional DDL keeps older QR pages available');
history_check(count($db->queries) === 2, 'QR-only paging needs bounded count and page queries');

class HistoryApiInput {
    public $params = array();
    public function method() { return 'GET'; }
    public function get($name, $filter = false) { return isset($this->params[$name]) ? $this->params[$name] : null; }
    public function get_request_header($name, $filter = false) { return 'Bearer fixture'; }
    public function ip_address() { return '127.0.0.1'; }
}
class HistoryApiOutput {
    public $body; public $status;
    public function set_status_header($value) { $this->status = $value; return $this; }
    public function set_output($value) { $this->body = json_decode($value, true); return $this; }
}
class HistoryApiJwt { public function decode($token) { return array('karyawan_id' => 11, 'device_id' => 'fixture-device'); } }
class HistoryApiService extends Simrs_access_model {
    public function __construct($db) { $this->db = $db; }
    public function device($id) { return array('device_id' => 'fixture-device'); }
}
class HistoryApi extends Simrs_access {
    public $input; public $output; public $jwt_lib; public $simrs_access;
    public function __construct($db) { $this->input = new HistoryApiInput(); $this->output = new HistoryApiOutput(); $this->jwt_lib = new HistoryApiJwt(); $this->simrs_access = new HistoryApiService($db); }
}
$api = new HistoryApi($db); $api->input->params = array('page' => '2', 'page_size' => '20', 'karyawan_id' => '99'); $api->history();
history_check($api->output->body['status'] && $api->output->body['data']['page'] === 2 && $api->output->body['data']['total'] === 45, 'API ignores requested foreign owner and pages authenticated identity');
foreach (array(array('page' => '0'), array('page' => array('1')), array('page_size' => '51'), array('page_size' => '-1')) as $invalid) {
    $api->input->params = $invalid; $api->history();
    history_check(!$api->output->body['status'] && $api->output->body['code'] === 'INVALID_INPUT', 'API rejects invalid or oversized paging inputs');
}
$password_db = new HistoryPageDB();
$password_audit = history_audit(905);
$password_db->registry[] = history_session('906', $password_audit, '2026-10-22 09:00:00');
$password_db->registry[0]['login_method'] = 'password';
$password_model = $reflection->newInstanceWithoutConstructor(); $password_model->db = $password_db;
$password_history = $password_model->history(11, array('page' => 1, 'page_size' => 20));
history_check($password_history['total'] === 1 && count($password_history['items']) === 1, 'password registry session appears without any scan audit');
$password_item = $password_history['items'][0];
history_check($password_item['access_method'] === 'password', 'password session is never labelled as QR approval');
history_check($password_item['st_akses_simrs'] === 1 && $password_item['location_required'] === false, 'direct password entry records no location requirement');
history_check($password_item['nama_lokasi'] === null && !$password_db->qr && !$password_db->manual, 'direct password history invents no scan, location or manual evidence');

echo 'OK: ' . $history_assertions . ' history paging assertions; synthetic data only, no database writes.' . PHP_EOL;
