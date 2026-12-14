<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Presensi_manual extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }
        $this->load->model('Presensi_manual_model', 'pm');
        $this->db_siap = $this->load->database('siap', TRUE);
        date_default_timezone_set('Asia/Jakarta');
    }

    /* ================= HALAMAN UTAMA ================= */
    public function index()
    {
        $this->load->view('admin/presensi_manual');
    }

    /* ================= AJAX SEARCH ================= */
    public function search()
    {
        $page    = (int)($this->input->get('page') ?? 1);
        $perPage = 10;
        $offset  = ($page - 1) * $perPage;

        $result = $this->pm->get_data(
            $this->input->get('tgl_awal'),
            $this->input->get('tgl_akhir'),
            $this->input->get('divisi'),
            $this->input->get('pegawai'),
            $perPage,
            $offset
        );

        $data['rows']        = $result['rows'];
        $data['total']       = $result['total'];
        $data['perPage']     = $perPage;
        $data['currentPage'] = $page;

        $this->load->view('admin/presensi_manual_table', $data);
    }

    /* ================= INSERT MANUAL ================= */
    public function store()
    {
        $pegawai    = $this->input->post('pegawai');
        $tanggal    = $this->input->post('tanggal');
        $jamMasuk   = $this->input->post('jam_masuk');
        $jamPulang  = $this->input->post('jam_pulang');
        $keterangan = $this->input->post('keterangan');
        $eventId = $this->session->userdata('admin_login'); // atau 'admin_id', sesuaikan


        if (!$pegawai || !$tanggal || !$jamMasuk) {
            show_error('Data tidak lengkap');
        }

        /* ================= JAM MASUK ================= */
        $this->db->insert('attendance', [
            'karyawan_id' => $pegawai,
            'event_id'    => $eventId,
            'scanned_at'  => $tanggal . ' ' . $jamMasuk,
            'status'      => 'masuk',
            'type'        => 'manual',
            'reason'      => $keterangan,
            'work_start'  => $tanggal . ' ' . $jamMasuk
        ]);

        /* ================= JAM PULANG (OPSIONAL) ================= */
        if (!empty($jamPulang)) {
            $this->db->insert('attendance', [
                'karyawan_id' => $pegawai,
                'event_id'    => $eventId,
                'scanned_at'  => $tanggal . ' ' . $jamPulang,
                'status'      => 'pulang',
                'type'        => 'manual',
                'reason'      => $keterangan,
                'work_end'    => $tanggal . ' ' . $jamPulang
            ]);
        }

        echo json_encode(['status' => true]);
    }

    // ================= SELECT2 PEGAWAI =================
    public function search_pegawai()
    {
        $q    = $this->input->get('q', true);
        $page = (int)($this->input->get('page') ?? 1);
        $perPage = 20;
        $offset  = ($page - 1) * $perPage;

        // total data
        $this->db_siap->from('karyawan');
        // $this->db->where('role !=', 'admin');
        $this->db_siap->where('st_aktif', 1);
        if ($q) {
            $this->db_siap->like('nama', $q);
        }
        $total = $this->db_siap->count_all_results();

        // data
        $this->db_siap->select('karyawanid as id, nama as text');
        $this->db_siap->from('karyawan');
        // $this->db->where('role !=', 'admin');
        $this->db_siap->where('st_aktif', 1);
        if ($q) {
            $this->db_siap->like('nama', $q);
        }

        $data = $this->db_siap
            ->order_by('nama', 'asc')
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

    // ================= SELECT2 DIVISI =================
    public function search_divisi()
    {
        $q = $this->input->get('q', true);

        $this->db_siap
            ->select('divisiid AS id, namadiv AS text')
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

    public function check_duplicate()
    {
        $pegawai = $this->input->get('pegawai');
        $tanggal = $this->input->get('tanggal');

        $exists = $this->db->where('karyawan_id', $pegawai)
            ->where('DATE(scanned_at)', $tanggal)
            ->where('type', 'manual')
            ->get('attendance')
            ->num_rows() > 0;

        echo json_encode(['exists' => $exists]);
    }

    public function update()
    {
        $karyawan = $this->input->post('karyawan_id');
        $tanggal  = $this->input->post('tanggal');
        $jamMasuk = $this->input->post('jam_masuk');
        $jamPulang = $this->input->post('jam_pulang');
        $keterangan = $this->input->post('keterangan');

        if (!$karyawan || !$tanggal || !$jamMasuk) {
            show_error('Data tidak lengkap');
        }

        // Update jam masuk
        $this->db->where('karyawan_id', $karyawan)
            ->where('DATE(scanned_at)', $tanggal)
            ->where('type', 'manual')
            ->where('status', 'masuk')
            ->update('attendance', [
                'scanned_at' => $tanggal . ' ' . $jamMasuk,
                'work_start' => $tanggal . ' ' . $jamMasuk,
                'reason'     => $keterangan
            ]);

        // Update jam pulang (jika sudah ada)
        $pulang = $this->db->where('karyawan_id', $karyawan)
            ->where('DATE(scanned_at)', $tanggal)
            ->where('type', 'manual')
            ->where('status', 'pulang')
            ->get('attendance')
            ->row();

        if ($jamPulang) {
            if ($pulang) {
                // update jam pulang
                $this->db->where('id', $pulang->id)
                    ->update('attendance', [
                        'scanned_at' => $tanggal . ' ' . $jamPulang,
                        'work_end'   => $tanggal . ' ' . $jamPulang,
                        'reason'     => $keterangan
                    ]);
            } else {
                // insert jam pulang baru
                $this->db->insert('attendance', [
                    'karyawan_id' => $karyawan,
                    'scanned_at'  => $tanggal . ' ' . $jamPulang,
                    'status'      => 'pulang',
                    'type'        => 'manual',
                    'work_end'    => $tanggal . ' ' . $jamPulang,
                    'reason'      => $keterangan,
                    'event_id'    => $this->session->userdata('admin_login')
                ]);
            }
        }

        echo json_encode(['status' => true]);
    }
}
