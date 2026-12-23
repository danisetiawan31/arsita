<?php
// The Live QR screen: keys tied to a location, revoking, password prompts, guess limits.
require __DIR__ . '/fakes.php';
$root = dirname(__DIR__, 2);
require $root . '/application/libraries/Liveqr_kiosk_auth.php';
require $root . '/application/controllers/admin/Liveqr.php';
class TestScreen extends Liveqr { public $cookieSet; function __construct() {} protected function _set_kiosk_cookie($v, $e) { $this->cookieSet = array($v, $e); } }

$SECRET = 'test-secret';
$KEY = 'K7M9QX2A';
function world() {
    global $SECRET, $KEY;
    return new FakeDb(array(
        'attendance_locations' => array(array('id' => 1, 'name' => 'Lobi', 'is_active' => 1), array('id' => 2, 'name' => 'IGD', 'is_active' => 1)),
        'liveqr_kiosks' => array(array('id' => 7, 'name' => 'Layar 1', 'location_id' => 1, 'is_active' => 1, 'key_hash' => Liveqr_kiosk_auth::hash_kiosk_key($KEY, $SECRET))),
        'users' => array(array('id' => 1, 'username' => 'boss', 'role' => 'admin', 'password' => password_hash('benar-123', PASSWORD_DEFAULT)),
                         array('id' => 2, 'username' => 'staf', 'role' => 'user', 'password' => password_hash('staf-123', PASSWORD_DEFAULT))),
    ));
}
function screen($db, $session = array(), $cookie = null, array $post = array(), $verb = 'post') {
    global $SECRET;
    $_COOKIE = $cookie === null ? array() : array(Liveqr_kiosk_auth::COOKIE_NAME => $cookie);
    $c = new TestScreen(); $c->db = $db; $c->config = new FakeConfig(); $c->config->items['liveqr_require_key'] = true; $c->input = new FakeInput(); $c->input->post = $post; $c->input->verb = $verb;
    $c->session = new FakeSession($session); $c->output = new FakeOutput(); $c->load = new FakeLoad(); $c->security = new FakeSecurity();
    $c->auth_throttle = new FakeThrottle(); $c->signature_lib = new FakeSignature(); $c->Attendance_model = new Attendance_model();
    return $c;
}
function cookieFor($db, $id = 7) { global $SECRET; $k = $db->tables['liveqr_kiosks'][$id]; return Liveqr_kiosk_auth::issue_cookie_value($k->id, $k->key_hash, $SECRET, time() + 3600); }
function json($c) { return json_decode($c->output->body, true); }
function token($c, $loc) { $c->token($loc); return json_decode($c->output->body, true); }
$admin = array('login' => true, 'admin_login' => true, 'admin_id' => 1, 'admin_name' => 'Boss');

// ---- key format
$k = Liveqr_kiosk_auth::generate_key();
check(preg_match('/^[2-9A-HJ-NP-Z]{8}$/', $k) === 1 && $k !== Liveqr_kiosk_auth::generate_key(), 'keys are 8 characters without look-alikes, and random');
check(Liveqr_kiosk_auth::normalize_key(' k7m9-qx2a ') === 'K7M9QX2A' && Liveqr_kiosk_auth::normalize_key('K7M9QX2') === null && Liveqr_kiosk_auth::normalize_key('K7M9QX2O') === null, 'typing: case, spaces and hyphen are forgiven; wrong length or letters are not');
check(Liveqr_kiosk_auth::hash_kiosk_key('K7M9QX2A', 'one') !== Liveqr_kiosk_auth::hash_kiosk_key('K7M9QX2A', 'two') && Liveqr_kiosk_auth::hash_kiosk_key('K7M9QX2A', '') === null, 'the stored value depends on a server secret');

