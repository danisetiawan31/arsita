<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Isolated fixtures only: no application bootstrap, network, credentials or real database.
define('BASEPATH', __DIR__); date_default_timezone_set('Asia/Jakarta');
class CI_Model { public $db; public function __construct() {} }
class CI_Controller { public function __construct() {} }
require __DIR__ . '/../../application/libraries/Simrs_access_token.php';
require __DIR__ . '/../../application/libraries/Simrs_doctor_login_token.php';
require __DIR__ . '/../../application/models/Simrs_access_model.php';
require __DIR__ . '/../../application/models/Simrs_doctor_login_model.php';
require __DIR__ . '/../../application/models/Simrs_manual_access_model.php';
require __DIR__ . '/../../application/controllers/api/Simrs_doctor_login.php';
$sso_assertions = 0;
function sso_check($condition,$label){global $sso_assertions;$sso_assertions++;if(!$condition)throw new Exception('FAIL: '.$label);}
function sso_error($action,$code,$label){try{$action();}catch(Exception $error){sso_check($error->getMessage()===$code,$label.' ('.$error->getMessage().')');return $error;}sso_check(false,$label.' (not rejected)');}
function sso_token_fixture(){return array('v'=>1,'purpose'=>'simrs_doctor_login','login_ref'=>str_repeat('a',64),'nonce_id'=>1,'nonce'=>str_repeat('b',24),'iat'=>time(),'exp'=>time()+23);}
function sso_sign($payload){$json=json_encode($payload);return rtrim(strtr(base64_encode($json),'+/','-_'),'=').'.'.hash_hmac('sha256',$json,str_repeat('test-only-',5));}
function sso_account($id=33){return array('simrs_user_id'=>$id,'nama_user'=>'Akun Dokter '.$id,'modul_id'=>44,'nama_modul'=>'Rawat Jalan','unit_id'=>0,'nama_unit'=>null,'ruang_id'=>33,'nama_ruang'=>null,'nama_dokter'=>'Dokter SIMRS');}
function sso_active($id='41'){return array('id'=>$id,'modul_id'=>5,'nama_modul'=>'Rawat Inap','unit_id'=>0,'nama_unit'=>null,'ruang_id'=>33,'nama_ruang'=>null,'client_ip'=>'192.0.2.10','client_user_agent'=>'PC Test','logged_in_at'=>date('Y-m-d H:i:s'),'expires_at'=>date('Y-m-d H:i:s',time()+3600));}
class SsoResult{private $rows;public function __construct($rows){$this->rows=$rows;}public function row_array(){return $this->rows?$this->rows[0]:null;}public function result_array(){return $this->rows;}}
class SsoDB{
 public $request;public $nonce;public $logs=array();public $active=null;public $writes=array();public $fail_insert=false;public $schema=true;private $where=array();private $snapshot;private $affected=0;
 public function __construct(){ $token=sso_token_fixture();$this->request=array('id'=>'1','login_ref'=>$token['login_ref'],'flow_mode'=>'doctor','browser_token_hash'=>str_repeat('c',64),'status'=>'waiting','created_at'=>date('Y-m-d H:i:s'),'expires_at'=>date('Y-m-d H:i:s',time()+600),'nonce_id'=>1,'karyawan_id'=>null,'pegawai_id_simrs'=>null,'simrs_user_id'=>null,'device_id'=>null,'claim_expires_at'=>null,'nama_user'=>null,'nama_dokter'=>null,'modul_id'=>null,'nama_modul'=>null,'unit_id'=>null,'nama_unit'=>null,'ruang_id'=>null,'nama_ruang'=>null,'st_akses_simrs'=>null,'desktop_ip'=>'192.0.2.20','desktop_user_agent'=>'Browser Test','expected_session_id'=>null,'takeover_confirmed'=>0,'approved_at'=>null,'simrs_login_id'=>null,'error_code'=>null);$this->nonce=array('id'=>1,'nonce'=>$token['nonce'],'expired_at'=>date('Y-m-d H:i:s',$token['exp']),'used_at'=>null);}
 public function table_exists($name){return $this->schema;}
 public function trans_begin(){$this->snapshot=array($this->request,$this->nonce,$this->logs,$this->active,$this->writes);return true;}
 public function trans_rollback(){list($this->request,$this->nonce,$this->logs,$this->active,$this->writes)=$this->snapshot;$this->where=array();return true;}
 public function trans_commit(){$this->snapshot=null;return true;}public function trans_status(){return true;}
 public function query($sql,$binds){if(strpos($sql,'FROM simrs_login_requests')!==false)return new SsoResult($this->request&&$this->request['login_ref']===$binds[0]?array($this->request):array());if(strpos($sql,'FROM q_nonces_simrs')!==false)return new SsoResult($this->nonce&&$this->nonce['id']==$binds[0]&&$this->nonce['nonce']===$binds[1]?array($this->nonce):array());if(strpos($sql,'FROM simrs_active_sessions')!==false)return new SsoResult($this->active?array($this->active):array());throw new Exception('Unexpected fixture query');}
 public function get_where($table,$where,$limit=null){if($table!=='simrs_access_logs')throw new Exception('Unexpected fixture table');return new SsoResult(isset($this->logs[$where['login_ref']])?array($this->logs[$where['login_ref']]):array());}
 public function where($field,$value=null,$escape=null){$this->where[$field]=$value;return $this;}
 public function update($table,$values){$this->affected=0;if($table==='q_nonces_simrs'){if(isset($values['used_at'])&&$this->nonce['used_at']!==null){$this->where=array();return true;}$this->nonce=array_merge($this->nonce,$values);$this->affected=1;}elseif($table==='simrs_login_requests'){if(isset($this->where['status'])&&$this->request['status']!==$this->where['status']){$this->where=array();return true;}$this->request=array_merge($this->request,$values);$this->affected=1;}else throw new Exception('Forbidden fixture write: '.$table);$this->writes[]=$table;$this->where=array();return true;}
 public function insert($table,$values){sso_check($table==='simrs_access_logs','only successful authorization writes existing QR log');if($this->fail_insert)return false;if(isset($this->logs[$values['login_ref']]))return false;$this->logs[$values['login_ref']]=$values;$this->writes[]=$table;return true;}
 public function affected_rows(){return $this->affected;}
}
class SsoQr{
 public $employee=array('karyawanid'=>11,'nama'=>'Dokter ARSITA','PEGAWAI_ID_SIMRS'=>22,'ST_AKSES_SIMRS'=>null);public $eligible=true;public $device='device-test';public $location=array('id'=>10,'name'=>'RS','lat'=>-6.1,'lng'=>106.6,'radius'=>293,'st_aktif_simrs'=>1,'is_active'=>null);
 public function device($id){return array('device_id'=>$this->device);}public function doctor($id){return array('eligible'=>$this->eligible,'employee'=>$this->employee);}public function location($id){return $this->location;}
}
class SsoModelHarness extends Simrs_doctor_login_model{
 public $owned_accounts;
 public function __construct(){$this->owned_accounts=array(sso_account(),sso_account(55));}
 protected function account_rows($pegawai_id,$user_id=null){sso_check($pegawai_id===22,'account query restricted to authenticated mapped doctor');return $user_id===null?$this->owned_accounts:array_values(array_filter($this->owned_accounts,function($row)use($user_id){return $row['simrs_user_id']===$user_id;}));}
}
function sso_model(){ $db=new SsoDB();$qr=new SsoQr();$model=new SsoModelHarness();$model->db=$db;$ref=new ReflectionClass('Simrs_doctor_login_model');foreach(array('qr'=>$qr,'location_id'=>10)as$name=>$value){$p=$ref->getProperty($name);$p->setAccessible(true);$p->setValue($model,$value);}$auth=$model->authenticate(array('karyawan_id'=>11,'device_id'=>'device-test'));return array($model,$db,$qr,$auth); }
$verifier=new Simrs_doctor_login_token(array('secret'=>str_repeat('test-only-',5),'ttl'=>23,'clock_drift_seconds'=>15));$token=sso_token_fixture();
sso_check($verifier->verify(sso_sign($token))['purpose']==='simrs_doctor_login','anonymous purpose signature accepted');
foreach(array('purpose'=>'simrs_access','v'=>2,'nonce_id'=>0,'login_ref'=>'invalid','exp'=>time()-1)as$field=>$bad){$changed=$token;$changed[$field]=$bad;sso_error(function()use($verifier,$changed){$verifier->verify(sso_sign($changed));},$field==='exp'?'QR_INVALID':'QR_INVALID','invalid anonymous token rejected: '.$field);}
$changed=$token;$changed['karyawan_id']=11;sso_error(function()use($verifier,$changed){$verifier->verify(sso_sign($changed));},'QR_INVALID','identity must not be embedded in anonymous challenge');
list($model,$db,$qr,$auth)=sso_model();$inspection=$model->inspect($token,$auth);
sso_check($inspection['location_required']&&$inspection['desktop']['ip']==='192.0.2.20'&&!isset($inspection['browser_token_hash']),'inspect exposes only public desktop context');sso_check(!$db->writes,'inspect does not mutate');
sso_error(function()use($model,$token,$auth){$model->claim($token,$auth,array(),'127.0.0.1');},'LOCATION_REQUIRED','GPS remains required for ordinary doctor');sso_check($db->nonce['used_at']===null&&$db->request['status']==='waiting','failed GPS leaves anonymous request unclaimed');
sso_error(function()use($model,$token,$auth){$model->claim($token,$auth,array('lat'=>-7,'lng'=>106.6),'127.0.0.1');},'OUTSIDE_LOCATION','outside hospital cannot claim');
$gps=array('lat'=>-6.1,'lng'=>106.6,'accuracy'=>5);$claim=$model->claim($token,$auth,$gps,'127.0.0.1');
sso_check($claim['state']==='claimed'&&$db->nonce['used_at']!==null&&$db->request['karyawan_id']===11,'claim consumes nonce and binds actual phone owner');sso_check(count($db->logs)===0,'claim does not log a selected account before authorization');
sso_error(function()use($model,$token,$auth,$gps){$model->claim($token,$auth,$gps,'127.0.0.1');},'QR_USED','claim replay cannot consume again');
$accounts=$model->accounts($token['login_ref'],$auth);sso_check(count($accounts['accounts'])===2&&$accounts['accounts'][0]['unit_id']===0&&!isset($accounts['accounts'][0]['nama_dokter']),'accounts DTO preserves zero and omits unrelated identity fields');
$other=$auth;$other['karyawan_id']=12;sso_error(function()use($model,$token,$other){$model->accounts($token['login_ref'],$other);},'QR_OWNER_MISMATCH','another authenticated doctor cannot read claimed account list');
sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],999,null,false,$gps,$auth,'127.0.0.1');},'ACCOUNT_INVALID','forged USER_ID cannot select another account');
$db->active=sso_active('41');$error=sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],33,null,false,$gps,$auth,'127.0.0.1');},'SESSION_ACTIVE','active PC requires explicit version-bound consent');sso_check($error->active_session['id']==='41','conflict includes actual session to confirm');
$db->active=sso_active('42');$error=sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],33,'41',true,$gps,$auth,'127.0.0.1');},'SESSION_CHANGED','old PC confirmation cannot evict newly active PC');sso_check($db->active['id']==='42'&&count($db->logs)===0,'rejected takeover preserves existing PC and creates no log');
sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],33,'42',false,$gps,$auth,'127.0.0.1');},'SESSION_ACTIVE','exact version still requires consent checkbox');
$approved=$model->authorize($token['login_ref'],33,'42',true,$gps,$auth,'127.0.0.1');sso_check($approved['state']==='approved'&&count($db->logs)===1&&$db->request['expected_session_id']==='42','authorization logs once and stores confirmed active version');sso_check($db->active['id']==='42'&&!in_array('simrs_active_sessions',$db->writes,true),'phone approval never activates or evicts any PC');
$db->request['status']='needs_confirmation';$db->request['simrs_login_id']=777;$db->active=sso_active('43');
sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],55,'43',true,$gps,$auth,'127.0.0.1');},'ACCOUNT_CHANGED','selected account frozen after first approval or SIMRS audit');
$model->authorize($token['login_ref'],33,'43',true,$gps,$auth,'127.0.0.1');sso_check(count($db->logs)===1&&$db->request['simrs_login_id']===777&&$db->nonce['used_at']!==null,'reconfirmation retains original primary ID and log without another nonce consumption');
$cancelled=$model->cancel($token['login_ref'],$auth);sso_check($cancelled['state']==='cancelled'&&$db->active['id']==='43','cancel preserves old active PC');
list($model,$db,$qr,$auth)=sso_model();$qr->employee['ST_AKSES_SIMRS']=1;$auth=$model->authenticate(array('karyawan_id'=>11,'device_id'=>'device-test'));$model->claim($token,$auth,array(),'127.0.0.1');sso_check($db->request['st_akses_simrs']===1&&$db->request['scan_lat']===null,'flag one bypasses location only');
$qr->employee['ST_AKSES_SIMRS']=null;sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],33,null,false,$gps,$auth,'127.0.0.1');},'SETTINGS_CHANGED','current flag change requires fresh request');
$db->request['expires_at']=date('Y-m-d H:i:s',time()-1);sso_error(function()use($model,$token,$auth){$model->status($token['login_ref'],$auth);},'REQUEST_EXPIRED','expired nonterminal status does not remain claimed forever');$db->request['status']='completed';sso_check($model->status($token['login_ref'],$auth)['state']==='completed','terminal status remains readable after request expiry');
list($model,$db,$qr,$auth)=sso_model();$model->claim($token,$auth,$gps,'127.0.0.1');$db->fail_insert=true;sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],33,null,false,$gps,$auth,'127.0.0.1');},'SERVICE_UNAVAILABLE','audit insertion failure prevents approval');sso_check($db->request['status']==='claimed'&&count($db->logs)===0,'failed audit rolls authorization back');
foreach(array(array('karyawan_id'=>11,'device_id'=>'wrong'),array('karyawan_id'=>11,'device_id'=>'device-test','exp'=>time()-1))as$bad_auth)sso_error(function()use($model,$bad_auth){$model->authenticate($bad_auth);},isset($bad_auth['exp'])?'AUTH_INVALID':'DEVICE_INVALID','device or JWT expiry enforced');
$qr->eligible=false;sso_error(function()use($model){$model->authenticate(array('karyawan_id'=>11,'device_id'=>'device-test'));},'NOT_ELIGIBLE','inactive or ambiguous mapping denied');

