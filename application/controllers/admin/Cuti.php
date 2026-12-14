<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Cuti extends CI_Controller
{
    protected $db_siap;

    public function __construct()
    {
        parent::__construct();

        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }

        $this->load->model('Cuti_model', 'cm');
        $this->db_siap = $this->load->database('siap', TRUE);
    }

    // Halaman utama pengajuan cuti
    public function index()
    {
        $this->load->view('admin/permohonan_cuti');
    }

    // Simpan pengajuan cuti
    public function store()
    {
        $pegawai   = $this->input->post('pegawai');
        $tipe      = $this->input->post('tipe');
        $tglMulai  = $this->input->post('tgl_mulai');
        $tglSelesai = $this->input->post('tgl_selesai');
        $alasan    = $this->input->post('alasan');

        if (!$pegawai || !$tipe || !$tglMulai || !$tglSelesai || !$alasan) {
            echo json_encode([
                'status' => false,
                'msg'    => 'Data tidak lengkap'
            ]);
            return;
        }

        // Cek duplikat cuti di tanggal yang sama
        $exists = $this->cm->check_duplicate($pegawai, $tglMulai, $tglSelesai);

        if ($exists) {
            echo json_encode([
                'status' => false,
                'msg'    => 'Pegawai sudah mengajukan cuti di tanggal ini.'
            ]);
            return;
        }

        $insert = $this->cm->insert([
            'karyawan_id' => $pegawai,
            'tipe_cuti'   => $tipe,
            'tgl_mulai'   => $tglMulai,
            'tgl_selesai' => $tglSelesai,
            'alasan'      => $alasan,
            'status'      => 'Menunggu',
            'created_at'  => date('Y-m-d H:i:s')
        ]);

        if (!$insert) {
            echo json_encode([
                'status' => false,
                'msg'    => 'Gagal menyimpan pengajuan cuti.'
            ]);
            return;
        }

        echo json_encode(['status' => true]);
    }

    // AJAX load tabel cuti
    public function search()
    {
        $page    = (int) ($this->input->get('page') ?? 1);
        $perPage = 10;
        $offset  = ($page - 1) * $perPage;

        $result = $this->cm->get_data(
            $this->input->get('tgl_awal'),
            $this->input->get('tgl_akhir'),
            $this->input->get('divisi'),
            $this->input->get('pegawai'),
            $this->input->get('status'),
            $this->input->get('tipe_cuti'),
            $perPage,
            $offset
        );

        $data['rows']        = $result['rows'];
        $data['total']       = $result['total'];
        $data['perPage']     = $perPage;
        $data['currentPage'] = $page;

        $this->load->view('admin/permohonan_cuti_table', $data);
    }

    // Update pengajuan cuti
    public function update()
    {
        $id             = $this->input->post('id');
        $tipe           = $this->input->post('tipe');
        $tglMulai       = $this->input->post('tgl_mulai');
        $tglSelesai     = $this->input->post('tgl_selesai');
        $alasan         = $this->input->post('alasan');
        $status         = $this->input->post('status');
        $alasanDitolak  = $this->input->post('alasan_ditolak');

        if (!$id || !$tipe || !$tglMulai || !$tglSelesai || !$alasan || !$status) {
            echo json_encode([
                'status' => false,
                'msg'    => 'Data tidak lengkap'
            ]);
            return;
        }

        if ($status === 'Ditolak' && !$alasanDitolak) {
            echo json_encode([
                'status' => false,
                'msg'    => 'Alasan penolakan wajib diisi'
            ]);
            return;
        }

        $updateData = [
            'tipe_cuti'        => $tipe,
            'tgl_mulai'        => $tglMulai,
            'tgl_selesai'      => $tglSelesai,
            'alasan'           => $alasan,
            'status'           => $status,
            'alasan_ditolak'   => $status === 'Ditolak' ? $alasanDitolak : null
        ];

        $update = $this->cm->update_by_id($id, $updateData);

        if (!$update) {
            echo json_encode([
                'status' => false,
                'msg'    => 'Gagal memperbarui data cuti.'
            ]);
            return;
        }

        echo json_encode(['status' => true]);
    }


    // ================= EXPORT EXCEL =================
    public function export_excel()
    {
        // Excel5 dipakai agar kompatibel dengan PHPExcel versi lama.
        error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
        ini_set('display_errors', '0');

        $this->load->library('excel');

        $tglAwal  = $this->input->get('tgl_awal');
        $tglAkhir = $this->input->get('tgl_akhir');
        $divisi   = $this->input->get('divisi');
        $pegawai  = $this->input->get('pegawai');
        $status   = $this->input->get('status');
        $tipeCuti = $this->input->get('tipe_cuti');

        // Filter sama persis dengan tabel Permohonan Cuti.
        // Limit besar hanya untuk export dan tidak mengubah pagination layar.
        $result = $this->cm->get_data(
            $tglAwal,
            $tglAkhir,
            $divisi,
            $pegawai,
            $status,
            $tipeCuti,
            1000000,
            0
        );

        $rows = isset($result['rows']) ? $result['rows'] : array();
        $totalPengajuan = count($rows);

        require_once APPPATH . 'libraries/Spreadsheet_safe.php';
        $objPHPExcel = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $objPHPExcel->getProperties()
            ->setCreator('Sistem Presensi')
            ->setTitle('Rekap Permohonan Cuti')
            ->setSubject('Rekap Permohonan Cuti')
            ->setDescription('Rekap permohonan cuti berdasarkan filter halaman.');

        $sheet = $objPHPExcel->setActiveSheetIndex(0);
        $sheet->setTitle('Permohonan Cuti');
        $sheet->setShowGridlines(false);

        // ================= JUDUL =================
        Spreadsheet_safe::text($sheet, 'A1', 'REKAP PERMOHONAN CUTI, IZIN, DAN SAKIT');
        $sheet->mergeCells('A1:J1');

        $periode = 'Tanggal Pengajuan: ';

        if ($tglAwal && $tglAkhir) {
            $periode .= date('d-m-Y', strtotime($tglAwal))
                . ' s/d '
                . date('d-m-Y', strtotime($tglAkhir));
        } elseif ($tglAwal) {
            $periode .= 'Mulai ' . date('d-m-Y', strtotime($tglAwal));
        } elseif ($tglAkhir) {
            $periode .= 'Sampai ' . date('d-m-Y', strtotime($tglAkhir));
        } else {
            $periode .= 'Semua Tanggal';
        }

        $filterText = array();

        if ($status) {
            $filterText[] = 'Status: ' . $status;
        }

        if ($tipeCuti) {
            $filterText[] = 'Tipe Cuti: ' . $tipeCuti;
        }

        Spreadsheet_safe::text($sheet, 'A2', $periode);
        $sheet->mergeCells('A2:H2');

        // Ringkasan total dibuat terpisah agar angka tidak terlihat kosong/terlepas.
        Spreadsheet_safe::text($sheet, 'I2', 'Total Pengajuan');
        Spreadsheet_safe::number($sheet, 'J2', $totalPengajuan);

        Spreadsheet_safe::text(
            $sheet,
            'A3',
            !empty($filterText)
                ? implode(' | ', $filterText)
                : 'Filter: Semua Status dan Tipe Cuti'
        );
        $sheet->mergeCells('A3:J3');

        // Baris 4 sebagai jarak antara informasi dan tabel.
        $sheet->getRowDimension(4)->setRowHeight(8);

        // ================= HEADER SESUAI TABEL =================
        $headers = array(
            'No',
            'Pegawai',
            'Divisi',
            'Tipe Cuti',
            'Tanggal Pengajuan',
            'Tanggal Mulai',
            'Tanggal Selesai',
            'Alasan',
            'Status',
            'Alasan Ditolak'
        );

        $column = 'A';

        foreach ($headers as $header) {
            Spreadsheet_safe::text($sheet, $column . '5', $header);
            $column++;
        }

        // ================= DATA =================
        $excelRow = 6;
        $no = 1;

        foreach ($rows as $row) {
            $nama = isset($row->nama) ? $row->nama : '-';
            $namaDivisi = isset($row->namadiv) ? $row->namadiv : '-';
            $tipe = isset($row->tipe_cuti) ? $row->tipe_cuti : '-';
            $alasanCuti = isset($row->alasan) ? $row->alasan : '-';
            $statusCuti = isset($row->status) ? $row->status : '-';
            $alasanDitolak = !empty($row->alasan_ditolak)
                ? $row->alasan_ditolak
                : '-';

            Spreadsheet_safe::number($sheet, 'A' . $excelRow, $no++);
            Spreadsheet_safe::text($sheet, 'B' . $excelRow, $nama);
            Spreadsheet_safe::text($sheet, 'C' . $excelRow, $namaDivisi);
            Spreadsheet_safe::text($sheet, 'D' . $excelRow, $tipe);
            Spreadsheet_safe::text(
                $sheet,
                'E' . $excelRow,
                !empty($row->created_at)
                    ? date('d-m-Y H:i', strtotime($row->created_at))
                    : '-'
            );
            Spreadsheet_safe::text(
                $sheet,
                'F' . $excelRow,
                !empty($row->tgl_mulai)
                    ? date('d-m-Y', strtotime($row->tgl_mulai))
                    : '-'
            );
            Spreadsheet_safe::text(
                $sheet,
                'G' . $excelRow,
                !empty($row->tgl_selesai)
                    ? date('d-m-Y', strtotime($row->tgl_selesai))
                    : '-'
            );
            Spreadsheet_safe::text($sheet, 'H' . $excelRow, $alasanCuti);
            Spreadsheet_safe::text($sheet, 'I' . $excelRow, $statusCuti);
            Spreadsheet_safe::text($sheet, 'J' . $excelRow, $alasanDitolak);

            // Tinggi baris menyesuaikan data panjang agar nomor 1-4 terlihat jelas.
            $panjangTeks = max(
                function_exists('mb_strlen') ? mb_strlen($nama, 'UTF-8') : strlen($nama),
                function_exists('mb_strlen') ? mb_strlen($namaDivisi, 'UTF-8') : strlen($namaDivisi),
                function_exists('mb_strlen') ? mb_strlen($alasanCuti, 'UTF-8') : strlen($alasanCuti),
                function_exists('mb_strlen') ? mb_strlen($alasanDitolak, 'UTF-8') : strlen($alasanDitolak)
            );

            $perkiraanBaris = max(1, (int) ceil($panjangTeks / 42));
            $tinggiBaris = min(78, max(28, $perkiraanBaris * 17));
            $sheet->getRowDimension($excelRow)->setRowHeight($tinggiBaris);

            // Warna selang-seling agar baris lebih mudah dibaca.
            if (($excelRow % 2) === 0) {
                $sheet->getStyle('A' . $excelRow . ':J' . $excelRow)
                    ->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setRGB('FFF9F4');
            }

            $excelRow++;
        }

        if (empty($rows)) {
            Spreadsheet_safe::text(
                $sheet,
                'A6',
                'Data tidak ditemukan berdasarkan filter yang dipilih.'
            );
            $sheet->mergeCells('A6:J6');
            $sheet->getRowDimension(6)->setRowHeight(30);
            $excelRow = 7;
        }

        // ================= TOTAL PENGAJUAN =================
        $totalRow = $excelRow + 1;

        Spreadsheet_safe::text(
            $sheet,
            'A' . $totalRow,
            'TOTAL PENGAJUAN: ' . $totalPengajuan
        );
        $sheet->mergeCells('A' . $totalRow . ':J' . $totalRow);
        $sheet->getRowDimension($totalRow)->setRowHeight(28);

        // ================= STYLE JUDUL =================
        $sheet->getStyle('A1:J1')
            ->getFont()
            ->setBold(true)
            ->setSize(15)
            ->getColor()
            ->setRGB('FFFFFF');

        $sheet->getStyle('A1:J1')
            ->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB('783515');

        $sheet->getStyle('A1:J1')
            ->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

        $sheet->getRowDimension(1)->setRowHeight(30);

        // ================= STYLE INFORMASI =================
        $sheet->getStyle('A2:H2')
            ->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

        $sheet->getStyle('A3:J3')
            ->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

        $sheet->getStyle('A2:J3')
            ->getFont()
            ->setSize(10);

        $sheet->getStyle('I2:J2')
            ->getFont()
            ->setBold(true)
            ->getColor()
            ->setRGB('6F2F10');

        $sheet->getStyle('I2:J2')
            ->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB('F1DFCE');

        $sheet->getStyle('I2:J2')
            ->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getRowDimension(3)->setRowHeight(22);

        // ================= STYLE HEADER =================
        $sheet->getStyle('A5:J5')
            ->getFont()
            ->setBold(true)
            ->getColor()
            ->setRGB('FFFFFF');

        $sheet->getStyle('A5:J5')
            ->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB('8A3F1B');

        $sheet->getStyle('A5:J5')
            ->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
            ->setWrapText(true);

        $sheet->getRowDimension(5)->setRowHeight(34);

        // ================= STYLE DATA =================
        if (!empty($rows)) {
            $lastDataRow = $excelRow - 1;

            $sheet->getStyle('A6:J' . $lastDataRow)
                ->getAlignment()
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
                ->setWrapText(true);

            // Kolom nomor, tipe, tanggal, dan status dibuat rata tengah.
            $sheet->getStyle('A6:A' . $lastDataRow)
                ->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle('D6:G' . $lastDataRow)
                ->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle('I6:I' . $lastDataRow)
                ->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            // Kolom teks tetap rata kiri.
            $sheet->getStyle('B6:C' . $lastDataRow)
                ->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);

            $sheet->getStyle('H6:H' . $lastDataRow)
                ->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);

            $sheet->getStyle('J6:J' . $lastDataRow)
                ->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);
        }

        // ================= BORDER =================
        $sheet->getStyle('A5:J' . $totalRow)
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)
            ->getColor()
            ->setRGB('D8BCA6');

        // ================= STYLE TOTAL =================
        $sheet->getStyle('A' . $totalRow . ':J' . $totalRow)
            ->getFont()
            ->setBold(true)
            ->setSize(11)
            ->getColor()
            ->setRGB('6F2F10');

        $sheet->getStyle('A' . $totalRow . ':J' . $totalRow)
            ->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB('F1DFCE');

        $sheet->getStyle('A' . $totalRow . ':J' . $totalRow)
            ->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

        // ================= LEBAR KOLOM =================
        $widths = array(
            'A' => 7,
            'B' => 30,
            'C' => 32,
            'D' => 19,
            'E' => 22,
            'F' => 18,
            'G' => 18,
            'H' => 48,
            'I' => 18,
            'J' => 38
        );

        foreach ($widths as $columnName => $width) {
            $sheet->getColumnDimension($columnName)->setWidth($width);
        }

        // Tampilan saat file pertama dibuka.
        $sheet->freezePane('A6');
        $sheet->setAutoFilter('A5:J5');

        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        $sheet->getPageMargins()
            ->setTop(0.5)
            ->setRight(0.4)
            ->setLeft(0.4)
            ->setBottom(0.5);

        // ================= OUTPUT XLS =================
        $filename = 'Rekap_Permohonan_Cuti_' . date('Ymd_His') . '.xls';

        // Bersihkan output sebelumnya agar file Excel tidak rusak.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        header('Pragma: public');

        $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($objPHPExcel, 'Xls');
        $writer->save('php://output');
        exit;
    }

    // ================= SELECT2 PEGAWAI =================
    public function search_pegawai()
    {
        $q       = $this->input->get('q', true) ?? '';
        $page    = (int) ($this->input->get('page') ?? 1);
        $perPage = 20;
        $offset  = ($page - 1) * $perPage;

        $this->db_siap
            ->select("karyawanid AS id, COALESCE(NULLIF(nama_asli, ''), nama) AS text", FALSE)
            ->from('karyawan')
            ->where('st_aktif', 1);

        if ($q) {
            $this->db_siap
                ->group_start()
                ->like('nama', $q)
                ->or_like('nama_asli', $q)
                ->group_end();
        }

        $data = $this->db_siap
            ->order_by('nama', 'ASC')
            ->limit($perPage, $offset)
            ->get()
            ->result();

        // Total untuk pagination
        $this->db_siap
            ->from('karyawan')
            ->where('st_aktif', 1);

        if ($q) {
            $this->db_siap
                ->group_start()
                ->like('nama', $q)
                ->or_like('nama_asli', $q)
                ->group_end();
        }

        $total = $this->db_siap->count_all_results();

        echo json_encode([
            'results' => $data,
            'pagination' => [
                'more' => ($offset + $perPage) < $total
            ]
        ]);
    }

    // ================= SELECT2 DIVISI =================
    public function search_divisi()
    {
        $q = $this->input->get('q', true) ?? '';

        $this->db_siap
            ->select('divisiid AS id, namadiv AS text')
            ->from('divisi')
            ->where('st_aktif', 1);

        if ($q) {
            $this->db_siap->like('namadiv', $q);
        }

        $data = $this->db_siap
            ->order_by('namadiv', 'ASC')
            ->limit(20)
            ->get()
            ->result();

        echo json_encode($data);
    }
}