// ---- activation with the key
$db = world(); $c = screen($db, array(), null, array('kiosk_key' => 'k7m9-qx2a'));
go($c, 'kiosk_login');
check($c->cookieSet && $c->cookieSet[0] !== '' && !isset($c->session->flash['liveqr_error']), 'the right key, typed loosely, activates the screen');
$db = world(); $c = screen($db, array(), null, array('kiosk_key' => 'ZZZZZZZZ'));
go($c, 'kiosk_login');
check($c->cookieSet === null && $c->session->flash['liveqr_error'] === 'Kunci tidak valid atau tidak aktif.', 'a wrong key is refused');
$c = screen($db, array(), null, array('kiosk_key' => 'K7M9'));
go($c, 'kiosk_login');
check($c->cookieSet === null && count($c->auth_throttle->fails) === 1, 'a short key is refused and counted');
// guessing limit: 5 wrong keys from one address, then even the right key waits
$c = screen($db, array(), null, array('kiosk_key' => 'ZZZZZZZZ')); $th = $c->auth_throttle;
for ($i = 0; $i < 6; $i++) { $c = screen($db, array(), null, array('kiosk_key' => 'ZZZZZZZZ')); $c->auth_throttle = $th; go($c, 'kiosk_login'); }
$c = screen($db, array(), null, array('kiosk_key' => 'K7M9QX2A')); $c->auth_throttle = $th; go($c, 'kiosk_login');
check($c->cookieSet === null && strpos($c->session->flash['liveqr_error'], 'Terlalu banyak') === 0, 'after 5 wrong keys the address must wait');
$other = screen($db, array(), null, array('kiosk_key' => 'K7M9QX2A')); $other->input->ip = '10.9.9.9'; $other->auth_throttle = $th; go($other, 'kiosk_login');
check($other->cookieSet !== null, 'another address is not locked out by it');
// a key of a location that is off, or of an old key without a location, does not activate
$db = world(); $db->tables['attendance_locations'][1]->is_active = 0;
$c = screen($db, array(), null, array('kiosk_key' => $KEY)); go($c, 'kiosk_login'); check($c->cookieSet === null, 'no activation for a switched-off location');
$db = world(); $db->tables['liveqr_kiosks'][7]->location_id = null;
$c = screen($db, array(), null, array('kiosk_key' => $KEY)); go($c, 'kiosk_login'); check($c->cookieSet === null, 'no activation for an old key without a location');

// ---- a screen only serves its own location
$db = world(); $cookie = cookieFor($db);
check(token(screen($db, array(), $cookie), 1)['status'] === true, 'the screen gets QR codes for its location');
$c = screen($db, array(), $cookie); $r = token($c, 2);
check($c->output->status === 403 && $r['status'] === false && $c->Attendance_model->issued === 0, 'and none for another location');
check(token(screen($db, $admin), 2)['status'] === true, 'an admin login can show any location');
$c = screen($db, array(), $cookie); $c->index();
check(count($c->load->views[0][1]['locations']) === 1 && $c->load->views[0][1]['locations'][0]->id == 1 && $c->load->views[0][1]['auth_mode'] === 'kiosk', 'the selector offers the screen its own location only');
$c = screen($db, $admin); $c->index();
check(count($c->load->views[0][1]['locations']) === 2, 'an admin sees every location');

// ---- revoking
$db->tables['liveqr_kiosks'][7]->is_active = 0;
$c = screen($db, array(), $cookie); $r = token($c, 1);
check($c->output->status === 401 && $r['status'] === false, 'a revoked key stops serving QR codes');
$c = screen($db, array(), $cookie); $c->index();
check($c->load->views[0][0] === 'admin/live_qr_kiosk_login_view' && strpos($c->load->views[0][1]['error'], 'dicabut') !== false && $c->cookieSet[0] === '', 'the screen goes back to Aktivasi Layar, says why, and forgets the old key');
$db->tables['liveqr_kiosks'][7]->is_active = 1; $db->tables['attendance_locations'][1]->is_active = 0;
$c = screen($db, array(), $cookie); $c->index();
check($c->load->views[0][0] === 'admin/live_qr_kiosk_login_view', 'switching its location off does the same');
$c = screen($db, array()); $c->index();
check($c->load->views[0][1]['error'] === null && $c->cookieSet === null, 'a new screen sees the plain activation page');

// ---- keys off, the default
function keys_off($c, $value = null) { if ($value === null) unset($c->config->items['liveqr_require_key']); else $c->config->items['liveqr_require_key'] = $value; return $c; }
foreach (array(null, false) as $value) {
    $label = var_export($value, true);
    check(token(keys_off(screen(world(), array()), $value), 2)['status'] === true, "keys off ($label): any location works without a key or login");
    $c = keys_off(screen(world(), array()), $value); $c->index();
    check($c->load->views[0][0] === 'admin/live_qr_view' && $c->load->views[0][1]['auth_mode'] === 'open' && $c->load->views[0][1]['keys_required'] === false, "keys off ($label): the screen opens without the key page");
}
$c = keys_off(screen(world(), array(), null, array('kiosk_key' => $KEY))); go($c, 'kiosk_login');
check($c->cookieSet === null && count($c->auth_throttle->fails) === 0, 'keys off: a posted key is ignored');
$c = keys_off(screen(world(), $admin, null, array('action' => 'keys', 'password' => 'benar-123'))); $c->confirm();
check(json($c)['ok'] === false && $c->output->status === 403, 'keys off: the key page cannot be asked for');
$c = keys_off(screen(world(), $admin, null, array('action' => 'logout', 'password' => 'benar-123'))); $c->confirm();
check(json($c)['ok'] === true && $c->session->destroyed, 'keys off: a signed-in admin can still log out');
$c = screen(world(), $admin); $c->index();
check($c->load->views[0][1]['keys_required'] === true, 'keys on: the screen offers the key page');

