<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Isolated workbook fixtures. No application bootstrap, database, or real employee data.
define('BASEPATH', __DIR__);
define('APPPATH', __DIR__ . '/../../application/');
require APPPATH . 'libraries/Doctor_attendance_excel.php';

$excel_assertions = 0;
function excel_check($ok, $label) {
    global $excel_assertions;
    $excel_assertions++;
    if (!$ok) throw new Exception('FAIL: ' . $label);
}
function excel_invalid($mode, $report, $label) {
    try { (new Doctor_attendance_excel())->create($mode, $report); }
    catch (InvalidArgumentException $error) { excel_check($error->getMessage() === 'EXCEL_INVALID_REPORT', $label); return; }
    excel_check(false, $label);
}
function excel_day($date, $start, $end, $count, $extra = array()) {
    return array_merge(array('date' => $date, 'first_login_at' => $date . ' ' . $start,
        'last_logout_at' => $end, 'departure_at' => $end, 'session_count' => $count, 'attendance_status' => 'present',
        'has_active_session' => false, 'has_unrecorded_logout' => false, 'latest_session_missing' => false,
        'attendance_method_status' => 'qr', 'assistance_day_number' => null), $extra);
}
function excel_report($mode) {
    $days = array(
        '2026-10-24' => excel_day('2026-10-24', '23:00:00', '2026-10-25 01:00:00', 1),
        '2026-10-25' => excel_day('2026-10-25', '07:15:00', '2026-10-25 16:05:00', 5, array('has_unrecorded_logout' => true)),
        '2026-10-26' => excel_day('2026-10-26', '07:00:00', null, 2, array('attendance_status' => 'active', 'has_active_session' => true))
    );
    if ($mode === 'harian') $days = array('2026-10-25' => $days['2026-10-25']);
    return array('ready' => true, 'mode' => $mode, 'roster_available' => true,
        'filters' => array(($mode === 'harian' ? 'date' : 'month') => $mode === 'harian' ? '2026-10-25' : '2026-10',
            'q' => '=HYPERLINK("https://example.invalid","SDM")'),
        'rows' => array(
            array('pegawai_id_simrs' => '11', 'nama_dokter' => '=HYPERLINK("https://example.invalid","Dokter")', 'days' => $days),
            array('pegawai_id_simrs' => '12', 'nama_dokter' => '+SUM(1,2)', 'days' => array('2026-10-25' =>
                excel_day('2026-10-25', '08:00:00', null, 1, array('attendance_status' => 'unrecorded', 'latest_session_missing' => true)))),
            array('pegawai_id_simrs' => '13', 'nama_dokter' => '000123', 'days' => array())
        ));
}

$factory = new Doctor_attendance_excel();
ob_start();
$daily = $factory->create('harian', excel_report('harian'));
$output = ob_get_clean();
excel_check($output === '' && $daily instanceof PHPExcel, 'factory returns workbook without emitting download or HTML');
excel_check($daily->getSheetCount() === 1 && $daily->getSheet(0)->getTitle() === 'Absensi Dokter Harian', 'daily export is a separately named workbook sheet');
$sheet = $daily->getSheet(0);
excel_check($sheet->getCell('A1')->getValue() === 'REKAP ABSENSI DOKTER HARIAN' && strpos($sheet->getCell('A2')->getValue(), '25 Oktober 2026') !== false,
    'daily workbook title and SDM period are in Indonesian');
excel_check(strpos($sheet->getCell('A4')->getValue(), 'WIB (UTC+7)') !== false && strpos($sheet->getCell('A5')->getValue(), 'login pertama') !== false,
    'source timezone and attendance convention accompany export');
excel_check($sheet->getCell('B8')->getValue() === '=HYPERLINK("https://example.invalid","Dokter")' && $sheet->getCell('B8')->getDataType() === PHPExcel_Cell_DataType::TYPE_STRING,
    'doctor name beginning equals is literal text, never executable formula');
