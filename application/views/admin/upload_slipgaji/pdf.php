<?php
    
date_default_timezone_set('Asia/Jakarta');

use Dompdf\Dompdf;
use Dompdf\Options;


$nama = htmlspecialchars($slip->nama_asli ?? '');
$nip = htmlspecialchars($slip->nip ?? '');
$jabatan = htmlspecialchars($slip->jabatan ?? '');
$golongan = htmlspecialchars($slip->golongan ?? '-');

function rupiah($value)
{
    return number_format(
        (float) ($value ?? 0),
        0,
        ',',
        '.'
    );
}

$bulanIndo = [
    1  => 'Januari',
    2  => 'Februari',
    3  => 'Maret',
    4  => 'April',
    5  => 'Mei',
    6  => 'Juni',
    7  => 'Juli',
    8  => 'Agustus',
    9  => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
];

$tglPerhitungan = !empty($slip->tgl_perhitungan)
    ? strtotime($slip->tgl_perhitungan)
    : time();

$bulanNama = $bulanIndo[(int) date('n', $tglPerhitungan)];
$tahun = date('Y', $tglPerhitungan);

$filenamePeriode = date('mY_His', $tglPerhitungan);



function imageToBase64($path)
{
    if (!file_exists($path)) {
        return '';
    }

    $type = pathinfo($path, PATHINFO_EXTENSION);
    $data = file_get_contents($path);

    return 'data:image/' . $type . ';base64,' . base64_encode($data);
}

$logoPath = FCPATH . 'assets/image/logo_slip.png';
$wmPath   = FCPATH . 'assets/image/logo_slip_a.png';

$logo = imageToBase64($logoPath);
$watermark = imageToBase64($wmPath);
?>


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

.watermark {
    position: fixed;
    top: 35%;
    left: 50%;
    width: 300px;
    margin-left: -150px;
    opacity: 0.2;
    z-index: -1000;
}

.watermark img {
    width: 120%;
    height: auto;
}
.tblterima td{
    border:0px;
}
.tblpotong td{
    border:0px;
}
</style>

<table class="header">
    <tr>
        <td align="center">
            <?php if ($logo): ?>
                <img src="<?= $logo ?>">
            <?php endif; ?>
        </td>
    </tr>
</table>

<div class="watermark">
    <img src="<?= $watermark ?>">
</div>
<table class="document">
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
if (is_file(__DIR__ . '/../../../config/slip_titles.php')) {
    include __DIR__ . '/../../../config/slip_titles.php';
}
$slipTitle = isset($config['slip_titles']['blu']) ? $config['slip_titles']['blu'] : 'BLU';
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
<td><?= htmlspecialchars((string) ($slip->jabatan ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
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
<td style="text-align:center; border-top:1px solid #000;">Total (A)</td>
<td class="right" style="border-top:1px solid #000;"><?= number_format(($slip->bruto+$slip->insentif),0,',','.') ?></td>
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
<td style="text-align:center;border-top:1px solid #000;">Total (B)</td>
<td class="right" style="border-top:1px solid #000;"><?= number_format($totalpotongan,0,',','.') ?></td>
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
header('Content-Disposition:inline; filename="SlipGaji'.$bulantahun.'.pdf"');
header('Content-Length: '.strlen($pdf));

while (ob_get_level()) {
    ob_end_clean();
}

echo $pdf;
$stmt->close();
$conn->close();
exit;
