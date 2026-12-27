<?php
date_default_timezone_set('Asia/Jakarta');
define('BASEPATH', true);
define('ENVIRONMENT', getenv('CI_ENV') ?: 'production');
if (ENVIRONMENT !== 'development') {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
}

if (is_file(__DIR__ . '/../../../application/config/constants.php')) {
    require_once __DIR__ . '/../../../application/config/constants.php';
}
if (!defined('SLIP_SECRET_KEY') && getenv('SLIP_SECRET_KEY')) {
    define('SLIP_SECRET_KEY', getenv('SLIP_SECRET_KEY'));
}
require_once __DIR__ . '/../../../application/libraries/Slip_signature.php';

$periodeRaw = trim((string) ($_GET['periode'] ?? ''));
$nip        = trim((string) ($_GET['nip'] ?? ''));
$exp        = $_GET['exp'] ?? '';
$sig        = $_GET['sig'] ?? '';

if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodeRaw)
    || $nip === ''
    || !Slip_signature::verify('thl', $nip, $periodeRaw, $exp, $sig)) {
    @error_log(sprintf('[ARSITA slip] rejected type=thl periode=%s ip=%s', preg_replace('/[^0-9-]/', '', $periodeRaw), $_SERVER['REMOTE_ADDR'] ?? '-'));
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Akses ditolak');
}
@error_log(sprintf('[ARSITA slip] download type=thl nip=%s periode=%s ip=%s', preg_replace('/[^A-Za-z0-9._-]/', '', $nip), $periodeRaw, $_SERVER['REMOTE_ADDR'] ?? '-'));

require_once __DIR__ . '/../../../application/third_party/dompdf/autoload.inc.php';

use Dompdf\Dompdf;
use Dompdf\Options;

require_once __DIR__ . '/../../../application/config/database.php';

$db = $db['siap'];

$conn = new mysqli(
    $db['hostname'],
    $db['username'],
    $db['password'],
    $db['database']
);

if ($conn->connect_error) {
    http_response_code(500);
    exit('Koneksi database gagal');
}

$periode = explode('-', $periodeRaw);
$tahun = (int)$periode[0];
$bulan = (int)$periode[1];

