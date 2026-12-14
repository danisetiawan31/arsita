<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Synthetic SELECT-only collaborators; no app bootstrap or real database.
define('BASEPATH', __DIR__);
date_default_timezone_set('UTC'); // Month boundaries must use Jakarta explicitly.
class CI_Model { public $db; public function __construct() {} }
class CI_Controller { public function __construct() {} }
require __DIR__ . '/../../application/libraries/Simrs_access_token.php';
require __DIR__ . '/../../application/models/Simrs_access_model.php';
require __DIR__ . '/../../application/controllers/api/Simrs_access.php';
$calendar_assertions = 0;
function calendar_check($condition, $message) {
    global $calendar_assertions; $calendar_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $message);
}
function calendar_error($callback, $code, $message) {
    try { $callback(); } catch (Exception $error) { calendar_check($error->getMessage() === $code, $message); return; }
    calendar_check(false, $message . ' [not rejected]');
}
class CalendarResult {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function result_array() { return $this->rows; }
}
function calendar_audit($id, $at, $manual = false, $owner = 11) {
    return array('id'=>$id,'login_ref'=>hash('sha256',($manual?'manual':'qr').$id),'karyawan_id'=>$owner,
        'login_at'=>$at,'consumed_at'=>$at,'status'=>'consumed','nama_modul'=>'Module fixture '.$id,
        'nama_user'=>'Account fixture','nama_unit'=>'Unit fixture','nama_ruang'=>'Room fixture',
        'nama_lokasi'=>$manual?null:'Location fixture','st_akses_simrs'=>$manual?null:1,'decided_by_name'=>'Admin fixture');
}
function calendar_session($id, $audit, $at, $method = 'qr') {
    return array('id'=>$id,'login_ref'=>$audit['login_ref'],'karyawan_id'=>$audit['karyawan_id'],'logged_in_at'=>$at,
        'login_method'=>$method,'nama_modul'=>$audit['nama_modul'],'nama_unit'=>$audit['nama_unit'],'nama_ruang'=>$audit['nama_ruang'],
        'simrs_user_id'=>77,'status'=>'closed','client_ip'=>'192.0.2.5','client_user_agent'=>'Synthetic PC',
        'last_seen_at'=>$at,'expires_at'=>'2026-11-01 12:00:00','logout_at'=>'2026-11-01 10:00:00','logout_reason'=>'logout_manual');
}
class CalendarDB {
    public $qr = array(); public $manual = array(); public $registry = array(); public $queries = array();
    public $has_manual = true; public $has_registry = true; public $fail_calendar = false; public $fail_page = false;
    public function table_exists($table) {
        return $table === 'simrs_access_manual_requests' ? $this->has_manual : ($table === 'simrs_active_sessions' && $this->has_registry);
    }
    private function find($rows, $reference, $owner) {
        foreach ($rows as $row) if ($row['login_ref'] === $reference && $row['karyawan_id'] === $owner) return $row;
        return null;
    }
    private function records($owner) {
        $records = array();
        foreach (array('qr','manual','registry') as $source) {
            if (($source === 'manual' && !$this->has_manual) || ($source === 'registry' && !$this->has_registry)) continue;
            foreach ($this->$source as $row) {
                if ($row['karyawan_id'] !== $owner) continue;
                // Check the full registry before applying any period filter.
                if ($source !== 'registry' && $this->has_registry && $this->find($this->registry,$row['login_ref'],$owner)) continue;
                if ($source === 'manual' && ($row['status'] !== 'consumed' || $row['consumed_at'] === null)) continue;
                $record = array('id'=>$row['id'],'history_source'=>$source,'nama_modul'=>$row['nama_modul'],
                    'nama_unit'=>$row['nama_unit'],'nama_ruang'=>$row['nama_ruang'],'session_status'=>null,
                    'client_ip'=>null,'client_user_agent'=>null,'last_seen_at'=>null,'session_expires_at'=>null,
                    'logout_at'=>null,'logout_reason'=>null,'decided_by_name'=>null);
                if ($source === 'registry') {
                    $qr = $this->find($this->qr,$row['login_ref'],$owner);
                    $manual = $this->has_manual ? $this->find($this->manual,$row['login_ref'],$owner) : null;
                    $record['login_at'] = $row['logged_in_at']; $record['access_method'] = $row['login_method'];
                    $record['nama_user'] = $qr ? $qr['nama_user'] : ($manual ? $manual['nama_user'] : 'Akun '.$row['simrs_user_id']);
                    $record['st_akses_simrs'] = $row['login_method'] === 'password' ? 1 : ($qr ? $qr['st_akses_simrs'] : ($manual ? $manual['st_akses_simrs'] : null));
                    $record['nama_lokasi'] = $qr ? $qr['nama_lokasi'] : null;
                    $record['decided_by_name'] = $manual ? $manual['decided_by_name'] : null;
                    $record['session_status'] = $row['status']; $record['session_expires_at'] = $row['expires_at'];
                    foreach (array('client_ip','client_user_agent','last_seen_at','logout_at','logout_reason') as $field) $record[$field] = $row[$field];
                } else {
                    $record['login_at'] = $source === 'manual' ? $row['consumed_at'] : $row['login_at'];
                    $record['access_method'] = $source; $record['nama_user'] = $row['nama_user'];
                    $record['st_akses_simrs'] = $row['st_akses_simrs']; $record['nama_lokasi'] = $row['nama_lokasi'];
                    if ($source === 'manual') $record['decided_by_name'] = $row['decided_by_name'];
                }
                $records[] = $record;
            }
        }
        return $records;
    }
    public function query($sql, $bindings) {
        $this->queries[] = array($sql,$bindings);
        calendar_check(preg_match('/^SELECT\b/', $sql) === 1 && stripos($sql,'attendance') === false, 'calendar only reads real access-history sources');
        calendar_check(!preg_match('/session_token_hash|browser_token_hash|KUNCI|device_id/', $sql), 'calendar query selects no login secrets');
        $is_calendar = strpos($sql,'SELECT DATE(login_at) AS date, COUNT(*) AS count') === 0;
        $selected = strpos($sql,') own_history WHERE login_at >= ? AND login_at < ?') !== false;
        $source_count = 1 + (int)$this->has_manual + (int)$this->has_registry;
        calendar_check(count($bindings) === $source_count * 3 + ($selected ? 2 : 0), 'every source has separate owner and bounded month bindings');
        $month_start = $bindings[1]; $month_end = $bindings[2];
        for ($index=0;$index<$source_count;$index++) {
            calendar_check($bindings[$index*3] === 11 && $bindings[$index*3+1] === $month_start && $bindings[$index*3+2] === $month_end,
                'every source remains scoped to authenticated owner and the identical month');
        }
        $aliases = array('q'=>'login_at');
        if ($this->has_manual) $aliases['m']='consumed_at'; else calendar_check(strpos($sql,'simrs_access_manual_requests') === false,'missing optional manual table is never queried');
        if ($this->has_registry) $aliases['r']='logged_in_at'; else calendar_check(strpos($sql,'simrs_active_sessions') === false,'missing optional registry table is never queried');
        foreach ($aliases as $alias=>$time) {
            calendar_check(strpos($sql,' WHERE '.$alias.'.karyawan_id = ?') !== false
                && strpos($sql,' AND '.$alias.'.'.$time.' >= ? AND '.$alias.'.'.$time.' < ?') !== false,
                'SQL bounds the actual source timestamp and owner before returning history');
        }
        if ($this->has_registry) calendar_check(strpos($sql,'existing_session.karyawan_id = q.karyawan_id) AND q.login_at >= ?') !== false,
            'registry replacement lookup is not restricted to the selected month');
        if ($this->has_manual) calendar_check(strpos($sql,"m.status = 'consumed' AND m.consumed_at IS NOT NULL") !== false,
            'pending or unconsumed approval is never a calendar access');
        $records = array_values(array_filter($this->records(11),function($row) use($month_start,$month_end){return $row['login_at'] >= $month_start && $row['login_at'] < $month_end;}));
        if ($is_calendar) {
            calendar_check(!$selected && strpos($sql,'GROUP BY DATE(login_at) ORDER BY date ASC') !== false, 'calendar summary groups the entire selected month by stored Jakarta date');
            if ($this->fail_calendar) return false;
            $counts=array(); foreach($records as $row){$date=substr($row['login_at'],0,10);$counts[$date]=isset($counts[$date])?$counts[$date]+1:1;}
            ksort($counts); $days=array(); foreach($counts as $date=>$count)$days[]=array('date'=>$date,'count'=>(string)$count);
            return new CalendarResult($days);
        }
        if ($this->fail_page) return false;
        calendar_check(strpos($sql,'ORDER BY login_at DESC, CAST(id AS UNSIGNED) DESC, history_source ASC') !== false, 'database sorts the complete selected history before pagination');
        if ($selected) {
            $start=$bindings[count($bindings)-2];$end=$bindings[count($bindings)-1];
            $records=array_values(array_filter($records,function($row)use($start,$end){return $row['login_at'] >= $start && $row['login_at'] < $end;}));
        }
        usort($records,function($a,$b){$at=strcmp($b['login_at'],$a['login_at']);if($at)return $at;$id=strnatcmp((string)$b['id'],(string)$a['id']);return $id?:strcmp($a['history_source'],$b['history_source']);});
        preg_match('/LIMIT ([0-9]+) OFFSET ([0-9]+)/',$sql,$limit);
        calendar_check(isset($limit[2]) && (int)$limit[1] <= 50, 'SQL page remains bounded; no full client history download');
        return new CalendarResult(array_slice($records,(int)$limit[2],(int)$limit[1]));
    }
}
function calendar_fixture() {
    $db=new CalendarDB();
    $db->qr=array(calendar_audit(1,'2026-10-01 00:00:00'),calendar_audit(2,'2026-10-05 08:00:00'),calendar_audit(3,'2026-10-31 23:59:59'),
        calendar_audit(4,'2026-09-30 23:59:59'),calendar_audit(5,'2026-11-01 00:00:00'),calendar_audit(6,'2026-10-05 08:00:00',false,99),
        calendar_audit(7,'2026-10-15 09:00:00'),calendar_audit(8,'2026-09-30 23:59:00'));
    $db->manual=array(calendar_audit(50,'2026-10-05 08:30:00',true),calendar_audit(51,'2026-10-05 08:45:00',true),
        calendar_audit(52,null,true),calendar_audit(53,'2026-10-31 23:59:59',true,99),calendar_audit(54,'2026-10-05 09:00:00',true),calendar_audit(55,'2026-09-30 09:00:00',true));
    $db->manual[1]['status']='approved';
    $db->registry=array(calendar_session('200',$db->qr[1],'2026-10-05 08:01:00'),calendar_session('201',$db->qr[6],'2026-11-01 00:00:00'),
        calendar_session('202',$db->qr[7],'2026-10-01 00:01:00'),calendar_session('203',$db->manual[4],'2026-10-05 09:01:00','manual'),
        calendar_session('204',calendar_audit(204,'2026-10-05 10:00:00'),'2026-10-05 10:00:00','password'),calendar_session('205',$db->qr[5],'2026-10-05 10:00:00'));
    $db->registry[2]['status']='active';$db->registry[2]['logout_at']=null;$db->registry[2]['logout_reason']=null;
    $db->registry[3]['logout_reason']='pindah_pc';$db->registry[4]['logout_reason']='timeout';
    for($id=100;$id<125;$id++)$db->qr[]=calendar_audit($id,'2026-10-05 11:'.str_pad((string)($id-100),2,'0',STR_PAD_LEFT).':00');
    $reflection=new ReflectionClass('Simrs_access_model');$model=$reflection->newInstanceWithoutConstructor();$model->db=$db;
    return array($model,$db);
}

