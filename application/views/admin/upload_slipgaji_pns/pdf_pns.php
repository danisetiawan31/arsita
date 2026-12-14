<?php

date_default_timezone_set('Asia/Jakarta');

/*
|--------------------------------------------------------------------------
| DATA DARI CONTROLLER
|--------------------------------------------------------------------------
*/

use Dompdf\Dompdf;
use Dompdf\Options;

$nama = htmlspecialchars((string) ($slip->nama_asli ?? ''), ENT_QUOTES, 'UTF-8');
$nip = htmlspecialchars((string) ($slip->nip ?? ''), ENT_QUOTES, 'UTF-8');
$jabatan = htmlspecialchars((string) ($slip->jabatan ?? ''), ENT_QUOTES, 'UTF-8');
$golongan = htmlspecialchars((string) ($slip->golongan ?? '-'), ENT_QUOTES, 'UTF-8');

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

$tglPerhitungan = !empty($slip->bulan)
    ? (int)$slip->bulan
    : time();

$tglPerhitungana = !empty($slip->tgl_perhitungan)
    ? strtotime($slip->tgl_perhitungan)
    : time();

$bulanNamaa = $bulanIndo[(int) date('n', $tglPerhitungana)];
$bulanNama = $bulanIndo[(int)$slip->bulan];
$tahuna = date('Y', $tglPerhitungana);

$tahun = $slip->tahun;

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

$penghasilan = [

    [
        'nama'  => 'Gaji Pokok',
        'nilai' => (float) ($slip->gaji_pokok ?? 0)
    ],

    [
        'nama'  => 'Tunjangan Istri / Suami',
        'nilai' => (float) ($slip->tunjangan_istri_suami ?? 0)
    ],

    [
        'nama'  => 'Tunjangan Anak',
        'nilai' => (float) ($slip->tunjangan_anak ?? 0)
    ],

    [
        'nama'  => 'Tunjangan Umum',
        'nilai' => (float) ($slip->tunjangan_umum ?? 0)
    ],

    [
        'nama'  => 'Tunjangan Fungsional',
        'nilai' => (float) ($slip->tunjangan_fungsional ?? 0)
    ],

    [
        'nama'  => 'Tunjangan Kompetensi',
        'nilai' => (float) ($slip->tunjangan_kompetensi ?? 0)
    ],

    [
        'nama'  => 'Pembulatan',
        'nilai' => (float) ($slip->pembulatan ?? 0)
    ],

    [
        'nama'  => 'Tunjangan Beras',
        'nilai' => (float) ($slip->tunjangan_beras ?? 0)
    ],

    [
        'nama'  => 'Tunj. Pajak Penghasilan',
        'nilai' => (float) ($slip->tunj_pajak_penghasilan ?? 0)
    ],

    [
        'nama'  => 'Uang Makan',
        'nilai' => (float) ($slip->uang_makan ?? 0)
    ],

    [
        'nama'  => 'Remunerasi',
        'nilai' => (float) ($slip->remunerasi ?? 0)
    ],

    [
        'nama'  => 'Sewa Lahan',
        'nilai' => (float) ($slip->sewa_lahan ?? 0)
    ]
];

$totalPenghasilan = 0;

foreach ($penghasilan as $item) {
    $totalPenghasilan += $item['nilai'];
}


/*
|--------------------------------------------------------------------------
| POTONGAN
|--------------------------------------------------------------------------
*/

$potongan = [

    [
        'nama'  => 'Iuran I.W.P. 10 %',
        'nilai' => (float) ($slip->iuran ?? 0)
    ],

    [
        'nama'  => 'Pajak Penghasilan',
        'nilai' => (float) ($slip->p_peng ?? 0)
    ],

    [
        'nama'  => 'Sewa Rumah Dinas',
        'nilai' => (float) ($slip->srd ?? 0)
    ],

    [
        'nama'  => 'BPJS',
        'nilai' => (float) ($slip->bpjs ?? 0)
    ],

    [
        'nama'  => 'BPJS Keluarga Lain',
        'nilai' => (float) ($slip->bpjs_kel ?? 0)
    ],

    [
        'nama'  => 'Pajak Uang Makan',
        'nilai' => (float) ($slip->p_umakan ?? 0)
    ],

    [
        'nama'  => 'Pajak Remunerasi',
        'nilai' => (float) ($slip->pajak_remunerasi ?? 0)
    ],

    [
        'nama'  => 'Sewa Lahan',
        'nilai' => (float) ($slip->sewa_lahan ?? 0)
    ]
];

$totalPotongan = 0;

foreach ($potongan as $item) {
    $totalPotongan += $item['nilai'];
}

