<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Upload_slipgaji_pns_model extends CI_Model
{
    protected $db_siap;
    protected $table = 'payroll_pns';

    // Definisikan kolom untuk DataTables
    var $column_order  = array(null, 'BULAN', 'TAHUN', null);
    var $column_search = array('MONTHNAME(bulan)', 'YEAR(tahun)');

    public function __construct()
    {
        parent::__construct();
        $this->db_siap = $this->load->database('siap', TRUE);
    }
    
    public function get_slip_periode_nip($nip, $periode)
    {
        $dataperiode = explode("-", $periode);
        $tahun = $dataperiode[0];
        $bulan = $dataperiode[1];

        return $this->db_siap
            ->select('payroll_pns.*, karyawan.nama_asli, karyawan.nama AS nama_karyawan')
            ->from('payroll_pns')
            ->join('karyawan', 'karyawan.nip = payroll_pns.nip', 'left')
            ->where('payroll_pns.nip', $nip)
            ->where('payroll_pns.bulan', $bulan)
            ->where('YEAR(payroll_pns.tahun)', $tahun)
            ->get()
            ->row();
    }
    public function get_slip_periode($periode)    
    {
        $db_siap = $this->load->database('siap', TRUE);

        return $db_siap
            ->select('payroll_pns.*, karyawan.nama_asli, karyawan.jabatan')
            ->from('payroll_pns')
            ->join('karyawan', 'karyawan.nip = payroll_pns.nip', 'left')
            ->where('payroll_pns.id', $id)
            ->get()
            ->row();
    }

    public function get_slip($id)
    {
        $db_siap = $this->load->database('siap', TRUE);

        return $db_siap
            ->select('payroll_pns.*, karyawan.nama_asli, karyawan.jabatan')
            ->from('payroll_pns')
            ->join('karyawan', 'karyawan.nip = payroll_pns.nip', 'left')
            ->where('payroll_pns.id', $id)
            ->get()
            ->row();
    }
    public function get_detail_by_period($iddata)
    {
        $db_siap = $this->load->database('siap', TRUE);

        $row = $db_siap->where('id', $iddata)
                    ->get('payroll_pns')
                    ->row();

        if (!$row || empty($row->bulan)) {
            return array();
        }

        $parts = explode('-', $row->bulan);

        $tahun = $row->tahun;        
        $bulan = $row->bulan;
        // $tahun = $parts[0];
        // $bulan = $parts[1];

        return $db_siap
            ->select('karyawan.karyawanid,
            karyawan.nama_asli,
            karyawan.nip,
            payroll_pns.jabatan,
            karyawan.status_pegawai,
            karyawan.divisiid,
            payroll_pns.id,
            payroll_pns.tahun,
            payroll_pns.bulan,
            payroll_pns.nama_karyawan,
            payroll_pns.gaji_pokok,
            payroll_pns.tunjangan_istri_suami,
            payroll_pns.tunjangan_anak,
            payroll_pns.tunjangan_umum,
            payroll_pns.tunjangan_fungsional,
            payroll_pns.tunjangan_kompetensi,
            payroll_pns.pembulatan,
            payroll_pns.tunjangan_beras,
            payroll_pns.tunj_pajak_penghasilan,
            payroll_pns.uang_makan,
            payroll_pns.remunerasi,
            payroll_pns.jabatan,
            payroll_pns.golongan,
            payroll_pns.grade,
            payroll_pns.sewa_lahan,
            payroll_pns.tgl_perhitungan,
            payroll_pns.sewa_lahan,
            payroll_pns.pajak_remunerasi,
            payroll_pns.p_umakan,
            payroll_pns.bpjs_kel,
            payroll_pns.srd,
            payroll_pns.p_peng,
            payroll_pns.iuran,
            karyawan.pendidikan,
            payroll_pns.bpjs
            ')
            ->from('karyawan')
            ->join('payroll_pns', 'karyawan.nip = payroll_pns.nip', 'INNER')
            ->where('payroll_pns.tahun', $tahun)
            ->where('payroll_pns.bulan', $bulan)
            ->where('payroll_pns.nip !=', '')
            ->group_by('payroll_pns.nip')
            ->get()
            ->result();
    }
    public function get_all($limit = 10, $offset = 0)
{
    return $this->db_siap
        ->select("
            bulan,
            tahun AS TAHUN,
            CASE bulan
                    WHEN 1 THEN 'Januari'
                    WHEN 2 THEN 'Februari'
                    WHEN 3 THEN 'Maret'
                    WHEN 4 THEN 'April'
                    WHEN 5 THEN 'Mei'
                    WHEN 6 THEN 'Juni'
                    WHEN 7 THEN 'Juli'
                    WHEN 8 THEN 'Agustus'
                    WHEN 9 THEN 'September'
                    WHEN 10 THEN 'Oktober'
                    WHEN 11 THEN 'November'
                    ELSE 'Desember'
                END AS BULAN
            ", false)
            ->where('bulan IS NOT NULL', null, false)
            ->where('bulan !=', '')
            ->group_by(['bulan', 'tahun'])
            ->order_by('tahun', 'DESC')
            ->order_by('bulan', 'DESC')
            ->limit($limit, $offset)
            ->get($this->table)
            ->result_array();
    }
    

    private function _get_datatables_query()
    {
        $this->db_siap
    ->select("
        MIN(id) AS id,
        tahun AS TAHUN,
        CASE bulan
            WHEN 1 THEN 'Januari'
            WHEN 2 THEN 'Februari'
            WHEN 3 THEN 'Maret'
            WHEN 4 THEN 'April'
            WHEN 5 THEN 'Mei'
            WHEN 6 THEN 'Juni'
            WHEN 7 THEN 'Juli'
            WHEN 8 THEN 'Agustus'
            WHEN 9 THEN 'September'
            WHEN 10 THEN 'Oktober'
            WHEN 11 THEN 'November'
            ELSE 'Desember'
        END AS BULAN
    ", false)
    ->from($this->table)
    ->where('tahun IS NOT NULL', null, false)
    ->where('tahun !=', '')
    ->where('bulan IS NOT NULL', null, false)
    ->where('bulan !=', '')
    ->group_by(['tahun', 'bulan'])
    ->order_by('tahun', 'DESC')
    ->order_by('bulan', 'DESC');

        // Fitur Pencarian (Search Box)
        $i = 0;
        if (isset($_POST['search']['value']) && $_POST['search']['value']) {
            foreach ($this->column_search as $item) {
                if ($i === 0) {
                    $this->db_siap->group_start();
                    $this->db_siap->like($item, $_POST['search']['value']);
                } else {
                    $this->db_siap->or_like($item, $_POST['search']['value']);
                }

                if (count($this->column_search) - 1 == $i) {
                    $this->db_siap->group_end();
                }
                $i++;
            }
        }

        // Fitur Sorting / Order
        if (isset($_POST['order'])) {
            $this->db_siap->order_by($this->column_order[$_POST['order']['0']['column']], $_POST['order']['0']['dir']);
        } else {
            $this->db_siap->order_by('bulan', 'DESC');
        }
    }

    public function get_datatables()
    {
        $this->_get_datatables_query();
        if (isset($_POST['length']) && $_POST['length'] != -1) {
            $this->db_siap->limit($_POST['length'], $_POST['start']);
        }
        return $this->db_siap->get()->result();
    }

    public function count_filtered()
    {
        $this->_get_datatables_query();
        $query = $this->db_siap->get();
        return $query->num_rows();
    }

    public function count_all()
    {
        return $this->db_siap
            ->select('bulan')
            ->where('bulan IS NOT NULL')
            ->where('bulan !=', '')
            ->group_by('bulan')
            ->get($this->table)
            ->num_rows(); 
    }

    // =========================================================
    // DATATABLES UNTUK RINCIAN SELURUH KARYAWAN (TANPA GROUP BY)
    // =========================================================
    
    // Tambahkan 'karyawan.nama' agar pencarian DataTables bisa menggunakan nama karyawan juga
    var $column_search_detail = array('payroll_pns.nip', 'karyawan.nama', 'payroll_pns.jabatan', 'payroll_pns.golongan');
    var $order_detail         = array('payroll_pns.id' => 'DESC');

    private function _get_datatables_query_detail()
    {
        // Select kolom dari payroll_pns dan ambil nama dari tabel karyawan
        $this->db_siap->select('payroll_pns.*, karyawan.nama AS nama_karyawan, karyawan.nama_asli, karyawan.jabatan');
        $this->db_siap->from('payroll_pns');
        
        // JOIN dengan tabel karyawan berdasarkan NIP (LEFT JOIN digunakan agar jika NIP tidak ketemu, data payroll tetap muncul)
        $this->db_siap->join('karyawan', 'karyawan.nip = payroll_pns.nip', 'left');

        // Filter berdasarkan bulan & tahun jika dikirim dari View/AJAX
        if ($this->input->post('bulan')) {
            $this->db_siap->where('payroll_pns.bulan', $this->input->post('bulan'));
        }
        if ($this->input->post('tahun')) {
            $this->db_siap->where('payroll_pns.tahun', $this->input->post('tahun'));
        }

        // Fitur Pencarian DataTables (Search Field)
        $i = 0;
        foreach ($this->column_search_detail as $item) {
            if ($this->input->post('search')['value']) {
                if ($i === 0) {
                    $this->db_siap->group_start();
                    $this->db_siap->like($item, $this->input->post('search')['value']);
                } else {
                    $this->db_siap->or_like($item, $this->input->post('search')['value']);
                }

                if (count($this->column_search_detail) - 1 == $i) {
                    $this->db_siap->group_end();
                }
            }
            $i++;
        }

        // Fitur Sorting (Order BY)
        if ($this->input->post('order')) {
            // Sesuaikan urutan indeks kolom sesuai tampilan tabel di view
            $column_order = array(null, 'payroll_pns.nip', 'karyawan.nama_karyawan', 'payroll_pns.gaji_pokok', 'payroll_pns.tunjangan_istri_suami', 'payroll_pns.tunjangan_anak', 'payroll_pns.tunjangan_umum', 'payroll_pns.tunjangan_fungsional', 'payroll_pns.tunjangan_kompetensi', 'payroll_pns.pembulatan', 'payroll_pns.tunjangan_beras', 'payroll_pns.tunj_pajak_penghasilan', 'payroll_pns.uang_makan', 'payroll_pns.remunerasi', 'payroll_pns.jabatan', 'payroll_pns.golongan', 'payroll_pns.grade');
            
            $col_index = $this->input->post('order')['0']['column'];
            $dir       = $this->input->post('order')['0']['dir'];

            if (isset($column_order[$col_index]) && $column_order[$col_index] != null) {
                $this->db_siap->order_by($column_order[$col_index], $dir);
            }
        } else if (isset($this->order_detail)) {
            $order = $this->order_detail;
            $this->db_siap->order_by(key($order), $order[key($order)]);
        }
    }

    public function get_ajax_detail()
    {
        $list = $this->um->get_datatables_detail();
        $data = array();
        $no   = $this->input->post('start');

        foreach ($list as $field) {
            $no++;
            $row = array();
            
            // 1. No
            $row[] = $no;
            
            // 2. NIP
            $row[] = htmlspecialchars($field->nip ?? '-');

            // 3. Nama Karyawan (Hasil JOIN dari tabel karyawan)
            $row[] = htmlspecialchars($field->nama_karyawan ?? $field->nama_asli ?? '-');

            // 4. Golongan & Grade
            $row[] = htmlspecialchars($field->golongan ?? '-');
            $row[] = htmlspecialchars($field->grade ?? '-');
            
            // 5. Nominal Gaji
            $row[] = 'Rp ' . number_format($field->gaji_pokok ?? 0, 0, ',', '.');
            $row[] = 'Rp ' . number_format($field->gaji_pokok ?? 0, 0, ',', '.');
            $row[] = '<span class="text-danger">Rp ' . number_format($field->gaji_pokok ?? 0, 0, ',', '.') . '</span>';
            $row[] = '<span class="text-success fw-bold">Rp ' . number_format($field->gaji_pokok ?? 0, 0, ',', '.') . '</span>';

            // 6. Tombol Aksi
            $row[] = '<a href="' . base_url('index.php/admin/upload_slipgaji/delete_single/' . $field->id) . '" class="btn btn-danger btn-sm btn-delete-karyawan"><i class="fa fa-trash"></i> Hapus</a>';

            $data[] = $row;
        }

        $output = array(
            "draw"            => $this->input->post('draw'),
            "recordsTotal"    => $this->um->count_all_detail(),
            "recordsFiltered" => $this->um->count_filtered_detail(),
            "data"            => $data,
        );

        echo json_encode($output);
    }

    public function get_detail_by_id($id)
    {
        $this->db_siap->select('payroll_pns.*, karyawan.nama AS nama_pegawai, karyawan.jabatan');
        $this->db_siap->from('payroll_pns');
        $this->db_siap->join('karyawan', 'karyawan.nip = payroll_pns.nip', 'left');
        $this->db_siap->where('payroll_pns.id', $id);
        
        return $this->db_siap->get()->row();
    }
    public function count_filtered_detail()
    {
        $this->_get_datatables_query_detail();
        return $this->db_siap->get()->num_rows();
    }

    public function count_all_detail()
    {
        $this->db_siap->from('payroll_pns');
        return $this->db_siap->count_all_results();
    }
}