excel_check($sheet->getCell('B9')->getDataType() === PHPExcel_Cell_DataType::TYPE_STRING && $sheet->getCell('B10')->getValue() === '000123' &&
    $sheet->getCell('B10')->getDataType() === PHPExcel_Cell_DataType::TYPE_STRING, 'plus-sign name and leading-zero name remain text');
excel_check($sheet->getCell('A3')->getDataType() === PHPExcel_Cell_DataType::TYPE_STRING && strpos($sheet->getCell('A3')->getValue(), '=HYPERLINK') !== false,
    'name filter is also exported as literal text');
excel_check($sheet->getCell('D8')->getValue() === 'Hadir' && $sheet->getCell('E8')->getValue() === '2026-10-25 07:15:00' &&
    $sheet->getCell('F8')->getValue() === '2026-10-25 16:05:00' && (int) $sheet->getCell('G8')->getValue() === 5, 'repeated logins preserve first-login last-logout hours and true session count');
excel_check($sheet->getCell('G8')->getDataType() === PHPExcel_Cell_DataType::TYPE_NUMERIC && $sheet->getCell('A8')->getDataType() === PHPExcel_Cell_DataType::TYPE_NUMERIC,
    'only sanitized row numbers and counts are numeric');
excel_check($sheet->getCell('F8')->getValue() !== 'Logout belum tercatat', 'earlier missing logout does not hide final recorded departure');
excel_check($sheet->getCell('F9')->getValue() === 'Logout belum tercatat' && $sheet->getCell('D9')->getValue() === 'Hadir', 'missing latest logout stays present without fictional jam pulang');
excel_check($sheet->getCell('D10')->getValue() === 'Tidak ada akses SIMRS' && $sheet->getCell('E10')->getValue() === '-' &&
    $sheet->getCell('F10')->getValue() === '-' && (int) $sheet->getCell('G10')->getValue() === 0, 'no access is descriptive rather than an invented absence or timestamp');
excel_check($sheet->getFreezePane() === 'C8' && $sheet->getAutoFilter()->getRange() === 'A7:I10', 'daily headers and doctor columns freeze and real data including tolerance have a filter');
excel_check($sheet->getPageSetup()->getOrientation() === PHPExcel_Worksheet_PageSetup::ORIENTATION_LANDSCAPE &&
    $sheet->getPageSetup()->getPaperSize() === PHPExcel_Worksheet_PageSetup::PAPERSIZE_A4, 'print setup is landscape A4');

$monthly = $factory->create('bulanan', excel_report('bulanan'));
excel_check($monthly->getSheetCount() === 2 && $monthly->getSheet(0)->getTitle() === 'Absensi Dokter Bulanan' &&
    $monthly->getSheet(1)->getTitle() === 'Jam Masuk & Pulang', 'monthly export contains calendar recap and actual daily hours');
$sheet = $monthly->getSheet(0); $hours = $monthly->getSheet(1);
excel_check((int) $sheet->getCell('C7')->getValue() === 1 && (int) $sheet->getCell('AG7')->getValue() === 31 && $sheet->getCell('AH7')->getValue() === 'Total Hari Hadir', 'October has exactly 31 date columns and attendance total');
excel_check($sheet->getCell('Z8')->getValue() === '✓' && $sheet->getCell('AA8')->getValue() === '✓' && $sheet->getCell('AB8')->getValue() === '✓' &&
    $sheet->getCell('AA9')->getValue() === '✓', 'QR presence uses the same check regardless of logout completeness');
excel_check((int) $sheet->getCell('AH8')->getValue() === 3 && (int) $sheet->getCell('AH9')->getValue() === 1 && (int) $sheet->getCell('AH10')->getValue() === 0,
    'checks count once per attendance date, never once per login');
excel_check($sheet->getCell('C8')->getValue() === '-' && $sheet->getCell('AA10')->getValue() === '-', 'no-access and future calendar dates do not fabricate attendance');
excel_check(strpos($sheet->getCell('A12')->getValue(), '✓ hijau') !== false &&
    strpos($sheet->getCell('A12')->getValue(), 'bukan otomatis tidak hadir') !== false, 'plain SDM legend explains all calendar markers');
