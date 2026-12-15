<?php
// Admin login coming from the Live QR screen returns to it; every other login goes to the dashboard.
require __DIR__ . '/fakes.php';
$root = dirname(__DIR__, 2);
require $root . '/application/controllers/admin/Login.php';

function ci(array $session) { $c = new stdClass(); $c->session = new FakeSession($session); return $c; }
function login(array $session, array $get = array()) {
    $c = (new ReflectionClass('Login'))->newInstanceWithoutConstructor();
    $c->session = new FakeSession($session); $c->input = new FakeInput(); $c->input->get = $get;
    return $c;
}

$soon = time() + 300;
check(Login::landing(ci(array('role' => 'admin'))) === 'admin/dashboard', 'normal login goes to the dashboard');
check(Login::landing(ci(array('role' => 'admin', 'login_next' => array('to' => 'liveqr', 'until' => $soon)))) === 'admin/liveqr', 'an admin who came from the screen goes back to it');
$c = ci(array('role' => 'admin', 'login_next' => array('to' => 'liveqr', 'until' => $soon))); Login::landing($c);
check($c->session->userdata('login_next') === null, 'the request is used once');
check(Login::landing(ci(array('role' => 'admin', 'login_next' => array('to' => 'liveqr', 'until' => time() - 1)))) === 'admin/dashboard', 'an old request is ignored');
check(Login::landing(ci(array('role' => 'user', 'login_next' => array('to' => 'liveqr', 'until' => $soon)))) === 'admin/dashboard', 'accounts that cannot use the screen go to the dashboard');
foreach (array('//evil.example', 'https://evil.example', 'dashboard', '../x', '') as $to) {
    check(Login::landing(ci(array('role' => 'admin', 'login_next' => array('to' => $to, 'until' => $soon)))) === 'admin/dashboard', 'no other destination is accepted: ' . var_export($to, true));
}

$c = login(array(), array('next' => 'liveqr'));
try { $c->index(); } catch (Throwable $e) {}
$next = $c->session->userdata('login_next');
check($next['to'] === 'liveqr' && $next['until'] > time(), '?next=liveqr is remembered for a few minutes');
$c = login(array(), array('next' => 'https://evil.example'));
try { $c->index(); } catch (Throwable $e) {}
check($c->session->userdata('login_next') === null, 'any other value is ignored');

// the page that starts it, and the method cannot be reached as a URL
$remap = new ReflectionMethod('Login', '_remap');
$c = login(array());
try { $remap->invoke($c, 'landing', array()); $r = 'ran'; } catch (Stop $s) { $r = $s->getMessage(); }
check($r === '404', 'landing() cannot be called from the web');
done('login return');
