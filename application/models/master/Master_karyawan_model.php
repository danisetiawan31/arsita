<?php defined('BASEPATH') or exit('No direct script access allowed');

// Own class name: models/Karyawan_model.php also declares Karyawan_model, and PHP keeps only one.
class Master_karyawan_model extends CI_Model
{
    protected $db_siap;
    protected $db_absen;

    public function __construct()
    {
        parent::__construct();

        $this->db_siap  = $this->load->database('siap', TRUE);
        $this->db_absen = $this->load->database('default', TRUE);
    }

    private function karyawan_public_select()
    {
        return "k.karyawanid, k.nip, k.nama, k.nama_asli, k.divisiid, k.jabatan, k.status_pegawai, k.tipe_pegawai_id, k.st_aktif, k.email, k.telpon, k.tgllahir, k.jeniskelamin, k.keterangan_nonaktif, k.tgl_nonaktif, CASE WHEN (k.pin IS NOT NULL AND k.pin <> '') OR (k.mpin IS NOT NULL AND k.mpin <> '') THEN 1 ELSE 0 END AS has_pin, d.namadiv";
    }

    public function get_karyawan(
        $nama = null,
        $divisi = null,
        $status = null,
        $st_aktif = null,
        $tipe_pegawai_id = null,
        $limit = null,
        $start = null
    ) {
        $this->db_siap->select($this->karyawan_public_select(), false);
        $this->db_siap->from('karyawan k');
        $this->db_siap->join('divisi d', 'd.divisiid = k.divisiid', 'left');
        if ($st_aktif !== null && $st_aktif !== '') {
            $this->db_siap->where('k.st_aktif', $st_aktif);
        } else {
            $this->db_siap->where('k.st_aktif', 1); // default
        }

        if ($nama) {
            $this->db_siap->like('k.nama', $nama);
        }

        if ($divisi) {
            $this->db_siap->where('k.divisiid', $divisi);
        }

        if ($status) {
            $this->db_siap->where('k.status_pegawai', $status);
        }

        if ($tipe_pegawai_id !== null && $tipe_pegawai_id !== '') {
            $this->db_siap->where(
                'k.tipe_pegawai_id',
                (int) $tipe_pegawai_id
            );
        }

        if ($limit !== null) {
            $this->db_siap->limit($limit, $start);
        }

        return $this->db_siap->get()->result();
    }

    public function total_karyawan()
    {
        $this->db_siap->where('st_aktif', 1);
        return $this->db_siap->count_all_results('karyawan');
    }

    public function total_karyawan_non_aktif()
    {
        $this->db_siap->where('st_aktif', 0);
        return $this->db_siap->count_all_results('karyawan');
    }

    public function count_karyawan(
        $nama = null,
        $divisi = null,
        $status = null,
        $st_aktif = null,
        $tipe_pegawai_id = null
    ) {
        $this->db_siap->from('karyawan k');

        if ($st_aktif !== null && $st_aktif !== '') {
            $this->db_siap->where('k.st_aktif', $st_aktif);
        } else {
            $this->db_siap->where('k.st_aktif', 1);
        }

        if ($nama) {
            $this->db_siap->like('k.nama', $nama);
        }

        if ($divisi) {
            $this->db_siap->where('k.divisiid', $divisi);
        }

        if ($status) {
            $this->db_siap->where('k.status_pegawai', $status);
        }

        if ($tipe_pegawai_id !== null && $tipe_pegawai_id !== '') {
            $this->db_siap->where(
                'k.tipe_pegawai_id',
                (int) $tipe_pegawai_id
            );
        }

        return $this->db_siap->count_all_results();
    }

    public function get_status_list()
    {
        // $this->db_siap->select('status_pegawai');
        // $this->db_siap->from('karyawan');
        // $this->db_siap->where('st_aktif', 1);
        // $this->db_siap->group_by('status_pegawai');
        // $this->db_siap->order_by('status_pegawai', 'ASC');
        // return $this->db_siap->get()->result();

        return [
            (object)['status_pegawai' => 'PNS'],
            (object)['status_pegawai' => 'MAGANG'],
            (object)['status_pegawai' => 'PPPK'],
            (object)['status_pegawai' => 'BLU'],
            (object)['status_pegawai' => 'THL'],
            (object)['status_pegawai' => 'MOU'],
            (object)['status_pegawai' => 'OUTSOURCING'],
            (object)['status_pegawai' => 'MAGANG'],

        ];
    }

    public function get_tipe_pegawai()
    {
        return $this->db_absen
            ->order_by('tipe_pegawai_id', 'ASC')
            ->get('tipe_pegawai')
            ->result();
    }

    public function tipe_pegawai_exists($tipe_pegawai_id)
    {
        return $this->db_absen
            ->where('tipe_pegawai_id', (int) $tipe_pegawai_id)
            ->count_all_results('tipe_pegawai') > 0;
    }

    public function get_divisi()
    {
        return $this->db_siap->where('st_aktif', 1)
            ->get('divisi')
            ->result();
    }

