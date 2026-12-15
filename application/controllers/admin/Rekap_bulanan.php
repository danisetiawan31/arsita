<?php defined('BASEPATH') or exit('No direct script access allowed');

class Rekap_bulanan extends CI_Controller
{
    protected $db_siap;

    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }

        $this->load->database();
        $this->load->library('pagination');
        $this->db_siap = $this->load->database('siap', TRUE);
        date_default_timezone_set('Asia/Jakarta');
    }

    /**
     * Kode singkat cuti yang dipakai di rekap.
     * Semua tipe dari form pegawai didukung.
     */
    private function getKodeCuti($tipe)
    {
        $tipe = strtolower(trim((string) $tipe));

        switch ($tipe) {
            case 'tahunan':
                return 'CT';
            case 'melahirkan':
                return 'CM';
            case 'sakit':
                return 'CS';
            case 'izin':
            case 'ijin':
                return 'CI';
            case 'haji':
                return 'CH';
            case 'umroh':
                return 'CU';
            case 'dinas luar':
                return 'DL';
            default:
                return 'C';
        }
    }

    /**
     * Prioritas jika ada lebih dari satu record pada tanggal yang sama.
     * Disetujui selalu menang agar status rekap tidak tertutup data lama.
     */
    private function getPrioritasStatusCuti($status)
    {
        $status = strtolower(trim((string) $status));

        if ($status === 'disetujui' || $status === 'approved' || $status === 'approve') {
            return 4;
        }

        if ($status === 'menunggu' || $status === 'menunggu persetujuan' || $status === 'pending') {
            return 3;
        }

        if ($status === 'ditolak' || $status === 'rejected' || $status === 'reject') {
            return 2;
        }

        if ($status === 'dibatalkan' || $status === 'batal' || $status === 'cancelled' || $status === 'canceled') {
            return 1;
        }

        return 0;
    }

    private function normalisasiStatusCuti($status)
    {
        $status = strtolower(trim((string) $status));

        if ($status === 'disetujui' || $status === 'approved' || $status === 'approve') {
            return 'Disetujui';
        }

        if ($status === 'ditolak' || $status === 'rejected' || $status === 'reject') {
            return 'Ditolak';
        }

        if ($status === 'dibatalkan' || $status === 'batal' || $status === 'cancelled' || $status === 'canceled') {
            return 'Dibatalkan';
        }

        return 'Menunggu';
    }

    public function index()
    {
        $bulan = (int)($this->input->get('bulan') ?? date('m'));
        $tahun = (int)($this->input->get('tahun') ?? date('Y'));

        $tanggal_dari   = $this->input->get('tanggal_dari');
        $tanggal_sampai = $this->input->get('tanggal_sampai');
        $tipe_pegawai_id = $this->input->get('tipe_pegawai_id');

        $this->_load_view($bulan, $tahun, null, null, 1, null, $tanggal_dari, $tanggal_sampai, $tipe_pegawai_id);
    }

    private function _load_view(
        $bulan,
        $tahun,
        $pegawai_id = null,
        $divisi_id = null,
        $page = 1,
        $status_pegawai = [],
        $tanggal_dari = null,
        $tanggal_sampai = null,
        $tipe_pegawai_id = null
    ) {
        // ================= RANGE TANGGAL =================
        if ($tanggal_dari && $tanggal_sampai) {
            $startDate = date('Y-m-d 00:00:00', strtotime($tanggal_dari));
            $endDate   = date('Y-m-d 23:59:59', strtotime($tanggal_sampai));
        } else {
            $startDate = date('Y-m-01 00:00:00', strtotime("$tahun-$bulan-01"));
            $endDate   = date('Y-m-t 23:59:59', strtotime("$tahun-$bulan-01"));
        }

        // ================= DAFTAR TANGGAL UNTUK TABEL =================
        $dates = [];

        $start = strtotime($startDate);
        $end   = strtotime($endDate);

        for ($d = $start; $d <= $end; $d += 86400) {
            $dates[] = date('Y-m-d', $d);
        }


        $perPage = 10;
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        // ================= TOTAL PEGAWAI =================
        $this->db_siap->from('karyawan');
        $this->db_siap->where('st_aktif', 1);

        if ($pegawai_id) {
            $this->db_siap->where('karyawanid', $pegawai_id);
        }

        if (!empty($divisi_id)) {
            $this->db_siap->where_in('divisiid', $divisi_id);
        }

        if ($tipe_pegawai_id !== '' && $tipe_pegawai_id !== null) {
            $this->db_siap->where('tipe_pegawai_id', $tipe_pegawai_id);
        }

        if (!empty($status_pegawai)) {
            $this->db_siap->where_in('status_pegawai', $status_pegawai);
        }

        $totalRows = $this->db_siap->count_all_results();
        $totalPages = max(1, ceil($totalRows / $perPage));
        if ($offset >= $totalRows) {
            $offset = 0;
            $page = 1;
        }

        // ================= DATA PEGAWAI =================
        $this->db_siap->from('karyawan');
        $this->db_siap->where('st_aktif', 1);

        if ($pegawai_id) {
            $this->db_siap->where('karyawanid', $pegawai_id);
        }

        if (!empty($divisi_id)) {
            $this->db_siap->where_in('divisiid', $divisi_id);
        }

        if ($tipe_pegawai_id !== '' && $tipe_pegawai_id !== null) {
            $this->db_siap->where('tipe_pegawai_id', $tipe_pegawai_id);
        }

        if (!empty($status_pegawai)) {
            $this->db_siap->where_in('status_pegawai', $status_pegawai);
        }
        $users = $this->db_siap
            ->order_by('nama_asli', 'asc')
            ->limit($perPage, $offset)
            ->get()
            ->result();

        // ================= STATUS PEGAWAI (UNTUK FILTER) =================
        $status_list = $this->db_siap
            ->select('DISTINCT(status_pegawai) AS status_pegawai')
            ->where('st_aktif', 1)
            ->where('status_pegawai IS NOT NULL', null, false)
            ->get('karyawan')
            ->result();

        $statusArr = [];
        foreach ($status_list as $s) {
            if (!empty($s->status_pegawai)) {
                $statusArr[] = $s->status_pegawai;
            }
        }

        // Pastikan OUTSOURCING selalu tersedia pada filter Status Pegawai.
        // Alur pengambilan data dan filter yang sudah ada tetap dipertahankan.
        if (!in_array('OUTSOURCING', $statusArr, true)) {
            $statusArr[] = 'OUTSOURCING';
        }

        // ================= TIPE PEGAWAI (UNTUK FILTER) =================
        $tipe_pegawai_list = $this->db_siap
            ->select('tipe_pegawai_id, ket_tipe_pegawai')
            ->from('tipe_pegawai')
            ->order_by('ket_tipe_pegawai', 'ASC')
            ->get()
            ->result();

        $pegawaiIds = array_column($users, 'karyawanid');
        if (empty($pegawaiIds)) $pegawaiIds = [0];

        // ================= AMBIL SHIFT DIVISI + JUMAT =================
        $pegawaiList = $this->db_siap
            ->select('k.karyawanid, k.nama, k.nama_asli, d.shift1, d.shift2, d.shift3, d.jumat, d.divisiid')
            ->from('karyawan k')
            ->join('divisi d', 'd.divisiid = k.divisiid', 'left')
            ->where_in('k.karyawanid', $pegawaiIds)
            ->get()
            ->result();

        $pegawaiDivisi = [];
        foreach ($pegawaiList as $p) {
            $pegawaiDivisi[$p->karyawanid] = [
                'shift1' => $p->shift1,
                'shift2' => $p->shift2,
                'shift3' => $p->shift3,
                'jumat'  => $p->jumat
            ];
        }

        // ================= AMBIL ABSENSI =================
        $rows = $this->db
            ->select("
                    karyawan_id,
                    CASE
                        WHEN status = 'pulang' AND TIME(scanned_at) < '12:00:00'
                        THEN DATE(scanned_at - INTERVAL 1 DAY)
                        ELSE DATE(scanned_at)
                    END AS tgl,
                    MIN(CASE WHEN status='masuk' THEN scanned_at END) AS jam_masuk,
                    MAX(CASE WHEN status='pulang' THEN scanned_at END) AS jam_pulang
                    ")
            ->from('attendance')
            ->where('scanned_at >=', $startDate)
            ->where('scanned_at <=', $endDate)
            ->where_in('karyawan_id', $pegawaiIds)
            ->group_by(['karyawan_id', 'tgl'])
            ->having('jam_masuk IS NOT NULL', null, false)
            ->get()
            ->result();

        $absen = [];
        $totalHadir = [];
        $totalTelat = [];
        $totalLembur = [];

        // ================= DATA CUTI =================
        // Ambil SEMUA status untuk ditampilkan di tabel.
        // Hanya status Disetujui yang masuk ke $cuti dan memengaruhi hitung telat/lembur.
        $rangeStartDate = date('Y-m-d', $start);
        $rangeEndDate   = date('Y-m-d', $end);

        $cutiRows = $this->db
            ->select('karyawan_id, tipe_cuti, tgl_mulai, tgl_selesai, status')
            ->from('cuti')
            ->where_in('karyawan_id', $pegawaiIds)
            ->group_start()
            ->where('tgl_mulai <=', $rangeEndDate)
            ->where('tgl_selesai >=', $rangeStartDate)
            ->group_end()
            ->get()
            ->result();

        $cuti = [];       // khusus cuti Disetujui untuk perhitungan
        $cutiStatus = []; // semua status untuk tampilan rekap

        foreach ($cutiRows as $c) {
            $startC = max(strtotime($c->tgl_mulai), $start);
            $endC   = min(strtotime($c->tgl_selesai), $end);

            if (!$startC || !$endC || $startC > $endC) {
                continue;
            }

            $kode = $this->getKodeCuti($c->tipe_cuti);
            $statusCuti = $this->normalisasiStatusCuti($c->status);
            $prioritas = $this->getPrioritasStatusCuti($c->status);

            for ($d = $startC; $d <= $endC; $d += 86400) {
                $tgl = date('Y-m-d', $d);

                // Data untuk tampilan: Disetujui > Menunggu > Ditolak > Dibatalkan.
                $existingPrioritas = isset($cutiStatus[$c->karyawan_id][$tgl]['prioritas'])
                    ? (int) $cutiStatus[$c->karyawan_id][$tgl]['prioritas']
                    : -1;

                if ($prioritas >= $existingPrioritas) {
                    $cutiStatus[$c->karyawan_id][$tgl] = [
                        'kode'      => $kode,
                        'tipe'      => $c->tipe_cuti,
                        'status'    => $statusCuti,
                        'prioritas' => $prioritas
                    ];
                }

                // Perhitungan lama tetap: hanya cuti yang sudah Disetujui.
                if ($statusCuti === 'Disetujui') {
                    $cuti[$c->karyawan_id][$tgl] = $kode;
                }
            }
        }

        $telatHarian = [];
        $absenDetail = [];
        foreach ($rows as $r) {
            $absen[$r->karyawan_id][$r->tgl] = true;
            $absenDetail[$r->karyawan_id][$r->tgl] = [
                'jam_masuk'  => $r->jam_masuk,
                'jam_pulang' => $r->jam_pulang
            ];
            $totalHadir[$r->karyawan_id] = ($totalHadir[$r->karyawan_id] ?? 0) + 1;

            $shifts = $pegawaiDivisi[$r->karyawan_id] ?? [
                'shift1' => null,
                'shift2' => null,
                'shift3' => null,
                'jumat' => null
            ];

            [$shift, $jadwal_masuk, $jadwal_pulang, $is_shift_malam] = $this->resolveShiftAndJadwal(
                $shifts['shift1'],
                $shifts['shift2'],
                $shifts['shift3'],
                $r->jam_masuk,
                $r->tgl,
                $shifts['jumat'] ?? null
            );

            $dayOfWeek = date('N', strtotime($r->tgl));
            $adaJadwalKerja = !empty($jadwal_masuk);
            $isLibur = ($dayOfWeek >= 6 && !$adaJadwalKerja); //sabtu, minggu jika tidak ada jadwal kerja dihitung lembur

            // ===== HITUNG TELAT (FIX FINAL) =====
            $cutiHariIni = isset($cuti[$r->karyawan_id][$r->tgl]);

            if ($r->jam_masuk && $jadwal_masuk && !$isLibur && !$cutiHariIni) {

                // FULL datetime → langsung strtotime
                $jamAbsenDetik   = strtotime($r->jam_masuk);
                $jadwalMasukDetik = strtotime($jadwal_masuk);

                if ($jamAbsenDetik > $jadwalMasukDetik) {

                    $selisihDetik = $jamAbsenDetik - $jadwalMasukDetik;

                    // batas masuk akal telat (1 menit – 4 jam)
                    if ($selisihDetik >= 60 && $selisihDetik <= 4 * 3600) {

                        // bulat ke menit
                        $selisihDetik = floor($selisihDetik / 60) * 60;

                        $totalTelat[$r->karyawan_id] =
                            ($totalTelat[$r->karyawan_id] ?? 0) + $selisihDetik;
                        $telatHarian[$r->karyawan_id][$r->tgl] = true;
                    }
                }
            }

            // ===== LEMBUR (FIX SESUAI DATA REAL) =====
            $isLiburNasional = false; // default tidak libur nasional
            $toleransi = 15 * 60;     // 15 menit toleransi

            // =======================
            // LEMBUR PER HARI
            // =======================
            if ($r->jam_masuk && $r->jam_pulang) {

                $jamMasukAbsen  = strtotime($r->jam_masuk);
                $jamPulangAbsen = strtotime($r->jam_pulang);
                $durasi = $jamPulangAbsen - $jamMasukAbsen;

                // proteksi data rusak / auto-close aneh
                if ($durasi <= 0 || $durasi > 18 * 3600) continue;

                // Hari Sabtu / Minggu tanpa jadwal dianggap libur
                $isLibur = ($dayOfWeek >= 6 && !$jadwal_masuk) || $isLiburNasional;

                if ($cutiHariIni || $isLibur) {
                    // CUTI / LIBUR → full durasi
                    $lembur = $durasi;
                } elseif ($jadwal_pulang) {
                    // Hari kerja → selisih jam pulang vs jadwal pulang + toleransi
                    $jamShiftPulang = strtotime($jadwal_pulang);

                    if ($jamPulangAbsen > ($jamShiftPulang + $toleransi)) {
                        // $lembur = $jamPulangAbsen - ($jamShiftPulang + $toleransi);
                        $lembur = $jamPulangAbsen - ($jamShiftPulang);
                    } else {
                        $lembur = 0;
                    }
                } else {
                    // Tidak ada jadwal → full durasi
                    $lembur = $durasi;
                }

                // Batas maksimal lembur 12 jam
                if ($lembur > 0) {
                    $lembur = floor(min($lembur, 12 * 3600) / 60) * 60; // bulat ke menit
                    $totalLembur[$r->karyawan_id] = ($totalLembur[$r->karyawan_id] ?? 0) + $lembur;
                }
            }
        }

        $days = cal_days_in_month(CAL_GREGORIAN, $bulan, $tahun);

        // ================= FORMAT TOTAL TELAT & LEMBUR =================
        foreach ($users as $u) {
            $k = $u->karyawanid;

            $v = isset($totalTelat[$k]) ? (int)$totalTelat[$k] : 0;
            $totalTelat[$k] = sprintf('%d:%02d', floor($v / 3600), floor(($v % 3600) / 60));

            $vL = isset($totalLembur[$k]) ? (int)$totalLembur[$k] : 0;
            $totalLembur[$k] = sprintf('%d:%02d', floor($vL / 3600), floor(($vL % 3600) / 60));
        }

        // ================= DATA UNTUK VIEW =================
        $data = [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'days' => $days,
            'users' => $users,
            'absen' => $absen,
            'cuti' => $cuti,
            'cutiStatus' => $cutiStatus,
            'totalHadir' => $totalHadir,
            'totalTelat' => $totalTelat,
            'totalLembur' => $totalLembur,
            'status_list' => $statusArr,
            'status_pegawai' => $status_pegawai,
            'tanggal_dari'   => $tanggal_dari,
            'tanggal_sampai' => $tanggal_sampai,
            'tipe_pegawai_id' => $tipe_pegawai_id,
            'tipe_pegawai_list' => $tipe_pegawai_list,
            'telatHarian' => $telatHarian,
            'absenDetail' => $absenDetail,
            'dates' => $dates,
            'pagination' => [
                'current' => $page,
                'total'   => $totalPages
            ],
            'offset' => $offset
        ];

        if ($this->input->is_ajax_request()) {
            $this->load->view('admin/rekap_bulanan_table', $data);
        } else {
            $this->load->view('admin/rekap_bulanan', $data);
        }
    }

    // ================= AJAX TABLE =================
    public function search()
    {
        $bulan = (int)($this->input->get('bulan') ?: date('m'));
        $tahun = (int)($this->input->get('tahun') ?: date('Y'));

        $tanggal_dari   = $this->input->get('tanggal_dari');
        $tanggal_sampai = $this->input->get('tanggal_sampai');

        $pegawai_id = $this->input->get('pegawai');
        $divisi_id = $this->input->get('divisi');
        if (!is_array($divisi_id)) {
            $divisi_id = $divisi_id ? [$divisi_id] : [];
        }
        $tipe_pegawai_id = $this->input->get('tipe_pegawai_id');
        $status_pegawai = $this->input->get('status_pegawai');

        if (!is_array($status_pegawai)) {
            $status_pegawai = $status_pegawai ? [$status_pegawai] : [];
        }

        $page = (int)($this->input->get('page') ?: 1);

        $this->_load_view(
            $bulan,
            $tahun,
            $pegawai_id,
            $divisi_id,
            $page,
            $status_pegawai,
            $tanggal_dari,
            $tanggal_sampai,
            $tipe_pegawai_id
        );
    }

    // ================= SELECT2 DIVISI =================
    public function search_divisi()
    {
        $q = $this->input->get('q', true);

        $this->db_siap->select('divisiid as id, namadiv as text')
            ->from('divisi')
            ->where('st_aktif', 1);
        if ($q) {
            $this->db_siap->like('namadiv', $q);
        }

        $data = $this->db_siap
            ->order_by('namadiv', 'asc')
            ->limit(20)
            ->get()
            ->result();

        echo json_encode($data);
    }

    // ================= SELECT2 PEGAWAI =================
    public function search_pegawai()
    {
        $q = $this->input->get('q', true);

        $divisi_id = $this->input->get('divisi', true);
        if (!is_array($divisi_id)) {
            $divisi_id = $divisi_id ? [$divisi_id] : [];
        }

        $tipe_pegawai_id = $this->input->get('tipe_pegawai_id', true);
        $page = (int)($this->input->get('page') ?? 1);

        $perPage = 20;
        $offset  = ($page - 1) * $perPage;

        // total data
        $this->db_siap->from('karyawan')
            ->where('st_aktif', 1);

        if (!empty($divisi_id)) {
            $this->db_siap->where_in('divisiid', $divisi_id);
        }

        if ($tipe_pegawai_id !== '' && $tipe_pegawai_id !== null) {
            $this->db_siap->where('tipe_pegawai_id', $tipe_pegawai_id);
        }

        if ($q) {
            $this->db_siap->group_start()
                ->like('nama_asli', $q)
                ->or_like('nama', $q)
                ->group_end();
        }

        $total = $this->db_siap->count_all_results();

        // data
        $this->db_siap
            ->select("karyawanid as id, COALESCE(NULLIF(nama_asli, ''), nama) as text", false)
            ->from('karyawan')
            ->where('st_aktif', 1);

        if (!empty($divisi_id)) {
            $this->db_siap->where_in('divisiid', $divisi_id);
        }

        if ($tipe_pegawai_id !== '' && $tipe_pegawai_id !== null) {
            $this->db_siap->where('tipe_pegawai_id', $tipe_pegawai_id);
        }

        if ($q) {
            $this->db_siap->group_start()
                ->like('nama_asli', $q)
                ->or_like('nama', $q)
                ->group_end();
        }

        $data = $this->db_siap
            ->order_by('nama_asli', 'asc')
            ->limit($perPage, $offset)
            ->get()
            ->result();

        echo json_encode([
            'results' => $data,
            'pagination' => [
                'more' => ($offset + $perPage) < $total
            ]
        ]);
    }
    // ================= HITUNG SHIFT & JADWAL =================
    private function resolveShiftAndJadwal($shift1, $shift2, $shift3, $jam_masuk, $tanggal)
    {
        $jamMasukTs = strtotime($jam_masuk);
        $earlyTolerance = 3600;

        $candidates = [];

        // ===== SHIFT 1 =====
        if ($shift1) {
            [$s, $e] = explode('-', $shift1);
            $start = strtotime("$tanggal $s:00");
            $end   = strtotime("$tanggal $e:00");

            if ($jamMasukTs >= ($start - $earlyTolerance) && $jamMasukTs <= $end) {
                $candidates[] = ['Shift 1', $start, $end, false];
            }
        }

        // ===== SHIFT 2 =====
        if ($shift2) {
            [$s, $e] = explode('-', $shift2);
            $start = strtotime("$tanggal $s:00");
            $end   = strtotime("$tanggal $e:00");

            if ($jamMasukTs >= ($start - $earlyTolerance) && $jamMasukTs <= $end) {
                $candidates[] = ['Shift 2', $start, $end, false];
            }
        }

        // ===== SHIFT 3 (MALAM) =====
        if ($shift3) {
            [$s, $e] = explode('-', $shift3);

            $start = strtotime("$tanggal $s:00");
            $end   = strtotime("$tanggal $e:00 +1 day");
            $endMorning = strtotime("$tanggal $e:00");

            if (
                $jamMasukTs >= ($start - $earlyTolerance) ||
                ($jamMasukTs <= $endMorning && date('Y-m-d', $jamMasukTs) !== $tanggal)
            ) {
                $candidates[] = ['Shift 3 (Malam)', $start, $end, true];
            }
        }

        if (!$candidates) return ['-', null, null, false];

        usort(
            $candidates,
            fn($a, $b) =>
            abs($jamMasukTs - $a[1]) <=> abs($jamMasukTs - $b[1])
        );

        [$name, $start, $end, $malam] = $candidates[0];

        return [
            $name,
            date('Y-m-d H:i:s', $start),
            date('Y-m-d H:i:s', $end),
            $malam
        ];
    }

    public function export_excel()
    {
        error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
        $this->load->library('excel'); // PHPExcel

        // ================= RANGE TANGGAL =================
        $mode = $this->input->get('mode_waktu'); // 'bulanan' atau 'tanggal'
        $bulan = (int)($this->input->get('bulan') ?? date('m'));
        $tahun = (int)($this->input->get('tahun') ?? date('Y'));
        $tanggal_dari   = $this->input->get('tanggal_dari');
        $tanggal_sampai = $this->input->get('tanggal_sampai');

        if ($mode === 'tanggal' && $tanggal_dari && $tanggal_sampai) {
            $startDate = date('Y-m-d 00:00:00', strtotime($tanggal_dari));
            $endDate   = date('Y-m-d 23:59:59', strtotime($tanggal_sampai));
            $title = 'Rekap Presensi Periode';
        } else {
            $startDate = date('Y-m-01 00:00:00', strtotime("$tahun-$bulan-01"));
            $endDate   = date('Y-m-t 23:59:59', strtotime("$tahun-$bulan-01"));
            $title = 'Rekap Presensi Bulanan';
        }

        // ================= DAFTAR TANGGAL SESUAI RANGE =================
        $dates = [];
        $start = strtotime($startDate);
        $end   = strtotime($endDate);
        for ($d = $start; $d <= $end; $d += 86400) {
            $dates[] = date('Y-m-d', $d);
        }

        // ================= AMBIL PEGAWAI =================
        $pegawai_id = $this->input->get('pegawai');
        $divisi_id = $this->input->get('divisi');

        if (!is_array($divisi_id)) {
            $divisi_id = $divisi_id ? [$divisi_id] : [];
        }
        $tipe_pegawai_id = $this->input->get('tipe_pegawai_id');
        $status_pegawai = $this->input->get('status_pegawai');

        if (!is_array($status_pegawai)) {
            $status_pegawai = $status_pegawai ? [$status_pegawai] : [];
        }

        $this->db_siap->from('karyawan')
            ->where('st_aktif', 1);
        if ($pegawai_id) $this->db_siap->where('karyawanid', $pegawai_id);
        if (!empty($divisi_id)) {
            $this->db_siap->where_in('divisiid', $divisi_id);
        }
        if ($tipe_pegawai_id !== '' && $tipe_pegawai_id !== null) $this->db_siap->where('tipe_pegawai_id', $tipe_pegawai_id);
        if (!empty($status_pegawai)) {
            $this->db_siap->where_in('status_pegawai', $status_pegawai);
        }
        $users = $this->db_siap->order_by('nama_asli', 'asc')->get()->result();
        $pegawaiIds = array_column($users, 'karyawanid');
        if (empty($pegawaiIds)) $pegawaiIds = [0];

        // ================= AMBIL SHIFT DIVISI =================
        $pegawaiList = $this->db_siap
            ->select('k.karyawanid, k.nama, k.nama_asli, d.shift1, d.shift2, d.shift3, d.jumat')
            ->from('karyawan k')
            ->join('divisi d', 'd.divisiid = k.divisiid', 'left')
            ->where_in('k.karyawanid', $pegawaiIds)
            ->get()
            ->result();

        $pegawaiDivisi = [];
        foreach ($pegawaiList as $p) {
            $pegawaiDivisi[$p->karyawanid] = [
                'shift1' => $p->shift1,
                'shift2' => $p->shift2,
                'shift3' => $p->shift3,
                'jumat'  => $p->jumat
            ];
        }

        // ================= AMBIL ABSENSI =================
        //     $rows = $this->db
        //         ->select("
        //     m.karyawan_id,
        //     DATE(m.scanned_at) AS tgl,
        //     m.scanned_at AS jam_masuk,
        //     MAX(p.scanned_at) AS jam_pulang
        // ")
        //         ->from('attendance m')
        //         ->join(
        //             'attendance p',
        //             "p.karyawan_id = m.karyawan_id
        //      AND p.status = 'pulang'
        //      AND p.scanned_at > m.scanned_at
        //      AND p.scanned_at <= DATE_ADD(m.scanned_at, INTERVAL 16 HOUR)",
        //             'left'
        //         )
        //         ->where('m.status', 'masuk')
        //         ->where('m.scanned_at >=', $startDate)
        //         ->where('m.scanned_at <=', $endDate)
        //         ->where_in('m.karyawan_id', $pegawaiIds)
        //         ->group_by(['m.karyawan_id', 'tgl'])
        //         ->get()
        //         ->result();
        $rows = $this->db
            ->select("
                    karyawan_id,
                    CASE
                        WHEN status = 'pulang' AND TIME(scanned_at) < '12:00:00'
                        THEN DATE(scanned_at - INTERVAL 1 DAY)
                        ELSE DATE(scanned_at)
                    END AS tgl,
                    MIN(CASE WHEN status='masuk' THEN scanned_at END) AS jam_masuk,
                    MAX(CASE WHEN status='pulang' THEN scanned_at END) AS jam_pulang
                    ")
            ->from('attendance')
            ->where('scanned_at >=', $startDate)
            ->where('scanned_at <=', $endDate)
            ->where_in('karyawan_id', $pegawaiIds)
            ->group_by(['karyawan_id', 'tgl'])
            ->having('jam_masuk IS NOT NULL', null, false)
            ->get()
            ->result();


        // ================= DATA CUTI =================
        // Export tetap hanya menghitung/menampilkan cuti yang sudah Disetujui.
        $rangeStartDate = date('Y-m-d', $start);
        $rangeEndDate   = date('Y-m-d', $end);

        $cutiRows = $this->db
            ->select('karyawan_id, tipe_cuti, tgl_mulai, tgl_selesai')
            ->from('cuti')
            ->where('status', 'Disetujui')
            ->where_in('karyawan_id', $pegawaiIds)
            ->group_start()
            ->where('tgl_mulai <=', $rangeEndDate)
            ->where('tgl_selesai >=', $rangeStartDate)
            ->group_end()
            ->get()
            ->result();

        $cuti = [];
        foreach ($cutiRows as $c) {
            $startC = max(strtotime($c->tgl_mulai), $start);
            $endC   = min(strtotime($c->tgl_selesai), $end);

            if (!$startC || !$endC || $startC > $endC) {
                continue;
            }

            $kode = $this->getKodeCuti($c->tipe_cuti);

            for ($d = $startC; $d <= $endC; $d += 86400) {
                $tgl = date('Y-m-d', $d);
                $cuti[$c->karyawan_id][$tgl] = $kode;
            }
        }

        // ================= HITUNG HADIR, TELAT, LEMBUR =================
        $absen = [];
        $totalHadir = [];
        $totalTelat = [];
        $totalLembur = [];
        $telatHarian = [];

        foreach ($rows as $r) {
            $absen[$r->karyawan_id][$r->tgl] = true;
            $totalHadir[$r->karyawan_id] = ($totalHadir[$r->karyawan_id] ?? 0) + 1;

            $shifts = $pegawaiDivisi[$r->karyawan_id] ?? [
                'shift1' => null,
                'shift2' => null,
                'shift3' => null,
                'jumat'  => null
            ];

            [$shift, $jadwal_masuk, $jadwal_pulang, $is_shift_malam] = $this->resolveShiftAndJadwal(
                $shifts['shift1'],
                $shifts['shift2'],
                $shifts['shift3'],
                $r->jam_masuk,
                $r->tgl,
                $shifts['jumat'] ?? null
            );

            $dayOfWeek = date('N', strtotime($r->tgl));
            $adaJadwalKerja = !empty($jadwal_masuk);
            $isLibur = ($dayOfWeek >= 6 && !$adaJadwalKerja); // sabtu-minggu tanpa shift dianggap libur
            $cutiHariIni = isset($cuti[$r->karyawan_id][$r->tgl]);

            // ===== HITUNG TELAT =====
            if ($r->jam_masuk && $jadwal_masuk && !$isLibur && !$cutiHariIni) {
                $jamAbsenDetik = strtotime($r->jam_masuk);
                $jadwalMasukDetik = strtotime($jadwal_masuk);

                if ($jamAbsenDetik > $jadwalMasukDetik) {
                    $selisihDetik = $jamAbsenDetik - $jadwalMasukDetik;
                    if ($selisihDetik >= 60 && $selisihDetik <= 4 * 3600) {
                        $selisihDetik = floor($selisihDetik / 60) * 60;
                        $totalTelat[$r->karyawan_id] = ($totalTelat[$r->karyawan_id] ?? 0) + $selisihDetik;
                        $telatHarian[$r->karyawan_id][$r->tgl] = true;
                    }
                }
            }

            // ===== HITUNG LEMBUR =====
            if ($r->jam_masuk && $r->jam_pulang) {
                $jamMasukAbsen  = strtotime($r->jam_masuk);
                $jamPulangAbsen = strtotime($r->jam_pulang);

                $durasi = $jamPulangAbsen - $jamMasukAbsen;

                // proteksi data rusak
                if ($durasi <= 0 || $durasi > 18 * 3600) continue;

                // default lembur
                $lembur = 0;

                if ($cutiHariIni || $isLibur) {
                    // CUTI / LIBUR → lembur = full durasi
                    $lembur = $durasi;
                } elseif (!$jadwal_pulang) {
                    // hari kerja tapi tanpa jadwal → lembur = full durasi
                    $lembur = $durasi;
                } else {
                    // hari kerja normal → lembur = selisih jam pulang dengan jadwal + toleransi 15 menit
                    $jamShiftPulang = strtotime($jadwal_pulang);
                    $toleransi = 15 * 60;

                    if ($jamPulangAbsen > ($jamShiftPulang + $toleransi)) {
                        $lembur = $jamPulangAbsen - $jamShiftPulang;
                    }
                }

                // batas aman lembur (maks 12 jam)
                if ($lembur > 0 && $lembur <= 12 * 3600) {
                    $lembur = floor($lembur / 60) * 60; // bulat ke menit
                    $totalLembur[$r->karyawan_id] = ($totalLembur[$r->karyawan_id] ?? 0) + $lembur;
                }
            }
        }

        // ===== FORMAT TELAT & LEMBUR =====
        foreach ($users as $u) {
            $k = $u->karyawanid;

            $v = $totalTelat[$k] ?? 0;
            $totalTelat[$k] = sprintf('%d:%02d', floor($v / 3600), floor(($v % 3600) / 60));

            $vL = $totalLembur[$k] ?? 0;
            $totalLembur[$k] = sprintf('%d:%02d', floor($vL / 3600), floor(($vL % 3600) / 60));
        }

        // ================== GENERATE EXCEL ==================
        require_once APPPATH . 'libraries/Spreadsheet_safe.php';
        $objPHPExcel = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $objPHPExcel->getActiveSheet();
        $sheet->setTitle('Rekap Presensi');

        // ===== JUDUL =====
        $row = 1;
        Spreadsheet_safe::textByColRow($sheet, 1, $row, $title);
        $sheet->mergeCellsByColumnAndRow(1, $row, 6 + count($dates), $row);
        $sheet->getStyleByColumnAndRow(1, $row)->getFont()->setBold(true)->setSize(14);
        $sheet->getStyleByColumnAndRow(1, $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // ===== PERIODE =====
        $row++;
        $periodeText = 'Periode: ' . date('d-m-Y', strtotime($startDate)) . ' s/d ' . date('d-m-Y', strtotime($endDate));
        Spreadsheet_safe::textByColRow($sheet, 1, $row, $periodeText);
        $sheet->mergeCellsByColumnAndRow(1, $row, 6 + count($dates), $row);
        $sheet->getStyleByColumnAndRow(1, $row)->getFont()->setItalic(true);
        $sheet->getStyleByColumnAndRow(1, $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // ===== HEADER BULAN & TANGGAL =====
        $row++; // baris header
        $col = 1;

        // Kolom No
        Spreadsheet_safe::textByColRow($sheet, $col, $row, 'No');
        $sheet->mergeCellsByColumnAndRow($col, $row, $col, $row + 1); // rowspan 2
        $sheet->getStyleByColumnAndRow($col, $row)->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $col++;

        // Kolom Nama Pegawai
        Spreadsheet_safe::textByColRow($sheet, $col, $row, 'Nama Pegawai');
        $sheet->mergeCellsByColumnAndRow($col, $row, $col, $row + 1); // rowspan 2
        $sheet->getStyleByColumnAndRow($col, $row)->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $col++;

        // Kolom Status Pegawai
        Spreadsheet_safe::textByColRow($sheet, $col, $row, 'Status Pegawai');
        $sheet->mergeCellsByColumnAndRow($col, $row, $col, $row + 1); // rowspan 2
        $sheet->getStyleByColumnAndRow($col, $row)->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $col++;


        $groupedMonths = [];
        foreach ($dates as $dt) {
            $groupedMonths[date('F Y', strtotime($dt))][] = $dt;
        }

        $monthRow = $row;
        $dateRow = $row + 1;
        $startCol = $col;

        foreach ($groupedMonths as $month => $list) {
            Spreadsheet_safe::textByColRow($sheet, $col, $monthRow, $month);
            $sheet->mergeCellsByColumnAndRow($col, $monthRow, $col + count($list) - 1, $monthRow); // merge sesuai jumlah tanggal
            $sheet->getStyleByColumnAndRow($col, $monthRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $col += count($list);
        }

        // Tanggal tiap hari
        $col = $startCol;
        foreach ($dates as $date) {
            Spreadsheet_safe::textByColRow($sheet, $col++, $dateRow, date('d', strtotime($date)));
        }

        // Kolom terakhir tetap dengan rowspan 2
        Spreadsheet_safe::textByColRow($sheet, $col, $monthRow, 'Hadir (hari)');
        $sheet->mergeCellsByColumnAndRow($col, $monthRow, $col, $dateRow);
        $col++;
        Spreadsheet_safe::textByColRow($sheet, $col, $monthRow, 'Telat (H:i)');
        $sheet->mergeCellsByColumnAndRow($col, $monthRow, $col, $dateRow);
        $col++;
        Spreadsheet_safe::textByColRow($sheet, $col, $monthRow, 'Lembur (H:i)');
        $sheet->mergeCellsByColumnAndRow($col, $monthRow, $col, $dateRow);


        // ===== DATA PEGAWAI =====
        $row = $dateRow + 1;
        $no = 1;
        foreach ($users as $u) {
            $col = 1;
            Spreadsheet_safe::numberByColRow($sheet, $col++, $row, $no++);
            Spreadsheet_safe::textByColRow($sheet, $col++, $row, !empty($u->nama_asli) ? $u->nama_asli : $u->nama);
            Spreadsheet_safe::textByColRow($sheet, $col++, $row, $u->status_pegawai ?? '-');

            foreach ($dates as $date) {
                $cell = '';
                if (isset($absen[$u->karyawanid][$date])) {
                    // $cell = '✔';
                    $cell = '1';
                    // if (!empty($telatHarian[$u->karyawanid][$date])) $cell .= ' T';
                    if (!empty($telatHarian[$u->karyawanid][$date])) $cell .= '';
                } elseif (isset($cuti[$u->karyawanid][$date])) {
                    $cell = strtoupper($cuti[$u->karyawanid][$date]);
                }
                // present is a number so Excel can sum it; leave codes are stored text
                if ($cell === '1') {
                    Spreadsheet_safe::numberByColRow($sheet, $col++, $row, 1);
                } else {
                    Spreadsheet_safe::textByColRow($sheet, $col++, $row, $cell);
                }
            }

            Spreadsheet_safe::numberByColRow($sheet, $col++, $row, $totalHadir[$u->karyawanid] ?? 0);
            Spreadsheet_safe::textByColRow($sheet, $col++, $row, $totalTelat[$u->karyawanid] ?? '0:00');
            Spreadsheet_safe::textByColRow($sheet, $col++, $row, $totalLembur[$u->karyawanid] ?? '0:00');
            $row++;
        }

        // Auto width
        foreach (range(1, $col - 1) as $c) $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);

        // ===== OUTPUT EXCEL =====
        if (ob_get_length()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="rekap_presensi_' . date('Ymd_His') . '.xls"');
        header('Cache-Control: max-age=0');
        $objWriter = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($objPHPExcel, 'Xls');
        $objWriter->save('php://output');
        exit;
    }
}
