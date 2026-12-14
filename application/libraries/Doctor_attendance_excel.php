<?php defined('BASEPATH') or exit('No direct script access allowed');

/** Workbook factory only: no queries, downloads, login changes, or filesystem writes. */
class Doctor_attendance_excel
{
    public function create($mode, array $report)
    {
        if (!in_array($mode, array('harian', 'bulanan'), true) || empty($report['ready']) ||
            !isset($report['rows'], $report['filters']) || !is_array($report['rows']) || !is_array($report['filters'])) {
            throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
        }
        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class, false)) {
            require_once APPPATH . 'third_party/PhpSpreadsheet/autoload.php';
        }
        require_once APPPATH . 'libraries/Spreadsheet_safe.php';
        $dates = self::dates($mode, $report['filters']);
        $rows = self::rows($report['rows'], $dates);
        $q = isset($report['filters']['q']) ? $report['filters']['q'] : '';
        if (!is_string($q) || preg_match('//u', $q) !== 1) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getProperties()->setCreator('ARSITA - RSUP Dr. Sitanala')->setLastModifiedBy('ARSITA')
            ->setTitle('Rekap Absensi Dokter ' . ($mode === 'harian' ? 'Harian' : 'Bulanan'))
            ->setSubject('Rekap absensi dokter berdasarkan akses SIMRS')
            ->setDescription('Jam masuk dari login SIMRS pertama, jam pulang dari logout terakhir. Waktu dalam WIB.');
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        if ($mode === 'harian') {
            $sheet = $book->getActiveSheet()->setTitle('Absensi Dokter Harian');
            $this->time_sheet($sheet, $rows, $dates, $q, false, $report);
        } else {
            $sheet = $book->getActiveSheet()->setTitle('Absensi Dokter Bulanan');
            $this->monthly_sheet($sheet, $rows, $dates, $q, $report);
            $hours = $book->createSheet()->setTitle('Jam Masuk & Pulang');
            $this->time_sheet($hours, $rows, $dates, $q, true, $report);
        }
        $book->setActiveSheetIndex(0);
        return $book;
    }

    private function time_sheet($sheet, array $rows, array $dates, $q, $monthly, array $report)
    {
        $headers = array('No.', 'Nama Dokter', 'Tanggal', 'Kehadiran', 'Jam Masuk (WIB)', 'Jam Pulang (WIB)', 'Jumlah Login', 'Status Sesi', 'Metode & Penggunaan Bantuan Login');
        $this->heading($sheet, $monthly ? 'RINCIAN JAM MASUK & PULANG DOKTER' : 'REKAP ABSENSI DOKTER HARIAN', 'I', $dates, $q, $report);
        foreach ($headers as $index => $header) self::text($sheet, self::column($index) . '7', $header);
        $line = 8; $number = 1;
        foreach ($rows as $doctor) {
            $visible_dates = $monthly || count($dates) > 1 ? array_keys($doctor['days']) : $dates;
            if (!$monthly && !$visible_dates) $visible_dates = array(null);
            foreach ($visible_dates as $date) {
                $day = isset($doctor['days'][$date]) ? $doctor['days'][$date] : null;
                self::number($sheet, 'A' . $line, $number++);
                self::text($sheet, 'B' . $line, $doctor['nama_dokter']);
                self::text($sheet, 'C' . $line, $date === null ? $dates[0] . ' s.d. ' . $dates[count($dates) - 1] : $date);
                self::text($sheet, 'D' . $line, $day ? 'Hadir' : 'Tidak ada akses SIMRS');
                self::text($sheet, 'E' . $line, $day ? $day['first_login_at'] : '-');
                self::text($sheet, 'F' . $line, $day && $day['departure_at'] !== null ? $day['departure_at'] :
                    ($day ? ($day['active'] ? 'Belum logout' : 'Logout belum tercatat') : '-'));
                self::number($sheet, 'G' . $line, $day ? $day['session_count'] : 0);
                self::text($sheet, 'H' . $line, $day ? self::day_label($day) : 'Tidak ada akses SIMRS');
                $period = substr($date === null ? $dates[0] : $date, 0, 7);
                $usage = isset($doctor['tolerance_by_month'][$period]) ? $doctor['tolerance_by_month'][$period] : $doctor['tolerance'];
                self::text($sheet, 'I' . $line, ($day ? self::method_label($day) . '. ' : '') . self::tolerance_label($usage));
                if ($day) $this->day_style($sheet, 'D' . $line, $day);
                $line++;
            }
        }
        $this->finish($sheet, 'I', $line - 1, array(7, 34, 14, 23, 24, 25, 15, 30, 38));
        $this->note($sheet, $line + 1, 'I', 'Jam Masuk = login SIMRS pertama pada tanggal tersebut. Jam Pulang = logout terakhir yang tercatat; tanggal tetap ditampilkan bila melewati tengah malam.');
        $this->note($sheet, $line + 2, 'I', 'Belum logout = masih ada sesi aktif. Logout belum tercatat = sesi login terakhir belum mempunyai waktu logout yang valid. Data kosong berarti tidak ada akses SIMRS.');
        $this->note($sheet, $line + 3, 'I', 'QR hijau. Bantuan tanpa QR pada tanggal yang sama: hari ke-1–7 kuning (toleransi), mulai hari ke-8 merah (pelanggaran). Login tetap diizinkan. Hitungan per tanggal berbeda dalam bulan yang sama.');
        if ($monthly) $this->note($sheet, $line + 4, 'I', 'Lembar ini menampilkan tanggal yang memiliki login SIMRS. Satu dokter tetap dihitung hadir satu kali per tanggal, meskipun login berulang.');
        if ($line === 8) $this->note($sheet, 8, 'I', 'Tidak ada data pada periode dan filter yang dipilih.');
        $sheet->getPageSetup()->setPrintArea('A1:I' . ($line + ($monthly ? 4 : 3)));
    }

    private function monthly_sheet($sheet, array $rows, array $dates, $q, array $report)
    {
        $total_column = self::column(count($dates) + 2);
        $qr_column = self::column(count($dates) + 3);
        $within_column = self::column(count($dates) + 4);
        $violation_column = self::column(count($dates) + 5);
        $tolerance_column = self::column(count($dates) + 6);
        $this->heading($sheet, 'REKAP ABSENSI DOKTER BULANAN', $tolerance_column, $dates, $q, $report);
        self::text($sheet, 'A7', 'No.');
        self::text($sheet, 'B7', 'Nama Dokter');
        foreach ($dates as $index => $date) self::number($sheet, self::column($index + 2) . '7', (int) substr($date, 8, 2));
        self::text($sheet, $total_column . '7', 'Total Hari Hadir');
        self::text($sheet, $qr_column . '7', 'Hari QR');
        self::text($sheet, $within_column . '7', 'Hari Toleransi');
        self::text($sheet, $violation_column . '7', 'Hari Pelanggaran');
        self::text($sheet, $tolerance_column . '7', 'Penggunaan Bantuan Login');
        $line = 8; $number = 1;
        foreach ($rows as $doctor) {
            self::number($sheet, 'A' . $line, $number++);
            self::text($sheet, 'B' . $line, $doctor['nama_dokter']);
            $total = 0; $counts = array('qr' => 0, 'manual_within' => 0, 'manual_over' => 0);
            foreach ($dates as $index => $date) {
                $day = isset($doctor['days'][$date]) ? $doctor['days'][$date] : null;
                $cell = self::column($index + 2) . $line;
                self::text($sheet, $cell, $day ? '✓' . ($day['attendance_method_status'] === 'password' ? ' P' :
                    ($day['attendance_method_status'] === 'unknown' ? ' ?' : '')) : '-');
                if ($day) {
                    $total++;
                    if (isset($counts[$day['attendance_method_status']])) $counts[$day['attendance_method_status']]++;
                    $this->day_style($sheet, $cell, $day);
                    $sheet->getComment($cell)->getText()->createTextRun(self::method_label($day) . '. ' . self::day_label($day));
                }
            }
            self::number($sheet, $total_column . $line, $total);
            self::number($sheet, $qr_column . $line, $counts['qr']);
            self::number($sheet, $within_column . $line, $counts['manual_within']);
            self::number($sheet, $violation_column . $line, $counts['manual_over']);
            self::text($sheet, $tolerance_column . $line, self::tolerance_label($doctor['tolerance']));
            $line++;
        }
        $widths = array_merge(array(7, 35), array_fill(0, count($dates), 8), array(15, 13, 15, 17, 42));
        $this->finish($sheet, $tolerance_column, $line - 1, $widths);
        $sheet->getStyle('C7:' . $tolerance_column . max(7, $line - 1))->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $this->note($sheet, $line + 1, $tolerance_column, '✓ hijau = terdapat scan QR. ✓ kuning = bantuan hari ke-1–7 (toleransi). ✓ merah = bantuan mulai hari ke-8 (pelanggaran). P = login biasa; ? = metode belum dapat dipastikan. - = tidak ada akses SIMRS, bukan otomatis tidak hadir.');
        $this->note($sheet, $line + 2, $tolerance_column, 'Total Hari Hadir menghitung satu hari per tanggal, meskipun login berulang. Lihat lembar Jam Masuk & Pulang untuk jam, jumlah login, dan status logout.');
        $this->note($sheet, $line + 3, $tolerance_column, 'Jika ada QR pada tanggal yang sama, tanggal itu hijau dan tidak memakai toleransi. Toleransi dihitung per tanggal berbeda dalam satu bulan; mulai hari ke-8 tetap boleh login dan dicatat sebagai hari pelanggaran.');
        if ($line === 8) $this->note($sheet, 8, $tolerance_column, 'Tidak ada data pada periode dan filter yang dipilih.');
        $sheet->getPageSetup()->setPrintArea('A1:' . $tolerance_column . ($line + 3));
    }

    private function heading($sheet, $title, $last, array $dates, $q, array $report)
    {
        $months = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
        $date = $dates[0];
        $period = count($dates) === 1 ? (int) substr($date, 8, 2) . ' ' : '';
        $period .= $months[(int) substr($date, 5, 2)] . ' ' . substr($date, 0, 4);
        if (isset($report['filters']['date_from'], $report['filters']['date_to']) &&
            $report['filters']['date_from'] !== $report['filters']['date_to']) {
            $period = $report['filters']['date_from'] . ' s.d. ' . $report['filters']['date_to'];
        }
        $values = array($title, 'Periode: ' . $period, 'Nama dokter: ' . ($q === '' ? 'Semua dokter' : $q),
            'Sumber: riwayat login dan logout SIMRS. Seluruh waktu dalam WIB (UTC+7).',
            'Satu dokter dihitung hadir satu kali per tanggal login SIMRS. Jam masuk dari login pertama dan jam pulang dari logout terakhir.',
            'Jumlah dokter dalam laporan: ' . count($report['rows']));
        if (isset($report['roster_available']) && !$report['roster_available']) $values[5] .= '. Daftar berdasarkan dokter yang tercatat mengakses SIMRS pada periode ini.';
        foreach ($values as $index => $value) {
            $row = $index + 1;
            $sheet->mergeCells('A' . $row . ':' . $last . $row);
            self::text($sheet, 'A' . $row, $value);
            $sheet->getStyle('A' . $row)->getAlignment()->setWrapText(true);
            $sheet->getRowDimension($row)->setRowHeight($row === 1 ? 30 : ($row === 5 || $row === 6 ? 30 : 22));
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(18)->getColor()->setRGB('713B1D');
        $sheet->getStyle('A2:A6')->getFont()->setSize(10)->getColor()->setRGB('684B39');
    }

    private function finish($sheet, $last, $last_data, array $widths)
    {
        $end = max(7, $last_data);
        $sheet->getStyle('A7:' . $last . '7')->applyFromArray(array(
            'font' => array('bold' => true, 'color' => array('rgb' => 'FFFFFF')),
            'fill' => array('fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => array('rgb' => '86431E')),
            'alignment' => array('vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, 'wrapText' => true)
        ));
        $sheet->getRowDimension(7)->setRowHeight(32);
        $sheet->getStyle('A7:' . $last . $end)->applyFromArray(array(
            'borders' => array('allBorders' => array('borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => array('rgb' => 'E3D5C9'))),
            'alignment' => array('vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, 'wrapText' => true)
        ));
        foreach ($widths as $index => $width) $sheet->getColumnDimension(self::column($index))->setWidth($width);
        for ($row = 8; $row <= $last_data; $row++) $sheet->getRowDimension($row)->setRowHeight(32);
        $sheet->freezePane('C8');
        $sheet->setAutoFilter('A7:' . $last . $end);
        $sheet->setSelectedCell('A1');
        $sheet->getSheetView()->setZoomScale(90);
        $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(7, 7);
        $sheet->getPageMargins()->setTop(0.4)->setRight(0.25)->setBottom(0.4)->setLeft(0.25);
        $sheet->getHeaderFooter()->setOddFooter('&LARSITA - Rekap Absensi Dokter&RHalaman &P dari &N');
    }

    private function note($sheet, $row, $last, $value)
    {
        $sheet->mergeCells('A' . $row . ':' . $last . $row);
        self::text($sheet, 'A' . $row, $value);
        $sheet->getStyle('A' . $row)->getFont()->setSize(10)->getColor()->setRGB('684B39');
        $sheet->getStyle('A' . $row)->getAlignment()->setWrapText(true);
        $sheet->getRowDimension($row)->setRowHeight(30);
    }

    private static function rows(array $rows, array $dates)
    {
        $allowed = array_fill_keys($dates, true); $result = array();
        foreach ($rows as $doctor) {
            if (!is_array($doctor) || !isset($doctor['nama_dokter'], $doctor['days']) || !is_string($doctor['nama_dokter']) ||
                preg_match('//u', $doctor['nama_dokter']) !== 1 || !is_array($doctor['days'])) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
            $days = array();
            foreach ($doctor['days'] as $date => $day) {
                if (!isset($allowed[$date]) || !is_array($day) || !isset($day['first_login_at'], $day['session_count']) ||
                    !self::datetime($day['first_login_at']) || substr($day['first_login_at'], 0, 10) !== $date) {
                    throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
                }
                $count = self::count_value($day['session_count']);
                if ($count < 1) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
                $departure = isset($day['departure_at']) ? $day['departure_at'] : null;
                if ($departure !== null && (!self::datetime($departure) || $departure < $day['first_login_at'])) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
                $active = !empty($day['has_active_session']) || (isset($day['attendance_status']) && $day['attendance_status'] === 'active');
                $missing = !empty($day['latest_session_missing']);
                // Earlier missing logout is diagnostic; only current activity or latest missing logout suppresses final departure.
                $method = isset($day['attendance_method_status']) ? $day['attendance_method_status'] : 'unknown';
                if (!in_array($method, array('qr', 'manual_within', 'manual_over', 'password', 'unknown'), true)) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
                $ordinal = isset($day['assistance_day_number']) ? self::count_value($day['assistance_day_number']) : null;
                if (($method === 'manual_within' && ($ordinal === null || $ordinal < 1 || $ordinal > 7)) ||
                    ($method === 'manual_over' && ($ordinal === null || $ordinal < 8 || $ordinal > 31))) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
                $days[$date] = array('first_login_at' => $day['first_login_at'], 'departure_at' => $active || $missing ? null : $departure,
                    'session_count' => $count, 'active' => $active,
                    'tolerance_used' => in_array($method, array('manual_within', 'manual_over'), true), 'attendance_method_status' => $method,
                    'assistance_day_number' => $ordinal);
            }
            ksort($days, SORT_STRING);
            $by_month = array();
            if (isset($doctor['tolerance_by_month'])) {
                if (!is_array($doctor['tolerance_by_month'])) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
                foreach ($doctor['tolerance_by_month'] as $period => $value) {
                    if (!is_string($period) || !preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $period)) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
                    $by_month[$period] = self::tolerance($value);
                }
            }
            $result[] = array('nama_dokter' => $doctor['nama_dokter'], 'days' => $days,
                'tolerance_by_month' => $by_month,
                'tolerance' => self::tolerance(isset($doctor['tolerance']) ? $doctor['tolerance'] : null));
        }
        return $result;
    }

    private static function dates($mode, array $filters)
    {
        $key = $mode === 'harian' ? 'date' : 'month';
        if (!isset($filters[$key]) || !is_string($filters[$key])) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
        $value = $filters[$key];
        if (!preg_match($mode === 'harian' ? '/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D' : '/^[1-9][0-9]{3}-[0-9]{2}$/D', $value)) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
        $day = DateTime::createFromFormat('!Y-m-d', $mode === 'harian' ? $value : $value . '-01', new DateTimeZone('Asia/Jakarta'));
        if (!$day || $day->format($mode === 'harian' ? 'Y-m-d' : 'Y-m') !== $value) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
        if ($mode === 'harian') {
            $from = isset($filters['date_from']) ? $filters['date_from'] : $value;
            $to = isset($filters['date_to']) ? $filters['date_to'] : $from;
            foreach (array($from, $to) as $date) if (!is_string($date) || !self::datetime($date . ' 00:00:00')) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
            $day = new DateTime($from, new DateTimeZone('Asia/Jakarta'));
            $end = new DateTime($to, new DateTimeZone('Asia/Jakarta'));
            if ($day > $end || (int) $day->diff($end)->format('%a') > 91) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
            $dates = array();
            do { $dates[] = $day->format('Y-m-d'); $day->modify('+1 day'); } while ($day <= $end);
            return $dates;
        }
        $dates = array(); $month = $day->format('Y-m');
        do { $dates[] = $day->format('Y-m-d'); $day->modify('+1 day'); } while ($day->format('Y-m') === $month);
        return $dates;
    }

    private static function day_label(array $day)
    {
        return $day['active'] ? 'Belum logout' : ($day['departure_at'] === null ? 'Logout belum tercatat' : 'Jam pulang tercatat');
    }

    private static function tolerance($value)
    {
        if (!is_array($value) || empty($value['available'])) return null;
        if (!isset($value['used_days'], $value['limit_days'], $value['usage_percent']) ||
            self::count_value($value['used_days']) > 31 || self::count_value($value['limit_days']) !== 7 ||
            self::count_value($value['usage_percent']) > 100) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
        return array('used_days' => self::count_value($value['used_days']), 'limit_days' => 7,
            'usage_percent' => self::count_value($value['usage_percent']));
    }

    private static function tolerance_label($value)
    {
        return $value === null ? 'Penggunaan bantuan belum dapat dimuat' :
            $value['used_days'] . ' hari bantuan; ' . max(0, $value['used_days'] - 7) . ' hari pelanggaran';
    }

    private static function method_label(array $day)
    {
        $labels = array('qr' => 'Scan QR', 'manual_within' => 'Toleransi', 'manual_over' => 'Pelanggaran',
            'password' => 'Login biasa', 'unknown' => 'Metode belum dapat dipastikan');
        return $labels[$day['attendance_method_status']] . ($day['assistance_day_number'] === null ? '' :
            ' (hari bantuan ke-' . $day['assistance_day_number'] . ')');
    }

    private function day_style($sheet, $cell, array $day)
    {
        $colors = array('qr' => array('E5F5EC', '187541'), 'manual_within' => array('FFF3CD', '856404'),
            'manual_over' => array('FCE4E4', 'B42318'), 'password' => array('EDF0F3', '475467'), 'unknown' => array('EDF0F3', '475467'));
        $palette = $colors[$day['attendance_method_status']];
        $sheet->getStyle($cell)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($palette[0]);
        $sheet->getStyle($cell)->getFont()->getColor()->setRGB($palette[1]);
    }

    private static function datetime($value)
    {
        if (!is_string($value)) return false;
        $date = DateTime::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('Asia/Jakarta'));
        return $date && $date->format('Y-m-d H:i:s') === $value;
    }

    private static function count_value($value)
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]+$/D', (string) $value) ||
            strlen((string) $value) > 10 || (float) $value > 2147483647) throw new InvalidArgumentException('EXCEL_INVALID_REPORT');
        return (int) $value;
    }

    private static function text($sheet, $cell, $value)
    {
        Spreadsheet_safe::text($sheet, $cell, $value);
    }

    private static function number($sheet, $cell, $value)
    {
        $sheet->setCellValueExplicit($cell, self::count_value($value), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
    }

    private static function column($index)
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex((int) $index + 1);
    }
}
