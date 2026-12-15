<?php
// Source checks for the unattended QR screen; no framework, server or network.
define('BASEPATH', true);
$root = dirname(__DIR__, 2);
class CI_Controller { public $output; }
require $root . '/application/controllers/admin/Liveqr.php';

class FakeOutput {
    public $type; public $headers = array(); public $body;
    function set_content_type($t, $c = null) { $this->type = $t; return $this; }
    function set_header($h) { $this->headers[] = $h; return $this; }
    function set_output($b) { $this->body = $b; return $this; }
}
$n = 0; $fail = 0;
function check($ok, $label) { global $n, $fail; $n++; if (!$ok) { $fail++; echo "FAIL: $label\n"; } }

$c = (new ReflectionClass('Liveqr'))->newInstanceWithoutConstructor();
$c->output = new FakeOutput();
$_SERVER['REQUEST_URI'] = '/absen_qr/index.php/admin/liveqr/sw';
$c->sw();
check($c->output->type === 'application/javascript', 'worker is served as script');
check(in_array('Service-Worker-Allowed: /absen_qr/index.php/admin/liveqr', $c->output->headers, true), 'worker may control the screen address only');
check(strpos($c->output->body, "e.request.mode !== 'navigate'") !== false, 'worker leaves QR requests and form posts alone');
check(strpos($c->output->body, 'caches.') === false, 'worker stores nothing');

$view = file_get_contents("$root/application/views/admin/live_qr_view.php");
check(strpos($view, 'localStorage.setItem(LOCATION_KEY') !== false && strpos($view, 'localStorage.getItem(LOCATION_KEY)') !== false, 'location is remembered');
check(strpos($view, 'new AbortController()') !== false, 'a hanging request is given up');
check(strpos($view, "scope + '/sw'") !== false, 'screen registers the worker');

echo $fail ? "$fail of $n failed\n" : "OK: $n kiosk screen assertions passed.\n";
exit($fail ? 1 : 0);
