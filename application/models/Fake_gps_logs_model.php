<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Fake_gps_logs_model extends CI_Model
{
    protected $table = 'fake_gps_logs';
    protected $db_siap;

    public function __construct()
    {
        parent::__construct();
        $this->db_siap = $this->load->database('siap', TRUE);
    }

    public function get_filtered($filters = [], $limit = null, $offset = null)
    {
        $db = $this->db;

        if (!empty($filters['divisi_id'])) {
            $karyawan_ids = $this->db_siap
                ->select('karyawanid')
                ->from('karyawan')
                ->where('divisiid', $filters['divisi_id'])
                ->get()
                ->result_array();
            $karyawan_ids = array_column($karyawan_ids, 'karyawanid');
            if (empty($karyawan_ids)) return [];
            $db->where_in('karyawan_id', $karyawan_ids);
        }

        if (!empty($filters['karyawan_id'])) $db->where('karyawan_id', $filters['karyawan_id']);
        if (!empty($filters['provider'])) $db->where('provider', $filters['provider']);
        if (!empty($filters['score'])) $db->where('score', $filters['score']);
        if (!empty($filters['date_from'])) $db->where('created_at >=', $filters['date_from'] . ' 00:00:00');
        if (!empty($filters['date_to'])) $db->where('created_at <=', $filters['date_to'] . ' 23:59:59');

        $db->order_by('created_at', 'DESC');

        if ($limit !== null) $db->limit($limit, $offset);

        return $db->get($this->table)->result();
    }

    public function count_filtered($filters = [])
    {
        $db = $this->db;

        if (!empty($filters['divisi_id'])) {
            $karyawan_ids = $this->db_siap
                ->select('karyawanid')
                ->from('karyawan')
                ->where('divisiid', $filters['divisi_id'])
                ->get()
                ->result_array();
            $karyawan_ids = array_column($karyawan_ids, 'karyawanid');
            if (empty($karyawan_ids)) return 0;
            $db->where_in('karyawan_id', $karyawan_ids);
        }

        if (!empty($filters['karyawan_id'])) $db->where('karyawan_id', $filters['karyawan_id']);
        if (!empty($filters['provider'])) $db->where('provider', $filters['provider']);
        if (!empty($filters['score'])) $db->where('score', $filters['score']);
        if (!empty($filters['date_from'])) $db->where('created_at >=', $filters['date_from'] . ' 00:00:00');
        if (!empty($filters['date_to'])) $db->where('created_at <=', $filters['date_to'] . ' 23:59:59');

        return $db->count_all_results($this->table);
    }
}