$stmt = $conn->prepare("
    SELECT *,b.nama_asli,a.jabatan as jabat
    FROM payroll_thl a
    INNER JOIN karyawan b ON b.nip=a.nip
    WHERE MONTH(a.tgl_perhitungan)=?
      AND YEAR(a.tgl_perhitungan)=?
      AND a.nip=?
    LIMIT 1
");
if (!$stmt) {
    http_response_code(500);
    exit('Gagal menyiapkan query');
}
$stmt->bind_param("iis", $bulan, $tahun, $nip);
$stmt->execute();

$slip = $stmt->get_result()->fetch_object();

if(!$slip){
    http_response_code(404);
    exit("Slip tidak ditemukan");
}

ob_start();
?>

<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
body{
    font-family: DejaVu Sans, sans-serif;
    font-size:12px;
}

.header{
    width:100%;
    margin-bottom:20px;
}

.header table{
    width:100%;
}

.logo{
    width:80px;
}

.title{
    text-align:center;
    font-size:22px;
    font-weight:bold;
    margin-top:20px;
}

.subtitle{
    text-align:center;
    font-size:18px;
    font-weight:bold;
    margin-bottom:20px;
}

.info{
    width:100%;
    margin-bottom:15px;
}

.info td{
    padding:3px;
}

.tbl{
    width:100%;
    border-collapse:collapse;
}

.tbl th,
.tbl td{
    border:1px solid #000;
    padding:5px;
}

.tbl th{
    background:#eee;
}

.right{
    text-align:right;
}

.center{
    text-align:center;
}

.total{
    font-weight:bold;
}
.watermark{
    position: fixed;
    top: 180px;
    left: 90px;
    width: 420px;
    opacity: 0.05;
    z-index: -1000;
}

.watermark img{
    width:100%;
}
.tblterima td{
    border:0px;
}
.tblpotong td{
    border:0px;
}
</style>
</head>

<body>
<?php

$wmPath = __DIR__ . '/../../../assets/image/logo_slip_a.png';
$watermark = '';

if (file_exists($wmPath)) {
    $type = pathinfo($wmPath, PATHINFO_EXTENSION);
    $data = file_get_contents($wmPath);
    $watermark = 'data:image/'.$type.';base64,'.base64_encode($data);
}
?>

<div class="watermark">
    <img src="<?= $watermark ?>">
</div>
<table class="header">
<tr>

<td style=" width:100%; text-align:center" colspan="2">
    <?php 
    
    $path = __DIR__ . '/../../../assets/image/logo_slip.png';
$logo = '';

if (file_exists($path)) {
    $type = pathinfo($path, PATHINFO_EXTENSION);
    $data = file_get_contents($path);
    $logo = 'data:image/'.$type.';base64,'.base64_encode($data);
}
?>

<img src="<?= $logo ?>" style=" width:100%;">
</td>

</tr>
</table>

<?php
// Title word by slip type, from application/config/slip_titles.php.
$config = array();
if (is_file(__DIR__ . '/../../../application/config/slip_titles.php')) {
    include __DIR__ . '/../../../application/config/slip_titles.php';
}
$slipTitle = isset($config['slip_titles']['thl']) ? $config['slip_titles']['thl'] : 'THL';
?>
<div class="title">
PERINCIAN PENGHASILAN PEGAWAI <?= htmlspecialchars((string) $slipTitle, ENT_QUOTES, 'UTF-8') ?>
</div>
<?php
$bulanIndo = [
    1 => 'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember'
];

$bulan = $bulanIndo[(int)date('n', strtotime($slip->tgl_perhitungan))];
$tahun = date('Y', strtotime($slip->tgl_perhitungan));
$bulantahun=date('mY', strtotime($slip->tgl_perhitungan));
$bulantahun=$bulantahun.date('_His');
?>
<div class="subtitle">
PERIODE :
<?= strtoupper($bulan . ' ' . $tahun) ?>
</div>

<table class="info">
<tr>
<td width="120">Nama</td>
<td width="10">:</td>
<td><?= htmlspecialchars((string) ($slip->nama_asli ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
</tr>

<tr>
<td>Jabatan</td>
<td>:</td>
<td><?= htmlspecialchars((string) ($slip->jabat ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
</tr>
</table>

<table class="tbl">

<tr>

<th width="50%">A. PENGHASILAN</th>

<th width="50%">B. POTONGAN</th>

</tr>

<tr>

<td>

<table width="100%" class="tblterima">

<tr>
<td>1. Gaji Pokok</td>
<td class="right"><?= number_format($slip->gapok_p3k,0,',','.') ?></td>
</tr>

<tr>
<td>2. Uang Makan</td>
<td class="right"><?= number_format($slip->uang_makan,0,',','.') ?></td>
</tr>

<tr>
<td>3. Tj. BPJS Kesehatan</td>
<td class="right"><?= number_format($slip->tunjangan_bpjs_kesehatan,0,',','.') ?></td>
</tr>

<tr>
<td>4. Tj. BPJSTK</td>
<td class="right"><?= number_format($slip->tunjangan_bpjs_tk,0,',','.') ?></td>
</tr>

<tr>
<td>5. Tj. Beras</td>
<td class="right"><?= number_format($slip->tunjangan_beras,0,',','.') ?></td>
</tr>
<tr>
<td>6. Insentif</td>
<td class="right"><?= number_format($slip->insentif,0,',','.') ?></td>
</tr>
<tr class="total">
<td style="text-align:center">Total (A)</td>
<td class="right"><?= number_format(($slip->bruto+$slip->insentif),0,',','.') ?></td>
</tr>
</table>

</td>

<td>

<table width="100%" class="tblpotong">

<tr>
<td>1. BPJS Kesehatan</td>
<td class="right"><?= number_format($slip->pembayaran_bpjs_tk,0,',','.') ?></td>
</tr>
<tr>
<td>2. BPJS TK</td>
<td class="right"><?= number_format($slip->pembayaran_bpjs_kesehatan,0,',','.') ?></td>
</tr>
<tr>
<td>3. Pajak Gaji</td>
<td class="right"><?= number_format($slip->pajak,0,',','.') ?></td>
</tr>
<tr>
<td>4. DPLK</td>
<td class="right"><?= number_format($slip->dplk_bri,0,',','.') ?></td>
</tr>
<tr>
<td>5. Sewa Lahan</td>
<td class="right"><?= number_format($slip->sewa_lahan_asset,0,',','.') ?></td>
</tr>
<tr>
<td>6. Pajak Insentif</td>
<td class="right"><?= number_format($slip->pajak_insertif,0,',','.') ?></td>
</tr>
<?php 
    $totalpotongan=$slip->pembayaran_bpjs_kesehatan+$slip->pembayaran_bpjs_tk+$slip->pajak+$slip->dplk_bri+$slip->sewa_lahan_asset+$slip->pajak_insertif;
    ?>
<tr class="total">
<td style="text-align:center">Total (B)</td>
<td class="right"><?= number_format($totalpotongan,0,',','.') ?></td>
</tr>

</table>

</td>

</tr>

<tr>

<td colspan="2" class="total">
<?php
    $takehomepay=($slip->bruto+$slip->insentif)-$totalpotongan;
?>
PENERIMAAN BERSIH (Total (A) - Total (B)) : 
<span style="float:right">
<?= number_format($takehomepay,0,',','.') ?>
</span>

</td>

</tr>

</table>

</body>
</html>

<?php
$html = ob_get_clean();

$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);

$dompdf->loadHtml($html, 'UTF-8');

$dompdf->setPaper('A4','portrait');

$dompdf->render();

$pdf = $dompdf->output();

header('Content-Type: application/pdf');
// Ubah "inline" menjadi "attachment" agar WebIntoApp memicu Download Manager bawaan HP
header('Content-Disposition: attachment; filename="SlipGaji_'.$bulantahun.'.pdf"');
header('Content-Length: '.strlen($pdf));

while (ob_get_level()) {
    ob_end_clean();
}

echo $pdf;
$stmt->close();
$conn->close();
exit;