// ---- password prompts
function ask($db, $session, $cookie, array $post) { $c = screen($db, $session, $cookie, $post); $c->confirm(); return array($c, json($c)); }
$db = world(); $cookie = cookieFor($db);
list($c, $r) = ask($db, $admin, null, array('action' => 'keys', 'password' => 'salah'));
check($r['ok'] === false && $r['message'] === 'Password salah.' && count($c->auth_throttle->fails) === 1, 'admin on the screen: a wrong password is refused and counted');
list($c, $r) = ask($db, $admin, null, array('action' => 'keys', 'password' => 'benar-123'));
check($r['ok'] === true && substr($r['redirect'], -16) === 'admin/kiosk_keys', 'the right password opens the key page');
list($c, $r) = ask($db, $admin, null, array('action' => 'logout', 'password' => 'benar-123'));
check($r['ok'] === true && $c->session->destroyed && substr($r['redirect'], -11) === 'admin/login', 'the right password logs out');
list($c, $r) = ask($db, $admin, null, array('action' => 'leave', 'password' => 'benar-123'));
check($r['ok'] === false && $c->output->status === 403, 'an admin session cannot use the screen-only action');
list($c, $r) = ask($db, $admin, null, array('action' => 'keys', 'password' => ''));
check($r['ok'] === false, 'an empty password never passes');
list($c, $r) = ask($db, array(), $cookie, array('action' => 'leave', 'username' => 'boss', 'password' => 'salah'));
check($r['ok'] === false && $c->cookieSet === null, 'screen: a wrong password does not leave kiosk mode');
list($c, $r) = ask($db, array(), $cookie, array('action' => 'leave', 'username' => 'staf', 'password' => 'staf-123'));
check($r['ok'] === false && $c->cookieSet === null, 'screen: an ordinary user\'s password does not count');
list($c, $r) = ask($db, array(), $cookie, array('action' => 'leave', 'username' => 'nobody', 'password' => 'x'));
check($r['ok'] === false && $c->cookieSet === null, 'screen: an unknown username fails the same way');
list($c, $r) = ask($db, array(), $cookie, array('action' => 'leave', 'username' => 'boss', 'password' => 'benar-123'));
check($r['ok'] === true && $c->cookieSet[0] === '', 'screen: an admin\'s username and password leave kiosk mode');
list($c, $r) = ask($db, array(), $cookie, array('action' => 'keys', 'username' => 'boss', 'password' => 'benar-123'));
check($r['ok'] === false && $c->output->status === 403, 'screen: only the leave action exists in kiosk mode');
list($c, $r) = ask($db, array(), null, array('action' => 'leave', 'username' => 'boss', 'password' => 'benar-123'));
check($r['ok'] === false && $c->output->status === 403, 'a visitor with no screen cannot use it');
$c = screen($db, $admin, null, array('action' => 'keys', 'password' => 'benar-123'), 'get'); $c->confirm();
check(json($c)['ok'] === false, 'a plain link visit does nothing');
$th = new FakeThrottle();
for ($i = 0; $i < 6; $i++) { $c = screen($db, $admin, null, array('action' => 'keys', 'password' => 'salah')); $c->auth_throttle = $th; $c->confirm(); }
$c = screen($db, $admin, null, array('action' => 'keys', 'password' => 'benar-123')); $c->auth_throttle = $th; $c->confirm();
check(json($c)['ok'] === false && strpos(json($c)['message'], 'Terlalu banyak') === 0, 'password guessing at the prompt is limited');

// ---- the page and its buttons
$view = file_get_contents($root . '/application/views/admin/live_qr_view.php');
check(substr_count($view, 'askPassword(') >= 4 && strpos($view, 'kiosk_logout') === false && strpos($view, 'admin/login/logout') === false, 'every header button asks for a password; none is a plain link');
check(strpos($view, "select.addEventListener('change'") !== false && !preg_match('/<select[^>]*(askPassword|onchange)/', $view), 'the location selector is not behind a prompt');
check(strpos(file_get_contents($root . '/application/controllers/admin/Liveqr.php'), 'function kiosk_logout') === false, 'the old logout link is gone');
check(strpos(file_get_contents($root . '/application/views/admin/live_qr_kiosk_login_view.php'), 'login?next=liveqr') !== false, 'the activation page sends admins to log in and come back');

done('Live QR screen');
