<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Presensi_manual_model extends CI_Model
{
    /* ================= GET DATA ================= */
    public function get_data($tgl_awal, $tgl_akhir, $divisi, $pegawai, $limit = 20, $offset = 0)
    {
        $this->db
            ->select('a.karyawan_id, k.nama, d.namadiv, DATE(a.scanned_at) as tanggal,
                      MAX(CASE WHEN a.status = "masuk" THEN a.scanned_at END) AS jam_masuk,
                      MAX(CASE WHEN a.status = "pulang" THEN a.scanned_at END) AS jam_pulang,
                      MAX(a.reason) AS keterangan')
            ->from('attendance a')
            ->join('karyawan k', 'k.karyawanid = a.karyawan_id')
            ->join('divisi d', 'd.divisiid = k.divisiid')
            ->where('a.type', 'manual')
            ->group_by('a.karyawan_id, DATE(a.scanned_at)');

        if ($tgl_awal) {
            $this->db->where('DATE(a.scanned_at) >=', $tgl_awal);
        }

        if ($tgl_akhir) {
            $this->db->where('DATE(a.scanned_at) <=', $tgl_akhir);
        }

        if ($divisi) {
            $this->db->where('k.divisiid', $divisi);
        }

        if ($pegawai) {
            $this->db->where('a.karyawan_id', $pegawai);
        }

        $total = $this->db->count_all_results('', false); // false supaya query tidak direset
        $data  = $this->db->order_by('tanggal', 'DESC')
            ->limit($limit, $offset)
            ->get()
            ->result();

        return ['total' => $total, 'rows' => $data];
    }

    /* ================= INSERT ================= */
    public function insert_manual($data)
    {
        $this->db->insert('attendance', $data);
    }
}
