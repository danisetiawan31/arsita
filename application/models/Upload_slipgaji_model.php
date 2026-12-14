<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Upload_slipgaji_model extends CI_Model
{
    protected $db_siap;
    protected $table = 'payroll_p3k';

    // Definisikan kolom untuk DataTables
    var $column_order  = array(null, 'BULAN', 'TAHUN', null);
    var $column_search = array('MONTHNAME(tgl_perhitungan)', 'YEAR(tgl_perhitungan)');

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
            ->select('payroll_p3k.*, karyawan.nama_asli, karyawan.nama AS nama_karyawan')
            ->from('payroll_p3k')
            ->join('karyawan', 'karyawan.nip = payroll_p3k.nip', 'left')
            ->where('payroll_p3k.nip', $nip)
            ->where('MONTH(payroll_p3k.tgl_perhitungan)', $bulan)
            ->where('YEAR(payroll_p3k.tgl_perhitungan)', $tahun)
            ->get()
            ->row();
    }
    public function get_slip_periode($periode)    
    {
        $db_siap = $this->load->database('siap', TRUE);

        return $db_siap
            ->select('payroll_p3k.*, karyawan.nama_asli, payroll_p3k.jabatan')
            ->from('payroll_p3k')
            ->join('karyawan', 'karyawan.nip = payroll_p3k.nip', 'left')
            ->where('payroll_p3k.id', $id)
            ->get()
            ->row();
    }

    public function get_slip($id)
    {
        $db_siap = $this->load->database('siap', TRUE);

        return $db_siap
            ->select('payroll_p3k.*, karyawan.nama_asli, payroll_p3k.jabatan')
            ->from('payroll_p3k')
            ->join('karyawan', 'karyawan.nip = payroll_p3k.nip', 'left')
            ->where('payroll_p3k.id', $id)
            ->get()
            ->row();
    }
    public function get_detail_by_period($iddata)
    {
        $db_siap = $this->load->database('siap', TRUE);

        $row = $db_siap->where('id', $iddata)
                    ->get('payroll_p3k')
                    ->row();

        if (!$row || empty($row->tgl_perhitungan)) {
            return array();
        }

        $parts = explode('-', $row->tgl_perhitungan);

        $tahun = $parts[0];
        $bulan = $parts[1];

        return $db_siap
            ->select('karyawan.karyawanid,
            karyawan.nama_asli,
            karyawan.nip,
            payroll_p3k.jabatan,
            karyawan.status_pegawai,
            karyawan.divisiid,
            payroll_p3k.id,
            payroll_p3k.pendidikan,
            payroll_p3k.gt,
            payroll_p3k.tmt,
            payroll_p3k.tgl_perhitungan,
            payroll_p3k.tahun,
            payroll_p3k.bulan,
            payroll_p3k.golongan,
            payroll_p3k.koding,
            payroll_p3k.grade,
            payroll_p3k.insentif,
            payroll_p3k.gapok_p3k,
            payroll_p3k.uang_makan,
            payroll_p3k.tunjangan_beras,
            payroll_p3k.tunjangan_bpjs_kesehatan,
            payroll_p3k.tunjangan_bpjs_tk,
            payroll_p3k.bruto,
            payroll_p3k.pembayaran_bpjs_kesehatan,
            payroll_p3k.pembayaran_bpjs_tk,
            payroll_p3k.pendapatan_bpjs,
            payroll_p3k.potongan_uang_makan,
            payroll_p3k.total_potongan,
            payroll_p3k.pendapatan_setelah_potongan,
            payroll_p3k.pajak,
            payroll_p3k.netto,
            payroll_p3k.dplk_bri,
            payroll_p3k.sewa_lahan_asset,
            payroll_p3k.take_home_pay,
            payroll_p3k.pajak_insertif
            ')
            ->from('karyawan')
            ->join('payroll_p3k', 'karyawan.nip = payroll_p3k.nip', 'INNER')
            ->where('YEAR(payroll_p3k.tgl_perhitungan)', $tahun)
            ->where('MONTH(payroll_p3k.tgl_perhitungan)', $bulan)
            ->where('payroll_p3k.nip !=', '')
            ->group_by('payroll_p3k.nip')
            ->get()
            ->result();
    }
    public function get_all($limit = 10, $offset = 0)
    {
        return $this->db_siap
            ->select('id, YEAR(tgl_perhitungan) AS TAHUN, MONTHNAME(tgl_perhitungan) AS BULAN, tgl_perhitungan')
            ->where('tgl_perhitungan IS NOT NULL')
            ->where('tgl_perhitungan !=', '')
            ->group_by('tgl_perhitungan')
            ->order_by('tgl_perhitungan', 'DESC') 
            ->limit($limit, $offset)
            ->get($this->table)
            ->result_array();
    }
    

    private function _get_datatables_query()
    {
        $this->db_siap
            ->select('id, YEAR(tgl_perhitungan) AS TAHUN, MONTHNAME(tgl_perhitungan) AS BULAN, tgl_perhitungan')
            ->from($this->table)
            ->where('tgl_perhitungan IS NOT NULL')
            ->where('tgl_perhitungan !=', '')
            ->group_by('tgl_perhitungan');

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
            $this->db_siap->order_by('tgl_perhitungan', 'DESC');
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
            ->select('tgl_perhitungan')
            ->where('tgl_perhitungan IS NOT NULL')
            ->where('tgl_perhitungan !=', '')
            ->group_by('tgl_perhitungan')
            ->get($this->table)
            ->num_rows(); 
    }

    // =========================================================
    // DATATABLES UNTUK RINCIAN SELURUH KARYAWAN (TANPA GROUP BY)
    // =========================================================
    
    // Tambahkan 'karyawan.nama' agar pencarian DataTables bisa menggunakan nama karyawan juga
    var $column_search_detail = array('payroll_p3k.nip', 'karyawan.nama', 'payroll_p3k.golongan', 'payroll_p3k.grade');
    var $order_detail         = array('payroll_p3k.id' => 'DESC');

    private function _get_datatables_query_detail()
    {
        // Select kolom dari payroll_p3k dan ambil nama dari tabel karyawan
        $this->db_siap->select('payroll_p3k.*, karyawan.nama AS nama_karyawan, karyawan.nama_asli, karyawan.jabatan');
        $this->db_siap->from('payroll_p3k');
        
        // JOIN dengan tabel karyawan berdasarkan NIP (LEFT JOIN digunakan agar jika NIP tidak ketemu, data payroll tetap muncul)
        $this->db_siap->join('karyawan', 'karyawan.nip = payroll_p3k.nip', 'left');

        // Filter berdasarkan bulan & tahun jika dikirim dari View/AJAX
        if ($this->input->post('bulan')) {
            $this->db_siap->where('payroll_p3k.bulan', $this->input->post('bulan'));
        }
        if ($this->input->post('tahun')) {
            $this->db_siap->where('payroll_p3k.tahun', $this->input->post('tahun'));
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
            $column_order = array(null, 'payroll_p3k.nip', 'karyawan.nama', 'payroll_p3k.golongan', 'payroll_p3k.grade', 'payroll_p3k.gapok_p3k', 'payroll_p3k.bruto', 'payroll_p3k.total_potongan', 'payroll_p3k.take_home_pay', null);
            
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
            $row[] = 'Rp ' . number_format($field->gapok_p3k ?? 0, 0, ',', '.');
            $row[] = 'Rp ' . number_format($field->bruto ?? 0, 0, ',', '.');
            $row[] = '<span class="text-danger">Rp ' . number_format($field->total_potongan ?? 0, 0, ',', '.') . '</span>';
            $row[] = '<span class="text-success fw-bold">Rp ' . number_format($field->take_home_pay ?? 0, 0, ',', '.') . '</span>';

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
        $this->db_siap->select('payroll_p3k.*, karyawan.nama AS nama_pegawai, karyawan.jabatan');
        $this->db_siap->from('payroll_p3k');
        $this->db_siap->join('karyawan', 'karyawan.nip = payroll_p3k.nip', 'left');
        $this->db_siap->where('payroll_p3k.id', $id);
        
        return $this->db_siap->get()->row();
    }
    public function count_filtered_detail()
    {
        $this->_get_datatables_query_detail();
        return $this->db_siap->get()->num_rows();
    }

    public function count_all_detail()
    {
        $this->db_siap->from('payroll_p3k');
        return $this->db_siap->count_all_results();
    }
}