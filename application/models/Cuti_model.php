<?php defined('BASEPATH') or exit('No direct script access allowed');

class Cuti_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }
        $this->db_siap = $this->load->database('siap', TRUE);
    }

    protected $table = 'cuti';

    public function insert($data)
    {
        return $this->db->insert($this->table, $data);
    }

    public function update_by_id($id, $data)
    {
        return $this->db
            ->where('id', $id)
            ->update($this->table, $data);
    }

    public function check_duplicate($karyawan_id, $tgl_mulai, $tgl_selesai)
    {
        $this->db->from($this->table);
        $this->db->where('karyawan_id', $karyawan_id);
        $this->db->where('tgl_mulai <=', $tgl_selesai);
        $this->db->where('tgl_selesai >=', $tgl_mulai);

        return $this->db->count_all_results() > 0;
    }

    public function get_data(
        $tgl_awal = null,
        $tgl_akhir = null,
        $divisi = null,
        $pegawai = null,
        $status = null,
        $tipe_cuti = null,
        $limit = 10,
        $offset = 0
    ) {
        // =========================
        // FILTER DIVISI (AMBIL ID PEGAWAI)
        // =========================
        $pegawaiDivisi = [];

        if ($divisi) {
            $this->db_siap
                ->select('karyawanid')
                ->from('karyawan')
                ->where('divisiid', $divisi);

            $pegawaiDivisi = array_column(
                $this->db_siap->get()->result_array(),
                'karyawanid'
            );

            // Kalau divisi dipilih tetapi tidak ada pegawai, hasil kosong.
            if (empty($pegawaiDivisi)) {
                return [
                    'total' => 0,
                    'rows'  => []
                ];
            }
        }

        // =========================
        // QUERY CUTI
        // =========================
        $this->db->from('cuti c');

        if ($tgl_awal) {
            $this->db->where('c.created_at >=', $tgl_awal . ' 00:00:00');
        }

        if ($tgl_akhir) {
            $this->db->where('c.created_at <=', $tgl_akhir . ' 23:59:59');
        }

        if ($pegawai) {
            $this->db->where('c.karyawan_id', $pegawai);
        }

        if ($status) {
            $this->db->where('c.status', $status);
        }

        if ($divisi) {
            $this->db->where_in('c.karyawan_id', $pegawaiDivisi);
        }

        if ($tipe_cuti) {
            $this->db->where('c.tipe_cuti', $tipe_cuti);
        }

        $total = $this->db->count_all_results('', false);

        $cuti_rows = $this->db
            ->order_by('c.created_at', 'desc')
            ->limit($limit, $offset)
            ->get()
            ->result();

        // =========================
        // AMBIL DATA KARYAWAN & DIVISI
        // =========================
        $karyawan_ids = array_column($cuti_rows, 'karyawan_id');
        $karyawan_map = [];

        if (!empty($karyawan_ids)) {
            $this->db_siap
                ->select('karyawanid, nama, divisiid')
                ->from('karyawan')
                ->where_in('karyawanid', $karyawan_ids);

            foreach ($this->db_siap->get()->result() as $karyawan) {
                $karyawan_map[$karyawan->karyawanid] = $karyawan;
            }
        }

        $divisi_map = [];
        $divisi_ids = array_unique(array_column($karyawan_map, 'divisiid'));

        if (!empty($divisi_ids)) {
            $this->db_siap
                ->select('divisiid, namadiv')
                ->from('divisi')
                ->where_in('divisiid', $divisi_ids);

            foreach ($this->db_siap->get()->result() as $data_divisi) {
                $divisi_map[$data_divisi->divisiid] = $data_divisi->namadiv;
            }
        }

        foreach ($cuti_rows as &$row) {
            $karyawan = $karyawan_map[$row->karyawan_id] ?? null;

            $row->nama = $karyawan->nama ?? '-';
            $row->namadiv = $divisi_map[$karyawan->divisiid ?? null] ?? '-';
            $row->alasan_ditolak = $row->alasan_ditolak ?? '';
        }
        unset($row);

        return [
            'total' => $total,
            'rows'  => $cuti_rows
        ];
    }
}
