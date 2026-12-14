<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASEPATH', dirname(__DIR__, 2) . '/system/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');
define('FCPATH', dirname(__DIR__, 2) . '/');

$pass = 0;
$fail = 0;
function f12_assert($cond, $msg)
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$msg}\n");
    }
}

// 1. Docker simrs_access override must always populate $config even when config/simrs_access.php exists
$config = null;
include FCPATH . '.agents/docker/php/ci/simrs_access.php';
f12_assert(is_array($config) && array_key_exists('simrs_access_secret', $config) && array_key_exists('simrs_access_location_id', $config),
    'Docker development/simrs_access.php always defines valid $config array');

// 2. Docker users schema includes created_at used by admin/users/add
$schemaSql = file_get_contents(FCPATH . '.agents/docker/db/01-schema.sql');
$round2Sql = file_get_contents(FCPATH . '.agents/docker/db/08-round2-security.sql');
f12_assert(strpos($schemaSql, 'created_at DATETIME') !== false, '01-schema.sql users table includes created_at column');
f12_assert(strpos($round2Sql, 'created_at DATETIME') !== false, '08-round2-security.sql adds users.created_at when missing');

// 3. live_qr_view.php does not execute uninitialized $hash inside HTML comment
$liveQrView = file_get_contents(APPPATH . 'views/admin/live_qr_view.php');
f12_assert(strpos($liveQrView, 'echo $hash') === false, 'live_qr_view.php removes dead echo $hash PHP notice');

echo "OK: {$pass} F12 assertions passed\n";
if ($fail > 0) {
    fwrite(STDERR, "FAILED: {$fail} F12 assertions\n");
    exit(1);
}