    public function insert($data)
    {
        return $this->db_siap->insert('karyawan', $data);
    }

    public function update($id, $data)
    {
        $this->db_siap->where('karyawanid', $id);
        $ok = $this->db_siap->update('karyawan', $data);

        // A new PIN or a deactivation also ends the employee's Android sessions.
        if ($ok && (!empty($data['pin']) || (array_key_exists('st_aktif', $data) && (int) $data['st_aktif'] === 0))) {
            $this->revoke_android_sessions($id);
        }

        return $ok;
    }

    public function soft_delete($id)
    {
        $this->db_siap->where('karyawanid', $id);
        $ok = $this->db_siap->update('karyawan', ['st_aktif' => 0]);

        if ($ok) {
            $this->revoke_android_sessions($id);
        }

        return $ok;
    }

    private function revoke_android_sessions($id)
    {
        $this->load->library('Android_sessions');
        $this->android_sessions->revoke($id);
    }

    public function get_by_id($id)
    {
        return $this->db_siap
            ->select('karyawanid, nip, nama, nama_asli, divisiid, jabatan, status_pegawai, tipe_pegawai_id, st_aktif')
            ->get_where('karyawan', ['karyawanid' => $id])
            ->row();
    }

    public function cek_mpin($mpin, $exclude_id = null)
    {
        $this->db_siap->from('karyawan');
        $this->db_siap->where('mpin', $mpin);

        if ($exclude_id) {
            $this->db_siap->where('karyawanid !=', $exclude_id);
        }

        return $this->db_siap->count_all_results();
    }

    public function get_all_nama()
    {
        $this->db_siap->select('nama');
        $this->db_siap->from('karyawan');
        $this->db_siap->where('st_aktif', 1);
        $this->db_siap->group_by('nama');
        $this->db_siap->order_by('nama', 'ASC');

        return $this->db_siap->get()->result();
    }

    public function get_karyawan_nonaktif(
        $nama = null,
        $divisi = null,
        $status = null,
        $tipe_pegawai_id = null,
        $limit = null,
        $start = null
    ) {
        $this->db_siap->select($this->karyawan_public_select(), false);
        $this->db_siap->from('karyawan k');
        $this->db_siap->join('divisi d', 'd.divisiid = k.divisiid', 'left');

        // ✅ hanya non aktif
        $this->db_siap->group_start();
        $this->db_siap->where('k.st_aktif', 0);
        $this->db_siap->or_where('k.st_aktif IS NULL', null, false);
        $this->db_siap->group_end();

        if ($nama) {
            $this->db_siap->like('k.nama', $nama);
        }

        if ($divisi) {
            $this->db_siap->where('k.divisiid', $divisi);
        }

        if ($status) {
            $this->db_siap->where('k.status_pegawai', $status);
        }

        if ($tipe_pegawai_id !== null && $tipe_pegawai_id !== '') {
            $this->db_siap->where(
                'k.tipe_pegawai_id',
                (int) $tipe_pegawai_id
            );
        }

        if ($limit !== null) {
            $this->db_siap->limit($limit, $start);
        }

        return $this->db_siap->get()->result();
    }

    public function get_rekap_status_pegawai()
    {
        $query = $this->db_siap->query("
        SELECT
            SUM(CASE WHEN status_pegawai = 'PNS' THEN 1 ELSE 0 END) AS PNS,
            SUM(CASE WHEN status_pegawai = 'MAGANG' THEN 1 ELSE 0 END) AS MAGANG,
            SUM(CASE WHEN status_pegawai = 'PPPK' THEN 1 ELSE 0 END) AS PPPK,
            SUM(CASE WHEN status_pegawai = 'BLU' THEN 1 ELSE 0 END) AS BLU,
            SUM(CASE WHEN status_pegawai = 'THL' THEN 1 ELSE 0 END) AS THL,
            SUM(CASE WHEN status_pegawai = 'MOU' THEN 1 ELSE 0 END) AS MOU,
            SUM(CASE WHEN status_pegawai = 'OUTSOURCING' THEN 1 ELSE 0 END) AS OUTSOURCING,
            SUM(
                CASE
                    WHEN status_pegawai IS NULL
                         OR TRIM(status_pegawai) = ''
                    THEN 1
                    ELSE 0
                END
            ) AS BELUM_ADA_STATUS
        FROM karyawan
        WHERE st_aktif = 1
    ");

        $row = $query->row_array();

        return [
            'PNS'              => (int) $row['PNS'],
            'MAGANG'           => (int) $row['MAGANG'],
            'PPPK'             => (int) $row['PPPK'],
            'BLU'              => (int) $row['BLU'],
            'THL'              => (int) $row['THL'],
            'MOU'              => (int) $row['MOU'],
            'OUTSOURCING'      => (int) $row['OUTSOURCING'],
            'BELUM_ADA_STATUS' => (int) $row['BELUM_ADA_STATUS']
        ];
    }
}
