<?php
// Fake config and output; no framework, server or network.
define('BASEPATH', true);
$root = dirname(__DIR__, 2);
define('FCPATH', $root . '/');

class FakeConfig { public $items = array(); function load($f, $s = false, $g = false) {} function item($k) { return isset($this->items[$k]) ? $this->items[$k] : null; } }
class FakeOutput {
    public $type; public $headers = array(); public $body;
    function set_content_type($t, $c = null) { $this->type = $t; return $this; }
    function set_header($h) { $this->headers[] = $h; return $this; }
    function set_output($b) { $this->body = $b; return $this; }
}
class CI_Controller { public $config; public $output; }
require $root . '/application/controllers/api/Platform_gate.php';

$n = 0; $fail = 0;
function check($ok, $label) { global $n, $fail; $n++; if (!$ok) { $fail++; echo "FAIL: $label\n"; } }
function gate(array $items) {
    $c = new Platform_gate(); $c->config = new FakeConfig(); $c->config->items = $items; $c->output = new FakeOutput();
    $c->index(); return $c->output;
}

foreach (array('missing' => array(), 'false' => array('force_android_app' => false), 'string false' => array('force_android_app' => 'false')) as $name => $items) {
    $out = gate($items);
    check(strpos($out->body, 'navigator') === false, "no device check when the setting is $name");
}
$on = gate(array('force_android_app' => true));
check(strpos($on->body, 'Please use the app from Play Store') !== false, 'gate is sent when enabled');
check($on->type === 'application/javascript' && in_array('Cache-Control: no-store', $on->headers, true), 'served as an uncached script, so a change applies at once');

foreach (array('index', 'scan', 'scan_simrs') as $page) {
    $html = file_get_contents("$root/client_web/$page.html");
    preg_match('/<script\b[^>]*>/i', $html, $first);
    check(isset($first[0]) && $first[0] === '<script src="../index.php/api/platform_gate">', "$page.html loads the gate before any other script");
}
check(preg_match("/'simrs_doctor_login', 'platform_gate'\)/", file_get_contents("$root/application/hooks/SingleDevice.php")) === 1,
    'a restricted admin session is not logged out by loading the gate');

echo $fail ? "$fail of $n failed\n" : "OK: $n platform gate assertions passed.\n";
exit($fail ? 1 : 0);