excel_check($sheet->getAutoFilter()->getRange() === 'A7:AL10' && $sheet->getPageSetup()->getPrintArea() === 'A1:AL14', 'monthly filter and print range cover calendar, policy counts, usage and legend');
excel_check((int) $sheet->getCell('AI8')->getValue() === 3 && (int) $sheet->getCell('AJ8')->getValue() === 0
    && (int) $sheet->getCell('AK8')->getValue() === 0, 'monthly QR, tolerance and violation counts do not infer violations from missing logout');
excel_check($hours->getCell('C8')->getValue() === '2026-10-24' && $hours->getCell('E8')->getValue() === '2026-10-24 23:00:00' &&
    $hours->getCell('F8')->getValue() === '2026-10-25 01:00:00', 'overnight session is anchored to login date with actual next-day departure');
excel_check($hours->getCell('C9')->getValue() === '2026-10-25' && (int) $hours->getCell('G9')->getValue() === 5 &&
    $hours->getCell('F10')->getValue() === 'Belum logout', 'monthly hours show first/last and session counts while active sessions stay unfinished');
excel_check($hours->getCell('B11')->getValue() === '+SUM(1,2)' && $hours->getCell('F11')->getValue() === 'Logout belum tercatat' &&
    $hours->getAutoFilter()->getRange() === 'A7:I11', 'secondary sheet includes only actual present doctor/date pairs plus tolerance');

$leap = excel_report('bulanan'); $leap['filters']['month'] = '2024-02'; $leap['rows'] = array();
$leap_book = $factory->create('bulanan', $leap); $leap_sheet = $leap_book->getSheet(0);
excel_check((int) $leap_sheet->getCell('AE7')->getValue() === 29 && $leap_sheet->getCell('AF7')->getValue() === 'Total Hari Hadir', 'leap February has 29 date columns');
excel_check($leap_sheet->getAutoFilter()->getRange() === 'A7:AJ7' && strpos($leap_sheet->getCell('A8')->getValue(), 'Tidak ada data') !== false,
    'successful empty export remains a readable valid workbook');
$june = excel_report('bulanan'); $june['filters']['month'] = '2026-06'; $june['rows'] = array();
excel_check($factory->create('bulanan', $june)->getSheet(0)->getCell('AG7')->getValue() === 'Total Hari Hadir', '30-day month has matching total column');
$fallback = excel_report('harian'); $fallback['roster_available'] = false;
excel_check(strpos($factory->create('harian', $fallback)->getSheet(0)->getCell('A6')->getValue(), 'tercatat mengakses SIMRS') !== false,
    'roster fallback is disclosed in downloaded report');

