<?php
// Rollout switches: the screen key is opt-in; the PIN limits keep their secure default.
define('BASEPATH', __DIR__);
$root = dirname(__DIR__, 2);

class FakeConfig
{
    public $items = array();
    public function item($key) { return array_key_exists($key, $this->items) ? $this->items[$key] : null; }
    public function load($file, $sections = false, $quiet = false) { return true; }
}
class CI_Controller {}
$GLOBALS['ci'] = (object) array('config' => new FakeConfig());
function get_instance() { return $GLOBALS['ci']; }

require $root . '/application/libraries/Auth_throttle.php';
require $root . '/application/libraries/Liveqr_kiosk_auth.php';
require $root . '/application/controllers/admin/Liveqr.php';

$n = 0;
function check($ok, $label)
{
    global $n;
    if (!$ok) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
    $n++;
}

$liveqr = (new ReflectionClass('Liveqr'))->newInstanceWithoutConstructor();
$liveqr->session = new class { public function userdata($k) { return null; } };
$liveqr->config = new FakeConfig();
$authorize = new ReflectionMethod('Liveqr', '_authorize_liveqr');
$authorize->setAccessible(true);
foreach (array(true, 1, 0, '', 'true', 'false') as $value) {
    $liveqr->config->items = array('liveqr_require_key' => $value);
    check($authorize->invoke($liveqr) === null, 'QR screen is locked for ' . var_export($value, true));
}
foreach (array(null, false) as $value) {
    $liveqr->config->items = array('liveqr_require_key' => $value);
    $open = $authorize->invoke($liveqr);
    check(is_array($open) && $open['mode'] === 'open', 'QR screen is open for ' . var_export($value, true));
}

$throttle = new Auth_throttle();
$evaluate = new ReflectionMethod('Auth_throttle', 'evaluate_pin_counts');
$evaluate->setAccessible(true);
$run = function ($ip15, $ipDay) use ($evaluate, $throttle) {
    $r = $evaluate->invoke($throttle, array('dev15m' => 1, 'ip15m' => $ip15, 'ip24h' => $ipDay, 'global15m' => 0), true, 1);
    return $r['allowed'];
};
$GLOBALS['ci']->config->items = array();
check($run(30, 150) === true && $run(31, 31) === false && $run(1, 151) === false, 'default limits are 30 and 150');
$GLOBALS['ci']->config->items = array('pin_max_per_ip' => 100, 'pin_max_per_ip_daily' => 600);
check($run(31, 151) === true && $run(101, 101) === false && $run(1, 601) === false, 'server override is applied');
$GLOBALS['ci']->config->items = array('pin_max_per_ip' => 'abc', 'pin_max_per_ip_daily' => -5);
check($run(31, 31) === false, 'invalid override falls back to the default');

echo "OK: $n deploy switch assertions passed.\n";