class SsoInput{public $verb='POST';public $header='Bearer test';public $raw_input_stream;public function method(){return $this->verb;}public function get_request_header($name,$clean=false){return $this->header;}public function ip_address(){return '127.0.0.1';}}
class SsoOutput{public $code=200;public $body;public function set_status_header($code){$this->code=$code;return $this;}public function set_output($json){$this->body=json_decode($json,true);return $this;}}
class SsoJwt{public function decode($token){return array('karyawan_id'=>11,'device_id'=>'device-test');}}
class SsoApiHarness extends Simrs_doctor_login{public $input,$output,$jwt_lib,$doctor_login,$simrs_doctor_login_token;public function __construct($model,$verifier){$this->input=new SsoInput();$this->output=new SsoOutput();$this->jwt_lib=new SsoJwt();$this->doctor_login=$model;$this->simrs_doctor_login_token=$verifier;}}
list($model,$db,$qr,$auth)=sso_model();$api=new SsoApiHarness($model,$verifier);$api->input->raw_input_stream=json_encode(array('token'=>sso_sign($token)));$api->input->header=null;$api->inspect();sso_check($api->output->code===401&&$api->output->body['code']==='AUTH_REQUIRED','API rejects unauthenticated request');$api->input->header='Bearer test';$api->input->verb='GET';$api->claim();sso_check($api->output->code===405&&!$db->writes,'GET cannot claim anonymous QR');
$api->input->verb='POST';$model->claim($token,$auth,$gps,'127.0.0.1');$db->active=sso_active('49');$api->input->raw_input_stream=json_encode(array_merge($gps,array('login_ref'=>$token['login_ref'],'simrs_user_id'=>33,'expected_session_id'=>null,'takeover_confirmed'=>false)));$api->authorize();sso_check($api->output->code===409&&$api->output->body['data']['active_session']['id']==='49','API returns latest PC in 409 data for explicit reconfirmation');

