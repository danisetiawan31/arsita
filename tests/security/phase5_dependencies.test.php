<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Standalone offline tests for Phase 5 dependency upgrades.

define('BASEPATH', __DIR__);
define('FCPATH', dirname(__DIR__, 2) . '/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');

$p5_assertions = 0;
function p5_check($condition, $message)
{
    global $p5_assertions;
    $p5_assertions++;
    if (!$condition) {
        throw new Exception('FAIL: ' . $message);
    }
}

// ---------------------------------------------------------------------------
// 5a: dompdf 3.1.6
// ---------------------------------------------------------------------------
$dompdfVersion = trim((string) @file_get_contents(APPPATH . 'third_party/dompdf/VERSION'));
p5_check(version_compare($dompdfVersion, '3.1.6', '>='), '5a: dompdf upgraded to >= 3.1.6 (found ' . $dompdfVersion . ')');

require_once APPPATH . 'third_party/dompdf/autoload.inc.php';
$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', false);
$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml('<html><body><p>' . htmlspecialchars('<b>test</b>', ENT_QUOTES, 'UTF-8') . '</p></body></html>', 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$pdfBytes = $dompdf->output();
p5_check(is_string($pdfBytes) && strpos($pdfBytes, '%PDF-') === 0, '5a: dompdf 3.1.6 renders PDF bytes with isRemoteEnabled=false');

// ---------------------------------------------------------------------------
// 5b: PhpSpreadsheet 1.30.9 replacing legacy PHPExcel
// ---------------------------------------------------------------------------
require_once APPPATH . 'third_party/PhpSpreadsheet/autoload.php';
$psInstalled = json_decode((string) file_get_contents(APPPATH . 'third_party/PhpSpreadsheet/vendor/composer/installed.json'), true);
$psPkgs = isset($psInstalled['packages']) && is_array($psInstalled['packages']) ? $psInstalled['packages'] : (is_array($psInstalled) ? $psInstalled : []);
$psVer = '';
foreach ($psPkgs as $pkg) {
    if (($pkg['name'] ?? '') === 'phpoffice/phpspreadsheet') {
        $psVer = (string) ($pkg['version'] ?? '');
        break;
    }
}
p5_check(version_compare(ltrim($psVer, 'v'), '1.30.9', '>='), '5b: PhpSpreadsheet >= 1.30.9 vendored (found ' . $psVer . ')');

$spread = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$spread->getActiveSheet()->setCellValueExplicit('A1', '=1+1', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
$tmpXlsx = tempnam(sys_get_temp_dir(), 'p5_xlsx_');
$wXlsx = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spread, 'Xlsx');
$wXlsx->save($tmpXlsx);
$rXlsx = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($tmpXlsx);
p5_check($rXlsx->getActiveSheet()->getCell('A1')->getValue() === '=1+1'
    && $rXlsx->getActiveSheet()->getCell('A1')->getDataType() === \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING,
    '5b: PhpSpreadsheet roundtrips XLSX with string cell type intact');
@unlink($tmpXlsx);

foreach ([
    'application/libraries/Excel.php',
    'application/libraries/Doctor_attendance_excel.php',
    'application/controllers/admin/Cuti.php',
    'application/controllers/admin/Rekap.php',
    'application/controllers/admin/Rekap_absensi_dokter.php',
    'application/controllers/admin/Rekap_bulanan.php',
    'application/controllers/admin/Upload_slipgaji.php',
    'application/controllers/admin/Upload_slipgaji_pns.php',
    'application/controllers/admin/Upload_slipgaji_thl.php',
] as $rel) {
    $src = file_get_contents(FCPATH . $rel);
    p5_check(strpos($src, 'third_party/PHPExcel') === false && strpos($src, 'PHPExcel_IOFactory') === false,
        "5b: {$rel} migrated away from legacy PHPExcel");
}

// ---------------------------------------------------------------------------
// 5c: Vendored frontend assets, SRI integrity, and local holiday dataset
// ---------------------------------------------------------------------------
foreach ([
    'assets/vendor/sweetalert2/sweetalert2.all.min.js',
    'assets/vendor/jquery/jquery-3.7.1.min.js',
    'assets/vendor/datatables/dataTables.min.js',
    'assets/vendor/datatables/dataTables.bootstrap5.min.js',
    'assets/vendor/datatables/dataTables.bootstrap5.min.css',
    'assets/vendor/datatables/id.json',
    'assets/vendor/bootstrap/bootstrap.min.css',
    'assets/vendor/bootstrap/bootstrap.bundle.min.js',
    'assets/vendor/select2/select2.min.css',
    'assets/vendor/select2/select2.min.js',
    'assets/vendor/qrcode/qrcode.min.js',
] as $asset) {
    p5_check(is_file(FCPATH . $asset) && filesize(FCPATH . $asset) > 500, "5c: vendored asset {$asset} present");
}

$holidaysJson = json_decode((string) file_get_contents(FCPATH . 'client_web/data/holidays-id.json'), true);
p5_check(is_array($holidaysJson) && !empty($holidaysJson['holidays']) && count($holidaysJson['holidays']) >= 40,
    '5c: local Indonesian holiday dataset is valid JSON');

$frontendTargets = array_merge(
    ['client_web/index.html', 'client_web/scan.html', 'client_web/scan_simrs.html'],
    array_map(function ($p) { return str_replace(FCPATH, '', $p); }, glob(FCPATH . 'application/views/admin/*.php')),
    array_map(function ($p) { return str_replace(FCPATH, '', $p); }, glob(FCPATH . 'application/views/admin/*/*.php')),
    array_map(function ($p) { return str_replace(FCPATH, '', $p); }, glob(FCPATH . 'application/views/admin/*/*/*.php'))
);
foreach ($frontendTargets as $rel) {
    if (strpos($rel, '/backup/') !== false || strpos($rel, 'Copy') !== false || strpos($rel, '_ori') !== false) {
        continue;
    }
    $content = (string) file_get_contents(FCPATH . $rel);
    p5_check(strpos($content, 'sweetalert2@11') === false, "5c: {$rel} has no unpinned sweetalert2@11 CDN tag");
    p5_check(strpos($content, 'jquery-3.6.0') === false, "5c: {$rel} has no legacy jquery-3.6.0");
    p5_check(strpos($content, 'datatables.net/1.13.6') === false, "5c: {$rel} has no vulnerable datatables 1.13.6 CDN");
    p5_check(strpos($content, 'app.opica.id') === false && strpos($content, 'api.kemendesa.link') === false,
        "5c: {$rel} has no external holiday API URL");
    p5_check(strpos($content, 'api.qrserver.com') === false, "5c: {$rel} has no api.qrserver.com reference");
}

echo "OK: {$p5_assertions} Phase 5 assertions passed.\n";
