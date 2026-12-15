<?php
// The admin page for screen keys: by location, one location per key.
require __DIR__ . '/fakes.php';
$root = dirname(__DIR__, 2);
require $root . '/application/libraries/Liveqr_kiosk_auth.php';
require $root . '/application/controllers/admin/Kiosk_keys.php';
class TestKeys extends Kiosk_keys { public $sent; function __construct() {} protected function send_cookie($v, $e) { $this->sent = array($v, $e); } }

function tables() {
    return array(
        'attendance_locations' => array(
            array('id' => 1, 'name' => 'Lobi', 'is_active' => 1),
            array('id' => 2, 'name' => 'Gudang', 'is_active' => 0),
        ),
        'liveqr_kiosks' => array(),
    );
}
function page($db, array $post = array(), $verb = 'post') {
    $c = new TestKeys(); $c->db = $db; $c->config = new FakeConfig(); $c->input = new FakeInput();
    $c->input->post = $post; $c->input->verb = $verb;
    $c->session = new FakeSession(array('login' => true, 'admin_login' => true, 'admin_id' => 1));
    return $c;
}

foreach (array('nobody' => array(), 'ordinary user' => array('login' => true, 'admin_login' => false), 'stale flag' => array('admin_login' => true)) as $who => $data) {
    $c = (new ReflectionClass('TestKeys'))->newInstanceWithoutConstructor(); $c->session = new FakeSession($data);
    try { (new ReflectionMethod('Kiosk_keys', '__construct'))->invoke($c); $to = null; } catch (Stop $s) { $to = $s->getMessage(); }
    check($to === 'admin/login', "$who is sent to the login page");
}

$db = new FakeDb(tables());
$c = page($db, array('location_id' => '1', 'name' => ' Layar 1 '));
go($c, 'create');
$shown = $c->session->flash['kiosk_new_key'];
check($shown['location'] === 'Lobi' && preg_match('/^[2-9A-HJ-NP-Z]{4}-[2-9A-HJ-NP-Z]{4}$/', $shown['key']) === 1, 'create shows an 8-character key for the location');
$stored = $db->tables['liveqr_kiosks'][1];
check($stored->location_id === 1 && $stored->name === 'Layar 1', 'the key is tied to that location');
check($stored->key_hash === Liveqr_kiosk_auth::hash_kiosk_key($shown['key'], 'test-secret') && strpos(json_encode($stored), str_replace('-', '', $shown['key'])) === false, 'only a keyed hash is stored');
check($stored->key_hash !== hash('sha256', str_replace('-', '', $shown['key'])), 'not a plain hash that could be tried offline');
foreach (array(array('location_id' => '2', 'name' => 'x'), array('location_id' => '99', 'name' => 'x'), array('location_id' => '1', 'name' => '  ')) as $bad) {
    go(page($db, $bad), 'create');
}
check(count($db->tables['liveqr_kiosks']) === 1, 'no key for an inactive or unknown location, or without a name');

foreach (array('create', 'set_active', 'activate_here', 'add_location') as $m) {
    $c = page($db, array('name' => 'x', 'location_id' => '1', 'active' => '0'), 'get');
    check(go($c, $m, in_array($m, array('set_active', 'activate_here'), true) ? 1 : null) === 'admin/kiosk_keys' && $c->sent === null
        && $db->tables['liveqr_kiosks'][1]->is_active === 1 && count($db->tables['liveqr_kiosks']) === 1 && count($db->tables['attendance_locations']) === 2,
        "$m changes nothing on a plain link visit");
}

go(page($db, array('active' => '0')), 'set_active', 1);
check($db->tables['liveqr_kiosks'][1]->is_active === 0, 'revoke');
$c = page($db);
check(go($c, 'activate_here', 1) === 'admin/kiosk_keys' && $c->sent === null && !$c->session->destroyed, 'a revoked key cannot be put on a screen');
go(page($db, array('active' => '1')), 'set_active', 1);
check($db->tables['liveqr_kiosks'][1]->is_active === 1, 're-enable');

$c = page($db);
check(go($c, 'activate_here', 1) === 'admin/liveqr' && $c->session->destroyed, 'activating opens the screen and ends the admin session');
$parsed = Liveqr_kiosk_auth::verify_cookie_value($c->sent[0], 'test-secret');
check($parsed && $parsed['kid'] === 1 && $parsed['kh'] === substr($stored->key_hash, 0, 16), 'the screen cookie is the one the Live QR page accepts');

$db->tables['attendance_locations'][1]->is_active = 0;
$c = page($db);
check(go($c, 'activate_here', 1) === 'admin/kiosk_keys' && $c->sent === null, 'no screen for a location that was switched off');
$db->tables['attendance_locations'][1]->is_active = 1;

// adding a location
$ok = array('name' => 'Poli Anak', 'lat' => '-6.2', 'lng' => '106.8', 'radius' => '100');
go(page($db, $ok), 'add_location');
$added = end($db->tables['attendance_locations']);
check($added->name === 'Poli Anak' && $added->is_active === 1 && $added->radius === 100 && $added->lat === -6.2, 'a new location is added and active');
$before = count($db->tables['attendance_locations']);
foreach (array(array('name' => ''), array('lat' => 'abc'), array('lat' => '91'), array('lng' => '181'), array('radius' => '0'), array('radius' => '5001'), array('radius' => '1.5'), array('radius' => '-3')) as $bad) {
    go(page($db, array_merge($ok, $bad)), 'add_location');
}
check(count($db->tables['attendance_locations']) === $before, 'invalid locations are refused');

// the page
$c = page($db); $c->load = new FakeLoad(); $c->security = new FakeSecurity();
$db->tables['liveqr_kiosks'][3] = (object) array('id' => 3, 'name' => 'Lama', 'location_id' => null, 'key_hash' => 'x', 'is_active' => 1);
$db->tables['liveqr_kiosks'][4] = (object) array('id' => 4, 'name' => 'Hilang', 'location_id' => 77, 'key_hash' => 'y', 'is_active' => 1);
$c->index();
$view = $c->load->views[0][1];
check($view['ready'] && count($view['by_location'][1]) === 1 && count($view['orphans']) === 2, 'keys are grouped by location; keys with no location or a removed one are listed apart');

done('kiosk key page');
