<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// Pure CLI tests: all framework and database collaborators below are in memory.
// No application bootstrap, configured credentials, network, or database is used.
define('BASEPATH', __DIR__);
define('FCPATH', __DIR__ . '/nonexistent-public-fixture/');
function base_url($path = '') { return 'https://arsita.example.test/absen_qr_dev/' . ltrim($path, '/'); }
date_default_timezone_set('Asia/Jakarta');

class CI_Model { public $db; public function __construct() {} }
class CI_Controller { public function __construct() {} }
require __DIR__ . '/../../application/libraries/Simrs_access_token.php';
require __DIR__ . '/../../application/models/Simrs_access_model.php';
require __DIR__ . '/../../application/controllers/api/Simrs_access.php';

$test_count = 0;
function check($condition, $message) {
    global $test_count;
    $test_count++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
function expect_code($callback, $code, $message) {
    try { $callback(); } catch (Exception $error) {
        check($error->getMessage() === $code, $message . ' (' . $error->getMessage() . ')');
        return;
    }
    check(false, $message . ' (not rejected)');
}
function fixture($now = null) {
    $now = $now === null ? time() : $now;
    return array('v' => 1, 'purpose' => 'simrs_access', 'login_ref' => str_repeat('a', 64),
        'nonce' => str_repeat('b', 24), 'nonce_id' => 1, 'iat' => $now, 'exp' => $now + 23,
        'session_exp' => $now + 600, 'karyawan_id' => 11, 'pegawai_id_simrs' => 22,
        'simrs_user_id' => 33, 'nama_user' => 'Dokter Poliklinik', 'nama_dokter' => 'Nama dari SIMRS',
        'modul_id' => 44, 'nama_modul' => 'Rawat Jalan', 'unit_id' => 0, 'nama_unit' => null,
        'ruang_id' => 33, 'nama_ruang' => null, 'location_id' => 10);
}
$secret = str_repeat('test-only-', 5);
function signed_fixture(array $payload, $key = null) {
    global $secret;
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return rtrim(strtr(base64_encode($json), '+/', '-_'), '=') . '.' . hash_hmac('sha256', $json, $key ?: $secret);
}
$verifier = new Simrs_access_token(array('secret' => $secret, 'ttl' => 23, 'max_pending_seconds' => 600));
$now = time();
$payload = fixture($now);
$verified = $verifier->verify(signed_fixture($payload), $now);
check($verified['unit_id'] === 0 && $verified['ruang_id'] === 33, 'source optional zero and unresolved positive room ID preserved');
expect_code(function () use ($verifier, $payload, $now) {
    $verifier->verify(signed_fixture($payload, 'wrong-signing-key'), $now);
}, 'QR_INVALID', 'foreign signature rejected');
foreach (array(
    'purpose' => 'attendance', 'v' => 2, 'karyawan_id' => 0, 'simrs_user_id' => -1,
    'unit_id' => -1, 'nonce' => str_repeat('z', 24), 'login_ref' => str_repeat('a', 63),
    'nama_user' => str_repeat('x', 151), 'nama_modul' => array('not a label'),
    'iat' => $now + 20, 'exp' => $now + 24, 'session_exp' => $now + 601
) as $field => $bad) {
    $invalid = $payload; $invalid[$field] = $bad;
    expect_code(function () use ($verifier, $invalid, $now) { $verifier->verify(signed_fixture($invalid), $now); },
        'QR_INVALID', 'invalid signed field rejected: ' . $field);
}
$expired = fixture($now - 24);
expect_code(function () use ($verifier, $expired, $now) { $verifier->verify(signed_fixture($expired), $now); }, 'QR_EXPIRED', 'expired token rejected');
$nullable_location = $payload; $nullable_location['location_id'] = null;
check($verifier->verify(signed_fixture($nullable_location), $now)['location_id'] === null, 'nullable location remains available for exempt doctor');
$clock_verifier = new Simrs_access_token(array('secret' => $secret, 'ttl' => 23,
    'max_pending_seconds' => 600, 'clock_drift_seconds' => 15));
foreach (array(6, 15) as $ahead) {
    $clock_payload = fixture($now + $ahead);
    check($clock_verifier->verify(signed_fixture($clock_payload), $now)['iat'] === $now + $ahead,
        'issuer clock ahead by ' . $ahead . ' seconds accepted within bounded future iat tolerance');
}
$clock_payload = fixture($now + 16);
expect_code(function () use ($clock_verifier, $clock_payload, $now) {
    $clock_verifier->verify(signed_fixture($clock_payload), $now);
}, 'QR_INVALID', 'issuer clock ahead by 16 seconds rejected');
$clock_payload = fixture($now - 23);
expect_code(function () use ($clock_verifier, $clock_payload, $now) {
    $clock_verifier->verify(signed_fixture($clock_payload), $now);
}, 'QR_EXPIRED', 'future iat tolerance never extends signed expiry');
$unicode = $payload; $unicode['nama_user'] = str_repeat("\xc3\xa9", 150);
check($verifier->verify(signed_fixture($unicode), $now)['nama_user'] === $unicode['nama_user'], 'UTF8 length measured in characters without mbstring');

class MemoryResult {
    private $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function row_array() { return isset($this->rows[0]) ? $this->rows[0] : null; }
    public function result_array() { return $this->rows; }
    public function num_rows() { return count($this->rows); }
}
class MemoryDB {
    public $nonces = array(); public $logs = array(); public $writes = array();
    public $fail_insert = false; public $db_debug = false;
    private $snapshot; private $where = array(); private $affected = 0; private $inserted = 0;
    public function trans_begin() { $this->snapshot = array($this->nonces, $this->logs, $this->writes); return true; }
    public function trans_rollback() {
        if ($this->snapshot !== null) { list($this->nonces, $this->logs, $this->writes) = $this->snapshot; $this->snapshot = null; }
        return true;
    }
    public function trans_status() { return true; }
    public function trans_commit() { $this->snapshot = null; return true; }
    public function query($sql, $binds) {
        check(strpos($sql, 'FOR UPDATE') !== false, 'nonce locked before mutation');
        $nonce = isset($this->nonces[$binds[0]]) ? $this->nonces[$binds[0]] : null;
        return new MemoryResult($nonce && $nonce['nonce'] === $binds[1] ? array($nonce) : array());
    }
    public function get_where($table, $where, $limit = null) {
        if ($table !== 'simrs_access_logs') throw new Exception('Unexpected mock query: ' . $table);
        $log = isset($this->logs[$where['login_ref']]) ? $this->logs[$where['login_ref']] : null;
        return new MemoryResult($log ? array($log) : array());
    }
    public function where($name, $value = null, $escape = null) { $this->where[$name] = $value; return $this; }
    public function update($table, $data) {
        check($table === 'q_nonces_simrs', 'only isolated nonce table updated');
        $id = $this->where['id']; $this->affected = 0;
        if (isset($this->nonces[$id]) && $this->nonces[$id]['used_at'] === null
            && $this->nonces[$id]['nonce'] === $this->where['nonce']
            && $this->nonces[$id]['expired_at'] > $this->where['expired_at >']) {
            $this->nonces[$id] = array_merge($this->nonces[$id], $data); $this->affected = 1;
        }
        $this->writes[] = $table; $this->where = array(); return true;
    }
    public function affected_rows() { return $this->affected; }
    public function insert($table, $data) {
        check($table === 'simrs_access_logs', 'only isolated access log inserted');
        if ($this->fail_insert) return false;
        foreach ($this->logs as $existing) {
            if ($existing['nonce_id'] === $data['nonce_id'] || $existing['login_ref'] === $data['login_ref']) return false;
        }
        $data['id'] = ++$this->inserted; $this->logs[$data['login_ref']] = $data; $this->writes[] = $table; return true;
    }
    public function insert_id() { return $this->inserted; }
}
function employee_fixture($flag = null) {
    return array('karyawanid' => 11, 'nama' => 'Nama ARSITA berbeda', 'PEGAWAI_ID_SIMRS' => 22,
        'ST_AKSES_SIMRS' => $flag, 'st_aktif' => 1, 'tipe_pegawai_id' => 1);
}
class TransactionModel extends Simrs_access_model {
    public $employee;
    public function __construct($db) { $this->db = $db; $this->employee = employee_fixture(); }
    public function doctor($id) { return array('eligible' => true, 'message' => 'OK', 'employee' => $this->employee); }
}
function nonce_fixture($payload) {
    return array('id' => $payload['nonce_id'], 'nonce' => $payload['nonce'], 'used_at' => null,
        'expired_at' => date('Y-m-d H:i:s', $payload['exp']));
}
$db = new MemoryDB(); $db->nonces[1] = nonce_fixture($payload); $model = new TransactionModel($db);
$evidence = array('nama_lokasi' => 'RS', 'radius_m' => 293, 'scan_lat' => -6.1, 'scan_lng' => 106.6,
    'accuracy_m' => 5, 'distance_m' => 0);
$saved = $model->approve($payload, employee_fixture(), $evidence, 'device-test', '127.0.0.1');
check(!$saved['idempotent'] && count($db->logs) === 1 && $db->nonces[1]['used_at'] !== null, 'successful approval consumes nonce and logs once');
check($saved['log']['nama_dokter'] === 'Nama dari SIMRS', 'signed SIMRS doctor snapshot retained independently of ARSITA name');
$again = $model->approve($payload, employee_fixture(), $evidence, 'device-test', '127.0.0.1');
check($again['idempotent'] && count($db->logs) === 1, 'same accepted challenge is idempotent');
$refresh = $payload; $refresh['nonce_id'] = 2; $refresh['nonce'] = str_repeat('c', 24);
$db->nonces[2] = nonce_fixture($refresh);
$again = $model->approve($refresh, employee_fixture(), $evidence, 'device-test', '127.0.0.1');
check($again['idempotent'] && $db->nonces[2]['used_at'] === null, 'refresh shares login approval without consuming another nonce');
$changed = $refresh; $changed['simrs_user_id'] = 99;
expect_code(function () use ($model, $changed, $evidence) {
    $model->approve($changed, employee_fixture(), $evidence, 'device-test', '127.0.0.1');
}, 'LOGIN_CONTEXT_MISMATCH', 'same login_ref cannot authorize another account');
check($db->nonces[2]['used_at'] === null, 'context rejection never consumes nonce');
$new_login = $refresh; $new_login['login_ref'] = str_repeat('d', 64);
$saved = $model->approve($new_login, employee_fixture(), $evidence, 'device-test', '127.0.0.1');
check(!$saved['idempotent'] && count($db->logs) === 2, 'new login to same module produces another log');
$fail_payload = $payload; $fail_payload['nonce_id'] = 3; $fail_payload['nonce'] = str_repeat('e', 24); $fail_payload['login_ref'] = str_repeat('e', 64);
$db->nonces[3] = nonce_fixture($fail_payload); $db->fail_insert = true;
expect_code(function () use ($model, $fail_payload, $evidence) {
    $model->approve($fail_payload, employee_fixture(), $evidence, 'device-test', '127.0.0.1');
}, 'SERVICE_UNAVAILABLE', 'log insertion failure rejects approval');
check($db->nonces[3]['used_at'] === null && count($db->logs) === 2, 'log failure rolls back nonce consumption');
$db->fail_insert = false; $model->employee['ST_AKSES_SIMRS'] = 1;
expect_code(function () use ($model, $fail_payload, $evidence) {
    $model->approve($fail_payload, employee_fixture(), $evidence, 'device-test', '127.0.0.1');
}, 'SETTINGS_CHANGED', 'flag changed between inspect and save rejected');
check($db->nonces[3]['used_at'] === null, 'changed setting leaves nonce untouched');

class EmployeeDB {
    public $employee; public $mapping_rows = 1;
    public function __construct() { $this->employee = employee_fixture(); }
    public function select($fields) { return $this; }
    public function get_where($table, $where, $limit = null) {
        if (isset($where['karyawanid'])) return new MemoryResult($this->employee ? array($this->employee) : array());
        return new MemoryResult(array_fill(0, $this->mapping_rows, array('karyawanid' => 11)));
    }
}
$employee_db = new EmployeeDB();
$reflected_model = new ReflectionClass('Simrs_access_model');
$eligibility_model = $reflected_model->newInstanceWithoutConstructor();
$siap_property = $reflected_model->getProperty('db_siap');
$siap_property->setAccessible(true); $siap_property->setValue($eligibility_model, $employee_db);
check($eligibility_model->doctor(11)['eligible'], 'one active mapped doctor eligible');
$employee_db->mapping_rows = 2;
check(!$eligibility_model->doctor(11)['eligible'], 'duplicate mapping blocked even if another row inactive');
$employee_db->mapping_rows = 1; $employee_db->employee['st_aktif'] = 0;
check(!$eligibility_model->doctor(11)['eligible'], 'inactive ARSITA doctor blocked');
$employee_db->employee = employee_fixture(); $employee_db->employee['tipe_pegawai_id'] = 2;
check(!$eligibility_model->doctor(11)['eligible'], 'other QR employee type blocked');
$employee_db->employee = employee_fixture(); $employee_db->employee['PEGAWAI_ID_SIMRS'] = null;
check(!$eligibility_model->doctor(11)['eligible'], 'unmapped doctor blocked');
$employee_db->employee = null;
check(!$eligibility_model->doctor(11)['eligible'], 'missing QR employee handled as ineligible');

class MockInput {
    public $raw_input_stream; public $verb = 'POST'; public $header = 'Bearer test-jwt';
    public function method() { return $this->verb; }
    public function get_request_header($name, $filter = false) { return $this->header; }
    public function ip_address() { return '127.0.0.1'; }
}
class MockOutput {
    public $http_status = 200; public $body;
    public function set_status_header($status) { $this->http_status = $status; return $this; }
    public function set_output($body) { $this->body = json_decode($body, true); return $this; }
}
class MockJwt {
    public $payload = array('karyawan_id' => 11, 'device_id' => 'device-test');
    public function decode($token) { return $this->payload; }
}
class MockConfig { public function item($name) { return $name === 'simrs_access_location_id' ? 10 : null; } }
class ApiService extends Simrs_access_model {
    public $employee; public $eligible = true; public $registered_device = 'device-test';
    public $nonce_row; public $existing = null; public $approvals = 0; public $last_evidence;
    public $location_row = array('id' => 10, 'name' => 'RS', 'lat' => -6.1, 'lng' => 106.6, 'radius' => 293, 'st_aktif_simrs' => 1, 'is_active' => null);
    public function __construct($payload) { $this->employee = employee_fixture(); $this->nonce_row = nonce_fixture($payload); }
    public function doctor($id) { return array('eligible' => $this->eligible, 'message' => $this->eligible ? 'Terhubung' : 'Belum terhubung', 'employee' => $this->employee); }
    public function device($id) { return array('device_id' => $this->registered_device); }
    public function nonce(array $payload) { return $this->nonce_row; }
    public function approval($ref) { return $this->existing; }
    public function location($id) { return $id === null ? null : $this->location_row; }
    public function history($id) { return array(); }
    public function approve(array $payload, array $employee, array $evidence, $device_id, $ip_address) {
        $this->approvals++; $this->last_evidence = $evidence;
        return array('log' => array_merge($payload, array('id' => 1, 'login_at' => date('Y-m-d H:i:s'))), 'idempotent' => false);
    }
}
class ApiHarness extends Simrs_access {
    public $input; public $output; public $jwt_lib; public $config; public $simrs_access; public $simrs_access_token;
    public function __construct($service, $verifier) {
        $this->input = new MockInput(); $this->output = new MockOutput(); $this->jwt_lib = new MockJwt();
        $this->config = new MockConfig(); $this->simrs_access = $service; $this->simrs_access_token = $verifier;
    }
    public function request($action, array $body = array()) {
        $this->input->verb = in_array($action, array('me', 'history'), true) ? 'GET' : 'POST';
        $this->input->raw_input_stream = json_encode($body);
        $this->output = new MockOutput(); $this->$action(); return $this->output->body;
    }
}
// Fresh clock for API tests, independent of the pure transaction tests above.
$payload = fixture(); $token = signed_fixture($payload); $service = new ApiService($payload); $api = new ApiHarness($service, $verifier);
$result = $api->request('inspect', array('token' => $token));
check($result['status'] && $result['data']['location_required'] && $service->approvals === 0, 'inspect validates context without writes');
$result = $api->request('scan', array('token' => $token));
check(!$result['status'] && $result['code'] === 'LOCATION_REQUIRED' && $service->approvals === 0, 'normal doctor cannot skip GPS');
$result = $api->request('scan', array('token' => $token, 'lat' => -7, 'lng' => 106.6, 'accuracy' => 5));
check(!$result['status'] && $result['code'] === 'OUTSIDE_LOCATION' && $service->approvals === 0, 'outside area rejected before mutation');
$result = $api->request('scan', array('token' => $token, 'lat' => -6.1, 'lng' => 106.6, 'accuracy' => 5));
check($result['status'] && $result['data']['approved'] && $service->approvals === 1, 'inside active SIMRS location approved even is_active NULL');
check($service->last_evidence['distance_m'] === 0.0, 'evidence retains measured distance');
$service->employee['ST_AKSES_SIMRS'] = 1;
$result = $api->request('inspect', array('token' => $token));
check($result['status'] && !$result['data']['location_required'], 'inspect reads current exemption flag');
$result = $api->request('scan', array('token' => $token));
check($result['status'] && $service->approvals === 2 && $service->last_evidence['scan_lat'] === null, 'flag one bypasses only location and accepts missing GPS');
$service->employee['ST_AKSES_SIMRS'] = '0';
$result = $api->request('scan', array('token' => $token));
check(!$result['status'] && $result['code'] === 'LOCATION_REQUIRED', 'non-one flag never grants bypass');
$service->employee['ST_AKSES_SIMRS'] = 1;
$wrong_owner = $payload; $wrong_owner['karyawan_id'] = 12;
$result = $api->request('scan', array('token' => signed_fixture($wrong_owner)));
check(!$result['status'] && $result['code'] === 'QR_OWNER_MISMATCH' && $service->approvals === 2, 'bypass cannot skip challenge owner');
$service->registered_device = 'another-device';
$result = $api->request('scan', array('token' => $token));
check(!$result['status'] && $result['code'] === 'DEVICE_INVALID', 'bypass cannot skip device binding');
$service->registered_device = 'device-test'; $service->eligible = false;
$result = $api->request('scan', array('token' => $token));
check(!$result['status'] && $result['code'] === 'NOT_ELIGIBLE', 'inactive or unmapped doctor rejected');
$result = $api->request('me');
check($result['status'] && !$result['data']['eligible'] && isset($result['data']['eligibility_message']), 'unmapped account can read connection notice');
check($result['data']['photo_url'] === base_url('assets/image/icon_cowo.png'), 'missing photo and gender use the local default male icon');
$service->employee['jeniskelamin'] = 'p';
$result = $api->request('me');
check($result['status'] && $result['data']['photo_url'] === base_url('assets/image/icon_cewe.png'), 'female doctor uses the local default female icon');
foreach (array('../../private.jpg', 'https://foreign.example.test/photo.jpg', str_repeat('a', 32) . '.jpg') as $photo) {
    $service->employee['user_photo'] = $photo;
    $result = $api->request('me');
    check($result['status'] && $result['data']['photo_url'] === base_url('assets/image/icon_cewe.png'), 'unsafe or absent photo cannot become an arbitrary profile URL');
}
unset($service->employee['user_photo'], $service->employee['jeniskelamin']);
$result = $api->request('history');
check($result['status'] && $result['data']['limit'] === 20, 'own history remains readable after mapping removal');
$service->eligible = true; $api->jwt_lib->payload['exp'] = time() - 1;
$result = $api->request('inspect', array('token' => $token));
check(!$result['status'] && $result['code'] === 'AUTH_INVALID', 'present JWT expiry enforced');
$api->jwt_lib->payload['exp'] = array('invalid');
$result = $api->request('inspect', array('token' => $token));
check(!$result['status'] && $result['code'] === 'AUTH_INVALID', 'malformed JWT expiry rejected without PHP warning');
unset($api->jwt_lib->payload['exp']);
foreach (array(array('lat' => 91, 'lng' => 0), array('lat' => 0, 'lng' => 181), array('lat' => 'NaN', 'lng' => 0),
    array('lat' => true, 'lng' => 0), array('lat' => 0, 'lng' => 0, 'accuracy' => -1)) as $bad_gps) {
    $result = $api->request('scan', array_merge(array('token' => $token), $bad_gps));
    check(!$result['status'] && $result['code'] === 'INVALID_INPUT', 'malformed GPS rejected even for exempt account');
}
$expired = fixture(time() - 24);
$result = $api->request('scan', array('token' => signed_fixture($expired)));
check(!$result['status'] && $result['code'] === 'QR_EXPIRED', 'bypass cannot skip QR expiry');
$service->nonce_row['expired_at'] = date('Y-m-d H:i:s', time() - 1);
$result = $api->request('inspect', array('token' => $token));
check(!$result['status'] && $result['code'] === 'QR_EXPIRED', 'database nonce expiry enforced independently of signed expiry');
$service->nonce_row = nonce_fixture($payload); $service->location_row['st_aktif_simrs'] = null;
$service->employee['ST_AKSES_SIMRS'] = null;
$result = $api->request('inspect', array('token' => $token));
check(!$result['status'] && $result['code'] === 'LOCATION_UNAVAILABLE', 'ordinary active flag cannot substitute for SIMRS active location');
$service->employee['ST_AKSES_SIMRS'] = 1;
$result = $api->request('inspect', array('token' => $token));
check($result['status'] && !$result['data']['location_required'], 'location exemption still works when SIMRS area disabled');
$api->input->header = null;
$result = $api->request('me');
check(!$result['status'] && $result['code'] === 'AUTH_REQUIRED' && $api->output->http_status === 401, 'missing bearer rejected before data access');
$api->input->header = 'Bearer test-jwt';
$service->nonce_row['used_at'] = date('Y-m-d H:i:s');
$result = $api->request('scan', array('token' => $token));
check(!$result['status'] && $result['code'] === 'QR_USED', 'consumed unapproved nonce rejected');
check($service->approvals === 2, 'all rejected requests leave approval writer untouched');
check(abs(Simrs_access::distance(0, 0, 0, 1) - 111194.9266) < 0.01, 'Haversine result uses meters');
check(Simrs_access::distance(0, 0, 0, 0) === 0.0, 'same-point Haversine returns zero');

// History uses only read-only query-builder collaborators and synthetic rows.
class HistoryMemoryDB {
    public $qr = array(); public $manual = array(); public $manual_exists = true;
    public $queries = array(); public $manual_query_fails = false;
    private $filters = array(); private $ordering = array(); private $cap = null;
    public function select($fields) { return $this; }
    public function where($name, $value = null, $escape = null) { $this->filters[$name] = $value; return $this; }
    public function order_by($field, $direction) { $this->ordering[] = array($field, $direction); return $this; }
    public function limit($limit) { $this->cap = $limit; return $this; }
    public function table_exists($table) { return $table === 'simrs_access_manual_requests' && $this->manual_exists; }
    public function get($table) {
        $this->queries[] = array('table' => $table, 'filters' => $this->filters, 'limit' => $this->cap);
        $source = $table === 'simrs_access_logs' ? $this->qr : $this->manual;
        $filters = $this->filters; $ordering = $this->ordering; $cap = $this->cap;
        $this->filters = array(); $this->ordering = array(); $this->cap = null;
        if ($table === 'simrs_access_manual_requests' && $this->manual_query_fails) return false;
        $rows = array_values(array_filter($source, function ($row) use ($filters) {
            foreach ($filters as $field => $value) {
                if ($field === 'consumed_at IS NOT NULL') { if ($row['consumed_at'] === null) return false; }
                elseif (!array_key_exists($field, $row) || (string) $row[$field] !== (string) $value) return false;
            }
            return true;
        }));
        usort($rows, function ($left, $right) use ($ordering) {
            foreach ($ordering as $order) {
                $result = $left[$order[0]] === $right[$order[0]] ? 0 : ($left[$order[0]] < $right[$order[0]] ? -1 : 1);
                if ($result !== 0) return $order[1] === 'DESC' ? -$result : $result;
            }
            return 0;
        });
        if ($cap !== null) $rows = array_slice($rows, 0, $cap);
        foreach ($rows as &$row) {
            if ($table === 'simrs_access_manual_requests') $row['login_at'] = $row['consumed_at'];
            // Model the selected history columns, without exposing decision reasons or login_ref.
            $row = array_intersect_key($row, array_flip(array('id', 'login_at', 'nama_user', 'nama_modul', 'nama_unit',
                'nama_ruang', 'nama_lokasi', 'st_akses_simrs', 'decided_by_name')));
        }
        unset($row);
        return new MemoryResult($rows);
    }
}
function history_row($id, $method, $minute, $owner = 11) {
    $row = array('id' => $id, 'karyawan_id' => $owner, 'nama_user' => 'Synthetic account', 'nama_modul' => 'Synthetic module',
        'nama_unit' => null, 'nama_ruang' => null, 'st_akses_simrs' => null);
    $at = '2026-10-21 08:' . str_pad((string) $minute, 2, '0', STR_PAD_LEFT) . ':00';
    if ($method === 'manual') {
        $row['status'] = 'consumed'; $row['consumed_at'] = $at; $row['decided_by_name'] = 'Synthetic admin';
    } else { $row['login_at'] = $at; $row['nama_lokasi'] = 'Synthetic location'; }
    return $row;
}
$history_db = new HistoryMemoryDB();
$history_model = $reflected_model->newInstanceWithoutConstructor(); $history_model->db = $history_db;
for ($index = 0; $index < 25; $index++) {
    $history_db->qr[] = history_row($index + 1, 'qr', $index * 2);
    $history_db->manual[] = history_row($index + 1, 'manual', $index * 2 + 1);
}
$history_db->qr[] = history_row(900, 'qr', 59, 99);
$history_db->manual[] = history_row(901, 'manual', 59, 99);
$unconsumed = history_row(902, 'manual', 58); $unconsumed['status'] = 'approved'; $history_db->manual[] = $unconsumed;
$invalid_consumed = history_row(903, 'manual', 58); $invalid_consumed['consumed_at'] = null; $history_db->manual[] = $invalid_consumed;
$history = $history_model->history(11);
check(count($history) === 20, 'merged history capped at latest twenty across both sources');
check($history[0]['access_method'] === 'manual' && $history[0]['login_at'] === '2026-10-21 08:49:00', 'manual consumption timestamp participates in global ordering');
check(count(array_filter($history, function ($row) { return $row['access_method'] === 'manual'; })) === 10, 'merged newest rows include both methods');
foreach ($history as $index => $item) {
    check($item['id'] < 900, 'another owner and unconsumed requests excluded from history');
    if ($index > 0) check($history[$index - 1]['login_at'] >= $item['login_at'], 'history sorted newest first after merging');
    if ($item['access_method'] === 'manual') check($item['location_required'] === false && $item['st_akses_simrs'] === null
        && $item['nama_lokasi'] === null && $item['decided_by_name'] === 'Synthetic admin', 'manual history preserves original flag without asserting GPS evidence');
    else check($item['location_required'] === true, 'QR history retains its existing location semantics');
}
check($history_db->queries[0]['filters']['karyawan_id'] === 11 && $history_db->queries[1]['filters']['karyawan_id'] === 11,
    'both history sources filtered to authenticated employee in database query');
check($history_db->queries[1]['filters']['status'] === 'consumed' && array_key_exists('consumed_at IS NOT NULL', $history_db->queries[1]['filters']),
    'manual history query requires consumed status and timestamp');
check($history_db->queries[0]['limit'] === 20 && $history_db->queries[1]['limit'] === 20, 'history fetch bounded per source');
$history_db->manual_exists = false; $history_db->queries = array();
$qr_only_history = $history_model->history(11);
check(count($qr_only_history) === 20 && count($history_db->queries) === 1 && $history_db->queries[0]['table'] === 'simrs_access_logs',
    'missing optional DDL returns QR history without querying manual table');
check(count(array_filter($qr_only_history, function ($row) { return $row['access_method'] !== 'qr'; })) === 0, 'QR-only fallback retains explicit method');
$history_db->manual_exists = true; $history_db->manual_query_fails = true;
check(count($history_model->history(11)) === 20, 'optional manual history read failure leaves QR history available');

// The phone summary is read-only and scoped to the authenticated doctor's mapping.
class ApiToleranceDB {
    public $owner; public $reads = 0; public $available = true; public $manual_days = 7; public $qr_days = array();
    public function __construct($id) { $this->owner = (string)$id; }
    public function table_exists($table) { return $table === 'simrs_active_sessions'; }
    public function list_fields($table) { return array('pegawai_id_simrs','login_method','logged_in_at'); }
    public function query($sql, $bindings) {
        check(strpos($sql, 'SELECT') === 0, 'phone tolerance never executes mutation SQL');
        if (strpos($sql, 'SELECT DATE_ADD(') === 0) return new MemoryResult(array(array('server_time' => date('Y-m-') . '25 12:00:00')));
        $this->reads++;
        check(count($bindings) === 3 && (string)$bindings[2] === $this->owner, 'phone tolerance query uses only authenticated SIMRS identity');
        if (!$this->available) return false;
        $rows = array();
        for ($i = 1; $i <= $this->manual_days; $i++) $rows[$i] = array('pegawai_id_simrs' => $this->owner,
            'tolerance_date' => date('Y-m-') . sprintf('%02d', $i), 'has_qr' => in_array($i, $this->qr_days, true) ? 1 : 0, 'has_manual' => 1);
        foreach ($this->qr_days as $day) if (!isset($rows[$day])) $rows[$day] = array('pegawai_id_simrs' => $this->owner,
            'tolerance_date' => date('Y-m-') . sprintf('%02d', $day), 'has_qr' => 1, 'has_manual' => 0);
        return new MemoryResult($rows);
    }
}
$phone_service = new ApiService(fixture()); $phone_api = new ApiHarness($phone_service, $verifier);
$phone_api->db = new ApiToleranceDB($phone_service->employee['PEGAWAI_ID_SIMRS']);
$result = $phone_api->request('me', array('pegawai_id_simrs' => 999));
check($result['status'] && $result['data']['tolerance']['available'] && $result['data']['tolerance']['used_days'] === 7
    && $result['data']['tolerance']['manual_allowed'] && $result['data']['eligible']
    && $result['data']['tolerance']['violation_days'] === 0, 'phone sees seven assistance dates without losing manual or QR access');
$phone_api->db->manual_days = 8; $result = $phone_api->request('me');
check($result['status'] && $result['data']['tolerance']['used_days'] === 8 && $result['data']['tolerance']['violation_days'] === 1
    && $result['data']['tolerance']['manual_allowed'] && $result['data']['eligible'], 'phone reports eighth assistance date as one violation without locking login');
$phone_api->db->qr_days = array(8, 25); $result = $phone_api->request('me');
check($result['status'] && $result['data']['tolerance']['used_days'] === 7 && $result['data']['tolerance']['violation_days'] === 0
    && $result['data']['tolerance']['date_statuses'][date('Y-m-') . '08'] === 'qr'
    && $result['data']['tolerance']['today_qr'] && $result['data']['tolerance']['prospective_day_ordinal'] === null,
    'own same-date QR overrides assistance and removes the violation and projected warning');
$phone_api->db->available = false; $result = $phone_api->request('me');
check($result['status'] && $result['data']['tolerance']['used_days'] === null && !$result['data']['tolerance']['available']
    && $result['data']['eligible'], 'unavailable tolerance does not fabricate zero or interrupt normal phone access');
$before = $phone_api->db->reads; $phone_api->input->header = null; $result = $phone_api->request('me');
check(!$result['status'] && $phone_api->db->reads === $before, 'unauthenticated callers cannot query tolerance');

echo 'OK: ' . $test_count . ' assertions; no network, database, or attendance writes.' . PHP_EOL;
