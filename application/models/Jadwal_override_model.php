<?php defined('BASEPATH') or exit('No direct script access allowed');

class Jadwal_override_model extends CI_Model
{
    protected $db_siap;
    protected $table = 'jadwal_override';

    public function __construct()
    {
        parent::__construct();
        $this->db_siap = $this->load->database('siap', TRUE);
        date_default_timezone_set('Asia/Jakarta');
    }

    /**
     * Ambil semua jadwal override berdasarkan bulan & tahun
     */
    public function get_all($bulan = null, $tahun = null)
    {
        $this->db->from($this->table);

        if ($bulan && $tahun) {
            $this->db->where('MONTH(tanggal)', $bulan);
            $this->db->where('YEAR(tanggal)', $tahun);
        }

        $jadwal = $this->db->order_by('tanggal', 'desc')->get()->result();

        // Ambil karyawan & divisi untuk setiap jadwal
        foreach ($jadwal as $j) {
            // Data karyawan dari database siap
            $k = $this->db_siap
                ->select('karyawanid, nama, divisiid')
                ->from('karyawan')
                ->where('karyawanid', $j->karyawan_id)
                ->get()
                ->row();

            $j->nama = $k->nama ?? '-';
            $j->divisiid = $k->divisiid ?? null;

            // Nama divisi
            if ($j->divisiid) {
                $d = $this->db_siap
                    ->select('namadiv')
                    ->from('divisi')
                    ->where('divisiid', $j->divisiid)
                    ->get()
                    ->row();
                $j->nama_divisi = $d->namadiv ?? '-';
            } else {
                $j->nama_divisi = '-';
            }
        }

        return $jadwal;
    }

    public function get_by_id($id)
    {
        return $this->db->get_where($this->table, ['id' => $id])->row();
    }

    public function get_by_karyawan_tanggal($karyawan_id, $tanggal)
    {
        return $this->db
            ->get_where($this->table, [
                'karyawan_id' => $karyawan_id,
                'tanggal'     => $tanggal
            ])
            ->row();
    }

    public function insert($data)
    {
        return $this->db->insert($this->table, $data);
    }

    public function update($id, $data)
    {
        return $this->db->where('id', $id)->update($this->table, $data);
    }

    public function delete($id)
    {
        return $this->db->where('id', $id)->delete($this->table);
    }
}
