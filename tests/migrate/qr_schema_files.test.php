<?php
// The two QR migrations pass the migration runner's own safety filter, so `php index.php migrate`
// accepts them, and together they give the claim everything it writes to.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('BASEPATH', true);
$root = dirname(__DIR__, 2);
require $root . '/application/libraries/Sql_migrator.php';

$pass = 0;
$fail = 0;
function check($cond, $msg)
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$msg}\n");
    }
}

$dir = $root . '/application/migrations/auto/before_switch/default/';
$all = '';
foreach (['006_qr_claim_schema.sql', '007_qr_shared_window.sql'] as $file) {
    check(is_file($dir . $file), "{$file} exists");
    $sql = file_get_contents($dir . $file);
    $all .= $sql;
    $statements = Sql_migrator::split($sql);
    check(count($statements) >= 1, "{$file} has statements");
    foreach ($statements as $s) {
        check(Sql_migrator::refusal($s) === null, "{$file}: the runner accepts: " . substr(preg_replace('/\s+/', ' ', $s), 0, 60));
    }
}
foreach (['location_id', 'used_by_karyawan_id', 'used_device_id', 'request_hash', 'parent_nonce_id', 'uq_claim_per_employee',
    'kiosk_active_qr', 'uq_attendance_nonce'] as $name) {
    check(strpos($all, $name) !== false, "the migrations create {$name}");
}
check(strpos($all, 'nonce_id INT NULL') !== false, 'attendance gets nonce_id');
// 006 must run before 007 (007's unique key uses a column that 006 adds).
$names = ['006_qr_claim_schema.sql', '007_qr_shared_window.sql'];
$sorted = $names;
sort($sorted, SORT_STRING);
check($sorted === $names, 'by name, 006 runs before 007');

echo $fail === 0 ? "OK: {$pass} assertions passed\n" : "FAILED: {$fail} of " . ($pass + $fail) . "\n";
exit($fail === 0 ? 0 : 1);
