<?php defined('BASEPATH') or exit('No direct script access allowed');

class Jadwal_model extends CI_Model
{
    protected $db_siap;

    public function __construct()
    {
        parent::__construct();

        // DB default → absensi (jadwal_kerja)
        // DB siap → karyawan & divisi
        $this->db_siap  = $this->load->database('siap', TRUE);
    }

    // =====================================================
    // AMBIL JADWAL 1 BULAN + NAMA KARYAWAN & DIVISI
    // =====================================================
    public function get_bulanan($bulan, $tahun)
    {
        // 1️⃣ Ambil jadwal kerja (DB absensi)
        $jadwal = $this->db
            ->where('MONTH(tanggal)', $bulan)
            ->where('YEAR(tanggal)', $tahun)
            ->order_by('tanggal', 'ASC')
            ->get('jadwal_kerja')
            ->result();

        if (!$jadwal) return [];

        // 2️⃣ Ambil semua karyawan (DB SIAP)
        $karyawan = $this->db_siap
            ->select('karyawanid, nama_asli, divisiid')
            ->get('karyawan')
            ->result();

        // 3️⃣ Ambil semua divisi (DB SIAP)
        $divisi = $this->db_siap
            ->select('divisiid, namadiv')
            ->get('divisi')
            ->result();

        // 4️⃣ Mapping karyawan
        $mapKaryawan = [];
        foreach ($karyawan as $k) {
            $mapKaryawan[$k->karyawanid] = $k;
        }

        // 5️⃣ Mapping divisi
        $mapDivisi = [];
        foreach ($divisi as $d) {
            $mapDivisi[$d->divisiid] = $d;
        }

        // 6️⃣ Gabungkan data
        foreach ($jadwal as &$j) {
            $j->nama_asli = $mapKaryawan[$j->karyawan_id]->nama_asli ?? '-';
            $j->namadiv   = $mapDivisi[$j->divisi_id]->namadiv ?? '-';
        }
        unset($j);

        return $jadwal;
    }

    // =====================================================
    // AMBIL JADWAL BY ID
    // =====================================================
    public function get_by_id($id)
    {
        return $this->db
            ->get_where('jadwal_kerja', ['id' => $id])
            ->row();
    }

    // =====================================================
    // SIMPAN JADWAL (CEK DUPLIKASI)
    // =====================================================
    public function save($data)
    {
        // Cegah double jadwal karyawan di tanggal sama
        $exists = $this->db
            ->where('karyawan_id', $data['karyawan_id'])
            ->where('tanggal', $data['tanggal'])
            ->get('jadwal_kerja')
            ->row();

        if ($exists) {
            return false;
        }

        $data['created_at'] = date('Y-m-d H:i:s');

        return $this->db->insert('jadwal_kerja', $data);
    }

    // =====================================================
    // UPDATE JADWAL
    // =====================================================
    public function update($id, $data)
    {
        $data['updated_at'] = date('Y-m-d H:i:s');

        return $this->db
            ->where('id', $id)
            ->update('jadwal_kerja', $data);
    }

    // =====================================================
    // HAPUS JADWAL
    // =====================================================
    public function delete($id)
    {
        return $this->db
            ->where('id', $id)
            ->delete('jadwal_kerja');
    }

    // =====================================================
    // AMBIL JADWAL HARIAN (UNTUK REKAP ABSENSI)
    // =====================================================
    public function get_jadwal_harian($karyawan_id, $tanggal)
    {
        return $this->db
            ->where('karyawan_id', $karyawan_id)
            ->where('tanggal', $tanggal)
            ->get('jadwal_kerja')
            ->row();
    }

    // =====================================================
    // GENERATE JADWAL 1 BULAN (OPSIONAL)
    // =====================================================
    public function generate_bulanan($karyawan_id, $divisi_id, $bulan, $tahun, $default_shift = 1)
    {
        $days = cal_days_in_month(CAL_GREGORIAN, $bulan, $tahun);

        for ($d = 1; $d <= $days; $d++) {
            $tanggal = sprintf('%04d-%02d-%02d', $tahun, $bulan, $d);

            // skip jika sudah ada
            $exists = $this->db
                ->where('karyawan_id', $karyawan_id)
                ->where('tanggal', $tanggal)
                ->get('jadwal_kerja')
                ->row();

            if ($exists) continue;

            $this->db->insert('jadwal_kerja', [
                'karyawan_id' => $karyawan_id,
                'divisi_id'   => $divisi_id,
                'tanggal'     => $tanggal,
                'shift'       => $default_shift,
                'created_at'  => date('Y-m-d H:i:s')
            ]);
        }
    }
}
