<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Synthetic user-management writes and actual view renders. No real application bootstrap or DB.
define('BASEPATH', __DIR__);
class CI_Model { public function __construct() {} }
class CI_Controller { public function __construct() {} }
function base_url($path = '') { return 'https://fixture.invalid/absen_qr_dev/' . $path; }
function site_url($path = '') { return base_url('index.php/' . $path); }
function redirect($path) { throw new RuntimeException('Unexpected redirect: ' . $path); }
require __DIR__ . '/../../application/models/Users_model.php';
require __DIR__ . '/../../application/controllers/admin/Dashboard.php';
require __DIR__ . '/../../application/libraries/Liveqr_kiosk_auth.php';

$role_ui_assertions = 0;
function role_ui_check($condition, $message) {
    global $role_ui_assertions;
    $role_ui_assertions++;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
}
class RoleUiSession {
    public $values;
    public function __construct($role) {
        $this->values = array('login' => true, 'role' => $role, 'user_id' => 22,
            'user_name' => 'Petugas <Fixture>', 'admin_name' => 'Petugas Fixture');
    }
    public function userdata($name) { return isset($this->values[$name]) ? $this->values[$name] : null; }
    public function flashdata($name) { return null; }
}
class RoleUiCountModel {
    public $calls = 0;
    public function get_jumlah_karyawan() {
        $this->calls++;
        return array('PNS' => 1, 'BLU' => 2, 'THL' => 3, 'OUTSOURCING' => 4, 'ZRO' => 0);
    }
    public function count_cuti_menunggu() { $this->calls++; return 2; }
}
class RoleUiConfig {
    public $require_key = null;
    public function item($name) { return $name === 'liveqr_require_key' ? $this->require_key : null; }
}
class RoleUiLoad {
    public $owner; public $models = array(); public $rendered; public $values; public $view;
    public function __construct($owner) { $this->owner = $owner; }
    public function config($name) {}
    public function library($name) {}
    public function model($name, $alias) { $this->models[] = $name; $this->owner->$alias = new RoleUiCountModel(); }
    public function view($view, $values = array()) {
        $this->view = $view; $this->values = $values;
        $render = function ($template, $data) {
            extract($data, EXTR_SKIP);
            ob_start(); include __DIR__ . '/../../application/views/' . $template . '.php';
            return ob_get_clean();
        };
        $this->rendered = $render->call($this->owner, $view, $values);
        return $this->rendered;
    }
}
class RoleUiDashboard extends Dashboard {
    public $session; public $load; public $config; public $dm; public $km;
    public function __construct($role) {
        $this->session = new RoleUiSession($role); $this->load = new RoleUiLoad($this); $this->config = new RoleUiConfig();
        parent::__construct();
    }
}
foreach (array('admin', 'user', 'approver_simrs') as $role) {
    $dashboard = new RoleUiDashboard($role); $dashboard->index();
    $html = $dashboard->load->rendered;
    role_ui_check($dashboard->load->view === 'admin/dashboard', $role . ' uses existing ARSITA dashboard');
    role_ui_check(strpos($html, 'Petugas &lt;Fixture&gt;') !== false, $role . ' greeting remains escaped');
    preg_match_all('/<div class="card-title">([^<]+)<\/div>/', $html, $cards);
    if ($role === 'approver_simrs') {
        role_ui_check($cards[1] === array('Persetujuan Akses SIMRS'), 'Approver dashboard contains exactly one menu card');
        role_ui_check($dashboard->load->models === array(), 'Approver does not load employee or leave count models');
        role_ui_check(strpos($html, 'Penyetuju Akses SIMRS') !== false, 'Approver has a readable role label');
        role_ui_check(strpos($html, 'simrs_access') !== false, 'Approver card opens manual access approval');
        foreach (array('simrs_account_verification', 'simrs_access_monitor', 'rekap_absensi_dokter', 'admin/users',
            'admin/master', 'admin/rekap', 'count_cuti', 'loadCutiCount', 'data-count=') as $forbidden) {
            role_ui_check(strpos($html, $forbidden) === false, 'Approver dashboard omits ' . $forbidden);
        }
    } else {
        role_ui_check(count($dashboard->load->models) === 2, $role . ' retains existing count model loading');
        role_ui_check($dashboard->km->calls === 1, $role . ' retains employee count query');
        role_ui_check(strpos($html, 'loadCutiCount') !== false, $role . ' retains existing cuti script behavior');
        if ($role === 'admin') {
            foreach (array('Persetujuan Akses SIMRS', 'Verifikasi Akun SIMRS', 'Monitoring Akses SIMRS', 'Jadwal Kerja') as $title) {
                role_ui_check(in_array($title, $cards[1], true), 'Admin retains ' . $title);
            }
            role_ui_check($dashboard->dm->calls === 1, 'Admin retains leave count query');
        } else {
            role_ui_check($cards[1] === array(), 'Existing user dashboard card visibility remains unchanged');
            role_ui_check($dashboard->dm->calls === 0, 'User retains no leave count query');
        }
    }
    if ($role === 'admin') {
        role_ui_check(!in_array('Kunci Layar QR', $cards[1], true), 'Screen key card is hidden while keys are off (default)');
        $keyed = new RoleUiDashboard($role); $keyed->config->require_key = true; $keyed->index();
        role_ui_check(strpos($keyed->load->rendered, 'admin/kiosk_keys') !== false, 'Screen key card shows while keys are required');
    }
    $dashboard->load->view('admin/simrs_access', array('ready' => true, 'requests' => array(), 'history' => array(),
        'csrf_token' => str_repeat('a', 64), 'server_time' => 1792976400, 'admin_name' => 'Petugas <Fixture>'));
    $approval = $dashboard->load->rendered;
    preg_match('/var decisionUrl = ([^\r\n]+);/', $approval, $decision_url);
    role_ui_check(isset($decision_url[1]) && json_decode($decision_url[1], true) === site_url('admin/simrs_access/decide'),
        $role . ' approval page retains decision endpoint');
    role_ui_check(strpos($approval, 'Petugas &lt;Fixture&gt;') !== false, $role . ' approval identity remains escaped');
    role_ui_check((strpos($approval, 'admin/simrs_account_verification') !== false) === ($role !== 'approver_simrs'),
        $role . ' approval page account-verification link has correct visibility');
    if ($role === 'approver_simrs') {
        role_ui_check(strpos($approval, 'Penyetuju Akses SIMRS') !== false, 'Approval header uses approver label');
        role_ui_check(strpos($approval, 'admin/simrs_access_monitor') === false, 'Approver approval page has no monitoring link');
        role_ui_check(strpos($approval, 'Menunggu keputusan petugas') !== false, 'Approver waiting caption identifies petugas');
        role_ui_check(strpos($approval, '>PERSETUJUAN AKSES</span>') !== false, 'Approver dialog uses access approval caption');
        role_ui_check(strpos($approval, '> Keputusan petugas</th>') !== false, 'Approver history identifies petugas');
    } else {
        role_ui_check(strpos($approval, 'Menunggu keputusan SDM') !== false, $role . ' retains SDM waiting caption');
        role_ui_check(strpos($approval, '>PERSETUJUAN SDM</span>') !== false, $role . ' retains SDM approval caption');
        role_ui_check(strpos($approval, '> Keputusan SDM</th>') !== false, $role . ' retains SDM history caption');
    }
}

