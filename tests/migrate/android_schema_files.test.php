<?php
// The Android API's schema files pass the migration runner's safety filter, so `php index.php migrate`
// accepts them, and the local Docker schema creates the same things.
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

/** Statements on one line each, so two files can be compared. */
function statements($path)
{
    return array_map(function ($s) {
        return trim(preg_replace('/\s+/', ' ', $s));
    }, Sql_migrator::split(file_get_contents($path)));
}

$dir = $root . '/application/migrations/auto/before_switch/default/';
$server = [];
foreach (['008_android_api.sql', '009_user_devices_unique.sql'] as $file) {
    check(is_file($dir . $file), "{$file} exists");
    $found = statements($dir . $file);
    check(count($found) >= 1, "{$file} has statements");
    foreach ($found as $s) {
        check(Sql_migrator::refusal($s) === null, "{$file}: the runner accepts: " . substr($s, 0, 60));
    }
    $server = array_merge($server, $found);
}

// The unique key is alone in its file: if duplicate rows make it fail, the tables are already recorded.
check(count(statements($dir . '009_user_devices_unique.sql')) === 1, '009 holds only the unique key');

$all = implode(';', $server);
foreach (['android_sessions', 'android_pin_attempts', 'UNIQUE KEY IF NOT EXISTS karyawan_id (karyawan_id)'] as $name) {
    check(strpos($all, $name) !== false, "the migrations create {$name}");
}

$docker = array_values(array_filter(statements($root . '/.agents/docker/db/09-android.sql'), function ($s) {
    return stripos($s, 'USE ') !== 0;
}));
check($docker === $server, 'the Docker schema has the same statements as the migrations');

echo $fail === 0 ? "OK: {$pass} assertions passed\n" : "FAILED: {$fail} of " . ($pass + $fail) . "\n";
exit($fail === 0 ? 0 : 1);