$takeHomePay = $totalPenghasilan - $totalPotongan;

?>


<table class="header">
    <tr>
        <td align="center">
            <?php if ($logo): ?>
                <img src="<?= $logo ?>">
            <?php endif; ?>
        </td>
    </tr>
</table>

<?php 
 
// if ($watermark): 
?>
<div class="watermark">
    <img src="<?= $watermark ?>">
</div>
<?php 
// endif; 

?>

<div class="docdata">
<table class="document">

    <tr>
        <td class="label">Nomor</td>
        <td class="colon">:</td>
        <td>
            KU. 05.01 /D.XXIV/...../<?= $tahun ?>
        </td>
    </tr>

    <tr>
        <td class="label">Perihal</td>
        <td class="colon">:</td>
        <td>
            Perincian penghasilan
        </td>
    </tr>

    <tr>
        <td></td>
        <td></td>
        <td>
            a.n <strong><?= $nama ?></strong>
        </td>
    </tr>

</table>


<div class="intro">

    Yang bertanda tangan dibawah ini Ass. Man. SDM dan Bendahara
    Gaji/PPABP pada Rumah Sakit Sitanala, menerangkan bahwa :

</div>


<table class="identity">
    <tr>
        <td colspan="3" style="text-align:center;">
            <table style="width:80%; margin-left:50px;margin-right:50px">
                <tr>
                    <td class="name">Nama</td>
                    <td class="colon">:</td>
                    <td style="font-weight:bold"><?= $nama ?></td>
                </tr>

                <tr>
                    <td class="name">N.I.P.</td>
                    <td class="colon">:</td>
                    <td style="font-weight:bold"><?= $nip ?></td>
                </tr>

                <tr>
                    <td class="name">Golongan</td>
                    <td class="colon">:</td>
                    <td style="font-weight:bold"><?= $golongan ?></td>
                </tr>

                <tr>
                    <td class="name">Jabatan</td>
                    <td class="colon">:</td>
                    <td style="font-weight:bold"><?= $jabatan ?></td>
                </tr>
            </table>
        </td>
    </tr>

</table>


<div class="intro">

    Nama tersebut adalah benar pegawai Rumah Sakit Sitanala,
    dengan memperoleh penghasilan pada bulan
    <strong><?= $bulanNama ?></strong>
    tahun
    <strong><?= $tahun ?></strong>
    sbb:

</div>



<?php
$penghasilan = [
    [
        'nama'  => 'Gaji Pokok',
        'nilai' => (float) ($slip->gaji_pokok ?? 0)
    ],
    [
        'nama'  => 'Tunjangan Istri / Suami',
        'nilai' => (float) ($slip->tunjangan_istri_suami ?? 0)
    ],
    [
        'nama'  => 'Tunjangan anak',
        'nilai' => (float) ($slip->tunjangan_anak ?? 0)
    ],
    [
        'nama'  => 'Tunjangan Umum',
        'nilai' => (float) ($slip->tunjangan_umum ?? 0)
    ],
    [
        'nama'  => 'Tunjangan Fungsional',
        'nilai' => (float) ($slip->tunjangan_fungsional ?? 0)
    ],
    [
        'nama'  => 'Tunjangan Kompetensi',
        'nilai' => (float) ($slip->tunjangan_kompetensi ?? 0)
    ],
    [
        'nama'  => 'Pembulatan',
        'nilai' => (float) ($slip->pembulatan ?? 0)
    ],
    [
        'nama'  => 'Tunjangan Beras',
        'nilai' => (float) ($slip->tunjangan_beras ?? 0)
    ],
    [
        'nama'  => 'Tunj. Pajak Penghasilan',
        'nilai' => (float) ($slip->tunj_pajak_penghasilan ?? 0)
    ],
    [
        'nama'  => 'Uang Makan',
        'nilai' => (float) ($slip->uang_makan ?? 0)
    ],
    [
        'nama'  => 'Remunerasi',
        'nilai' => (float) ($slip->remunerasi ?? 0)
    ]
];



$totalPenghasilan = 0;

foreach ($penghasilan as $item) {
    $totalPenghasilan += $item['nilai'];
}

