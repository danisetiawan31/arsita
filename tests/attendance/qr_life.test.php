<?php
// The attendance QR lives a fixed 15 seconds, the same for the screen and the scan,
// and the same as the Android API. No setting and no extra drift.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__, 2);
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

$screen = file_get_contents($root . '/application/controllers/admin/Liveqr.php');
$scan = file_get_contents($root . '/application/controllers/api/Attendance.php');
$example = file_get_contents($root . '/application/config/qr_config.php.example');

preg_match('/const QR_TTL_SECONDS = (\d+);/', $screen, $a);
preg_match('/const QR_TTL_SECONDS = (\d+);/', $scan, $b);
check(isset($a[1], $b[1]) && (int) $a[1] === 15 && (int) $b[1] === 15, 'the screen and the scan both use 15 seconds');

check(strpos($screen, 'qr_ttl_seconds') === false && strpos($scan, 'qr_ttl_seconds') === false, 'no controller reads a qr_ttl_seconds setting');
check(strpos($scan, 'qr_allowed_drift_seconds') === false, 'the scan adds no drift on top');
check(preg_match('/\(time\(\) - \(int\)\$payload\[\'ts\'\]\) >= self::QR_TTL_SECONDS/', $scan) === 1,
    'the scan refuses a QR from the 15th second on');
check(strpos($example, 'qr_ttl_seconds') === false || strpos($example, "\$config['qr_ttl_seconds']") === false,
    'the example config no longer offers the setting');

echo $fail === 0 ? "OK: {$pass} assertions passed\n" : "FAILED: {$fail} of " . ($pass + $fail) . "\n";
exit($fail === 0 ? 0 : 1);
