<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Isolated PHP fixtures: no CodeIgniter bootstrap, network, real DB or DDL.
define('BASEPATH', __DIR__);
$sip_assertions = 0; $sip_events = array();
function sip_check($condition, $message) {
    global $sip_assertions; $sip_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
function sip_error($callback, $code, $message) {
    try { $callback(); } catch (RuntimeException $error) { sip_check($error->getMessage() === $code, $message . ' [' . $error->getMessage() . ']'); return; }
    sip_check(false, $message . ' [not rejected]');
}
class ProfileSipLoader {
    public static $remote; public $connections = array();
    public function database($parameters, $separate) {
        sip_check(is_array($parameters) && $parameters['fixture_group'] === 'simrs' && $separate === true, 'lazy loader opens only a separate SIMRS connection');
        sip_check($parameters['db_debug'] === false && $parameters['failover'][0]['db_debug'] === false, 'debug output is disabled before primary and failover connection initialization');
        $this->connections[] = $parameters['fixture_group']; return self::$remote;
    }
}
class CI_Model {
    public $load;
    public function __construct() { $this->load = new ProfileSipLoader(); }
}
require __DIR__ . '/../../application/models/Profile_simrs_model.php';
class ProfileSipFixtureModel extends Profile_simrs_model {
    public $group_reads = 0; public $groups_ok = true;
    protected function database_groups() {
        $this->group_reads++;
        if (!$this->groups_ok) throw new RuntimeException('Private config diagnostic');
        return array('simrs' => array('dbdriver'=>'fixture','fixture_group'=>'simrs','db_debug'=>true,'failover'=>array(array('db_debug'=>true))));
    }
}
function sip_employee($id = 11) {
    return array('karyawanid' => $id, 'tipe_pegawai_id' => 1, 'st_aktif' => 1, 'PEGAWAI_ID_SIMRS' => 22,
        'nomor_sip' => 'OLD-SIP', 'sip_berlaku_sampai' => '2030-12-31', 'nik' => '0011223344556677', 'ST_AKSES_SIMRS' => null);
}
function sip_source() {
    return array('PEGAWAI_ID' => 22, 'AKTIF' => 1, 'TIPE_PEGAWAI_ID' => 2, 'SIP' => 'OLD-SIP', 'NIK' => '0011223344556677');
}
class ProfileSipResult {
    private $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function result_array() { return $this->rows; }
}
class ProfileSipDB {
    public $kind; public $rows; public $db_debug = true; public $queries = array(); public $writes = array();
    public $begins = 0; public $commits = 0; public $rollbacks = 0; public $in_transaction = false;
    public $begin_ok = true; public $status_ok = true; public $update_ok = true; public $cas_ok = true;
    public $commit_ok = true; public $commit_throws = false; public $commit_applies_before_failure = false;
    public $read_ok = true; public $read_exception = false; public $second_read; public $rollback_throws = false;
    private $snapshot; private $affected = 0; private $employee_reads = 0;
    public function __construct($kind) { $this->kind = $kind; $this->rows = $kind === 'local' ? array(11 => sip_employee()) : array(22 => sip_source()); }
    private function event($name) { global $sip_events; $sip_events[] = $this->kind . ':' . $name; }
    public function trans_begin() {
        $this->begins++; $this->event('begin');
        if (!$this->begin_ok) return false;
        $this->snapshot = $this->rows; $this->in_transaction = true; return true;
    }
    public function trans_status() { return $this->status_ok; }
    public function trans_commit() {
        $this->event('commit');
        if (!$this->commit_ok || $this->commit_throws) {
            if ($this->commit_applies_before_failure) { $this->snapshot = null; $this->in_transaction = false; }
            if ($this->commit_throws) throw new RuntimeException('Private commit diagnostic');
            return false;
        }
        $this->commits++; $this->snapshot = null; $this->in_transaction = false; return true;
    }
    public function trans_rollback() {
        $this->rollbacks++; $this->event('rollback');
        if ($this->rollback_throws) throw new RuntimeException('Private rollback diagnostic');
        if ($this->snapshot !== null) $this->rows = $this->snapshot;
        $this->snapshot = null; $this->in_transaction = false; return true;
    }
    public function affected_rows() { return $this->affected; }
    public function query($sql, $bindings = array()) {
        $this->queries[] = array($sql, $bindings);
        sip_check(stripos($sql, 'NIK') === false && stripos($sql, 'NIP') === false && stripos($sql, 'password') === false
            && stripos($sql, 'KUNCI') === false && stripos($sql, 'sip_berlaku_sampai') === false && stripos($sql, 'attendance') === false,
            'SIP queries never select/write identity numbers, credentials, expiry or attendance');
        if (strpos($sql, 'UPDATE ') === 0) {
            sip_check($this->in_transaction, 'every write is inside its database row-lock transaction');
            if ($this->kind === 'remote') {
                sip_check(strpos($sql, 'UPDATE m_pegawai SET SIP = ? WHERE PEGAWAI_ID = ?') === 0
                    && strpos($sql, 'AKTIF = 1 AND TIPE_PEGAWAI_ID IN (1,2,3,18,19)') !== false,
                    'source write changes only SIP for the eligible mapped doctor');
                $id = $bindings[1]; $row = isset($this->rows[$id]) ? $this->rows[$id] : null;
                $null_cas = strpos($sql, 'AND SIP IS NULL') !== false;
                sip_check($null_cas || strpos($sql, 'AND BINARY SIP = BINARY ?') !== false, 'source update has exact null-aware CAS');
                $matches = $row && ($null_cas ? $row['SIP'] === null : $row['SIP'] === $bindings[2]);
                $eligible = $row && (string) $row['AKTIF'] === '1' && in_array((string) $row['TIPE_PEGAWAI_ID'], array('1','2','3','18','19'), true);
                $field = 'SIP';
            } else {
                sip_check(strpos($sql, 'UPDATE karyawan SET nomor_sip = ? WHERE karyawanid = ?') === 0
                    && strpos($sql, 'st_aktif = 1 AND tipe_pegawai_id = 1 AND PEGAWAI_ID_SIMRS = ?') !== false,
                    'mirror write changes only nomor_sip and guards active doctor plus stored mapping');
                $id = $bindings[1]; $row = isset($this->rows[$id]) ? $this->rows[$id] : null;
                $matches = $row && (string) $row['PEGAWAI_ID_SIMRS'] === (string) $bindings[2];
                $eligible = $row && (string) $row['st_aktif'] === '1' && (string) $row['tipe_pegawai_id'] === '1';
                $field = 'nomor_sip';
            }
            if (!$this->update_ok) return false;
            $this->event('write'); $this->affected = 0;
            if ($this->cas_ok && $matches && $eligible) {
                $this->rows[$id][$field] = $bindings[0]; $this->affected = 1; $this->writes[] = array($id, $bindings[0]);
            }
            return true;
        }
        if ($this->read_exception) throw new RuntimeException('Private SQL diagnostic 0011223344556677');
        if (!$this->read_ok) return false;
        if ($this->kind === 'local' && strpos($sql, 'FROM karyawan WHERE karyawanid = ?') !== false) {
            if (strpos($sql, 'FOR UPDATE') !== false) sip_check($this->in_transaction, 'local employee is locked inside the local transaction');
            $this->employee_reads++;
            if ($this->employee_reads === 2 && $this->second_read) call_user_func($this->second_read, $this);
            return new ProfileSipResult(isset($this->rows[$bindings[0]]) ? array($this->rows[$bindings[0]]) : array());
        }
        if ($this->kind === 'local' && strpos($sql, 'FROM karyawan WHERE PEGAWAI_ID_SIMRS = ?') !== false) {
            sip_check(strpos($sql, 'st_aktif') === false && strpos($sql, 'tipe_pegawai_id') === false && strpos($sql, 'LIMIT 1') === false,
                'mapping ownership counts every employee including inactive/non-doctor owners');
            if ($this->in_transaction) sip_check(strpos($sql, 'LOCK IN SHARE MODE') !== false, 'save holds shared mapping-owner locks');
            $owners = array();
            foreach ($this->rows as $row) if ($row['PEGAWAI_ID_SIMRS'] !== null && (string) $row['PEGAWAI_ID_SIMRS'] === (string) $bindings[0]) $owners[] = array('karyawanid' => $row['karyawanid']);
            return new ProfileSipResult($owners);
        }
        if ($this->kind === 'remote' && strpos($sql, 'FROM m_pegawai') !== false) {
            if (strpos($sql, 'FOR UPDATE') !== false) sip_check($this->in_transaction, 'source doctor is locked inside the source transaction');
            sip_check($bindings === array(22), 'SIMRS identity comes from the stored unique mapping');
            return new ProfileSipResult(isset($this->rows[$bindings[0]]) ? array($this->rows[$bindings[0]]) : array());
        }
        throw new Exception('Unexpected synthetic SIP query');
    }
}
function sip_fixture($lazy = false) {
    global $sip_events; $sip_events = array();
    $local = new ProfileSipDB('local'); $remote = new ProfileSipDB('remote'); ProfileSipLoader::$remote = $remote;
    return array(new ProfileSipFixtureModel($local, $lazy ? null : $remote), $local, $remote);
}
function sip_no_mirror($local, $message) { sip_check(!$local->writes && $local->rows[11]['nomor_sip'] === 'OLD-SIP', $message); }

list($model, $local, $remote) = sip_fixture(true);
sip_check(!$model->load->connections, 'constructor never opens remote SIMRS');
$local->rows[11]['tipe_pegawai_id'] = 2; $result = $model->doctor_sip(11);
sip_check($result === array('doctor'=>false,'available'=>false,'number'=>null,'expected'=>null,'message'=>'','mirror_synced'=>false)
    && !$model->load->connections && !$remote->queries, 'non-doctor profile never connects to SIMRS');
list($model, $local, $remote) = sip_fixture(true); $result = $model->doctor_sip('11');
sip_check($result === array('doctor'=>true,'available'=>true,'number'=>'OLD-SIP','expected'=>'OLD-SIP','message'=>'','mirror_synced'=>true), 'read returns authoritative SIP and exact expected value');
sip_check($model->load->connections === array('simrs') && !$local->writes && !$remote->writes && $local->begins === 0 && $remote->begins === 0, 'GET is read-only and lazy loads SIMRS once');
list($model, $local, $remote) = sip_fixture(); $local->rows[11]['nomor_sip'] = 'STALE-LOCAL';
$result = $model->doctor_sip(11);
sip_check($result['number'] === 'OLD-SIP' && $result['expected'] === 'OLD-SIP' && !$result['mirror_synced'] && $result['message'] !== '', 'local mirror never overrides SIMRS source');
foreach (array(null, '', '  SIP  ', str_repeat("\xc3\xa9",60)) as $value) {
    list($model, $local, $remote) = sip_fixture(); $remote->rows[22]['SIP'] = $value;
    $result = $model->doctor_sip(11);
    sip_check($result['available'] && $result['number'] === $value && $result['expected'] === $value, 'read preserves exact null/empty/space/UTF8 source snapshot');
}
list($model, $local, $remote) = sip_fixture(true); $local->rows[11]['PEGAWAI_ID_SIMRS'] = null;
$result = $model->doctor_sip(11);
sip_check($result['doctor'] && !$result['available'] && $result['message'] === 'Akun SIMRS Anda belum terverifikasi. Harap hubungi Admin SDM untuk verifikasi akun SIMRS.'
    && !$remote->queries && !$model->load->connections, 'missing mapping returns the exact Admin SDM notice without remote connection');
foreach (array(0, '', '0', true, '22 OR 1=1') as $bad) {
    list($model, $local, $remote) = sip_fixture(true); $local->rows[11]['PEGAWAI_ID_SIMRS'] = $bad;
    $result = $model->doctor_sip(11);
    sip_check(!$result['available'] && !$remote->queries && !$model->load->connections, 'invalid mappings never select a remote account');
}
foreach (array(array('st_aktif',0), array('tipe_pegawai_id',2)) as $case) {
    list($model, $local, $remote) = sip_fixture(true); $owner = sip_employee(12); $owner[$case[0]] = $case[1]; $local->rows[12] = $owner;
    $result = $model->doctor_sip(11);
    sip_check(!$result['available'] && !$remote->queries && !$model->load->connections, 'duplicate target ownership blocks read even for an inactive or non-doctor other owner');
}
foreach (array(array('AKTIF',0), array('TIPE_PEGAWAI_ID',4)) as $case) {
    list($model, $local, $remote) = sip_fixture(); $remote->rows[22][$case[0]] = $case[1];
    sip_check(!$model->doctor_sip(11)['available'], 'inactive or non-doctor remote identity cannot provide SIP');
}
foreach (array('local','remote') as $which) {
    list($model, $local, $remote) = sip_fixture(); $db = $which === 'local' ? $local : $remote; $db->read_exception = true;
    $result = $model->doctor_sip(11);
    sip_check(!$result['available'] && $result['number'] === null && strpos(json_encode($result),'0011223344556677') === false, 'source/local outage disables SIP and hides private diagnostics');
}
list($model, $local, $remote) = sip_fixture(); $remote->rows[22]['SIP'] = "bad\nsource";
sip_check(!$model->doctor_sip(11)['available'], 'invalid stored source data is not exposed or made editable');
list($model, $local, $remote) = sip_fixture(true); $model->groups_ok = false;
$result = $model->doctor_sip(11);
sip_check(!$result['available'] && !$model->load->connections && strpos($result['message'],'Private') === false, 'connection configuration failure disables SIP without exposing private diagnostics');
foreach (array(1,2,3,18,19) as $type) {
    list($model, $local, $remote) = sip_fixture(); $remote->rows[22]['TIPE_PEGAWAI_ID'] = $type;
    sip_check($model->doctor_sip(11)['available'], 'all five eligible stored SIMRS doctor types can read their SIP');
}

list($model, $local, $remote) = sip_fixture(); $before_local = $local->rows[11]; $before_remote = $remote->rows[22];
$result = $model->save_doctor_sip('11', 'NEW-SIP', 'OLD-SIP');
$after_local = $before_local; $after_local['nomor_sip'] = 'NEW-SIP'; $after_remote = $before_remote; $after_remote['SIP'] = 'NEW-SIP';
sip_check($result === array('number'=>'NEW-SIP','expected'=>'NEW-SIP','mirror_synced'=>true,'warning'=>null), 'successful save returns the new source snapshot');
sip_check($local->rows[11] === $after_local && $remote->rows[22] === $after_remote, 'save changes only source SIP and local nomor_sip, preserving NIK/mapping/expiry/policy');
sip_check(array_search('remote:commit',$sip_events,true) < array_search('local:write',$sip_events,true), 'source commit always precedes mirror write');
sip_check($local->commits === 1 && $remote->commits === 1 && $local->rollbacks === 0 && $remote->rollbacks === 0, 'both row-lock transactions close on success');
list($model, $local, $remote) = sip_fixture(); $local->rows[11]['nomor_sip'] = 'STALE-MIRROR';
$result = $model->save_doctor_sip(11, 'OLD-SIP', 'OLD-SIP');
sip_check($result['mirror_synced'] && !$remote->writes && count($local->writes) === 1 && $local->rows[11]['nomor_sip'] === 'OLD-SIP', 'explicit unchanged save retries the mirror without rewriting source');
list($model, $local, $remote) = sip_fixture(); $result = $model->save_doctor_sip(11, 'OLD-SIP', 'OLD-SIP');
sip_check($result['mirror_synced'] && !$remote->writes && !$local->writes, 'unchanged source and mirror are idempotent');
foreach (array(array(null,'NEW'), array('OLD-SIP',null), array(null,''), array('',null), array('OLD-SIP','  KEEP SPACES  '), array('OLD-SIP',str_repeat("\xc3\xa9",60)), array('OLD-SIP',"SIP'; other='bound")) as $case) {
    list($model, $local, $remote) = sip_fixture(); $remote->rows[22]['SIP'] = $case[0];
    $result = $model->save_doctor_sip(11, $case[1], $case[0]);
    sip_check($result['number'] === $case[1] && $result['expected'] === $case[1] && $local->rows[11]['nomor_sip'] === $case[1]
        && $remote->rows[22]['SIP'] === $case[1], 'new SIP preserves exact string/null/UTF8 values through bound source and mirror writes');
    foreach (array_merge($local->queries,$remote->queries) as $query) if ($case[1] === "SIP'; other='bound") sip_check(strpos($query[0],$case[1]) === false, 'SIP content is always a bound value, never SQL');
}
foreach (array(null,0,-1,true,array(11),'11 OR 1=1','2147483648') as $bad) {
    list($model, $local, $remote) = sip_fixture();
    sip_error(function () use ($model,$bad) { $model->save_doctor_sip($bad,'NEW','OLD-SIP'); }, 'INVALID_INPUT', 'invalid owner ID rejected before DB access');
    sip_check(!$local->queries && !$remote->queries && $local->begins === 0, 'invalid owner does not start a transaction');
}
foreach (array(true,42,1.5,array('SIP'),str_repeat('x',61),str_repeat("\xc3\xa9",61),"bad\0value","bad\nvalue","bad\tvalue","bad\xc2\x85value","bad\xe2\x80\x8bvalue","\xff") as $bad) {
    foreach (array('number','expected') as $field) {
        list($model, $local, $remote) = sip_fixture();
        sip_error(function () use ($model,$bad,$field) { $model->save_doctor_sip(11,$field === 'number' ? $bad : 'NEW',$field === 'expected' ? $bad : 'OLD-SIP'); }, 'INVALID_INPUT', 'invalid SIP/expected type, length, UTF8 or control character rejected');
        sip_check(!$local->queries && !$remote->queries && $local->begins === 0, 'invalid SIP/expected never starts a write');
    }
}
foreach (array(array('OLD-SIP','STALE'),array(null,''),array('',null),array(' SIP ','SIP')) as $case) {
    list($model, $local, $remote) = sip_fixture(); $remote->rows[22]['SIP'] = $case[0];
    sip_error(function () use ($model,$case) { $model->save_doctor_sip(11,'NEW',$case[1]); }, 'DATA_CHANGED', 'expected SIP is exact, case/space/null/empty distinctions cannot overwrite a concurrent source change');
    sip_check(!$remote->writes && $remote->rollbacks === 1 && $local->rollbacks === 1, 'stale CAS rolls back both transactions before any source write'); sip_no_mirror($local,'stale source leaves mirror unchanged');
}
foreach (array(array('st_aktif',0,'NOT_ELIGIBLE'),array('tipe_pegawai_id',2,'NOT_ELIGIBLE'),array('PEGAWAI_ID_SIMRS',null,'MAPPING_REQUIRED'),array('PEGAWAI_ID_SIMRS',0,'MAPPING_CONFLICT')) as $case) {
    list($model, $local, $remote) = sip_fixture(true); $local->rows[11][$case[0]] = $case[1];
    sip_error(function () use ($model) { $model->save_doctor_sip(11,'NEW','OLD-SIP'); }, $case[2], 'save rereads stored active doctor eligibility and valid mapping under lock');
    sip_check(!$remote->queries && !$model->load->connections && $local->rollbacks === 1, 'invalid local identity never opens SIMRS'); sip_no_mirror($local,'invalid local identity never changes mirror');
}
list($model, $local, $remote) = sip_fixture(); unset($local->rows[11]);
sip_error(function () use ($model) { $model->save_doctor_sip(11,'NEW','OLD-SIP'); }, 'NOT_FOUND', 'missing employee save fails closed');
sip_check(!$remote->queries && $local->rollbacks === 1, 'missing owner never reaches remote source');
list($model, $local, $remote) = sip_fixture(); $owner = sip_employee(12); $owner['st_aktif'] = 0; $local->rows[12] = $owner;
sip_error(function () use ($model) { $model->save_doctor_sip(11,'NEW','OLD-SIP'); }, 'MAPPING_CONFLICT', 'inactive duplicate mapping owner blocks save'); sip_no_mirror($local,'duplicate mapping cannot change mirror');
foreach (array(array('AKTIF',0),array('TIPE_PEGAWAI_ID',4)) as $case) {
    list($model, $local, $remote) = sip_fixture(); $remote->rows[22][$case[0]] = $case[1];
    sip_error(function () use ($model) { $model->save_doctor_sip(11,'NEW','OLD-SIP'); }, 'SIMRS_NOT_ELIGIBLE', 'save requires active SIMRS doctor types 1/2/3/18/19');
    sip_check(!$remote->writes && $remote->rollbacks === 1, 'remote eligibility rejection never writes source'); sip_no_mirror($local,'remote eligibility rejection never writes mirror');
}
foreach (array('begin_ok','update_ok','cas_ok','status_ok','read_ok') as $field) {
    list($model, $local, $remote) = sip_fixture(); $remote->$field = false;
    sip_error(function () use ($model) { $model->save_doctor_sip(11,'NEW','OLD-SIP'); }, $field === 'cas_ok' ? 'DATA_CHANGED' : 'SERVICE_UNAVAILABLE', 'remote begin/read/SQL/CAS/status failure cannot report success');
    sip_check($remote->rows[22]['SIP'] === 'OLD-SIP' && $remote->commits === 0 && $local->rollbacks === 1, 'failed source transaction is rolled back before mirror'); sip_no_mirror($local,'source failure does not write mirror');
}
foreach (array(array(false,false),array(false,true),array(true,false),array(true,true)) as $case) {
    list($model, $local, $remote) = sip_fixture(); $remote->commit_ok = false; $remote->commit_throws = $case[0]; $remote->commit_applies_before_failure = $case[1];
    sip_error(function () use ($model) { $model->save_doctor_sip(11,'NEW','OLD-SIP'); }, 'SAVE_UNCERTAIN', 'uncertain source commit requires reload instead of a hidden retry');
    sip_check(count($remote->writes) === 1 && $remote->rows[22]['SIP'] === ($case[1] ? 'NEW' : 'OLD-SIP'), 'commit uncertainty may have applied the source once; model never retries');
    sip_check($local->rollbacks === 1, 'uncertain source outcome releases local transaction'); sip_no_mirror($local,'uncertain source outcome never writes mirror');
}
foreach (array('update_ok','cas_ok','commit_ok','status_ok') as $field) {
    list($model, $local, $remote) = sip_fixture(); $local->$field = false;
    $result = $model->save_doctor_sip(11,'NEW','OLD-SIP');
    sip_check($result['number'] === 'NEW' && $result['expected'] === 'NEW' && !$result['mirror_synced'] && is_string($result['warning']), 'mirror failure returns honest source success with synchronization warning');
    sip_check($remote->rows[22]['SIP'] === 'NEW' && $remote->commits === 1 && $remote->rollbacks === 0 && $local->rows[11]['nomor_sip'] === 'OLD-SIP'
        && $local->rollbacks === 1, 'mirror failure never rolls back or pretends failure of already committed source');
}
foreach (array(array('PEGAWAI_ID_SIMRS',23),array('st_aktif',0),array('tipe_pegawai_id',2)) as $case) {
    list($model, $local, $remote) = sip_fixture(); $local->second_read = function ($db) use ($case) { $db->rows[11][$case[0]] = $case[1]; };
    $result = $model->save_doctor_sip(11,'NEW','OLD-SIP');
    sip_check(!$result['mirror_synced'] && $remote->rows[22]['SIP'] === 'NEW' && !$local->writes, 'identity change after source commit prevents mirror update while preserving source outcome');
}
list($model, $local, $remote) = sip_fixture(); $local->begin_ok = false;
sip_error(function () use ($model) { $model->save_doctor_sip(11,'NEW','OLD-SIP'); }, 'SERVICE_UNAVAILABLE', 'failed local transaction start is handled before connecting source');
sip_check(!$remote->queries && !$local->writes, 'failed local start cannot touch source or mirror');
list($model, $local, $remote) = sip_fixture(true); $model->groups_ok = false;
sip_error(function () use ($model) { $model->save_doctor_sip(11,'NEW','OLD-SIP'); }, 'SERVICE_UNAVAILABLE', 'connection configuration failure is sanitized and rolls back local row locks');
sip_check($local->rollbacks === 1 && !$local->writes && !$remote->queries, 'failed lazy connection leaves both data sources untouched');
list($model, $local, $remote) = sip_fixture(); $remote->commit_ok = false; $remote->rollback_throws = true; $local->rollback_throws = true;
sip_error(function () use ($model) { $model->save_doctor_sip(11,'NEW','OLD-SIP'); }, 'SAVE_UNCERTAIN', 'cleanup failure cannot hide primary commit uncertainty');
sip_check(!$local->writes, 'cleanup failure still never reaches mirror write');

echo 'OK: ' . $sip_assertions . ' profile SIMRS model assertions; synthetic databases only, no live writes.' . PHP_EOL;
