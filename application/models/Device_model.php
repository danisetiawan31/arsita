<?php defined('BASEPATH') or exit('No direct script access allowed');

class Device_model extends CI_Model
{
    protected $db_siap;

    public function __construct()
    {
        parent::__construct();
        $this->db_siap = $this->load->database('siap', TRUE);
    }

    // =====================================================
    // 1️⃣ KARYAWAN ID SESUAI FILTER
    // =====================================================
    private function get_karyawan_ids($karyawanId = null, $divisiId = null)
    {
        $this->db_siap->select('karyawanid')->from('karyawan');

        if ($karyawanId) {
            $this->db_siap->where('karyawanid', $karyawanId);
        }

        if ($divisiId) {
            $this->db_siap->where('divisiid', $divisiId);
        }

        return array_column(
            $this->db_siap->get()->result_array(),
            'karyawanid'
        );
    }

    // =====================================================
    // 2️⃣ KARYAWAN MAP
    // =====================================================
    private function get_karyawan_map($karyawanIds)
    {
        if (!$karyawanIds) return [];

        $rows = $this->db_siap
            ->select('k.karyawanid, k.nama, d.namadiv')
            ->from('karyawan k')
            ->join('divisi d', 'd.divisiid = k.divisiid', 'left')
            ->where_in('k.karyawanid', $karyawanIds)
            ->get()
            ->result();

        $map = [];
        foreach ($rows as $r) {
            $map[$r->karyawanid] = $r;
        }

        return $map;
    }

    // =====================================================
    // 3️⃣ KARYAWAN YANG SUDAH TERDAFTAR DEVICE
    // =====================================================
    private function get_registered_ids($karyawanIds)
    {
        if (!$karyawanIds) return [];

        return array_column(
            $this->db
                ->select('DISTINCT(karyawan_id)')
                ->where_in('karyawan_id', $karyawanIds)
                ->get('user_devices')
                ->result_array(),
            'karyawan_id'
        );
    }

    // =====================================================
    // 4️⃣ DATA UTAMA
    // =====================================================
    public function get_all_with_karyawan($karyawanId = null, $divisiId = null, $status = 'all', $limit = 10, $offset = 0)
    {
        $karyawanIds = $this->get_karyawan_ids($karyawanId, $divisiId);
        if (!$karyawanIds) return [];

        // FILTER STATUS
        if ($status === 'registered') {
            $karyawanIds = $this->get_registered_ids($karyawanIds);
        }

        if ($status === 'unregistered') {
            $registered = $this->get_registered_ids($karyawanIds);
            $karyawanIds = array_diff($karyawanIds, $registered);
        }

        if (!$karyawanIds) return [];

        // UNREGISTERED → TANPA user_devices
        if ($status === 'unregistered') {
            $slice = array_slice(array_values($karyawanIds), $offset, $limit);
            $map = $this->get_karyawan_map($slice);

            $rows = [];
            foreach ($slice as $id) {
                $r = new stdClass();
                $r->karyawan_id = $id;
                $r->device_id   = '-';
                $r->user_agent  = '-';
                $r->nama        = $map[$id]->nama ?? '-';
                $r->namadiv     = $map[$id]->namadiv ?? '-';
                $rows[] = $r;
            }
            return $rows;
        }

        // REGISTERED / ALL
        $devices = $this->db
            ->where_in('karyawan_id', $karyawanIds)
            ->limit($limit, $offset)
            ->get('user_devices')
            ->result();

        $map = $this->get_karyawan_map($karyawanIds);

        $rows = [];
        foreach ($devices as $d) {
            if (!isset($map[$d->karyawan_id])) continue;

            $r = new stdClass();
            $r->karyawan_id = $d->karyawan_id;
            $r->device_id   = $d->device_id;
            $r->user_agent  = $d->user_agent;
            $r->nama        = $map[$d->karyawan_id]->nama;
            $r->namadiv     = $map[$d->karyawan_id]->namadiv;
            $rows[] = $r;
        }

        return $rows;
    }

    // =====================================================
    // 5️⃣ COUNT
    // =====================================================
    public function count_all_with_karyawan($karyawanId = null, $divisiId = null, $status = 'all')
    {
        $karyawanIds = $this->get_karyawan_ids($karyawanId, $divisiId);
        if (!$karyawanIds) return 0;

        if ($status === 'registered') {
            return count($this->get_registered_ids($karyawanIds));
        }

        if ($status === 'unregistered') {
            return count($karyawanIds) - count($this->get_registered_ids($karyawanIds));
        }

        return $this->db
            ->where_in('karyawan_id', $karyawanIds)
            ->count_all_results('user_devices');
    }

    // =====================================================
    public function search_divisi($q)
    {
        return $this->db_siap
            ->select('divisiid as id, namadiv as text')
            ->where('st_aktif', 1)
            ->like('namadiv', $q)
            ->limit(20)
            ->get('divisi')
            ->result();
    }

    public function delete_by_karyawan($karyawanId)
    {
        $ok = $this->db
            ->where('karyawan_id', $karyawanId)
            ->delete('user_devices');

        if ($ok) {
            // The Android app logs in again on its new device.
            $this->load->library('Android_sessions');
            $this->android_sessions->revoke($karyawanId);
        }

        return $ok;
    }
}
