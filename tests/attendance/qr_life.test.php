<?php
// The attendance QR lives a fixed 15 seconds, for the screen and the scan alike, and nothing
// reads a setting for it. A server needs no extra config file: the screen secret is optional.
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

$model = file_get_contents($root . '/application/models/Attendance_model.php');
$screen = file_get_contents($root . '/application/controllers/admin/Liveqr.php');
$scan = file_get_contents($root . '/application/controllers/api/Attendance.php');
$example = file_get_contents($root . '/application/config/qr_config.php.example');

check(preg_match('/const LIVE_QR_TTL = 15;/', $model) === 1, 'one fixed life: 15 seconds, in the model the screen and the scan share');
check(substr_count($model, 'INTERVAL 15 SECOND') >= 1 && strpos($model, 'INTERVAL 23') === false, 'a new QR record expires after 15 seconds');
check(strpos($model, '>= self::LIVE_QR_TTL') !== false, 'the scan refuses a QR from its 15th second on');
foreach (['screen' => $screen, 'scan' => $scan, 'model' => $model] as $name => $code) {
    check(strpos($code, 'qr_ttl_seconds') === false && strpos($code, 'qr_allowed_drift_seconds') === false, "the {$name} reads no life or drift setting");
}
check(strpos($example, "\$config['qr_ttl_seconds']") === false, 'the example config does not offer the old setting');

// No hidden dependency on a develop-only database or an extra config file.
check(strpos($model . $screen . $scan, 'qr_develop_only') === false && strpos($model, 'db_absen_qr_develop') === false,
    'nothing is limited to the develop databases');
$making = substr($model, strpos($model, 'public function live_qr('), strpos($model, 'public function live_qr_state') - strpos($model, 'public function live_qr('));
$check = strpos($making, '!$this->qr_schema_ready()');
check(strpos($model, 'function qr_schema_ready') !== false && strpos($scan, 'qr_schema_ready()') !== false
    && $check !== false && $check < strpos($making, 'qr_transaction(') && strpos($making, 'qr_error(503') !== false,
    'the scan and the making of a code check the schema first and answer 503 if it is not there');
check(strpos($making, '$this->qr_shown_now($location)') !== false && strpos($making, '$this->qr_shown_now($location)') < $check,
    'a code still on screen is read before any schema check or lock');
foreach (['screen' => $screen, 'scan' => $scan] as $name => $code) {
    check(preg_match("/config->load\('liveqr_qr_config', false, true\)/", str_replace('$this->load->', 'config->load(', $code)) === 1
        || strpos($code, "load->config('liveqr_qr_config', false, true)") !== false,
        "the {$name} treats liveqr_qr_config as optional");
    check(strpos($code, "item('qr_secret')") !== false, "the {$name} falls back to qr_secret");
}

echo $fail === 0 ? "OK: {$pass} assertions passed\n" : "FAILED: {$fail} of " . ($pass + $fail) . "\n";
exit($fail === 0 ? 0 : 1);
