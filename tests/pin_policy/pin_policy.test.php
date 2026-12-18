<?php
// PIN length rule. Fake config and controller classes; no framework, server or database.
define('BASEPATH', true);
$root = dirname(__DIR__, 2);
require $root . '/application/libraries/Pin_policy.php';

$n = 0; $fail = 0;
function check($ok, $label) { global $n, $fail; $n++; if (!$ok) { $fail++; echo "FAIL: $label\n"; } }
function policy($min, $max) { return new Pin_policy(array('min' => $min, 'max' => $max)); }

// Default: exactly 6 digits.
$p = policy(6, 6);
check($p->policy() === array('pin_min_length' => 6, 'pin_max_length' => 6), 'default policy is 6 and 6');
check($p->validate('123456') === null, '6 digits allowed');
check($p->validate('000000') === null, 'leading zeros and repeats allowed');
check($p->validate('12345') === 'PIN harus 6 digit', '5 digits refused');
check($p->validate('1234567') === 'PIN harus 6 digit', '7 digits refused');
check($p->validate('12345a') === 'PIN harus angka', 'letters refused');
check($p->validate('12 456') === 'PIN harus angka', 'space refused');
check($p->validate('') === 'PIN baru wajib diisi', 'empty refused');
check($p->validate(null) === 'PIN baru wajib diisi', 'null refused');
check($p->validate(123456) === 'PIN baru wajib diisi', 'a non-string is refused, callers cast first');
check($p->validate("123456\n") === 'PIN harus angka', 'trailing newline refused');

// A range.
$r = policy(6, 8);
check($r->validate('123456') === null && $r->validate('1234567') === null && $r->validate('12345678') === null, '6 to 8 digits allowed');
check($r->validate('123456789') === 'PIN harus 6 sampai 8 digit', '9 digits refused, message names the range');
check($r->validate('12345') === 'PIN harus 6 sampai 8 digit', '5 digits refused in a range');
check($r->describe() === '6 sampai 8 digit', 'range described');

// Impossible numbers fall back to 6 and 6.
foreach (array(
    'min below the floor' => array(4, 6),
    'max below min'       => array(8, 6),
    'max above ceiling'   => array(6, 21),
    'text'                => array('abc', 6),
    'null'                => array(null, null),
    'negative'            => array(-6, -6),
    'float string'        => array('6.5', 8),
) as $name => $v) {
    check(policy($v[0], $v[1])->policy() === array('pin_min_length' => 6, 'pin_max_length' => 6), "$name falls back to 6 and 6");
}
check(policy('6', '8')->policy() === array('pin_min_length' => 6, 'pin_max_length' => 8), 'numeric strings from a config are accepted');
check(policy(6, 20)->max() === 20, 'ceiling 20 allowed');

// CodeIgniter hands the config file's array to the constructor of a library with the same name.
$ciConfig = array('pin_min_length' => 6, 'pin_max_length' => 8);
check((new Pin_policy($ciConfig))->policy() === $ciConfig, 'the $config array CodeIgniter passes in is used');
check((new Pin_policy(array()))->policy() === array('pin_min_length' => 6, 'pin_max_length' => 6), 'an empty array means 6 and 6 without reading CI');
check((new Pin_policy(array('pin_min_length' => 6, 'pin_max_length' => 99)))->max() === 6, 'an impossible CodeIgniter config falls back to 6 and 6');

// Config loading: a fake CI with and without the file.
class FakeConfig { public $items = array(); public $loaded = array();
    function load($f, $s = false, $g = false) { $this->loaded[] = array($f, $g); }
    function item($k) { return isset($this->items[$k]) ? $this->items[$k] : null; } }
class FakeCI { public $config; function __construct() { $this->config = new FakeConfig(); } }
$GLOBALS['ci'] = new FakeCI();
function &get_instance() { return $GLOBALS['ci']; }
$fromConfig = new Pin_policy();
check($fromConfig->policy() === array('pin_min_length' => 6, 'pin_max_length' => 6), 'missing config file means 6 and 6');
check($GLOBALS['ci']->config->loaded === array(array('pin_policy', true)), 'config file is loaded gracefully, a missing file is no error');
$GLOBALS['ci']->config->items = array('pin_min_length' => 6, 'pin_max_length' => 8);
check((new Pin_policy())->max() === 8, 'config values are read');

// The shipped config file.
$config = array();
include $root . '/application/config/pin_policy.php';
check($config['pin_min_length'] === 6 && $config['pin_max_length'] === 6, 'shipped config is 6 and 6');

// The callers use the library, and the old hard-coded rule is gone.
$auth = file_get_contents($root . '/application/controllers/api/Auth.php');
check(strpos($auth, 'pin_rule->validate($pin)') !== false, 'api/Auth::reset_pin uses the policy');
check(strpos($auth, 'strlen($pin) > 20') === false, 'api/Auth::reset_pin no longer hard-codes 20');
check(strpos($auth, 'function pin_policy()') !== false, 'api/auth/pin_policy exists');
$admin = file_get_contents($root . '/application/controllers/admin/Master_Karyawan.php');
check(substr_count($admin, 'pin_rule->validate(') === 2, 'admin add and edit both check the PIN');
foreach (array('index', 'scan') as $page) {
    check(strpos(file_get_contents("$root/client_web/$page.html"), 'js/pin-policy.js') !== false, "$page.html loads pin-policy.js");
}

echo $fail ? "$fail of $n failed\n" : "OK: $n PIN policy assertions passed.\n";
exit($fail ? 1 : 0);
