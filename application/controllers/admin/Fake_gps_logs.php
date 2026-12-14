<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Fake_gps_logs extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }

        $this->db_siap = $this->load->database('siap', TRUE);
        $this->load->model('Fake_gps_logs_model');
    }

    public function index()
    {
        $filters = [
            'karyawan_id' => $this->input->get('karyawan_id', TRUE),
            'divisi_id'   => $this->input->get('divisi_id', TRUE),
            'provider'    => $this->input->get('provider', TRUE),
            'score'       => $this->input->get('score', TRUE),
            'date_from'   => $this->input->get('date_from', TRUE),
            'date_to'     => $this->input->get('date_to', TRUE),
        ];

        $per_page = 10;
        $page = (int)$this->input->get('page') ?: 1;
        $offset = ($page - 1) * $per_page;

        // Ambil logs
        $logs = $this->Fake_gps_logs_model->get_filtered($filters, $per_page, $offset);
        $total_logs = $this->Fake_gps_logs_model->count_filtered($filters);
        $total_pages = ceil($total_logs / $per_page);

        // Mapping karyawan untuk logs
        $karyawan_ids = array_unique(array_column($logs, 'karyawan_id'));
        $karyawan_map = [];
        if (!empty($karyawan_ids)) {
            $result = $this->db_siap
                ->select('karyawanid, nama_asli')
                ->from('karyawan')
                ->where_in('karyawanid', $karyawan_ids)
                ->get()
                ->result();
            foreach ($result as $row) {
                $karyawan_map[$row->karyawanid] = $row->nama_asli; // ✅ fix
            }
        }

        // Dropdown karyawan & divisi
        $karyawan_list = $this->db_siap
            ->select('karyawanid, nama_asli')
            ->from('karyawan')
            ->where('st_aktif', 1)
            ->order_by('nama_asli', 'ASC')
            ->get()->result();

        $divisi_list = $this->db_siap
            ->select('divisiid, namadiv')
            ->from('divisi')
            ->order_by('namadiv', 'ASC')
            ->get()->result();

        // Ambil blacklist aktif
        $blacklist = $this->db
            ->order_by('created_at', 'DESC')
            ->get('fake_gps_blacklist')
            ->result();

        $blacklist_karyawan_ids = array_column($blacklist, 'karyawan_id');
        $blacklist_karyawan_map = [];
        if (!empty($blacklist_karyawan_ids)) {
            $karyawan_data = $this->db_siap
                ->select('karyawanid, nama_asli')
                ->from('karyawan')
                ->where_in('karyawanid', $blacklist_karyawan_ids)
                ->get()
                ->result();
            foreach ($karyawan_data as $k) {
                $blacklist_karyawan_map[$k->karyawanid] = $k->nama_asli;
            }
        }

        $data = [
            'filters'           => $filters,
            'logs'              => $logs,
            'karyawan_map'      => $karyawan_map,
            'karyawan_list'     => $karyawan_list,
            'divisi_list'       => $divisi_list,
            'current_page'      => $page,
            'per_page'          => $per_page,
            'total_pages'       => $total_pages,
            'blacklist'         => $blacklist,
            'blacklist_map'     => $blacklist_karyawan_map
        ];

        $this->load->view('admin/fake_gps_logs', $data);
    }

    public function ajax_list()
    {
        $filters = [
            'karyawan_id' => $this->input->get('karyawan_id', TRUE),
            'divisi_id'   => $this->input->get('divisi_id', TRUE),
            'provider'    => $this->input->get('provider', TRUE),
            'score'       => $this->input->get('score', TRUE),
            'date_from'   => $this->input->get('date_from', TRUE),
            'date_to'     => $this->input->get('date_to', TRUE),
        ];

        $per_page = 10;
        $page = (int)$this->input->get('page') ?: 1;
        $offset = ($page - 1) * $per_page;

        $logs = $this->Fake_gps_logs_model->get_filtered($filters, $per_page, $offset);
        $total_logs = $this->Fake_gps_logs_model->count_filtered($filters);
        $total_pages = ceil($total_logs / $per_page);

        // Mapping karyawan logs
        $karyawan_ids = array_unique(array_column($logs, 'karyawan_id'));
        $karyawan_map = [];
        if (!empty($karyawan_ids)) {
            $result = $this->db_siap
                ->select('karyawanid, nama_asli')
                ->from('karyawan')
                ->where_in('karyawanid', $karyawan_ids)
                ->get()
                ->result();
            foreach ($result as $row) {
                $karyawan_map[$row->karyawanid] = $row->nama_asli; // ✅ fix
            }
        }

        $data = [
            'logs'          => $logs,
            'karyawan_map'  => $karyawan_map,
            'current_page'  => $page,
            'per_page'      => $per_page,
            'total_pages'   => $total_pages
        ];

        $this->load->view('admin/fake_gps_logs_table', $data);
    }

    public function get_karyawan_by_divisi()
    {
        $divisi_id = $this->input->get('divisi_id', TRUE);
        $q = $this->input->get('q', TRUE);

        $this->db_siap->select('karyawanid, nama_asli')
                        ->from('karyawan')
                        ->where('st_aktif', 1);
        if (!empty($divisi_id)) $this->db_siap->where('divisiid', $divisi_id);
        if (!empty($q)) $this->db_siap->like('nama_asli', $q);
        $this->db_siap->order_by('nama_asli', 'ASC');

        $karyawans = $this->db_siap->get()->result();
        echo json_encode($karyawans);
    }

    public function search_divisi()
    {
        $term = $this->input->get('q', TRUE);
        $divisi = $this->db_siap
            ->select('divisiid AS id, namadiv AS text')
            ->from('divisi')
            ->where('st_aktif', 1)
            ->like('namadiv', $term)
            ->order_by('namadiv', 'ASC')
            ->get()
            ->result();
        echo json_encode($divisi);
    }

    public function unblock($id)
    {
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Method Not Allowed', 405);
            return;
        }

        if (!$this->session->userdata('admin_login')) {
            echo json_encode(['status' => false, 'message' => 'Akses ditolak']);
            return;
        }

        $this->db->where('id', $id)->update('fake_gps_blacklist', ['is_active' => 0]);
        echo json_encode(['status' => true, 'message' => 'Blokir berhasil dibuka']);
    }
}