// Every source string, including spreadsheet command prefixes, remains a text cell.
foreach (array('=1+1', '+SUM(1,2)', '-2+3', '@SUM(1,2)', "\t=SUM(1,2)", "\r=SUM(1,2)") as $name) {
    $input = excel_report('harian'); $input['rows'][0]['nama_dokter'] = $name;
    $cell = $factory->create('harian', $input)->getSheet(0)->getCell('B8');
    excel_check($cell->getValue() === str_replace("\r", "\n", $name) && $cell->getDataType() === PHPExcel_Cell_DataType::TYPE_STRING, 'spreadsheet formula prefix is inert');
}
$bad = excel_report('harian'); $bad['ready'] = false; excel_invalid('harian', $bad, 'failed data cannot be exported as empty success');
excel_invalid('unknown', excel_report('harian'), 'unsupported mode rejected');
$bad = excel_report('harian'); $bad['filters']['date'] = '2026-02-29'; excel_invalid('harian', $bad, 'invalid daily period rejected');
$bad = excel_report('bulanan'); $bad['filters']['month'] = '2026-13'; excel_invalid('bulanan', $bad, 'invalid monthly period rejected');
$bad = excel_report('harian'); $bad['filters']['q'] = array('not text'); excel_invalid('harian', $bad, 'non-string filter rejected');
$bad = excel_report('harian'); $bad['rows'][0]['nama_dokter'] = "\xFF"; excel_invalid('harian', $bad, 'invalid UTF8 doctor name rejected');
foreach (array('=SUM(1,2)', '-1', '2147483648', 2.5, array(1), 0) as $number) {
    $bad = excel_report('harian'); $bad['rows'][0]['days']['2026-10-25']['session_count'] = $number;
    excel_invalid('harian', $bad, 'invalid or executable session count rejected');
}
$bad = excel_report('harian'); $bad['rows'][0]['days']['2026-10-25']['first_login_at'] = '2026-10-24 07:15:00';
excel_invalid('harian', $bad, 'login must belong to attendance date');
$bad = excel_report('harian'); $bad['rows'][0]['days']['2026-10-25']['departure_at'] = '2026-10-25 01:00:00';
excel_invalid('harian', $bad, 'departure before first login rejected');
$bad = excel_report('harian'); $bad['rows'][0]['days']['2026-10-25']['departure_at'] = '2026-10-25 29:00:00';
excel_invalid('harian', $bad, 'invalid departure timestamp rejected');
$bad = excel_report('harian'); $bad['rows'][0]['days']['2026-10-25']['has_active_session'] = true;
excel_check($factory->create('harian', $bad)->getSheet(0)->getCell('F8')->getValue() === 'Belum logout', 'active flag cannot export stale departure as final');
$bad = excel_report('harian'); $bad['rows'][0]['days']['2026-10-25']['latest_session_missing'] = true;
excel_check($factory->create('harian', $bad)->getSheet(0)->getCell('F8')->getValue() === 'Logout belum tercatat', 'latest missing flag cannot export stale earlier departure');

// Policy color belongs to the login method/date ordinal, separately from logout.
$policy = excel_report('bulanan');
$policy['rows'][0]['days']['2026-10-25']['attendance_method_status'] = 'manual_within';
$policy['rows'][0]['days']['2026-10-25']['assistance_day_number'] = 7;
$policy['rows'][0]['days']['2026-10-26']['attendance_method_status'] = 'manual_over';
$policy['rows'][0]['days']['2026-10-26']['assistance_day_number'] = 8;
$policy['rows'][0]['tolerance'] = array('available' => true, 'used_days' => 8, 'limit_days' => 7, 'usage_percent' => 100);
$policy_book = $factory->create('bulanan', $policy); $policy_sheet = $policy_book->getSheet(0);
excel_check($policy_sheet->getStyle('Z8')->getFill()->getStartColor()->getRGB() === 'E5F5EC'
    && $policy_sheet->getStyle('AA8')->getFill()->getStartColor()->getRGB() === 'FFF3CD'
    && $policy_sheet->getStyle('AB8')->getFill()->getStartColor()->getRGB() === 'FCE4E4',
    'monthly QR, seventh tolerance and eighth violation have green/yellow/red fills');
excel_check((int) $policy_sheet->getCell('AI8')->getValue() === 1 && (int) $policy_sheet->getCell('AJ8')->getValue() === 1
    && (int) $policy_sheet->getCell('AK8')->getValue() === 1
    && $policy_sheet->getCell('AL8')->getValue() === '8 hari bantuan; 1 hari pelanggaran',
    'monthly counts and usage label count violation dates without a quota lock');
excel_check(strpos($policy_book->getSheet(1)->getCell('I9')->getValue(), 'Toleransi (hari bantuan ke-7)') !== false
    && strpos($policy_book->getSheet(1)->getCell('I10')->getValue(), 'Pelanggaran (hari bantuan ke-8)') !== false,
    'hours sheet explains the exact assistance ordinal while retaining actual session hours');
