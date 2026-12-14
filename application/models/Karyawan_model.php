<?php defined('BASEPATH') or exit('No direct script access allowed');

class Karyawan_model extends CI_Model
{

    protected $db_siap;

    public function __construct()
    {
        parent::__construct();
        $this->db_siap = $this->load->database('siap', TRUE);
        date_default_timezone_set('Asia/Jakarta');
    }

    public function find_by_pin($pin)
    {
        // Hitung SHA256 dari PIN input
        $sha_pin = hash('sha256', $pin);

        // Query kandidat user langsung dari DB
        $candidate = $this->db_siap
            ->where('pin_sha256', $sha_pin)
            ->get('karyawan')
            ->row();

        // Jika ada kandidat, verifikasi bcrypt
        if ($candidate && password_verify($pin, $candidate->pin)) {
            return $candidate;
        }

        // Kalau tidak ada yang cocok
        return null;
    }

    public function get_tipe_pegawai_by_id($tipe_pegawai_id)
    {
        if (!$tipe_pegawai_id) return null;

        return $this->db_siap
            ->select('ket_tipe_pegawai')
            ->get_where('tipe_pegawai', ['tipe_pegawai_id' => (int) $tipe_pegawai_id])
            ->row();
    }

    public function save_token($id, $token)
    {
        return $this->db_siap
            ->where('karyawanid', $id)
            ->update('karyawan', ['token' => $token]);
    }

    /**
     * Ambil data karyawan berdasarkan ID
     */

    public function get_by_id($karyawan_id)
    {
        if (!$karyawan_id) return null;

        return $this->db_siap
            ->select('
                karyawanid,
                nip,
                nama,
                divisiid,
                jabatan,
                status_pegawai
            ')
            ->from('karyawan')
            ->where('karyawanid', $karyawan_id)
            ->limit(1)
            ->get()
            ->row();
    }
    public function get_jumlah_karyawan()
    {
        $query = $this->db_siap->query(" SELECT SUM(CASE WHEN status_pegawai = 'PNS' THEN 1 ELSE 0 END) AS PNS, 
        SUM(CASE WHEN status_pegawai = 'BLU' THEN 1 ELSE 0 END) AS BLU, 
        SUM(CASE WHEN status_pegawai = 'THL' THEN 1 ELSE 0 END) AS THL, 
        SUM(CASE WHEN status_pegawai IS NULL THEN 1 ELSE 0 END) AS ZRO, 
        SUM(CASE WHEN status_pegawai = 'OUTSOURCING' THEN 1 ELSE 0 END) AS OUTSOURCING 
        FROM karyawan WHERE st_aktif = 1 ");

        $row = $query->row_array();

        return [
            'PNS'         => (int) $row['PNS'],
            'BLU'         => (int) $row['BLU'],
            'THL'         => (int) $row['THL'],
            'OUTSOURCING' => (int) $row['OUTSOURCING'],
            'ZRO' => (int) $row['ZRO']
        ];
    }
    public function is_shift_malam_now($user_id)
    {
        $row = $this->db_siap
            ->select('d.shift3')
            ->from('karyawan k')
            ->join('divisi d', 'd.divisiid = k.divisiid', 'left')
            ->where('k.karyawanid', $user_id)
            ->limit(1)
            ->get()
            ->row();

        if (!$row || empty($row->shift3)) {
            return false; // divisi tanpa shift malam
        }

        [$start, $end] = explode('-', $row->shift3);
        $now = date('H:i');

        // shift lintas tanggal (malam)
        if ($end < $start) {
            return ($now >= $start || $now < $end);
        }

        return false;
    }

    public function reset_pin($userId, $pin_sha256, $pin_bcrypt)
    {
        return $this->db_siap
            ->where('karyawanid', $userId)
            ->update('karyawan', [
                'pin_sha256'     => $pin_sha256,
                'pin'            => $pin_bcrypt
            ]);
    }

    public function search_karyawan($keyword)
    {
        return $this->db_siap
            ->select('karyawanid AS id, nama AS text')
            ->where('st_aktif', 1)
            ->like('nama', $keyword)
            ->limit(20)
            ->get('karyawan')
            ->result();
    }
}
