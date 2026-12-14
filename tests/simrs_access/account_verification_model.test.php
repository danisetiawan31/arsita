<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Injected in-memory collaborators only; never bootstrap application DB settings.
define('BASEPATH', __DIR__);
class CI_Model { public function __construct() {} }
require __DIR__ . '/../../application/models/Simrs_account_verification_model.php';
$verification_assertions = 0;
function verification_check($condition, $message) {
    global $verification_assertions; $verification_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
function verification_error($callback, $code, $message) {
    try { $callback(); } catch (Exception $error) { verification_check($error->getMessage() === $code, $message . ' [' . $error->getMessage() . ']'); return; }
    verification_check(false, $message . ' [not rejected]');
}
function verification_employee($id = 11) {
    return array('karyawanid' => $id, 'nama' => 'Synthetic doctor', 'nik' => '0123456789012345', 'nip' => 'ARSITA-NIP-11',
        'tipe_pegawai_id' => 1, 'st_aktif' => 1, 'PEGAWAI_ID_SIMRS' => null, 'ST_AKSES_SIMRS' => null);
}
function verification_candidate($id = 22) {
    return array('pegawai_id' => $id, 'nama_pegawai' => 'Synthetic SIMRS doctor', 'nik' => '0123456789012345', 'nip' => 'SIMRS-NIP-22', 'aktif' => 1, 'tipe_pegawai_id' => 2);
}
class VerificationResult {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function result_array() { return $this->rows; }
}
class VerificationSiapDB {
    public $employees; public $events = array(); public $writes = array(); public $queries = array(); public $db_debug = false;
    public $nik_exists = true; public $policy_exists = true; public $fail_schema = false; public $lock_result = 1; public $lock_owned = false;
    public $begin_ok = true; public $update_ok = true; public $cas_ok = true; public $commit_ok = true;
    public $begins = 0; public $commits = 0; public $rollbacks = 0; public $releases = 0; public $second_read;
    private $snapshot; private $affected = 0; private $doctor_reads = 0; private $in_transaction = false;
    public function __construct() { $this->employees = array(11 => verification_employee()); }
    public function trans_begin() {
        $this->events[] = 'begin'; $this->begins++;
        if (!$this->begin_ok) return false;
        $this->snapshot = $this->employees; $this->in_transaction = true; return true;
    }
    public function trans_status() { return true; }
    public function trans_commit() {
        $this->events[] = 'commit';
        if (!$this->commit_ok) return false;
        $this->commits++; $this->in_transaction = false; $this->snapshot = null; return true;
    }
    public function trans_rollback() {
        $this->events[] = 'rollback'; $this->rollbacks++;
        if ($this->snapshot !== null) $this->employees = $this->snapshot;
        $this->in_transaction = false; $this->snapshot = null; return true;
    }
    public function affected_rows() { return $this->affected; }
    private function filtered($sql, $binds) {
        $doctor_only = strpos($sql, 'tipe_pegawai_id = 1') !== false;
        $rows = array_values(array_filter($this->employees, function ($row) use ($doctor_only) { return (string) $row['st_aktif'] === '1' && (!$doctor_only || (string) $row['tipe_pegawai_id'] === '1'); }));
        if (strpos($sql, 'nama LIKE ?') !== false) {
            $search = substr($binds[0], 1, -1); $search = str_replace(array('!%', '!_', '!!'), array('%', '_', '!'), $search);
            $rows = array_values(array_filter($rows, function ($row) use ($search, $binds) { return stripos($row['nama'], $search) !== false || (string) $row['karyawanid'] === $binds[1]; }));
        }
        if (strpos($sql, ' AND PEGAWAI_ID_SIMRS IS NOT NULL') !== false) $rows = array_values(array_filter($rows, function ($row) { return $row['PEGAWAI_ID_SIMRS'] !== null; }));
        if (strpos($sql, ' AND PEGAWAI_ID_SIMRS IS NULL') !== false) $rows = array_values(array_filter($rows, function ($row) { return $row['PEGAWAI_ID_SIMRS'] === null; }));
        return $rows;
    }
    public function query($sql, $binds = array()) {
        $this->queries[] = array($sql, $binds);
        verification_check(strpos($sql, 'attendance') === false && strpos($sql, 'q_nonces') === false, 'identity verification never touches attendance or QR nonce tables');
        verification_check(strpos($sql, 'TRIM(nip)') === false && strpos($sql, 'nip AS nip') === false,
            'local identity queries do not read or match NIP');
        if (strpos($sql, 'SHOW COLUMNS') === 0) {
            if ($this->fail_schema) return false;
            $names = array('karyawanid', 'nama', 'tipe_pegawai_id', 'st_aktif', 'PEGAWAI_ID_SIMRS', 'nip'); if ($this->nik_exists) $names[] = 'nik';
            if ($this->policy_exists) $names[] = 'ST_AKSES_SIMRS';
            return new VerificationResult(array_map(function ($name) { return array('Field' => $name); }, $names));
        }
        if (strpos($sql, 'SELECT GET_LOCK') === 0) {
            $this->events[] = 'get_lock'; verification_check($binds === array(Simrs_account_verification_model::LOCK_NAME), 'feature-specific named lock uses fixed name');
            $this->lock_owned = (string) $this->lock_result === '1'; return new VerificationResult(array(array('acquired' => $this->lock_result)));
        }
        if (strpos($sql, 'SELECT RELEASE_LOCK') === 0) {
            $this->events[] = 'release'; $this->releases++; verification_check($this->lock_owned, 'only the acquired feature lock is released'); $this->lock_owned = false;
            return new VerificationResult(array(array('released' => 1)));
        }
        if (strpos($sql, 'UPDATE karyawan SET ST_AKSES_SIMRS = ?') === 0) {
            $this->events[] = 'policy_update';
            verification_check($this->in_transaction, 'policy update requires active transaction');
            verification_check(strpos($sql, 'PEGAWAI_ID_SIMRS') === false && strpos($sql, 'nik') === false
                && strpos($sql, 'st_aktif = 1 AND tipe_pegawai_id = 1') !== false, 'policy SQL changes only the flag for active doctors');
            verification_check($binds[0] === null || $binds[0] === 1, 'raw flags are strictly NULL or integer one');
            $expected_null = strpos($sql, 'AND ST_AKSES_SIMRS IS NULL') !== false;
            verification_check($expected_null || strpos($sql, 'AND ST_AKSES_SIMRS = 1') !== false, 'policy update contains current-value CAS');
            if (!$this->update_ok) return false;
            $this->affected = 0; $row = isset($this->employees[$binds[1]]) ? $this->employees[$binds[1]] : null;
            $current_matches = $row && ($expected_null ? $row['ST_AKSES_SIMRS'] === null : ($row['ST_AKSES_SIMRS'] === 1 || $row['ST_AKSES_SIMRS'] === '1'));
            if ($this->cas_ok && $current_matches && (string) $row['st_aktif'] === '1' && (string) $row['tipe_pegawai_id'] === '1') {
                $this->employees[$binds[1]]['ST_AKSES_SIMRS'] = $binds[0]; $this->affected = 1;
                $this->writes[] = array('id' => $binds[1], 'policy' => $binds[0]);
            }
            return true;
        }
        if (strpos($sql, 'UPDATE karyawan SET') === 0) {
            $this->events[] = 'update';
            verification_check($this->lock_owned && $this->in_transaction, 'mapping update requires both named lock and active transaction');
            verification_check(strpos($sql, 'SET PEGAWAI_ID_SIMRS = ?') !== false && strpos($sql, 'PEGAWAI_ID_SIMRS IS NULL') !== false, 'write is a null-only compare-and-set');
            verification_check(strpos($sql, 'ST_AKSES_SIMRS') === false && strpos($sql, 'BINARY TRIM(nik) = BINARY ?') !== false, 'mapping update preserves location flag and rechecks identity');
            if (!$this->update_ok) return false;
            $this->affected = 0; $row = isset($this->employees[$binds[1]]) ? $this->employees[$binds[1]] : null;
            if ($this->cas_ok && $row && $row['PEGAWAI_ID_SIMRS'] === null && (string) $row['st_aktif'] === '1' && (string) $row['tipe_pegawai_id'] === '1' && trim($row['nik'], ' ') === $binds[2]) {
                $this->employees[$binds[1]]['PEGAWAI_ID_SIMRS'] = $binds[0]; $this->affected = 1; $this->writes[] = array('id' => $binds[1], 'target' => $binds[0]);
            }
            return true;
        }
        if (strpos($sql, 'FROM karyawan WHERE karyawanid = ?') !== false) {
            $mapping_read = strpos($sql, 'nik AS nik') !== false;
            verification_check($this->in_transaction && strpos($sql, 'FOR UPDATE') !== false && (!$mapping_read || $this->lock_owned), 'doctor is freshly read under row lock; mappings also require named lock');
            $this->events[] = 'doctor_lock'; $this->doctor_reads++;
            if ($this->doctor_reads === 2 && $this->second_read) call_user_func($this->second_read, $this);
            $rows = isset($this->employees[$binds[0]]) ? array($this->employees[$binds[0]]) : array();
            if (!$this->policy_exists) foreach ($rows as &$row) $row['ST_AKSES_SIMRS'] = null;
            unset($row); return new VerificationResult($rows);
        }
        if (strpos($sql, 'AND BINARY TRIM(nik)') !== false || strpos($sql, 'WHERE PEGAWAI_ID_SIMRS = ?') !== false) {
            if ($this->in_transaction) verification_check(strpos($sql, 'LOCK IN SHARE MODE') !== false, 'identity duplicates and mapping owners are shared-locked');
            $is_nik = strpos($sql, 'BINARY TRIM(nik)') !== false; $out = array();
            verification_check(strpos($sql, 'LIMIT 1') === false, 'identity ambiguity is never hidden by LIMIT one');
            verification_check($is_nik ? strpos($sql, 'WHERE st_aktif = 1 AND tipe_pegawai_id = 1') !== false : (strpos($sql, 'st_aktif') === false && strpos($sql, 'tipe_pegawai_id') === false), 'NIK resolution uses active doctors while mapping ownership includes all identities');
            foreach ($this->employees as $row) {
                $same = $is_nik ? (is_string($row['nik']) && trim($row['nik'], ' ') === $binds[0] && (string) $row['st_aktif'] === '1' && (string) $row['tipe_pegawai_id'] === '1') : ($row['PEGAWAI_ID_SIMRS'] !== null && (string) $row['PEGAWAI_ID_SIMRS'] === (string) $binds[0]);
                if ($same) $out[] = array('karyawanid' => $row['karyawanid']);
            }
            return new VerificationResult($out);
        }
        if (strpos($sql, 'SELECT COUNT(*) AS total,') === 0) {
            $rows = $this->filtered($sql, $binds); $mapped = count(array_filter($rows, function ($row) { return $row['PEGAWAI_ID_SIMRS'] !== null; }));
            return new VerificationResult(array(array('total' => count($rows), 'mapped' => $mapped)));
        }
        if (strpos($sql, 'ORDER BY nama ASC') !== false) {
            verification_check($this->nik_exists || strpos($sql, 'NULL AS nik') !== false, 'schema fallback never selects missing identifier column');
            verification_check($this->policy_exists || strpos($sql, 'NULL AS ST_AKSES_SIMRS') !== false, 'schema fallback never selects missing policy column');
            $rows = $this->filtered($sql, $binds); usort($rows, function ($a, $b) { return strcmp($a['nama'], $b['nama']); });
            preg_match('/LIMIT ([0-9]+) OFFSET ([0-9]+)/', $sql, $limit); verification_check(isset($limit[2]), 'listing is paginated in SQL');
            $rows = array_slice($rows, (int) $limit[2], (int) $limit[1]);
            if (!$this->nik_exists) foreach ($rows as &$row) $row['nik'] = null;
            if (!$this->policy_exists) foreach ($rows as &$row) $row['ST_AKSES_SIMRS'] = null;
            unset($row); return new VerificationResult($rows);
        }
        throw new Exception('Unexpected synthetic ARSITA query');
    }
}
class VerificationSimrsDB {
    public $candidates; public $db_debug = false; public $queries = array(); public $accounts = 6;
    public $schema_ok = true; public $nik_exists = true; public $match_calls = 0; public $second_candidates; public $fail_second = false;
    public function __construct() { $this->candidates = array(verification_candidate()); }
    public function query($sql, $binds = array()) {
        $this->queries[] = array($sql, $binds);
        verification_check(preg_match('/^(SELECT|SHOW)\b/', $sql), 'SIMRS connection is strictly read-only');
        verification_check(strpos($sql, 'KUNCI') === false && strpos($sql, 'password') === false, 'verification does not select credentials');
        if (strpos($sql, 'SHOW COLUMNS') === 0) {
            if (!$this->schema_ok) return false;
            $fields = array('PEGAWAI_ID', 'NIP', 'NAMA_PEGAWAI', 'AKTIF', 'TIPE_PEGAWAI_ID');
            if ($this->nik_exists) $fields[] = 'NIK';
            return new VerificationResult(array_map(function ($name) { return array('Field' => $name); }, $fields));
        }
        if (strpos($sql, 'COUNT(DISTINCT u.USER_ID)') !== false) return new VerificationResult(array(array('total' => $this->accounts)));
        if (strpos($sql, 'FROM m_pegawai') !== false) {
            verification_check(strpos($sql, 'BINARY TRIM(p.NIK) = BINARY ?') !== false
                && strpos($sql, 'p.NIP') === false, 'remote identity uses NIK only without NIP fallback');
            verification_check(strpos($sql, 'LIMIT 1') === false && strpos($sql, 'WHERE p.AKTIF = 1 AND p.TIPE_PEGAWAI_ID IN (1,2,3,18,19)') !== false, 'SIMRS candidate uniqueness is evaluated among active eligible doctors only');
            $this->match_calls++;
            if ($this->match_calls === 2 && $this->fail_second) return false;
            $source = $this->match_calls >= 2 && $this->second_candidates !== null ? $this->second_candidates : $this->candidates;
            return new VerificationResult(array_values(array_filter($source, function ($row) use ($binds) { return trim($row['nik'], ' ') === $binds[0] && (string) $row['aktif'] === '1' && in_array((int) $row['tipe_pegawai_id'], array(1,2,3,18,19), true); })));
        }
        throw new Exception('Unexpected synthetic SIMRS query');
    }
}
function verification_model() {
    $qr = new VerificationSiapDB(); $simrs = new VerificationSimrsDB();
    return array(new Simrs_account_verification_model($qr, $simrs), $qr, $simrs);
}
function verification_rolled_back($qr, $message) {
    verification_check($qr->rollbacks === 1 && $qr->commits === 0 && $qr->employees[11]['PEGAWAI_ID_SIMRS'] === null, $message);
    verification_check($qr->releases === 1 && !$qr->lock_owned, 'refusal always releases the acquired lock');
}

list($model, $qr, $simrs) = verification_model();
$qr->employees[11]['ST_AKSES_SIMRS'] = 1;
verification_check(Simrs_account_verification_model::LOCK_NAME === 'db_karyawan_qr.simrs_nip_verification',
    'legacy advisory lock is retained while changing identity column');
$result = $model->verify(11);
verification_check($result['status'] === 'verified' && $result['item']['karyawan_id'] === 11 && $qr->employees[11]['PEGAWAI_ID_SIMRS'] === 22, 'unique identity links only the selected doctor');
verification_check($qr->employees[11]['ST_AKSES_SIMRS'] === 1 && count($qr->writes) === 1, 'location policy and all other employee data remain unchanged');
verification_check($simrs->match_calls === 2 && $qr->commits === 1 && $qr->rollbacks === 0, 'fresh SIMRS checks complete before one committed write');
verification_check(array_slice($qr->events, 0, 3) === array('get_lock', 'begin', 'doctor_lock') && end($qr->events) === 'release', 'named lock surrounds transaction and row locks');
verification_check(strpos(json_encode($result), verification_employee()['nik']) === false && $result['item']['nik_masked'] === '************2345', 'public DTO masks identifier and never exposes full value');
verification_check(verification_employee()['nip'] !== verification_candidate()['nip']
    && !isset($result['item']['nip_masked']) && !isset($result['item']['nik']),
    'different NIP values do not affect NIK verification and public fields expose only masked NIK');
$again = $model->verify('11');
verification_check($again['status'] === 'already_mapped' && count($qr->writes) === 1 && $qr->releases === 2, 'same verified mapping is idempotent without another update');

list($model, $qr, $simrs) = verification_model();
$qr->employees[11]['nip'] = $simrs->candidates[0]['nip'] = 'SAME-NIP';
$simrs->candidates[0]['nik'] = '9999999999999999';
verification_error(function () use ($model) { $model->verify(11); }, 'NO_MATCH', 'matching NIP cannot substitute for a different NIK');
verification_rolled_back($qr, 'NIP-only match never changes mapping');
list($model, $qr, $simrs) = verification_model();
$qr->employees[11]['nip'] = $simrs->candidates[0]['nip'] = 'SAME-NIP';
$qr->employees[11]['nik'] = null;
verification_error(function () use ($model) { $model->verify(11); }, 'INVALID_NIK', 'matching NIP cannot substitute for a missing NIK');
verification_check($simrs->match_calls === 0 && !$qr->writes, 'missing NIK stops before remote identity matching');
list($model, $qr, $simrs) = verification_model();
$qr->employees[11]['nip'] = $simrs->candidates[0]['nip'] = 'DUPLICATED-NIP';
$other = verification_employee(12); $other['nik'] = '1234567890123456'; $other['nip'] = 'DUPLICATED-NIP'; $qr->employees[12] = $other;
$other = verification_candidate(23); $other['nik'] = '1234567890123456'; $other['nip'] = 'DUPLICATED-NIP'; $simrs->candidates[] = $other;
verification_check($model->verify(11)['status'] === 'verified' && $qr->employees[11]['PEGAWAI_ID_SIMRS'] === 22,
    'duplicate NIP values on both databases do not make a unique NIK ambiguous');

foreach (array(null, 0, -1, true, array(11), '1 OR 1=1') as $bad_id) {
    list($model, $qr) = verification_model(); verification_error(function () use ($model, $bad_id) { $model->verify($bad_id); }, 'INVALID_INPUT', 'invalid employee ID rejected');
    verification_check($qr->begins === 0 && !$qr->writes, 'invalid input never starts mutation');
}
foreach (array('st_aktif' => 0, 'tipe_pegawai_id' => 2) as $field => $bad) {
    list($model, $qr) = verification_model(); $qr->employees[11][$field] = $bad;
    verification_error(function () use ($model) { $model->verify(11); }, 'NOT_ELIGIBLE', 'inactive or non-doctor refused'); verification_rolled_back($qr, 'ineligible doctor never receives mapping');
}
list($model, $qr) = verification_model(); unset($qr->employees[11]);
verification_error(function () use ($model) { $model->verify(11); }, 'NOT_FOUND', 'missing employee rejected');
verification_check($qr->rollbacks === 1 && $qr->releases === 1, 'missing employee releases transaction and named lock');

foreach (array(null, '', '   ', '0', '0000000000000000', str_repeat('x', 61), "123\n456", "\t0123456789012345", "bad\0value", "bad\xc2\x85value", "\xff", 20230100201, 1.234e15) as $bad_identifier) {
    list($model, $qr) = verification_model(); $qr->employees[11]['nik'] = $bad_identifier;
    verification_error(function () use ($model) { $model->verify(11); }, 'INVALID_NIK', 'invalid identity refused without numeric coercion'); verification_rolled_back($qr, 'invalid identity leaves mapping unchanged');
}
list($model, $qr, $simrs) = verification_model(); $qr->employees[11]['nik'] = ' 0123456789012345 '; $simrs->candidates[0]['nik'] = ' 0123456789012345 ';
verification_check($model->verify(11)['status'] === 'verified', 'outer spaces are trimmed while leading zeros are retained');
foreach (array('20230100201', '000123', 'INTERNAL-ABC/07', 'ABC 007', str_repeat('x', 16), str_repeat("\xc3\xa9", 16), 'ABC', '123456789012345', '12345678901234567', '123456789012345A', '12345678 9012345') as $invalid_nik) {
    list($model, $qr, $simrs) = verification_model(); $qr->employees[11]['nik'] = $invalid_nik; $simrs->candidates[0]['nik'] = $invalid_nik;
    verification_error(function () use ($model) { $model->verify(11); }, 'INVALID_NIK', 'NIK must contain exactly sixteen ASCII digits');
    verification_rolled_back($qr, 'invalid NIK cannot create mapping');
}
foreach (array(array('st_aktif', 0), array('tipe_pegawai_id', 3)) as $change) {
    list($model, $qr, $simrs) = verification_model(); $other = verification_employee(12); $other[$change[0]] = $change[1]; $qr->employees[12] = $other;
    verification_check($model->verify(11)['status'] === 'verified', 'inactive or non-doctor ARSITA NIK duplicate is excluded from identity matching');
}
list($model, $qr, $simrs) = verification_model(); $qr->employees[12] = verification_employee(12);
verification_error(function () use ($model) { $model->verify(11); }, 'DUPLICATE_NIK', 'two active ARSITA doctors with same NIK are ambiguous');
verification_rolled_back($qr, 'active duplicate ARSITA NIK never maps'); verification_check($simrs->match_calls === 0, 'local active ambiguity stops before remote resolution');
foreach (array(array('aktif', 0), array('tipe_pegawai_id', 6)) as $change) {
    list($model, $qr, $simrs) = verification_model(); $other = verification_candidate(23); $other[$change[0]] = $change[1]; $simrs->candidates[] = $other;
    verification_check($model->verify(11)['status'] === 'verified', 'inactive or non-doctor SIMRS NIK duplicate is excluded from candidate matching');
}
list($model, $qr, $simrs) = verification_model(); $simrs->candidates[] = verification_candidate(23);
verification_error(function () use ($model) { $model->verify(11); }, 'DUPLICATE_NIK', 'two active eligible SIMRS doctor candidates are ambiguous'); verification_rolled_back($qr, 'ambiguous active SIMRS identity never maps');
list($model, $qr, $simrs) = verification_model(); $simrs->candidates = array();
verification_error(function () use ($model) { $model->verify(11); }, 'NO_MATCH', 'missing SIMRS identity reported'); verification_rolled_back($qr, 'missing match leaves mapping unchanged');
foreach (array(array('aktif', 0), array('tipe_pegawai_id', 6)) as $change) {
    list($model, $qr, $simrs) = verification_model(); $simrs->candidates[0][$change[0]] = $change[1];
    verification_error(function () use ($model) { $model->verify(11); }, 'NO_MATCH', 'inactive or non-doctor SIMRS record is not an eligible candidate'); verification_rolled_back($qr, 'ineligible SIMRS doctor never maps');
}
foreach (array(1, 2, 3, 18, 19) as $type) {
    list($model, $qr, $simrs) = verification_model(); $simrs->candidates[0]['tipe_pegawai_id'] = $type;
    verification_check($model->verify(11)['status'] === 'verified', 'existing SIMRS doctor type supported');
}
list($model, $qr) = verification_model(); $other = verification_employee(12); $other['nik'] = '9999999999999999'; $other['st_aktif'] = 0; $other['PEGAWAI_ID_SIMRS'] = 22; $qr->employees[12] = $other;
verification_error(function () use ($model) { $model->verify(11); }, 'MAPPING_CONFLICT', 'target linked to inactive ARSITA employee is refused'); verification_rolled_back($qr, 'other owner mapping remains unchanged');
foreach (array(99, 0, '') as $existing_mapping) {
    list($model, $qr) = verification_model(); $qr->employees[11]['PEGAWAI_ID_SIMRS'] = $existing_mapping;
    verification_error(function () use ($model) { $model->verify(11); }, 'MAPPING_CONFLICT', 'existing nonnull mapping is never overwritten');
    verification_check($qr->employees[11]['PEGAWAI_ID_SIMRS'] === $existing_mapping && !$qr->writes && $qr->releases === 1, 'old mapping preserved exactly');
}
list($model, $qr, $simrs) = verification_model(); $simrs->second_candidates = array(verification_candidate(23));
verification_error(function () use ($model) { $model->verify(11); }, 'DATA_CHANGED', 'candidate moving between remote snapshots is refused'); verification_rolled_back($qr, 'changed candidate cannot redirect mapping');
list($model, $qr) = verification_model(); $qr->second_read = function ($db) { $db->employees[11]['nik'] = '9999999999999999'; };
verification_error(function () use ($model) { $model->verify(11); }, 'DATA_CHANGED', 'identity reread rejects changes before compare-and-set'); verification_rolled_back($qr, 'changed employee snapshot rolls back');
foreach (array('cas_ok' => true, 'update_ok' => false, 'commit_ok' => false) as $field => $value) {
    list($model, $qr) = verification_model(); $qr->$field = $field === 'cas_ok' ? false : $value;
    verification_error(function () use ($model) { $model->verify(11); }, $field === 'cas_ok' ? 'DATA_CHANGED' : 'SERVICE_UNAVAILABLE', 'failed CAS/write/commit cannot report success'); verification_rolled_back($qr, 'write failure restores old mapping');
}
list($model, $qr, $simrs) = verification_model(); $simrs->fail_second = true;
verification_error(function () use ($model) { $model->verify(11); }, 'SERVICE_UNAVAILABLE', 'second remote read failure fails closed'); verification_rolled_back($qr, 'remote failure never commits mapping');
foreach (array(0, null) as $busy_lock) {
    list($model, $qr) = verification_model(); $qr->lock_result = $busy_lock;
    verification_error(function () use ($model) { $model->verify(11); }, $busy_lock === 0 ? 'BUSY' : 'SERVICE_UNAVAILABLE', 'busy or unavailable lock fails closed');
    verification_check($qr->begins === 0 && $qr->releases === 0, 'cannot release another process lock');
}
list($model, $qr) = verification_model(); $qr->begin_ok = false;
verification_error(function () use ($model) { $model->verify(11); }, 'SERVICE_UNAVAILABLE', 'failed transaction start is not ignored');
verification_check($qr->releases === 1 && !$qr->writes, 'transaction-start failure still releases named lock');
list($model, $qr) = verification_model(); $qr->nik_exists = false;
verification_check(!$model->ready(), 'missing column is explicit setup state');
$listing = $model->listing();
verification_check(!$listing['ready'] && count($listing['rows']) === 1 && !$listing['rows'][0]['can_verify'] && $listing['rows'][0]['nik_masked'] === '', 'schema notice preserves doctor listing and disables verification');
verification_error(function () use ($model) { $model->verify(11); }, 'SCHEMA_MISSING', 'missing column cannot trigger update'); verification_check($qr->begins === 0 && !$qr->writes, 'missing schema performs no mutation');
list($model, $qr, $simrs) = verification_model(); $simrs->nik_exists = false;
verification_check(!$model->ready(), 'remote NIP column cannot satisfy required NIK schema');
verification_error(function () use ($model) { $model->verify(11); }, 'SCHEMA_MISSING', 'missing SIMRS NIK stops verification without using NIP');
verification_check($qr->begins === 0 && !$qr->writes, 'missing SIMRS NIK leaves existing data unchanged');
list($model, $qr) = verification_model(); $qr->fail_schema = true;
verification_error(function () use ($model) { $model->ready(); }, 'SERVICE_UNAVAILABLE', 'database outage is not mistaken for a missing column');
list($model, $qr, $simrs) = verification_model(); $simrs->schema_ok = false;
verification_error(function () use ($model) { $model->ready(); }, 'SERVICE_UNAVAILABLE', 'remote outage is not mistaken for schema setup');
list($model, $qr, $simrs) = verification_model();
$listing = $model->listing();
verification_check($listing['ready'] && $listing['rows'][0]['can_verify'] && $listing['rows'][0]['simrs_accounts_count'] === 6 && !$qr->writes, 'read-only preview shows unique identity and account count');
verification_check(strpos(json_encode($listing), verification_employee()['nik']) === false, 'listing never exposes raw identifier');
list($model, $qr) = verification_model(); $qr->employees = array();
for ($id = 1; $id <= 31; $id++) { $row = verification_employee($id); $row['nama'] = 'Doctor ' . str_pad((string) $id, 2, '0', STR_PAD_LEFT); $row['nik'] = null; if ($id <= 5) $row['PEGAWAI_ID_SIMRS'] = 22; $qr->employees[$id] = $row; }
$inactive = verification_employee(99); $inactive['st_aktif'] = 0; $qr->employees[99] = $inactive;
$page = $model->listing('', 2, 10);
verification_check($page['pagination'] === array('page' => 2, 'per_page' => 10, 'total' => 31, 'has_more' => true) && count($page['rows']) === 10, 'active doctor listing has bounded SQL pagination');
verification_check($page['summary'] === array('total' => 31, 'mapped' => 5, 'unmapped' => 26), 'summary distinguishes mapping presence');
verification_check($model->listing('', 1, 20, 'mapped')['pagination']['total'] === 5 && $model->listing('', 1, 20, 'unmapped')['pagination']['total'] === 26, 'mapping filters use server-side predicates');
verification_check($model->listing('Doctor 01')['pagination']['total'] === 1 && $model->listing('%')['pagination']['total'] === 0, 'search is literal name or employee ID, not wildcard expansion');
verification_check($model->listing('', 9999, 20)['pagination']['page'] === 2, 'oversized page clamps to last available page');
verification_error(function () use ($model) { $model->listing('', 1, 51); }, 'INVALID_INPUT', 'page size is bounded');
verification_error(function () use ($model) { $model->listing('', 1, 20, 'other'); }, 'INVALID_INPUT', 'unknown filter rejected');
list($model, $qr) = verification_model();
$other = verification_employee(12); $other['tipe_pegawai_id'] = 2; $other['nik'] = '9999999999999999'; $qr->employees[12] = $other;
$inactive = verification_employee(13); $inactive['st_aktif'] = 0; $qr->employees[13] = $inactive;
$listing = $model->listing();
verification_check($listing['summary']['total'] === 2 && count($listing['rows']) === 2,
    'latest listing continues to display all active employees without restoring the old doctor-only filter');
verification_error(function () use ($model) { $model->verify(12); }, 'NOT_ELIGIBLE',
    'listing visibility does not change existing doctor eligibility for mapping writes');
// Independent policy writes must never require a NIK/mapping or remote SIMRS.
foreach (array(null, 1, '1') as $flag) {
    list($model, $qr) = verification_model(); $qr->employees[11]['ST_AKSES_SIMRS'] = $flag;
    $row = $model->listing()['rows'][0];
    verification_check($row['qr_required'] === ($flag === null) && $row['policy_version'] === ($flag === null ? 'required' : 'bypass')
        && $row['policy_available'] && $row['can_update_policy'] && $row['st_akses_simrs'] === ($flag === null ? null : 1), 'DTO explicitly reverses raw one to no QR requirement');
}
foreach (array(0, '0', '', 2, true, 1.0, '01') as $flag) {
    list($model, $qr) = verification_model(); $qr->employees[11]['ST_AKSES_SIMRS'] = $flag;
    $row = $model->listing()['rows'][0];
    verification_check(!$row['policy_available'] && !$row['can_update_policy'] && $row['qr_required'] === null && $row['policy_version'] === null, 'unknown raw policy is unavailable instead of silently bypassing QR');
    verification_error(function () use ($model) { $model->update_policy(11, 'no', 'required'); }, 'POLICY_INVALID', 'unsupported current flag cannot be repaired by an implicit interpretation');
    verification_check(!$qr->writes && $qr->rollbacks === 1, 'unknown flag refusal rolls back without changing identity');
}
foreach (array(array(null, 'no', 'required', 1), array(1, 'yes', 'bypass', null), array('1', 'yes', 'bypass', null)) as $case) {
    list($model, $qr, $simrs) = verification_model(); $qr->employees[11]['ST_AKSES_SIMRS'] = $case[0];
    $qr->employees[11]['PEGAWAI_ID_SIMRS'] = 22; $before = $qr->employees[11];
    $result = $model->update_policy('11', $case[1], $case[2]);
    $expected = $before; $expected['ST_AKSES_SIMRS'] = $case[3];
    verification_check($result['status'] === 'updated' && $qr->employees[11] === $expected, 'policy changes precisely the flag and preserves mapping/NIK/all other employee fields');
    verification_check($result['item']['qr_required'] === ($case[1] === 'yes') && $result['item']['st_akses_simrs'] === $case[3], 'yes means NULL and no means one in both stored data and response');
    verification_check($qr->commits === 1 && $qr->rollbacks === 0 && $qr->releases === 0 && !$simrs->queries, 'policy commits local row transaction without remote reads or feature mapping lock');
    verification_check(count($qr->writes) === 1 && strpos(json_encode($result), $before['nik']) === false, 'policy response avoids full NIK and performs one flag write');
}
foreach (array(array(null, 'yes', 'required'), array(1, 'no', 'bypass')) as $case) {
    list($model, $qr, $simrs) = verification_model(); $qr->employees[11]['ST_AKSES_SIMRS'] = $case[0];
    $result = $model->update_policy(11, $case[1], $case[2]);
    verification_check($result['status'] === 'unchanged' && !$qr->writes && $qr->commits === 1 && !$simrs->queries, 'same explicit policy is an idempotent local success');
}
list($model, $qr, $simrs) = verification_model(); $qr->nik_exists = false; $simrs->schema_ok = false;
$result = $model->update_policy(11, 'no', 'required');
verification_check($result['status'] === 'updated' && $qr->employees[11]['PEGAWAI_ID_SIMRS'] === null && !$simrs->queries, 'active unmapped doctor may set policy even with missing NIK and unavailable remote SIMRS');
foreach (array(null, '', 0, -1, true, array(11), '11 OR 1=1') as $bad) {
    list($model, $qr) = verification_model();
    verification_error(function () use ($model, $bad) { $model->update_policy($bad, 'yes', 'required'); }, 'INVALID_INPUT', 'invalid policy employee ID rejected');
    verification_check(!$qr->queries && !$qr->writes, 'invalid policy ID is rejected before DB access');
}
foreach (array(null, '', '1', '0', 1, 0, true, array('yes'), 'YES', 'bypass') as $bad) {
    list($model, $qr) = verification_model();
    verification_error(function () use ($model, $bad) { $model->update_policy(11, $bad, 'required'); }, 'INVALID_INPUT', 'only literal yes/no is accepted, never a posted raw ST flag');
    verification_check(!$qr->queries && !$qr->writes, 'forged policy choice is rejected before DB access');
}
foreach (array(null, '', '1', 1, true, array('required'), 'REQUIRED') as $bad) {
    list($model, $qr) = verification_model();
    verification_error(function () use ($model, $bad) { $model->update_policy(11, 'no', $bad); }, 'INVALID_INPUT', 'explicit valid expected policy is required');
    verification_check(!$qr->queries && !$qr->writes, 'forged policy version is rejected before DB access');
}
foreach (array(array('st_aktif', 0), array('tipe_pegawai_id', 2)) as $case) {
    list($model, $qr) = verification_model(); $qr->employees[11][$case[0]] = $case[1];
    verification_error(function () use ($model) { $model->update_policy(11, 'no', 'required'); }, 'NOT_ELIGIBLE', 'policy refuses inactive or non-doctor row freshly locked');
    verification_check(!$qr->writes && $qr->rollbacks === 1, 'ineligible policy request changes nothing');
}
list($model, $qr) = verification_model(); unset($qr->employees[11]);
verification_error(function () use ($model) { $model->update_policy(11, 'no', 'required'); }, 'NOT_FOUND', 'missing policy employee rejected');
verification_check($qr->rollbacks === 1 && !$qr->writes, 'missing policy row rolls back');
foreach (array(array(null, 'bypass'), array(1, 'required')) as $case) {
    list($model, $qr) = verification_model(); $qr->employees[11]['ST_AKSES_SIMRS'] = $case[0];
    verification_error(function () use ($model, $case) { $model->update_policy(11, 'yes', $case[1]); }, 'DATA_CHANGED', 'stale expected policy cannot overwrite a later admin choice even for an unchanged desired value');
    verification_check(!$qr->writes && $qr->rollbacks === 1, 'stale policy returns conflict before update');
}
foreach (array('cas_ok', 'update_ok', 'commit_ok', 'begin_ok') as $field) {
    list($model, $qr) = verification_model(); $qr->$field = false; $qr->employees[11]['PEGAWAI_ID_SIMRS'] = 22;
    verification_error(function () use ($model) { $model->update_policy(11, 'no', 'required'); }, $field === 'cas_ok' ? 'DATA_CHANGED' : 'SERVICE_UNAVAILABLE', 'policy CAS/SQL/commit/start failure never reports success');
    verification_check($qr->employees[11]['ST_AKSES_SIMRS'] === null && $qr->employees[11]['PEGAWAI_ID_SIMRS'] === 22
        && $qr->commits === 0 && $qr->rollbacks === ($field === 'begin_ok' ? 0 : 1), 'policy failure restores old flag and preserves existing mapping');
}
list($model, $qr) = verification_model(); $qr->policy_exists = false;
$row = $model->listing()['rows'][0];
verification_check($model->ready() && $row['can_verify'] && !$row['policy_available'] && !$row['can_update_policy'], 'missing flag column disables policy without disabling NIK verification');
verification_error(function () use ($model) { $model->update_policy(11, 'no', 'required'); }, 'POLICY_SCHEMA_MISSING', 'missing ST column fails closed before policy transaction');
verification_check($qr->begins === 0 && !$qr->writes, 'missing policy schema never writes');
verification_check($model->verify(11)['status'] === 'verified' && !$qr->employees[11]['ST_AKSES_SIMRS'], 'NIK mapping verification still works without a policy column');
list($model, $qr) = verification_model(); $qr->fail_schema = true;
verification_error(function () use ($model) { $model->update_policy(11, 'no', 'required'); }, 'SERVICE_UNAVAILABLE', 'local DB outage is not mislabeled as missing policy schema');

echo 'OK: ' . $verification_assertions . ' account verification model assertions; synthetic collaborators only, no live database writes.' . PHP_EOL;