$bad = $policy; $bad['rows'][0]['days']['2026-10-25']['assistance_day_number'] = 8;
excel_invalid('bulanan', $bad, 'yellow cannot claim an eighth assistance date');
$ranged = excel_report('bulanan'); $ranged['mode'] = 'harian';
$ranged['filters'] = array('date' => '2026-10-24', 'date_from' => '2026-10-24', 'date_to' => '2026-10-26', 'q' => '');
$range_sheet = $factory->create('harian', $ranged)->getSheet(0);
excel_check(strpos($range_sheet->getCell('A2')->getValue(), '2026-10-24 s.d. 2026-10-26') !== false
    && $range_sheet->getCell('C8')->getValue() === '2026-10-24' && $range_sheet->getCell('C10')->getValue() === '2026-10-26'
    && $range_sheet->getCell('C12')->getValue() === '2026-10-24 s.d. 2026-10-26'
    && $range_sheet->getAutoFilter()->getRange() === 'A7:I12',
    'daily range exports all actual doctor/date rows and one empty-period placeholder per doctor with no sessions');
$bad = $ranged; $bad['filters']['date_to'] = '2026-10-23'; excel_invalid('harian', $bad, 'reversed export range rejected');
$bad = $ranged; $bad['filters']['date_to'] = array('2026-10-26'); excel_invalid('harian', $bad, 'non-string export range rejected');

// Exercise the installed writer and reader using a disposable OS-temp file only.
if (!class_exists('ZipArchive')) PHPExcel_Settings::setZipClass(PHPExcel_Settings::PCLZIP);
$temp = tempnam(sys_get_temp_dir(), 'doctor_attendance_xlsx_');
if ($temp === false) throw new Exception('Workbook roundtrip temporary file unavailable');
// Installed legacy PHPExcel emits these two known PHP 7.4 compatibility diagnostics.
// Keep them out of fixture output without hiding any other writer/reader failure.
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    $path = str_replace('\\', '/', $file);
    if ($severity === E_WARNING && substr($path, -strlen('/PHPExcel/Writer/Excel2007/Worksheet.php')) === '/PHPExcel/Writer/Excel2007/Worksheet.php' &&
        $line === 771 && strpos($message, 'count()') === 0) return true;
    if ($severity === E_NOTICE && substr($path, -strlen('/PHPExcel/Cell/DefaultValueBinder.php')) === '/PHPExcel/Cell/DefaultValueBinder.php' &&
        $line === 82 && strpos($message, 'Trying to access array offset') === 0) return true;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    $writer = PHPExcel_IOFactory::createWriter($monthly, 'Excel2007');
    $writer->setPreCalculateFormulas(false);
    $writer->save($temp);
    $bytes = file_get_contents($temp);
    excel_check(substr($bytes, 0, 2) === 'PK' && strlen($bytes) > 2000, 'export is real XLSX ZIP data rather than renamed HTML');
    $reader = PHPExcel_IOFactory::createReader('Excel2007');
    $roundtrip = $reader->load($temp);
    excel_check($roundtrip->getSheetCount() === 2 && $roundtrip->getSheet(0)->getCell('AH8')->getValue() == 3, 'actual XLSX roundtrip retains monthly attendance totals');
    excel_check($roundtrip->getSheet(0)->getCell('B8')->getDataType() === PHPExcel_Cell_DataType::TYPE_STRING &&
        $roundtrip->getSheet(0)->getCell('B8')->getValue() === '=HYPERLINK("https://example.invalid","Dokter")', 'actual XLSX roundtrip keeps formula-looking names inert');
    excel_check($roundtrip->getSheet(1)->getCell('F8')->getValue() === '2026-10-25 01:00:00' &&
        $roundtrip->getSheet(1)->getCell('F10')->getValue() === 'Belum logout', 'actual XLSX roundtrip retains overnight WIB timestamps and active status');
} finally { restore_error_handler(); unlink($temp); }
$source = file_get_contents(APPPATH . 'libraries/Doctor_attendance_excel.php');
excel_check(strpos($source, 'setCellValue(') === false && strpos($source, 'setCellValueExplicit(') !== false, 'factory never relies on automatic formula/type detection');
excel_check(!preg_match('/\b(header|file_put_contents|fopen|query|trans_begin)\s*\(/', $source), 'workbook factory has no output, filesystem, database, or login mutation');
echo 'PASS ' . $excel_assertions . " doctor attendance Excel assertions\n";
