<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Isolated Attendance profile-controller fixtures. No CI bootstrap, DB config,
// network, live token, real database write or filesystem mutation is used.
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('Asia/Jakarta');
$profile_source_root = isset($argv[1]) ? $argv[1] : dirname(dirname(__DIR__));
if (!defined('BASEPATH')) define('BASEPATH', __DIR__);
if (!defined('FCPATH')) define('FCPATH', $profile_source_root . '/');
class CI_Controller { public function __construct() {} }
class CI_Model { public function __construct() {} }
function base_url($path = '') { return '/fixture/' . $path; }
function log_message($level, $message) { /* Do not emit profile or database details. */ }
require $profile_source_root . '/application/controllers/api/Attendance.php';
require $profile_source_root . '/application/models/Profile_simrs_model.php';

$profile_checks = 0;
function pc_check($condition, $message)
{
    global $profile_checks; $profile_checks++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
class PcResult
{
    public $rows;
    public function __construct($rows) { $this->rows = array_values($rows); }
    public function row_array() { return isset($this->rows[0]) ? $this->rows[0] : null; }
    public function row() { return isset($this->rows[0]) ? (object)$this->rows[0] : null; }
    public function result_array() { return $this->rows; }
    public function result() { return array_map(function ($row) { return (object)$row; }, $this->rows); }
    public function num_rows() { return count($this->rows); }
}
class PcDatabase
{
    public $employees = array(); public $devices = array(); public $queries = array(); public $writes = array();
    public $nik_available = true; public $sip_available = true; public $devices_available = true;
    public $fail_read = false; public $fail_update = false;
    private $fields = '*'; private $conditions = array(); private $table = null;
    public function __construct()
    {
        $this->employees[42] = array('karyawanid' => 42, 'nama' => 'Dokter Fixture', 'nama_asli' => 'Fixture',
            'tgllahir' => null, 'email' => 'fixture@example.invalid', 'telpon' => '0800000000', 'jabatan' => 'Dokter',
            'jeniskelamin' => 'L', 'nip' => '00012345', 'nik' => '0012345678901234', 'status_pegawai' => 'PNS',
            'divisiid' => 3, 'tipe_pegawai_id' => 1, 'st_aktif' => '1', 'user_photo' => null,
            'nomor_sip' => 'LOCAL-MIRROR', 'sip_berlaku_sampai' => '2028-12-31', 'token' => 'private-db-token',
            'PEGAWAI_ID_SIMRS' => 4242, 'ST_AKSES_SIMRS' => null, 'pin' => 'private-pin');
        $this->devices[] = array('karyawan_id' => 42, 'device_id' => 'fixture-device');
    }
    public function field_exists($field, $table)
    {
        $this->queries[] = array('field_exists', $field, $table);
        if ($table === 'karyawan' && $field === 'nik') return $this->nik_available;
        if ($table === 'karyawan' && in_array($field, array('nomor_sip','sip_berlaku_sampai'), true)) return $this->sip_available;
        return true;
    }
    public function table_exists($table) { return $table !== 'user_devices' || $this->devices_available; }
    public function select($fields, $escape = true) { $this->fields = $fields; return $this; }
    public function from($table) { $this->table = $table; return $this; }
    public function where($key, $value = null, $escape = true)
    {
        if (is_array($key)) { foreach ($key as $field => $item) $this->conditions[] = array($field, $item); }
        else $this->conditions[] = array($key, $value);
        return $this;
    }
    public function limit($limit, $offset = 0) { return $this; }
    public function order_by($field, $direction = '') { return $this; }
    private function matches($row)
    {
        foreach ($this->conditions as $condition) {
            $key = $condition[0]; $expected = $condition[1];
            if (preg_match('/^(.+?)\s*(!=|<>)$/', $key, $match)) {
                if ((string)($row[$match[1]] ?? null) === (string)$expected) return false;
            } elseif ((string)($row[$key] ?? null) !== (string)$expected) return false;
        }
        return true;
    }
    private function project($row)
    {
        if ($this->fields === '*' || $this->fields === '') return $row;
        $result = array();
        foreach (explode(',', $this->fields) as $field) {
            $field = trim($field); if (strpos($field, '.') !== false) $field = substr($field, strrpos($field, '.') + 1);
            if (array_key_exists($field, $row)) $result[$field] = $row[$field];
        }
        return $result;
    }
    private function reset_builder() { $this->fields = '*'; $this->conditions = array(); $this->table = null; }
    public function get_where($table, $where = array(), $limit = null)
    {
        $this->where($where); return $this->get($table);
    }
    public function get($table = null, $limit = null, $offset = null)
    {
        if ($this->fail_read) throw new RuntimeException('Synthetic unavailable database');
        $table = $table ?: $this->table;
        $this->queries[] = array('read', $table, $this->conditions, $this->fields);
        if ($table === 'karyawan') $all = $this->employees;
        elseif ($table === 'user_devices') $all = $this->devices_available ? $this->devices : array();
        elseif ($table === 'divisi') $all = array(array('divisiid' => 3, 'namadiv' => 'Fixture Division'));
        elseif ($table === 'tipe_pegawai') $all = array(array('tipe_pegawai_id' => 1, 'ket_tipe_pegawai' => 'Dokter'), array('tipe_pegawai_id' => 6, 'ket_tipe_pegawai' => 'Staf'));
        else throw new RuntimeException('Unexpected fake table ' . $table);
        $rows = array(); foreach ($all as $row) if ($this->matches($row)) $rows[] = $this->project($row);
        $this->reset_builder(); return new PcResult($rows);
    }
    public function count_all_results($table = null) { return $this->get($table)->num_rows(); }
    public function update($table, $data)
    {
        $this->writes[] = array('table' => $table, 'where' => $this->conditions, 'data' => $data);
        if ($this->fail_update) { $this->reset_builder(); return false; }
        if ($table !== 'karyawan') throw new RuntimeException('Unexpected fake write table');
        foreach ($this->employees as $id => $row) if ($this->matches($row)) $this->employees[$id] = array_merge($row, $data);
        $this->reset_builder(); return true;
    }
}
class PcInput
{
    public $verb = 'GET'; public $authorization = 'Bearer fixture-jwt'; public $raw_input_stream = '';
    public function method($upper = false) { return $upper ? strtoupper($this->verb) : strtolower($this->verb); }
    public function get_request_header($name, $clean = false) { return strtolower($name) === 'authorization' ? $this->authorization : null; }
    public function post($name = null, $clean = false) { return null; }
}
class PcOutput
{
    public $http = 200; public $body; public $headers = array();
    public function set_status_header($code) { $this->http = $code; return $this; }
    public function set_content_type($type, $charset = null) { return $this; }
    public function set_header($header) { $this->headers[] = $header; return $this; }
    public function set_output($json) { $this->body = json_decode($json, true); return $this; }
}
class PcJwt
{
    public $payload; public $decoded = array(); public $encoded = array(); public $failure = false;
    public function __construct() { $this->payload = array('karyawan_id' => 42, 'device_id' => 'fixture-device', 'exp' => time() + 600, 'nipkar' => '00012345'); }
    public function decode($token)
    {
        $this->decoded[] = $token;
        if ($this->failure) throw new RuntimeException('Synthetic invalid token');
        return $this->payload;
    }
    public function encode($payload) { $this->encoded[] = $payload; return 'new-fixture-jwt'; }
}
class PcKaryawan
{
    public function get_tipe_pegawai_by_id($id)
    {
        return in_array((int)$id, array(1, 6), true) ? (object)array('tipe_pegawai_id' => (int)$id, 'ket_tipe_pegawai' => (int)$id === 1 ? 'Dokter' : 'Staf') : null;
    }
}
class PcSession
{
    public $values = array();
    public function set_userdata($key, $value = null) { if (is_array($key)) $this->values = array_merge($this->values, $key); else $this->values[$key] = $value; }
    public function userdata($key) { return $this->values[$key] ?? null; }
}
class PcSipService
{
    public $reads = array(); public $writes = array(); public $read_failure = null; public $write_failure = null;
    public $mirror_synced = true;
    public $dto = array('available' => true, 'number' => 'SIMRS-SIP', 'expected' => 'SIMRS-SIP', 'mirror_synced' => true, 'message' => '');
    public function doctor_sip($id)
    {
        $this->reads[] = $id;
        if ($this->read_failure) throw new RuntimeException($this->read_failure);
        return $this->dto;
    }
    public function save_doctor_sip($id, $number, $expected)
    {
        $this->writes[] = array($id, $number, $expected);
        if ($this->write_failure) throw new RuntimeException($this->write_failure);
        return array('number' => $number, 'expected' => $number, 'mirror_synced' => $this->mirror_synced,
            'warning' => $this->mirror_synced ? null : Profile_simrs_model::message('MIRROR_PENDING'));
    }
}
class PcLoad
{
    public $owner; public $models = array(); public $sip;
    public function __construct($owner, $sip) { $this->owner = $owner; $this->sip = $sip; }
    public function model($name, $alias = null)
    {
        $this->models[] = array($name, $alias);
        if ($name !== 'Profile_simrs_model') throw new RuntimeException('Unexpected fake model ' . $name);
        $this->owner->{$alias ?: $name} = $this->sip;
        return $this;
    }
}
function pc_controller()
{
    $reflection = new ReflectionClass('Attendance'); $controller = $reflection->newInstanceWithoutConstructor();
    $employee_db = new PcDatabase();
    $property = $reflection->getProperty('db_siap'); $property->setAccessible(true); $property->setValue($controller, $employee_db);
    $controller->db = new PcDatabase(); $controller->input = new PcInput(); $controller->output = new PcOutput();
    $controller->jwt_lib = new PcJwt(); $controller->Karyawan_model = new PcKaryawan(); $controller->session = new PcSession();
    $sip = new PcSipService(); $controller->load = new PcLoad($controller, $sip); $controller->profile_simrs = $sip;
    return array($controller, $employee_db, $sip);
}
function pc_action($controller, $action, $verb = 'GET', $payload = null)
{
    $controller->input->verb = $verb; $controller->input->raw_input_stream = $payload === null ? '' : json_encode($payload);
    $controller->output = new PcOutput();
    ob_start();
    try { $controller->{$action}(); $echo = ob_get_clean(); }
    catch (Throwable $exception) { ob_end_clean(); throw $exception; }
    if ($controller->output->body !== null) return $controller->output->body;
    $result = json_decode($echo, true);
    if (!is_array($result)) throw new Exception('Controller returned non-JSON fixture output');
    return $result;
}

list($c, $db, $sip) = pc_controller(); $result = pc_action($c, 'me');
pc_check($result['status'] === true && $result['data']['karyawanid'] === 42, 'me returns only authenticated employee');
pc_check($result['data']['nik_available'] === true && $result['data']['nik'] === '0012345678901234', 'own NIK preserves leading zeros in profile DTO');
pc_check($result['data']['sip_source'] === 'simrs' && $result['data']['nomor_sip'] === 'SIMRS-SIP', 'doctor SIP is sourced from SIMRS rather than local mirror');
pc_check($result['data']['sip_simrs_available'] === true && $result['data']['sip_expected'] === 'SIMRS-SIP', 'doctor SIP response includes availability and immutable expected value');
pc_check($sip->reads === array(42) && !$sip->writes && !$db->writes && !$c->jwt_lib->encoded, 'reading profile does not write local or remote identity or regenerate tokens');
foreach (array('token', 'pin', 'PEGAWAI_ID_SIMRS', 'ST_AKSES_SIMRS') as $secret) {
    pc_check(!array_key_exists($secret, $result['data']), 'profile DTO excludes internal field ' . $secret);
}
pc_check(in_array('Cache-Control: no-store, private', $c->output->headers, true), 'private identity response disables caching');

foreach (array(null, '', 'fixture-jwt', 'Basic fixture', 'Bearer a b', "Bearer fixture\n", array('Bearer token'), 'Bearer ' . str_repeat('x', 8193)) as $header) {
    list($c, $db, $sip) = pc_controller(); $c->input->authorization = $header; $result = pc_action($c, 'me');
    pc_check($result['status'] === false && $c->output->http === 401 && !$sip->reads && !$db->writes, 'malformed authorization is rejected before profile access');
}
foreach (array(false, null, array(), array('karyawan_id' => null), array('karyawan_id' => 0), array('karyawan_id' => true),
    array('karyawan_id' => -1), array('karyawan_id' => '01'), array('karyawan_id' => '42.5'), array('karyawan_id' => 42.0),
    array('karyawan_id' => array(42)), array('karyawan_id' => '42 OR 1=1')) as $payload) {
    list($c, $db, $sip) = pc_controller(); $c->jwt_lib->payload = $payload; $result = pc_action($c, 'me');
    pc_check($result['status'] === false && !$sip->reads && !$db->writes, 'invalid JWT employee identity cannot reach another profile');
}
foreach (array(null, 0, time() - 1, true, false, array(), 'yesterday', '123x', 1.5) as $expiration) {
    list($c, $db, $sip) = pc_controller(); $c->jwt_lib->payload['exp'] = $expiration; $result = pc_action($c, 'update_profile', 'POST', array('nama' => 'Changed'));
    pc_check($result['status'] === false && !$db->writes && !$c->jwt_lib->encoded, 'expired or malformed explicit JWT expiry cannot mutate profile');
}
list($c, $db, $sip) = pc_controller(); unset($c->jwt_lib->payload['exp']); $result = pc_action($c, 'me');
pc_check($result['status'] === true, 'legacy JWT without expiry remains supported when not supplied');
list($c, $db, $sip) = pc_controller(); $c->jwt_lib->payload['exp'] = (string)(time() + 600); $c->jwt_lib->payload['karyawan_id'] = '42'; $result = pc_action($c, 'me');
pc_check($result['status'] === true && $sip->reads === array(42), 'valid numeric JWT employee ID is normalized to own integer ID');

foreach (array('me', 'update_profile', 'update_simrs_sip') as $action) {
    foreach (array(null, '', true, array('fixture-device'), "device\n", str_repeat('x', 101), 'different-device') as $device) {
        list($c, $db, $sip) = pc_controller(); $c->jwt_lib->payload['device_id'] = $device;
        $result = pc_action($c, $action, $action === 'me' ? 'GET' : 'POST', array('nama' => 'Changed', 'nomor_sip' => 'NEW', 'expected_sip' => 'SIMRS-SIP', 'device_id' => 'fixture-device'));
        pc_check($result['status'] === false && !$db->writes && !$sip->writes && !$sip->reads, 'device binding enforced before ' . $action);
    }
    list($c, $db, $sip) = pc_controller(); $c->db->devices = array();
    $result = pc_action($c, $action, $action === 'me' ? 'GET' : 'POST', array('nama' => 'Changed', 'nomor_sip' => 'NEW', 'expected_sip' => 'SIMRS-SIP'));
    pc_check($result['status'] === false && !$db->writes && !$sip->writes, 'removed own device cannot call ' . $action);
    list($c, $db, $sip) = pc_controller(); $db->employees[42]['st_aktif'] = '0';
    $result = pc_action($c, $action, $action === 'me' ? 'GET' : 'POST', array('nama' => 'Changed', 'nomor_sip' => 'NEW', 'expected_sip' => 'SIMRS-SIP'));
    pc_check($result['status'] === false && $c->output->http === 403 && !$db->writes && !$sip->writes, 'inactive local account cannot call ' . $action);
}

list($c, $db, $sip) = pc_controller(); $db->employees[99] = array_merge($db->employees[42], array('karyawanid' => 99, 'nama' => 'Other Fixture'));
$result = pc_action($c, 'update_profile', 'POST', array('nama' => 'Own Updated', 'karyawan_id' => 99, 'karyawanid' => 99, 'device_id' => 'other-device'));
pc_check($result['status'] === true && $db->employees[42]['nama'] === 'Own Updated' && $db->employees[99]['nama'] === 'Other Fixture', 'posted identity never changes target of general profile update');
pc_check($db->writes[0]['where'] === array(array('karyawanid', 42)), 'profile write predicate uses only authenticated own employee ID');
pc_check(!array_key_exists('nik', $db->writes[0]['data']) && $db->employees[42]['nik'] === '0012345678901234', 'omitted NIK preserves existing storage without rewriting it');
pc_check($c->jwt_lib->encoded[0]['karyawan_id'] === 42 && $c->jwt_lib->encoded[0]['device_id'] === 'fixture-device', 'profile token refresh keeps own identity and device');
list($c, $db, $sip) = pc_controller(); $c->jwt_lib->payload['nik'] = 'old-private-nik'; $c->jwt_lib->payload['NIK'] = 'old-uppercase-nik';
$result = pc_action($c, 'update_profile', 'POST', array('nik' => '0001234567890123'));
pc_check($result['status'] === true && $db->employees[42]['nik'] === '0001234567890123' && $result['data']['nik'] === '0001234567890123', 'new valid NIK remains text and retains all leading zeros');
pc_check(!array_key_exists('nik', $c->jwt_lib->encoded[0]) && !array_key_exists('NIK', $c->jwt_lib->encoded[0]), 'NIK is excluded from refreshed JWT including legacy NIK claims');
foreach (array(null, '', '   ') as $empty) {
    list($c, $db, $sip) = pc_controller(); $result = pc_action($c, 'update_profile', 'POST', array('nik' => $empty));
    pc_check($result['status'] === true && $db->employees[42]['nik'] === null, 'explicit empty or null NIK is stored as NULL');
}
foreach (array(1234567890123456, 1.234567890123456e15, true, false, array('0012345678901234'),
    '0000000000000000', '123456789012345', '12345678901234567', '123456789012345x', "001234\n5678901234",
    str_repeat("\xd9\xa1", 16), str_repeat("\xef\xbc\x91", 16)) as $invalid) {
    list($c, $db, $sip) = pc_controller(); $result = pc_action($c, 'update_profile', 'POST', array('nik' => $invalid));
    pc_check($result['status'] === false && !$db->writes && !$c->jwt_lib->encoded, 'non-text non-ASCII zero or wrong-length NIK rejected before any save');
}
list($c, $db, $sip) = pc_controller(); $db->employees[99] = array_merge($db->employees[42], array('karyawanid' => 99, 'nik' => '0001234567890123'));
$result = pc_action($c, 'update_profile', 'POST', array('nik' => '0001234567890123'));
pc_check($result['status'] === false && strpos($result['message'], 'akun lain') !== false && strpos($result['message'], 'Admin SDM') === false && !$db->writes, 'duplicate NIK is rejected with a correction message rather than an SDM approval requirement');
list($c, $db, $sip) = pc_controller(); $result = pc_action($c, 'update_profile', 'POST', array('nik' => '0012345678901234'));
pc_check($result['status'] === true, 'own unchanged NIK is accepted without treating own row as a duplicate');
list($c, $db, $sip) = pc_controller(); $db->nik_available = false; $result = pc_action($c, 'me');
pc_check($result['status'] === true && $result['data']['nik'] === null && $result['data']['nik_available'] === false, 'missing NIK column leaves profile readable with explicit unavailable flag');
$result = pc_action($c, 'update_profile', 'POST', array('nik' => '0012345678901234'));
pc_check($result['status'] === false && strpos($result['message'], 'Muat ulang') !== false && strpos($result['message'], 'Admin SDM') === false && !$db->writes, 'missing schema returns a reload error without requiring SDM verification or pretending NIK was saved');
list($c, $db, $sip) = pc_controller(); $db->nik_available = false; $result = pc_action($c, 'update_profile', 'POST', array('nama' => 'Schema Safe'));
pc_check($result['status'] === true && !array_key_exists('nik', $db->writes[0]['data']), 'unrelated profile fields can still update without NIK schema');
list($c, $db, $sip) = pc_controller(); $db->nik_available = false; $result = pc_action($c, 'update_profile', 'POST', array('nik' => ''));
pc_check($result['status'] === true && !array_key_exists('nik', $db->writes[0]['data']), 'blank optional NIK does not write an unavailable column');
list($c, $db, $sip) = pc_controller(); $result = pc_action($c, 'update_profile', 'GET', array('nik' => '0001234567890123'));
pc_check($result['status'] === false && $c->output->http === 405 && !$db->writes, 'GET cannot change general profile identity');

list($c, $db, $sip) = pc_controller(); $result = pc_action($c, 'update_profile', 'POST', array('nama' => 'Changed', 'nomor_sip' => 'CHANGED-SIP'));
pc_check($result['status'] === false && !$db->writes && !$sip->writes, 'doctor SIP cannot be overwritten by general profile update');
list($c, $db, $sip) = pc_controller(); $result = pc_action($c, 'update_profile', 'POST', array('nama' => 'Changed', 'nomor_sip' => 'SIMRS-SIP', 'sip_berlaku_sampai' => '2029-12-31'));
pc_check($result['status'] === true && !array_key_exists('nomor_sip', $db->writes[0]['data']) && $db->employees[42]['nomor_sip'] === 'LOCAL-MIRROR', 'unchanged doctor SIP is ignored by general update and does not overwrite mirror');
pc_check($db->employees[42]['sip_berlaku_sampai'] === '2029-12-31' && !$sip->writes, 'local SIP expiry retains its existing independent profile behavior');
list($c, $db, $sip) = pc_controller(); $db->employees[42]['tipe_pegawai_id'] = 6; $result = pc_action($c, 'me');
pc_check($result['status'] === true && $result['data']['sip_source'] === 'arsita' && !$sip->reads && !$c->load->models, 'non-doctor profile never loads the SIMRS SIP source');
list($c, $db, $sip) = pc_controller();
$sip->dto = array('available' => false, 'number' => null, 'expected' => null, 'mirror_synced' => false, 'message' => 'SIP SIMRS belum tersedia. Hubungi Admin SDM.');
$result = pc_action($c, 'me');
pc_check($result['status'] === true && $result['data']['nik'] === '0012345678901234', 'unavailable SIMRS SIP keeps unrelated personal profile usable');
pc_check($result['data']['sip_source'] === 'simrs' && $result['data']['sip_simrs_available'] === false && $result['data']['nomor_sip'] === null && strpos($result['data']['sip_simrs_message'], 'Admin SDM') !== false, 'unavailable doctor SIP explicitly disables source editing without falling back to stale local mirror');
list($c, $db, $sip) = pc_controller(); unset($c->profile_simrs); $result = pc_action($c, 'me');
pc_check($result['status'] === true && $c->load->models === array(array('Profile_simrs_model', 'profile_simrs')), 'SIMRS profile service is loaded lazily using the expected alias');

list($c, $db, $sip) = pc_controller(); $result = pc_action($c, 'update_simrs_sip', 'GET', array('nomor_sip' => 'NEW-SIP', 'expected_sip' => 'SIMRS-SIP'));
pc_check($result['status'] === false && $c->output->http === 405 && !$sip->writes, 'GET cannot change SIMRS SIP');
foreach (array(null, array(), array('nomor_sip' => 'NEW'), array('expected_sip' => 'SIMRS-SIP'), array('NEW', 'SIMRS-SIP')) as $invalid) {
    list($c, $db, $sip) = pc_controller(); $result = pc_action($c, 'update_simrs_sip', 'POST', $invalid);
    pc_check($result['status'] === false && $c->output->http === 400 && !$sip->writes, 'SIP endpoint requires exactly both named fields');
}
foreach (array('karyawan_id', 'karyawanid', 'pegawai_id_simrs', 'PEGAWAI_ID', 'nip', 'nik', 'device_id', 'token', 'sip_berlaku_sampai') as $extra) {
    list($c, $db, $sip) = pc_controller(); $body = array('nomor_sip' => 'NEW-SIP', 'expected_sip' => 'SIMRS-SIP', $extra => '999');
    $result = pc_action($c, 'update_simrs_sip', 'POST', $body);
    pc_check($result['status'] === false && $result['code'] === 'INVALID_INPUT' && !$sip->writes, 'SIP endpoint rejects extra client authority field ' . $extra);
}
list($c, $db, $sip) = pc_controller(); $c->jwt_lib->payload['karyawan_id'] = '42';
$result = pc_action($c, 'update_simrs_sip', 'POST', array('nomor_sip' => 'NEW-SIP/2026', 'expected_sip' => 'SIMRS-SIP'));
pc_check($result['status'] === true && $sip->writes === array(array(42, 'NEW-SIP/2026', 'SIMRS-SIP')), 'SIP save forwards only own normalized JWT ID and submitted CAS fields');
pc_check($result['data'] === array('nomor_sip' => 'NEW-SIP/2026', 'sip_expected' => 'NEW-SIP/2026', 'sip_mirror_synced' => true) && $result['warning'] === null, 'successful SIP save exposes only current number expected snapshot and mirror status');
pc_check(!$db->writes && !$c->jwt_lib->encoded, 'SIP controller delegates authoritative write and does not regenerate JWT or mutate local fields itself');
list($c, $db, $sip) = pc_controller(); $sip->mirror_synced = false;
$result = pc_action($c, 'update_simrs_sip', 'POST', array('nomor_sip' => 'NEW-SIP', 'expected_sip' => 'SIMRS-SIP'));
pc_check($result['status'] === true && $result['data']['sip_mirror_synced'] === false && is_string($result['warning']) && $result['warning'] !== '', 'successful source commit with failed local mirror reports warning rather than false failure');
foreach (array('INVALID_INPUT' => 400, 'NOT_FOUND' => 403, 'NOT_ELIGIBLE' => 403, 'MAPPING_REQUIRED' => 403,
    'MAPPING_CONFLICT' => 403, 'SIMRS_NOT_ELIGIBLE' => 403, 'DATA_CHANGED' => 409, 'SERVICE_UNAVAILABLE' => 503, 'SAVE_UNCERTAIN' => 503) as $code => $http) {
    list($c, $db, $sip) = pc_controller(); $sip->write_failure = $code;
    $result = pc_action($c, 'update_simrs_sip', 'POST', array('nomor_sip' => 'NEW-SIP', 'expected_sip' => 'STALE-SIP'));
    pc_check($result['status'] === false && $result['code'] === $code && $c->output->http === $http && !$db->writes && !$c->jwt_lib->encoded, 'SIP business or concurrency error is returned safely: ' . $code);
    pc_check($sip->writes === array(array(42, 'NEW-SIP', 'STALE-SIP')), 'service failure never changes authenticated target or retries the write');
}
list($c, $db, $sip) = pc_controller(); $sip->write_failure = 'SQL diagnostics with private NIK 0012345678901234 and secret-pin';
$result = pc_action($c, 'update_simrs_sip', 'POST', array('nomor_sip' => 'NEW-SIP', 'expected_sip' => 'SIMRS-SIP'));
pc_check($result['status'] === false && $result['code'] === 'SERVICE_UNAVAILABLE' && strpos(json_encode($result), '0012345678901234') === false && strpos(json_encode($result), 'secret-pin') === false, 'unexpected SIP failure never leaks source SQL or private identity');

echo json_encode(array('passed' => $profile_checks, 'total' => $profile_checks, 'failed' => array())) . PHP_EOL;