class ManualSsoHarness extends Simrs_manual_access_model{public $active;public function __construct($db,$active){$this->db=$db;$this->active=$active;}public function registry_ready(){return true;}protected function active_session($pegawai_id,$lock=false){return $this->active;}}
$db=new SsoDB();$db->request=array_merge($db->request,sso_account(),array('flow_mode'=>'manual','karyawan_id'=>11,'pegawai_id_simrs'=>22));$manual=$db->request;$bridge=new ManualSsoHarness($db,sso_active('50'));$method=new ReflectionMethod('Simrs_manual_access_model','update_browser_request');$method->setAccessible(true);$at=date('Y-m-d H:i:s');
$method->invoke($bridge,$manual,'approve',$at);
sso_check($db->request['status']==='approved'&&$db->request['expected_session_id']===null&&$db->request['takeover_confirmed']===0,'SDM approves identity/access without deciding takeover');
sso_check($bridge->active['id']==='50','SDM approval leaves old device active');
$db->request['status']='waiting';$db->request['expected_session_id']='49';$db->request['takeover_confirmed']=1;
$method->invoke($bridge,$manual,'approve',$at);
sso_check($db->request['expected_session_id']===null&&$db->request['takeover_confirmed']===0,'forged or legacy SDM consent is cleared for doctor confirmation on SIMRS');
$db->request['status']='needs_confirmation';sso_error(function()use($method,$bridge,$manual,$at){$method->invoke($bridge,$manual,'approve',$at);},'REQUEST_RECREATE','SDM cannot overwrite a request already awaiting doctor confirmation');
// Compact password-bound verification must preserve the desktop's exact identity/account.
function sso_bound_model(){
    list($model,$db,$qr,$auth)=sso_model();
    $db->request=array_merge($db->request,sso_account(),array('flow_mode'=>'legacy','karyawan_id'=>11,'pegawai_id_simrs'=>22));
    return array($model,$db,$qr,$auth);
}
list($model,$db,$qr,$auth)=sso_bound_model();
$inspection=$model->inspect($token,$auth);sso_check($inspection['location_required']&&!$db->writes,'bound inspect keeps location requirement and is read-only');
$other=$auth;$other['karyawan_id']=12;
sso_error(function()use($model,$token,$other){$model->inspect($token,$other);},'QR_OWNER_MISMATCH','bound QR rejects a different ARSITA doctor before claim');
sso_error(function()use($model,$token,$other,$gps){$model->claim($token,$other,$gps,'127.0.0.1');},'QR_OWNER_MISMATCH','bound QR cannot be claimed by a different employee');
sso_check($db->nonce['used_at']===null&&$db->request['status']==='waiting'&&!$db->writes,'wrong owner consumes no nonce and overwrites no bound request');
$other=$auth;$other['employee']['PEGAWAI_ID_SIMRS']=23;
sso_error(function()use($model,$token,$other){$model->inspect($token,$other);},'QR_OWNER_MISMATCH','bound QR also rejects a different mapped SIMRS employee ID');
$db->request['karyawan_id']=12;
$api=new SsoApiHarness($model,$verifier);$api->input->raw_input_stream=json_encode(array('token'=>sso_sign($token)));$api->inspect();
sso_check($api->output->code===403&&$api->output->body['code']==='QR_OWNER_MISMATCH'
    &&$api->output->body['message']==='QR login ini bukan milik akun Anda. Gunakan akun ARSITA yang sesuai dengan akun dokter di SIMRS.',
    'API explains mismatched doctor accounts instead of a device conflict');
