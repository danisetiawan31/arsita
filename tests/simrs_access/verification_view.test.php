<?php
// PHP 5.3-compatible view fixture: no session, credentials or database access.
if (PHP_SAPI !== 'cli') { header('HTTP/1.1 403 Forbidden'); exit; }
error_reporting(E_ALL);
define('ARSITA_QR_ENTRY', true);
$verification_source = isset($argv[1]) ? $argv[1] : '//192.168.1.2/htdocs/nsimrs_dev';
function arsita_qr_config() { return array('manual_enabled' => true); }
$_SESSION = array('ARSITA_QR_PENDING' => array('csrf' => str_repeat('a', 64), 'expires_at' => time() + 600,
    'st_akses_simrs' => null, 'user' => array('NAMA_PEGAWAI' => 'dr. Dokter Pengujian, Sp.PD',
        'NAMA_MODUL' => 'Klinik', 'NAMA_UNIT' => 'Penyakit Dalam', 'NAMA_RUANG' => null)));
ob_start(); require $verification_source . '/shared/arsita_qr_view.php'; $html = ob_get_clean();
if (isset($argv[2]) && $argv[2] === 'html') {
    // Generate a real, dense QR from meaningless text for visual testing only.
    // Disable the legacy library's disk cache and logging.
    foreach (array('QR_CACHEABLE' => false, 'QR_CACHE_DIR' => '', 'QR_LOG_DIR' => false,
        'QR_FIND_BEST_MASK' => true, 'QR_FIND_FROM_RANDOM' => false, 'QR_DEFAULT_MASK' => 2,
        'QR_PNG_MAXIMUM_SIZE' => 1024) as $key => $value) if (!defined($key)) define($key, $value);
    foreach (array('qrconst.php', 'qrtools.php', 'qrspec.php', 'qrimage.php', 'qrinput.php',
        'qrbitstream.php', 'qrsplit.php', 'qrrscode.php', 'qrmask.php', 'qrencode.php') as $file) {
        require_once $verification_source . '/lib/phpqrcode/' . $file;
    }
    $matrix = QRcode::text(str_repeat('synthetic-Qr/0123456789abcdefghijklmnopqrstuvwxyz-', 28), false, QR_ECLEVEL_M);
    $html = str_replace('data-manual="0"', 'data-fixture-matrix="' . base64_encode(json_encode($matrix)) . '" data-manual="0"', $html);
    echo $html; return;
}
$checks = array(
    'doctype' => strpos($html, '<!doctype html>') !== false,
    'doctor_context' => strpos($html, 'dr. Dokter Pengujian, Sp.PD') !== false,
    'module_context' => strpos($html, 'Penyakit Dalam') !== false,
    'versioned_script' => strpos($html, 'shared/arsita_qr_view.js?v=') !== false,
    'versioned_style' => strpos($html, 'shared/arsita_qr_view.css?v=') !== false,
    'manual_check' => strpos($html, 'id="manual-check"') !== false,
    'manual_form' => strpos($html, 'id="manual-form"') !== false,
    'fontawesome' => strpos($html, 'font-awesome/6.5.0/css/all.min.css') !== false,
    'escaped_context' => arsita_qr_html('<script>"&') === '&lt;script&gt;&quot;&amp;'
);
echo json_encode(array('runtime' => PHP_VERSION, 'passed' => count(array_filter($checks)), 'total' => count($checks), 'checks' => $checks));
