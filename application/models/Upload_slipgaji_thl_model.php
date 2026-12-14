<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Upload_slipgaji_thl_model extends CI_Model
{
    protected $db_siap;
    protected $table = 'payroll_thl';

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
            ->select('payroll_thl.*, karyawan.nama_asli, karyawan.nama AS nama_karyawan')
            ->from('payroll_thl')
            ->join('karyawan', 'karyawan.nip = payroll_thl.nip', 'left')
            ->where('payroll_thl.nip', $nip)
            ->where('MONTH(payroll_thl.tgl_perhitungan)', $bulan)
            ->where('YEAR(payroll_thl.tgl_perhitungan)', $tahun)
            ->get()
            ->row();
    }
    public function get_slip_periode($periode)    
    {
        $db_siap = $this->load->database('siap', TRUE);

        return $db_siap
            ->select('payroll_thl.*, karyawan.nama_asli, payroll_thl.jabatan')
            ->from('payroll_thl')
            ->join('karyawan', 'karyawan.nip = payroll_thl.nip', 'left')
            ->where('payroll_thl.id', $id)
            ->get()
            ->row();
    }

    public function get_slip($id)
    {
        $db_siap = $this->load->database('siap', TRUE);

        return $db_siap
            ->select('payroll_thl.*, karyawan.nama_asli, payroll_thl.jabatan')
            ->from('payroll_thl')
            ->join('karyawan', 'karyawan.nip = payroll_thl.nip', 'left')
            ->where('payroll_thl.id', $id)
            ->get()
            ->row();
    }
    public function get_detail_by_period($iddata)
    {
        $db_siap = $this->load->database('siap', TRUE);

        $row = $db_siap->where('id', $iddata)
                    ->get('payroll_thl')
                    ->row();

        if (!$row || empty($row->tgl_perhitungan)) {
            return array();
        }

        $parts = explode('-', $row->tgl_perhitungan);

        $tahun = (int)$parts[0];
        $bulan = (int)$parts[1];

        return $db_siap
            ->select('karyawan.karyawanid,
            karyawan.nama_asli,
            karyawan.nip,
            payroll_thl.jabatan,
            karyawan.status_pegawai,
            karyawan.divisiid,
            payroll_thl.id,
            payroll_thl.pendidikan,
            payroll_thl.gt,
            payroll_thl.tmt,
            payroll_thl.tgl_perhitungan,
            payroll_thl.tahun,
            payroll_thl.bulan,
            payroll_thl.golongan,
            payroll_thl.koding,
            payroll_thl.grade,
            payroll_thl.insentif,
            payroll_thl.gapok_p3k,
            payroll_thl.uang_makan,
            payroll_thl.tunjangan_beras,
            payroll_thl.tunjangan_bpjs_kesehatan,
            payroll_thl.tunjangan_bpjs_tk,
            payroll_thl.bruto,
            payroll_thl.pembayaran_bpjs_kesehatan,
            payroll_thl.pembayaran_bpjs_tk,
            payroll_thl.pendapatan_bpjs,
            payroll_thl.potongan_uang_makan,
            payroll_thl.total_potongan,
            payroll_thl.pendapatan_setelah_potongan,
            payroll_thl.pajak,
            payroll_thl.netto,
            payroll_thl.dplk_bri,
            payroll_thl.sewa_lahan_asset,
            payroll_thl.take_home_pay,
            payroll_thl.pajak_insertif
            ')
            ->from('karyawan')
            ->join('payroll_thl', 'karyawan.nip = payroll_thl.nip', 'INNER')
            ->where('YEAR(payroll_thl.tgl_perhitungan)', $tahun)
            ->where('MONTH(payroll_thl.tgl_perhitungan)', $bulan)
            ->where('payroll_thl.nip !=', '')
            ->group_by('payroll_thl.nip')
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
            ->select('id, YEAR(tgl_perhitungan) AS TAHUN,MONTH(tgl_perhitungan) AS bulan_a, MONTHNAME(tgl_perhitungan) AS BULAN, tgl_perhitungan')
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

            $columnIndex = (int) $_POST['order']['0']['column'];
            $dir = strtolower($_POST['order']['0']['dir']) === 'asc'
                ? 'ASC'
                : 'DESC';

            if (
                isset($this->column_order[$columnIndex]) &&
                $this->column_order[$columnIndex] !== null
            ) {
                $this->db_siap->order_by(
                    $this->column_order[$columnIndex],
                    $dir
                );
            }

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
    var $column_search_detail = array('payroll_thl.nip', 'karyawan.nama', 'payroll_thl.golongan', 'payroll_thl.grade');
    var $order_detail         = array('payroll_thl.id' => 'DESC');

    private function _get_datatables_query_detail()
    {
        // Select kolom dari payroll_thl dan ambil nama dari tabel karyawan
        $this->db_siap->select('payroll_thl.*, karyawan.nama AS nama_karyawan, karyawan.nama_asli, karyawan.jabatan');
        $this->db_siap->from('payroll_thl');
        
        // JOIN dengan tabel karyawan berdasarkan NIP (LEFT JOIN digunakan agar jika NIP tidak ketemu, data payroll tetap muncul)
        $this->db_siap->join('karyawan', 'karyawan.nip = payroll_thl.nip', 'left');

        // Filter berdasarkan bulan & tahun jika dikirim dari View/AJAX
        if ($this->input->post('bulan')) {
            $this->db_siap->where('payroll_thl.bulan', $this->input->post('bulan'));
        }
        if ($this->input->post('tahun')) {
            $this->db_siap->where('payroll_thl.tahun', $this->input->post('tahun'));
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
            $column_order = array(null, 'payroll_thl.nip', 'karyawan.nama', 'payroll_thl.golongan', 'payroll_thl.grade', 'payroll_thl.gapok_p3k', 'payroll_thl.bruto', 'payroll_thl.total_potongan', 'payroll_thl.take_home_pay', null);
            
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
            $row[] = '<a href="' . base_url('index.php/admin/upload_slipgaji_thl/delete_single/' . $field->id) . '" class="btn btn-danger btn-sm btn-delete-karyawan"><i class="fa fa-trash"></i> Hapus</a>';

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
        $this->db_siap->select('payroll_thl.*, karyawan.nama AS nama_pegawai, karyawan.jabatan');
        $this->db_siap->from('payroll_thl');
        $this->db_siap->join('karyawan', 'karyawan.nip = payroll_thl.nip', 'left');
        $this->db_siap->where('payroll_thl.id', $id);
        
        return $this->db_siap->get()->row();
    }
    public function count_filtered_detail()
    {
        $this->_get_datatables_query_detail();
        return $this->db_siap->get()->num_rows();
    }

    public function count_all_detail()
    {
        $this->db_siap->from('payroll_thl');
        return $this->db_siap->count_all_results();
    }
    
    public function delete($idhapus)
    {
        $datahapus = explode("-", $idhapus);

        if (count($datahapus) != 2) {
            return false;
        }

        $bulan = (int) $datahapus[0];
        $tahun = (int) $datahapus[1];

        if ($bulan < 1 || $bulan > 12 || $tahun < 2000) {
            return false;
        }

        $this->db_siap->where('MONTH(tgl_perhitungan)', $bulan);
        $this->db_siap->where('YEAR(tgl_perhitungan)', $tahun);

        return $this->db_siap->delete($this->table);
    }
}