sso_check($db->nonce['used_at']===null&&$db->request['status']==='waiting'&&!$db->writes,'wrong-account API response leaves desktop login and QR untouched');
$db->request['karyawan_id']=11;
$model->owned_accounts[0]['unit_id']=99;
sso_error(function()use($model,$token,$auth){$model->inspect($token,$auth);},'ACCOUNT_CHANGED','changed SIMRS unit rejected before scanning');
$model->owned_accounts[0]=sso_account();$model->owned_accounts[0]['nama_user']='changed-user';
sso_error(function()use($model,$token,$auth,$gps){$model->claim($token,$auth,$gps,'127.0.0.1');},'ACCOUNT_CHANGED','renamed bound account cannot be claimed');
$model->owned_accounts[0]=sso_account();$qr->employee['ST_AKSES_SIMRS']=1;
sso_error(function()use($model,$token,$auth,$gps){$model->claim($token,$auth,$gps,'127.0.0.1');},'SETTINGS_CHANGED','changed bound QR policy cannot bypass original settings');
sso_check($db->nonce['used_at']===null&&!$db->writes,'account or policy changes preserve unclaimed request');
$qr->employee['ST_AKSES_SIMRS']=null;
sso_error(function()use($model,$token,$auth){$model->claim($token,$auth,array(),'127.0.0.1');},'LOCATION_REQUIRED','bound QR still requires GPS');
$model->claim($token,$auth,$gps,'127.0.0.1');$accounts=$model->accounts($token['login_ref'],$auth);
sso_check($accounts['account_locked']===true&&count($accounts['accounts'])===1&&$accounts['accounts'][0]['simrs_user_id']===33,'bound QR returns only the desktop-selected account, locked');
sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],55,null,false,$gps,$auth,'127.0.0.1');},'ACCOUNT_CHANGED','another owned account cannot replace the password-selected module');
$db->active=sso_active('61');
sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],33,null,false,$gps,$auth,'127.0.0.1');},'SESSION_ACTIVE','bound QR requires explicit active-device confirmation');
sso_check($db->active['id']==='61'&&count($db->logs)===0,'bound QR prompt does not revoke old device or log successful access');
$db->active=sso_active('62');
sso_error(function()use($model,$token,$auth,$gps){$model->authorize($token['login_ref'],33,'61',true,$gps,$auth,'127.0.0.1');},'SESSION_CHANGED','bound QR rejects stale device consent');
$model->authorize($token['login_ref'],33,'62',true,$gps,$auth,'127.0.0.1');
sso_check($db->request['status']==='approved'&&$db->request['expected_session_id']==='62'&&$db->request['takeover_confirmed']===1,'bound QR saves exact consent without changing the desktop account');
sso_check($db->active['id']==='62'&&!in_array('simrs_active_sessions',$db->writes,true),'bound phone approval leaves registry replacement to SIMRS finalization');
$model->cancel($token['login_ref'],$auth);sso_check($db->active['id']==='62','cancelling bound approval preserves current device');
list($model,$db,$qr,$auth)=sso_bound_model();$model->claim($token,$auth,$gps,'127.0.0.1');
$db->request['device_id']='another-device';$before=$db->writes;
$api=new SsoApiHarness($model,$verifier);$api->input->raw_input_stream=json_encode(array('login_ref'=>$token['login_ref']));$api->accounts();
sso_check($api->output->code===403&&$api->output->body['code']==='QR_DEVICE_MISMATCH'
    &&$api->output->body['message']==='Permintaan login ini sudah terhubung ke perangkat lain. Pindai QR terbaru menggunakan perangkat yang sesuai.',
    'same doctor on a different device receives the device-specific notification');
