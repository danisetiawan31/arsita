<?php
// PHP keeps one class per name. Two model files sharing a name means a controller silently
// gets the wrong class (this once crashed "add employee" on a missing method).
$root = dirname(__DIR__, 2) . '/application';
$fail = 0;
$files = array_merge(glob("$root/models/*.php"), glob("$root/models/*/*.php"));
$owners = array();
foreach ($files as $file) {
    if (preg_match('/ - |_ori|Copy|__|\d{4}-\d\d/', basename($file))) continue;
    if (preg_match('/^class\s+(\w+)\s+extends\s+CI_Model/m', file_get_contents($file), $m)) {
        $owners[strtolower($m[1])][] = substr($file, strlen($root) + 1);
    }
}
foreach ($owners as $class => $list) {
    if (count($list) > 1) { echo "FAIL: class $class declared by " . implode(' and ', $list) . "\n"; $fail++; }
}

// Methods Master_Karyawan calls on each model alias must exist on that model.
$src = file_get_contents("$root/controllers/admin/Master_Karyawan.php");
preg_match_all("/load->model\('([\w\/]+)',\s*'(\w+)'\)/", $src, $loads, PREG_SET_ORDER);
$checked = 0;
foreach ($loads as $load) {
    $model = file_get_contents("$root/models/{$load[1]}.php");
    preg_match_all('/\$this->' . $load[2] . '->(\w+)\s*\(/', $src, $calls);
    foreach (array_unique($calls[1]) as $method) {
        $checked++;
        if (!preg_match('/function\s+' . $method . '\s*\(/i', $model)) { echo "FAIL: {$load[1]} has no $method()\n"; $fail++; }
    }
}
if (count($loads) < 2 || $checked < 5) { echo "FAIL: checked too little\n"; $fail++; }
echo $fail ? "$fail failures\n" : "OK: " . count($owners) . " model classes unique, $checked calls resolved.\n";
exit($fail ? 1 : 0);