$period=Simrs_access_model::history_period('2026-10','2026-10-31');
calendar_check($period['month_start']==='2026-10-01 00:00:00'&&$period['month_end']==='2026-11-01 00:00:00'
    &&$period['start']==='2026-10-31 00:00:00'&&$period['end']==='2026-11-01 00:00:00','month and day bounds use Jakarta wall-clock dates even when PHP default zone is UTC');
calendar_check(Simrs_access_model::history_period()===null,'no filters preserve the original unfiltered contract');
calendar_check(Simrs_access_model::history_period('2100-12')['month_end']==='2101-01-01 00:00:00','upper allowed year has correct next-year exclusive bound');
calendar_check(Simrs_access_model::history_period('2000-02','2000-02-29')['end']==='2000-03-01 00:00:00','Gregorian leap year 2000 is supported');
foreach(array(array(null,'2026-10-01'),array('',null),array(array('2026-10'),null),array('1999-12',null),array('2101-01',null),array('2026-00',null),
    array('2026-13',null),array('2026-1',null),array(' 2026-10',null),array('2026-10','2026-09-30'),array('2026-02','2026-02-29'),
    array('2100-02','2100-02-29'),array('2026-10','2026-10-32'),array('2026-10',array('2026-10-01')),array('2026-10','2026-10-01 OR 1=1'))as$invalid){
    calendar_error(function()use($invalid){Simrs_access_model::history_period($invalid[0],$invalid[1]);},'INVALID_INPUT','invalid or mismatched month/day filters are rejected');
}
list($model,$db)=calendar_fixture();
$month=$model->history(11,array('month'=>'2026-10','page'=>1,'page_size'=>20));
$expected_calendar=array('month'=>'2026-10','total_access'=>32,'days'=>array(array('date'=>'2026-10-01','count'=>2),array('date'=>'2026-10-05','count'=>29),array('date'=>'2026-10-31','count'=>1)));
calendar_check($month['calendar']===$expected_calendar&&$month['total']===32&&$month['selected_date']===null,'monthly calendar combines all own real sources with registry dedup and no pending/foreign rows');
calendar_check(count($db->queries)===2&&count($month['items'])===20&&$month['has_more'],'month metadata and bounded page require two SQL queries');
$all=array();
for($page=1;$page<=3;$page++){
    $day=$model->history(11,array('month'=>'2026-10','date'=>'2026-10-05','page'=>$page,'page_size'=>10));
    calendar_check($day['calendar']===$expected_calendar&&$day['selected_date']==='2026-10-05'&&$day['total']===29,'selected-day paging does not change whole-month calendar summary');
    calendar_check($day['page']===$page&&count($day['items'])===($page<3?10:9)&&$day['has_more']===($page<3),'day pages cover every selected-day record beyond the latest twenty');
    foreach($day['items']as$item)calendar_check(substr($item['login_at'],0,10)==='2026-10-05','selected list cannot include another day');
    $all=array_merge($all,$day['items']);
}
calendar_check(count(array_unique(array_column($all,'history_key')))===29,'day pagination neither loses nor repeats records');
$methods=array();foreach($all as$item)$methods[$item['access_method']]=$item;
calendar_check(isset($methods['qr'],$methods['manual'],$methods['password'])&&$methods['manual']['location_required']===false
    &&$methods['password']['location_required']===false,'selected-day history retains truthful manual/password/QR semantics');