sso_check($db->writes===$before&&$db->request['status']==='claimed','device mismatch does not authorize or mutate the claimed login');
$db->request['karyawan_id']=12;$api->accounts();
sso_check($api->output->body['code']==='QR_OWNER_MISMATCH','account mismatch takes priority when both account and device differ');
$db->request['karyawan_id']=11;$db->request['device_id']=$auth['device_id'];
$model->authorize($token['login_ref'],33,null,false,$gps,$auth,'127.0.0.1');
sso_check($db->request['status']==='approved'&&$db->request['takeover_confirmed']===0,'bound QR without another active device approves original account normally');
list($model,$db,$qr,$auth)=sso_model();$db->request['flow_mode']='manual';
sso_error(function()use($model,$token,$auth){$model->inspect($token,$auth);},'REQUEST_UNKNOWN','QR flow cannot claim a manual SDM request');

$sql_source=file_get_contents(__DIR__.'/../../application/models/Simrs_doctor_login_model.php');sso_check(strpos($sql_source,'KUNCI')===false&&strpos($sql_source,'u.*')===false&&strpos($sql_source,'u.USER_ID AS simrs_user_id')!==false,'account SQL uses explicit aliases and never fetches passwords');
echo 'OK: '.$sso_assertions.' doctor SSO assertions; no network or real database writes.'.PHP_EOL;