$potongan = [
    [
        'nama'  => 'Iuran I.W.P. 10 %',
        'nilai' => (float) ($slip->iuran ?? 0)
    ],
    [
        'nama'  => 'Pajak Penghasilan',
        'nilai' => (float) ($slip->p_peng ?? 0)
    ],
    [
        'nama'  => 'Sewa Rumah Dinas',
        'nilai' => (float) ($slip->srd ?? 0)
    ],
    [
        'nama'  => 'BPJS',
        'nilai' => (float) ($slip->bpjs ?? 0)
    ],
    [
        'nama'  => 'BPJS Keluarga Lain',
        'nilai' => (float) ($slip->bpjs_kel ?? 0)
    ],
    [
        'nama'  => 'Pajak Uang Makan',
        'nilai' => (float) ($slip->p_umakan ?? 0)
    ],
    [
        'nama'  => 'Potongan Remunerasi',
        'nilai' => (float) ($slip->pajak_remunerasi ?? 0)
    ],
    [
        'nama'  => 'Sewa Lahan',
        'nilai' => (float) ($slip->sewa_lahan ?? 0)
    ]
];

$totalPotongan = 0;

foreach ($potongan as $item) {
    $totalPotongan += $item['nilai'];
}

$takeHomePay = $totalPenghasilan - $totalPotongan;

?>

<style>
    @page {
        margin: 25px 40px 30px 40px;
    }

    * {
        box-sizing: border-box;
    }

    body {
        font-family: "DejaVu Sans", sans-serif;
        font-size: 10.5px;
        color: #111;
        line-height: 1.35;
        margin: 0;
        padding: 0;
    }

    table {
        border-collapse: collapse;
        border-spacing: 0;
    }

    /* =========================
       HEADER
       ========================= */

    .header {
        width: 100%;
        margin-bottom: 14px;
    }

    .header td {
        padding: 0;
        text-align: center;
    }

    .header img {
        width: 100%;
        max-height: 120px;
    }

    /* =========================
       AREA DOKUMEN
       ========================= */

    .docdata {
        width: 92%;
        margin: 0 auto;
    }

    .document {
        width: 100%;
        margin: 0;
    }

    .document td {
        vertical-align: top;
        padding: 1px 0;
    }

    .document .label {
        width: 62px;
        font-weight: normal;
    }

    .document .colon {
        width: 12px;
        text-align: center;
    }

    /* =========================
       PARAGRAF
       ========================= */

    .intro {
        margin-top: 9px;
        margin-bottom: 9px;
        text-align: justify;
        line-height: 1.4;
    }

    /* =========================
       IDENTITAS PEGAWAI
       ========================= */

    .identity {
        width: 100%;
        margin: 4px 0 10px 0;
    }

    .identity td {
        padding: 1.5px 0;
        vertical-align: top;
    }

    .identity .name {
        width: 105px;
    }

    .identity .colon {
        width: 12px;
        text-align: center;
    }

    /* =========================
       TABEL PENGHASILAN
       ========================= */

       .salary {
    width: 100%;
    margin: 1px 0 0 0;
    border-collapse: collapse;
}

.salary td {
    padding: 0.5px 0 !important;
    vertical-align: middle;
    line-height: 1.05;
}

.salary .item {
    width: 52%;
    padding-left: 15px !important;
}

.salary .rp {
    width: 11%;
    white-space: nowrap;
}

.salary .amount {
    width: 27%;
    text-align: right;
    white-space: nowrap;
}

.salary .comma {
    width: 10%;
    padding-left: 4px !important;
    white-space: nowrap;
}

    /* =========================
       JUDUL POTONGAN
       ========================= */

    .section-title {
        font-weight: bold;
        padding-top: 7px !important;
        padding-bottom: 3px !important;
    }

    /* =========================
       TOTAL
       ========================= */

    .total {
        background: #f2f2f2;
    }

    .total td {
        padding-top: 4px !important;
        padding-bottom: 4px !important;
        font-weight: bold;
        border-top: 1px solid #555;
        border-bottom: 1px solid #555;
    }

    .total-label {
        text-align: right;
        padding-right: 12px !important;
    }

    .total-dots {
        text-align: right;
        white-space: nowrap;
    }

    /* =========================
       GAJI BERSIH
       ========================= */

    .net {
        width: 100%;
        margin: 7px 0 7px 0;
        border-collapse: collapse;
    }

    .net td {
        padding: 5px 0 !important;
        font-weight: bold;
        font-size: 11px;
        line-height: 1.1;
        vertical-align: middle;
        border-top: 2px solid #111;
        border-bottom: 2px solid #111;
    }

    .net .total-label {
        text-align: left;
        padding-left: 15px !important;
    }

    .net .amount {
        text-align: right;
        width: 27%;
        white-space: nowrap;
    }

    .net .rp {
        width: 11%;
        white-space: nowrap;
    }

    /* =========================
       PENUTUP
       ========================= */

    .closing {
        margin-top: 10px;
        margin-bottom: 5px;
        text-align: justify;
        line-height: 1.4;
    }

    /* =========================
       TANDA TANGAN
       ========================= */

    .signature {
        width: 100%;
        margin-top: 25px;
    }

    .signature td {
        vertical-align: top;
    }

    .signature-left {
        width: 50%;
        text-align: left;
    }

    .signature-right {
        width: 50%;
        text-align: center;
    }

    .signature-space {
        height: 55px;
    }

    .signature-name {
        font-weight: bold;
        text-decoration: underline;
    }

    /* =========================
       WATERMARK
       ========================= */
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

    .small {
        font-size: 9px;
    }