calendar_check($methods['password']['logout_reason']==='timeout'&&$methods['password']['session_status']==='closed','logout state and reason survive date filtering');
$first=$model->history(11,array('month'=>'2026-10','date'=>'2026-10-01'));
calendar_check($first['total']===2&&$first['items'][0]['session_status']==='active'&&$first['items'][0]['logout_at']===null,'active registry entry replaces prior-month audit and retains active state');
$none=$model->history(11,array('month'=>'2026-10','date'=>'2026-10-02','page'=>9999));
calendar_check($none['items']===array()&&$none['total']===0&&$none['page']===1&&!$none['has_more']&&$none['calendar']===$expected_calendar,'empty selected day has no invented access and preserves month counts');
$empty=$model->history(11,array('month'=>'2026-12'));
calendar_check($empty['calendar']===array('month'=>'2026-12','total_access'=>0,'days'=>array())&&$empty['items']===array(),'empty month returns an empty sparse calendar');
$last=$model->history(11,array('month'=>'2026-10','date'=>'2026-10-31'));
calendar_check($last['total']===1&&$last['items'][0]['login_at']==='2026-10-31 23:59:59','last second of month is included while next-month midnight is excluded');
list($model,$db)=calendar_fixture();$db->has_manual=false;$db->has_registry=false;
$fallback=$model->history(11,array('month'=>'2026-10'));
calendar_check($fallback['total']===29&&$fallback['calendar']['total_access']===29,'missing optional tables preserve existing QR calendar entries');
list($model,$db)=calendar_fixture();$db->has_manual=false;
calendar_check($model->history(11,array('month'=>'2026-10'))['total']===31,'registry remains usable when optional manual table is missing');
list($model,$db)=calendar_fixture();$db->qr=array(calendar_audit(1,'2024-02-29 23:59:59'),calendar_audit(2,'2024-03-01 00:00:00'));$db->has_manual=false;$db->has_registry=false;
calendar_check($model->history(11,array('month'=>'2024-02','date'=>'2024-02-29'))['calendar']['total_access']===1,'leap-day access is counted with exact exclusive next-day boundary');
foreach(array('fail_calendar','fail_page')as$failure){list($model,$db)=calendar_fixture();$db->$failure=true;calendar_error(function()use($model){$model->history(11,array('month'=>'2026-10'));},'SERVICE_UNAVAILABLE','failed aggregate or page query never returns misleading empty success');}

