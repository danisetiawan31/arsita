<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASEPATH', dirname(__DIR__, 2) . '/system/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');
define('FCPATH', dirname(__DIR__, 2) . '/');
define('ENVIRONMENT', 'testing');

$pass = 0;
$fail = 0;
function r2_assert($cond, $msg)
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$msg}\n");
    }
}

// =========================================================
// F10: masterminds/html5 upgraded to >= 2.13.0 (supports PHP 7.4) and Dompdf renders PDF cleanly
// =========================================================
$installedPhp = include APPPATH . 'third_party/dompdf/vendor/composer/installed.php';
$html5Ver = $installedPhp['versions']['masterminds/html5']['pretty_version'] ?? '0.0.0';
r2_assert(version_compare(ltrim($html5Ver, 'v'), '2.13.0', '>='), "F10: masterminds/html5 version is >= 2.13.0 (got {$html5Ver})");

$installedJson = json_decode(file_get_contents(APPPATH . 'third_party/dompdf/vendor/composer/installed.json'), true);
$pkgs = $installedJson['packages'] ?? $installedJson;
$jsonHtml5Ver = '0.0.0';
foreach ($pkgs as $pk) {
    if (($pk['name'] ?? '') === 'masterminds/html5') {
        $jsonHtml5Ver = (string) ($pk['version'] ?? '0.0.0');
    }
}
r2_assert(version_compare(ltrim($jsonHtml5Ver, 'v'), '2.13.0', '>='), "F10: installed.json masterminds/html5 is >= 2.13.0 (got {$jsonHtml5Ver})");

require_once APPPATH . 'third_party/dompdf/autoload.inc.php';
$dompdf = new \Dompdf\Dompdf();
$dompdf->loadHtml('<html><body><h1>Slip Gaji Uji</h1><p>NIP: 199001012020011001</p></body></html>');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$pdfBytes = $dompdf->output();
r2_assert(is_string($pdfBytes) && strncmp($pdfBytes, '%PDF-', 5) === 0 && strlen($pdfBytes) > 500, 'F10: Dompdf renders HTML slip to PDF cleanly with updated html5');

// =========================================================
// F13: stray files / unreachable URL helpers / PHPExcel removed & unused
// =========================================================
r2_assert(!file_exists(FCPATH . 'client_web/pdf.php'), 'F13: stray client_web/pdf.php deleted');
exec('git -C ' . escapeshellarg(FCPATH) . ' ls-files application/third_party/PHPExcel', $phpExcelTracked);
r2_assert(empty($phpExcelTracked) && !is_file(FCPATH . 'application/third_party/PHPExcel/Classes/PHPExcel.php'),
    'F13: tracked application/third_party/PHPExcel files removed');

$attSrc = file_get_contents(APPPATH . 'controllers/api/Attendance.php');
r2_assert(strpos($attSrc, 'function today_summary') === false && strpos($attSrc, 'auth_user_id') === false,
    'F13: broken unused Attendance::today_summary() removed');

if (!function_exists('show_404')) {
    function show_404() { throw new RuntimeException('SHOW_404'); }
}
if (!class_exists('CI_Controller', false)) {
    class CI_Controller { public function __construct() {} }
}
require_once APPPATH . 'controllers/admin/Login.php';
$loginObj = (new ReflectionClass('Login'))->newInstanceWithoutConstructor();
r2_assert(method_exists($loginObj, '_remap'), 'F13: Login defines _remap() to block internal static helper routing');
if (method_exists($loginObj, '_remap')) {
    $threw404 = false;
    try {
        $loginObj->_remap('complete_mfa_session', []);
    } catch (RuntimeException $e) {
        $threw404 = ($e->getMessage() === 'SHOW_404');
    }
    r2_assert($threw404, 'F13: Login::complete_mfa_session is unreachable via URL (_remap triggers show_404)');
}

$constEx = file_get_contents(APPPATH . 'config/constants.php.example');
r2_assert(strpos($constEx, '32 random bytes') !== false, 'F13: constants.php.example documents SLIP_SECRET_KEY >= 32 random bytes');

echo "OK: {$pass} F10 & F13 assertions passed\n";
if ($fail > 0) {
    fwrite(STDERR, "FAILED: {$fail} F10 & F13 assertions\n");
    exit(1);
}