</style>
<div style="padding-left:20px;padding-right:20px;">
<table class="salary">
    <tr>
        <td colspan="4" class="section-title">
            Penghasilan :
        </td>
    </tr>
    <?php foreach ($penghasilan as $item): ?>

    <tr>

        <td class="item">
            <?= htmlspecialchars($item['nama']) ?>
        </td>

        <td class="rp">
            : Rp.
        </td>

        <td class="amount">
            <?= rupiah($item['nilai']) ?>
        </td>

        <td class="comma">
            ,-
        </td>

    </tr>

    <?php endforeach; ?>

    <tr class="total" style="background:rgb(240,240,240)">
        <td class="total-label" style="padding-right:18px; bordir-top:1px solid #000000!important">
            Jumlah
        </td>

        <td class="rp" style="bordir-top:1px solid #000000!important">: Rp.</td>
        <td class="total-dots" style="bordir-top:1px solid #000000!important">
            <?= rupiah($totalPenghasilan) ?>
        </td>

        <td class="comma" style="bordir-top:1px solid #000000!important">
            ,-
        </td>

    </tr>


    <tr>
        <td colspan="4" class="section-title">
            Potongan :
        </td>
    </tr>


    <?php foreach ($potongan as $item): ?>

    <tr>

        <td class="item">
            <?= htmlspecialchars($item['nama']) ?>
        </td>

        <td class="rp">
            : Rp.
        </td>

        <td class="amount">
            <?= rupiah($item['nilai']) ?>
        </td>

        <td class="comma">
            ,-
        </td>

    </tr>

    <?php endforeach; ?>


    <tr class="total" style="background:rgb(240,240,240)">
        
        <td class="total-label" style="padding-right:18px; bordir-top:1px solid #000000!important">
            Jumlah
        </td>
        <td class="rp" style="bordir-top:1px solid #000000!important;">
            : Rp.
        </td>

        <td class="total-dots" style="bordir-top:1px solid #000000!important">
            <?= rupiah($totalPotongan) ?>
        </td>

        <td class="comma" style="bordir-top:1px solid #000000!important">
            ,-
        </td>

    </tr>

</table>


<table class="net">

    <tr class="net-row">
    <td></td>

    <td class="total-label">
        Gaji bersih
    </td>

    <td class="total-dots">
        <?= rupiah($takeHomePay) ?>
    </td>

    <td class="comma">
        ,-
    </td>
</tr>

</table>
    </div>

<div class="closing">

    Demikian perincian penghasilan ini dibuat dengan sebenarnya,
    untuk dapat dipergunakan seperlunya.

</div>


<table class="signature">

    <tr>
        <td class="signature-left">&nbsp;</td>
        <td class="signature-right">

            Tangerang,
            <?= date('j', $tglPerhitungana) ?>
            <?= $bulanNamaa ?>
            <?= $tahuna ?>

        </td>

    </tr>

    <tr>

        <td class="signature-left">
            Mengetahui,<br>
            Asisten Manajer SDM
        </td>

        <td class="signature-right">
            Bendahara Gaji / PPABP
        </td>

    </tr>

    <tr>

        <td class="signature-left">
            <div class="signature-space"></div>

            <div class="signature-name">
                ______________________________
            </div>
        </td>

        <td class="signature-right">
            <div class="signature-space"></div>

            <div class="signature-name">
                ______________________________
            </div>
        </td>

    </tr>

</table>
</div>
<?php

$html = ob_get_clean();


/* =========================================================
 * DOMPDF
 * ========================================================= */

$options = new Options();

$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);

$dompdf->loadHtml($html, 'UTF-8');

$dompdf->setPaper('A4', 'portrait');

$dompdf->render();

$pdf = $dompdf->output();


/* =========================================================
 * OUTPUT PDF
 * ========================================================= */

while (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: application/pdf');
header(
    // 'Content-Disposition: inline; filename="SlipGajipns_' .
    'Content-Disposition: attachment; filename="SlipGajipns_' .
    $filenamePeriode .
    '.pdf"'
);
header('Content-Length: ' . strlen($pdf));

echo $pdf;


/* =========================================================
 * CLOSE
 * ========================================================= */

$stmt->close();
$conn->close();

exit;
?>