class CalendarInput {
    public $params=array();public $verb='GET';
    public function method(){return $this->verb;}
    public function get($key,$filter=false){return array_key_exists($key,$this->params)?$this->params[$key]:null;}
    public function get_request_header($key,$filter=false){return 'Bearer fixture';}
    public function ip_address(){return '192.0.2.1';}
}
class CalendarOutput {
    public $body;public $http;
    public function set_status_header($value){$this->http=$value;return $this;}
    public function set_output($value){$this->body=json_decode($value,true);return $this;}
}
class CalendarJwt {public $valid=true;public function decode($token){return $this->valid?array('karyawan_id'=>11,'device_id'=>'fixture-device'):false;}}
class CalendarService extends Simrs_access_model {
    public function __construct($db){$this->db=$db;}
    public function device($id){return array('device_id'=>'fixture-device');}
}
class CalendarApi extends Simrs_access {
    public $input;public $output;public $jwt_lib;public $simrs_access;
    public function __construct($db){$this->input=new CalendarInput();$this->output=new CalendarOutput();$this->jwt_lib=new CalendarJwt();$this->simrs_access=new CalendarService($db);}
}
list($model,$db)=calendar_fixture();$api=new CalendarApi($db);
$api->input->params=array('month'=>'2026-10','date'=>'2026-10-05','page'=>'2','page_size'=>'10','karyawan_id'=>'99');$api->history();
$response=$api->output->body;
calendar_check($response['status']&&$response['data']['calendar']===$expected_calendar&&$response['data']['page']===2&&$response['data']['total']===29,
    'API authenticates owner and returns calendar plus selected-day pagination, ignoring posted foreign owner');
foreach(array(array('month'=>array('2026-10')),array('month'=>'2026-13'),array('date'=>'2026-10-01'),array('month'=>'2026-10','date'=>'2026-11-01'),array('month'=>'2026-10','date'=>'2026-10-99'))as$invalid){
    $db->queries=array();$api->input->params=$invalid;$api->history();
    calendar_check($api->output->http===400&&$api->output->body['code']==='INVALID_INPUT'&&!$db->queries,'API rejects invalid calendar parameters before history database query');
}
$db->queries=array();$api->input->verb='POST';$api->history();
calendar_check($api->output->http===405&&!$db->queries,'calendar endpoint accepts GET only');
$api->input->verb='GET';$api->jwt_lib->valid=false;$api->input->params=array('month'=>'2026-10');$api->history();
calendar_check($api->output->http===401&&!$db->queries,'invalid authentication cannot read calendar counts or history');

echo 'OK: '.$calendar_assertions.' history calendar assertions; synthetic SELECT-only databases.' . PHP_EOL;
