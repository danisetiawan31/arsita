<?php defined('BASEPATH') or exit('No direct script access allowed');

class Jadwal extends CI_Controller
{
    protected $db_siap;
    public function __construct()
    {
        parent::__construct();
        // Proteksi admin
        // if (!$this->session->userdata('admin_login')) {
        //     redirect('admin/login');
        // }

        if (!in_array($this->session->userdata('role'), ['admin', 'user'])) {
            redirect('admin/login');
        }

        $this->load->model('Jadwal_model');

        // database SIAP
        $this->db_siap  = $this->load->database('siap', TRUE);
    }

    private function parse_positive_int($value, $min = 1, $max = PHP_INT_MAX)
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $int = (int) $value;
            if ($int >= $min && $int <= $max) {
                return $int;
            }
        }
        return null;
    }

    private function read_filter_params()
    {
        $bulan = $this->parse_positive_int($this->input->get('bulan'), 1, 12) ?? (int) date('m');
        $tahun = $this->parse_positive_int($this->input->get('tahun'), 2000, 2100) ?? (int) date('Y');
        $page  = $this->parse_positive_int($this->input->get('page'), 1) ?? 1;
        $divisi_id  = $this->parse_positive_int($this->input->get('divisi'), 1);
        $pegawai_id = $this->parse_positive_int($this->input->get('pegawai'), 1);

        return [$bulan, $tahun, $page, $divisi_id, $pegawai_id];
    }

    public function index()
    {
        [$bulan, $tahun, $page, $divisi_id, $pegawai_id] = $this->read_filter_params();
        $limit = 10; // jumlah karyawan per halaman
        $offset = ($page - 1) * $limit;

        // ambil total karyawan (untuk pagination)
        $this->db_siap->from('karyawan');
        $this->db_siap->where('st_aktif', 1);
        if ($divisi_id) $this->db_siap->where('divisiid', $divisi_id);
        if ($pegawai_id) $this->db_siap->where('karyawanid', $pegawai_id);
        $total_karyawan = $this->db_siap->count_all_results();

        // ambil data karyawan per page
        $this->db_siap->from('karyawan');
        $this->db_siap->where('st_aktif', 1);
        if ($divisi_id) $this->db_siap->where('divisiid', $divisi_id);
        if ($pegawai_id) $this->db_siap->where('karyawanid', $pegawai_id);
        $this->db_siap->limit($limit, $offset);
        $karyawan = $this->db_siap->get()->result();

        $data['karyawan'] = $karyawan;
        $data['bulan'] = $bulan;
        $data['tahun'] = $tahun;
        $data['page'] = $page;
        $data['limit'] = $limit;
        $data['total_karyawan'] = $total_karyawan;
        $data['selected_divisi']  =  $divisi_id;
        $data['selected_pegawai'] =  $pegawai_id;

        $this->load->view('admin/jadwal', $data);
    }

    public function ajax_list()
    {
        [$bulan, $tahun, $page, $divisi_id, $pegawai_id] = $this->read_filter_params();
        $shiftRaw = $this->input->get('shift');
        $shift = is_string($shiftRaw) && trim($shiftRaw) !== '' ? trim($shiftRaw) : null;
        $limit = 10;
        $offset = ($page - 1) * $limit;

        // ambil total karyawan sesuai filter (untuk pagination)
        $this->db_siap->from('karyawan');
        $this->db_siap->where('st_aktif', 1);
        if ($divisi_id) $this->db_siap->where('divisiid', $divisi_id);
        if ($pegawai_id) $this->db_siap->where('karyawanid', $pegawai_id);
        $this->db_siap->order_by('nama_asli', 'ASC');
        $total_karyawan = $this->db_siap->count_all_results();

        // ambil karyawan per page
        $this->db_siap->from('karyawan');
        $this->db_siap->where('st_aktif', 1);
        if ($divisi_id) $this->db_siap->where('divisiid', $divisi_id);
        if ($pegawai_id) $this->db_siap->where('karyawanid', $pegawai_id);
        $this->db_siap->order_by('nama_asli', 'ASC');
        $this->db_siap->limit($limit, $offset);
        $karyawan = $this->db_siap->get()->result();

        $firstDay = sprintf('%04d-%02d-01', $tahun, $bulan);
        $lastDay  = date('Y-m-t', strtotime($firstDay));

        // ambil jadwal tiap karyawan sesuai bulan, tahun, shift
        foreach ($karyawan as &$k) {
            $this->db->from('jadwal_kerja');
            $this->db->where('karyawan_id', $k->karyawanid);
            $this->db->where('MONTH(tanggal)', $bulan);
            $this->db->where('YEAR(tanggal)', $tahun);
            if ($shift) $this->db->where('shift', $shift);
            $jadwal = $this->db->get()->result();
            $k->jadwal = $jadwal; // tambahkan jadwal ke object karyawan

            // ================= AMBIL CUTI KARYAWAN =================
            $this->db->from('cuti');
            $this->db->where('karyawan_id', $k->karyawanid);
            $this->db->where('status', 'Disetujui');

            // cuti yang overlap bulan & tahun aktif
            $this->db->where('tgl_mulai <=', $lastDay);
            $this->db->where('tgl_selesai >=', $firstDay);

            $cuti = $this->db->get()->result();
            $k->cuti = $cuti;
        }
        unset($k);

        $data = [
            'karyawan' => $karyawan,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'shift' => $shift,
            'page' => $page,
            'limit' => $limit,
            'total_karyawan' => $total_karyawan
        ];

        $this->load->view('admin/jadwal_table', $data);
    }

    public function ajax_jumlah_hari()
    {
        $karyawan_id = $this->parse_positive_int($this->input->get('karyawan_id'), 1);
        $bulan = $this->parse_positive_int($this->input->get('bulan'), 1, 12);
        $tahun = $this->parse_positive_int($this->input->get('tahun'), 2000, 2100);
        $shiftRaw = $this->input->get('shift');
        $shift = is_string($shiftRaw) && trim($shiftRaw) !== '' ? trim($shiftRaw) : null;

        if (!$karyawan_id || !$bulan || !$tahun) {
            echo json_encode(['status' => false]);
            return;
        }

        $this->db->select('COUNT(DISTINCT tanggal) as total');
        $this->db->from('jadwal_kerja');
        $this->db->where('karyawan_id', $karyawan_id);
        $this->db->where('MONTH(tanggal)', $bulan);
        $this->db->where('YEAR(tanggal)', $tahun);
        if ($shift) $this->db->where('shift', $shift);

        $row = $this->db->get()->row();

        echo json_encode([
            'status' => true,
            'total'  => (int) ($row->total ?? 0)
        ]);
    }


    // Cari divisi (untuk Select2)
    public function search_divisi()
    {
        $q = $this->input->get('q') ?: '';
        $divisi = $this->db_siap
            ->from('divisi')
            ->where('st_aktif', 1)
            ->like('namadiv', $q)
            ->get()
            ->result();

        $results = [];
        foreach ($divisi as $d) {
            $results[] = ['id' => $d->divisiid, 'text' => $d->namadiv];
        }

        echo json_encode($results);
    }

    // Cari pegawai (untuk Select2)
    public function search_pegawai()
    {
        $q = $this->input->get('q') ?: '';
        $divisi_id = $this->input->get('divisi') ?: null;
        $page = $this->input->get('page') ?: 1;
        $limit = 20;
        $offset = ($page - 1) * $limit;

        $this->db_siap->like('nama_asli', $q);
        $this->db_siap->where('st_aktif', 1);
        if ($divisi_id) $this->db_siap->where('divisiid', $divisi_id);

        $total = $this->db_siap->count_all_results('karyawan', false); // tanpa reset query
        $this->db_siap->limit($limit, $offset);
        $pegawai = $this->db_siap->get()->result();

        $results = [];
        foreach ($pegawai as $p) {
            $results[] = ['id' => $p->karyawanid, 'text' => $p->nama_asli];
        }

        echo json_encode([
            'results' => $results,
            'pagination' => ['more' => ($offset + $limit) < $total]
        ]);
    }

    // Ambil divisi berdasarkan ID (untuk preload Select2)
    public function get_divisi($id)
    {
        $divisi = $this->db_siap->get_where('divisi', ['divisiid' => $id])->row();
        if ($divisi) {
            echo json_encode(['id' => $divisi->divisiid, 'text' => $divisi->namadiv]);
        } else {
            echo json_encode([]);
        }
    }

    // Ambil pegawai berdasarkan ID (untuk preload Select2)
    public function get_pegawai($id)
    {
        $pegawai = $this->db_siap->get_where('karyawan', ['karyawanid' => $id])->row();
        if ($pegawai) {
            echo json_encode(['id' => $pegawai->karyawanid, 'text' => $pegawai->nama_asli]);
        } else {
            echo json_encode([]);
        }
    }

    public function get_by_id($id)
    {
        $jadwal = $this->Jadwal_model->get_by_id($id);
        if (!$jadwal) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(null));
        }

        // Ambil karyawan & divisi
        $karyawan = $this->db_siap->get_where('karyawan', ['karyawanid' => $jadwal->karyawan_id])->row();
        $divisi = $this->db_siap->get_where('divisi', ['divisiid' => $jadwal->divisi_id])->row();

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'id'        => $jadwal->id,
                'tanggal'   => $jadwal->tanggal,
                'shift'     => $jadwal->shift,
                'divisi_id' => $jadwal->divisi_id,  // Tambahkan ini
                'nama_asli' => $karyawan->nama_asli ?? '',
                'namadiv'   => $divisi->namadiv ?? ''
            ]));
    }


    public function save()
    {
        $karyawan_id = $this->input->post('karyawan_id');
        $tanggal     = $this->input->post('tanggal');
        $shift       = $this->input->post('shift');
        $user_id = $this->session->userdata('admin_login');

        // ambil karyawan dari db_siap
        $karyawan = $this->db_siap->get_where('karyawan', ['karyawanid' => $karyawan_id])->row();
        if (!$karyawan) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(['success' => false, 'message' => 'Karyawan tidak ditemukan']));
        }

        // ambil divisi
        $divisi = $this->db_siap->get_where('divisi', ['divisiid' => $karyawan->divisiid])->row();
        if (!$divisi) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(['success' => false, 'message' => 'Divisi tidak ditemukan']));
        }

        // ambil jam shift dari divisi
        $jamShift = $divisi->{'shift' . $shift};
        if (!$jamShift) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(['success' => false, 'message' => 'Shift belum diset di divisi']));
        }

        [$jam_masuk, $jam_pulang] = explode('-', $jamShift);

        $data = [
            'karyawan_id' => $karyawan_id,
            'divisi_id'   => $karyawan->divisiid,
            'tanggal'     => $tanggal,
            'shift'       => $shift,
            'created_by'   => $user_id,
            'jam_masuk'   => $jam_masuk,
            'jam_pulang'  => $jam_pulang
        ];

        $saved = $this->Jadwal_model->save($data);

        if (!$saved) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(['success' => false, 'message' => 'Jadwal sudah ada di tanggal tersebut']));
        }

        // Jika berhasil
        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(['success' => true]));
    }

    public function get_shift_by_divisi($id)
    {
        $divisi = $this->db_siap->get_where('divisi', ['divisiid' => $id])->row();
        if (!$divisi) {
            echo json_encode(['shift1' => null, 'shift2' => null, 'shift3' => null]);
            return;
        }
        echo json_encode([
            'shift1' => $divisi->shift1,
            'shift2' => $divisi->shift2,
            'shift3' => $divisi->shift3
        ]);
    }


    public function update()
    {
        $id    = $this->input->post('id');
        $shift = $this->input->post('shift');

        $jadwal = $this->Jadwal_model->get_by_id($id);
        if (!$jadwal) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'success' => false,
                    'message' => 'Jadwal tidak ditemukan'
                ]));
        }

        $divisi = $this->db_siap
            ->get_where('divisi', ['divisiid' => $jadwal->divisi_id])
            ->row();

        if (!$divisi) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'success' => false,
                    'message' => 'Divisi tidak ditemukan'
                ]));
        }

        $jamShift = $divisi->{'shift' . $shift};
        if (!$jamShift) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'success' => false,
                    'message' => 'Shift belum diset di divisi'
                ]));
        }

        [$jam_masuk, $jam_pulang] = explode('-', $jamShift);

        $this->Jadwal_model->update($id, [
            'shift'      => $shift,
            'jam_masuk'  => $jam_masuk,
            'jam_pulang' => $jam_pulang,
            'updated_at' => date('Y-m-d H:i:s')
        ]);

        // Kembalikan JSON sukses
        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'success' => true,
                'message' => 'Jadwal berhasil diperbarui'
            ]));
    }

    public function delete()
    {
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Method Not Allowed', 405);
            return;
        }

        $id = $this->input->post('id');

        $jadwal = $this->Jadwal_model->get_by_id($id);
        if (!$jadwal) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'success' => false,
                    'message' => 'Jadwal tidak ditemukan'
                ]));
        }

        $this->Jadwal_model->delete($id);

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'success' => true,
                'message' => 'Jadwal berhasil dihapus'
            ]));
    }
}