class RoleUiDb {
    public $writes = array(); public $where_values;
    public function get_where($table, $where) { return $this; }
    public function row_array() { return array('nama' => 'Synthetic Employee'); }
    public function insert($table, $values) { $this->writes[] = array('insert', $table, $values); return true; }
    public function where($name, $value) { $this->where_values = array($name, $value); return $this; }
    public function update($table, $values) { $this->writes[] = array('update', $table, $values); return true; }
}
class RoleUiUsers extends Users_model {
    public $fixture_db;
    public function __construct() {
        $this->db_siap = new RoleUiDb(); $this->db_absen = new RoleUiDb(); $this->fixture_db = $this->db_absen;
    }
}
foreach (array('admin', 'user', 'approver_simrs', 'invalid') as $role) {
    $model = new RoleUiUsers();
    $values = array('karyawan_id' => 22, 'username' => 'synthetic', 'password' => 'fixture-only', 'role' => $role);
    $expected = $role === 'invalid' ? 'user' : $role;
    $model->add_user($values); $insert = $model->fixture_db->writes[0][2];
    role_ui_check($insert['role'] === $expected, 'User creation accepts allowed role and keeps fallback: ' . $role);
    role_ui_check(password_verify('fixture-only', $insert['password']), 'User creation retains password hashing: ' . $role);
    $values['password'] = ''; $model->update_user(22, $values); $update = $model->fixture_db->writes[1][2];
    role_ui_check($update['role'] === $expected, 'User update accepts allowed role and keeps fallback: ' . $role);
    role_ui_check(!isset($update['password']), 'Blank password update leaves existing password: ' . $role);
}
$dashboard = new RoleUiDashboard('admin');
$dashboard->load->view('admin/users/index', array('users' => array(array('id' => 22, 'karyawan_id' => 22,
    'username' => 'synthetic', 'fullname' => 'Synthetic Employee', 'role' => 'approver_simrs')),
    'karyawan' => array(), 'pagination' => ''));
$users_html = $dashboard->load->rendered;
role_ui_check(substr_count($users_html, '<option value="approver_simrs">Penyetuju Akses SIMRS</option>') === 2,
    'Both add and edit role selects include approver');
role_ui_check(strpos($users_html, 'data-role="approver_simrs"') !== false, 'User edit retains approver code for select binding');
role_ui_check(substr_count($users_html, 'Penyetuju Akses SIMRS') === 3, 'User list badge and both options display friendly role label');
echo 'PASS: ' . $role_ui_assertions . " approver UI/model assertions\n";
