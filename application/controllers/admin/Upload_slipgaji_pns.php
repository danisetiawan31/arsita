<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Upload_slipgaji_pns extends CI_Controller
{
    protected $db_siap;

    public function __construct()
    {
        parent::__construct();
        $allowUser = ['pdf_slip'];
        if (
            !in_array($this->router->fetch_method(), $allowUser)
            && !$this->session->userdata('login')
        ) {
            redirect('admin/login');
        }

        // khusus halaman admin tetap harus admin_login
        if (
            !in_array($this->router->fetch_method(), $allowUser)
            && !$this->session->userdata('admin_login')
        ) {
            show_error('Akses ditolak', 403);
        }
        

        $this->load->library('pagination');
        $this->load->library('Slip_signature');
        $this->load->model('Upload_slipgaji_pns_model', 'um');
        $this->db_siap = $this->load->database('siap', TRUE);
    }

    public function index()
    {
        $limit = 10;
        $start = $this->input->get('per_page') ? $this->input->get('per_page') : 0;

        // Jumlah data
        $total = $this->um->count_all();

        // Pagination
        $config['base_url'] = base_url('index.php/admin/upload_slipgaji_pns');
        $config['total_rows'] = $total;
        $config['per_page'] = $limit;

        $config['page_query_string'] = TRUE;
        $config['query_string_segment'] = 'per_page';

        $config['full_tag_open'] = '<ul class="pagination justify-content-center">';
        $config['full_tag_close'] = '</ul>';

        $config['first_link'] = 'First';
        $config['last_link']  = 'Last';

        $config['first_tag_open'] = '<li class="page-item">';
        $config['first_tag_close'] = '</li>';

        $config['last_tag_open'] = '<li class="page-item">';
        $config['last_tag_close'] = '</li>';

        $config['next_tag_open'] = '<li class="page-item">';
        $config['next_tag_close'] = '</li>';

        $config['prev_tag_open'] = '<li class="page-item">';
        $config['prev_tag_close'] = '</li>';

        $config['cur_tag_open'] = '<li class="page-item active"><a class="page-link">';
        $config['cur_tag_close'] = '</a></li>';

        $config['num_tag_open'] = '<li class="page-item">';
        $config['num_tag_close'] = '</li>';

        $config['attributes'] = [
            'class' => 'page-link'
        ];

        $this->pagination->initialize($config);

        // Ambil data
        $data['slipgaji'] = $this->um->get_all($limit, $start);
        $data['pagination'] = $this->pagination->create_links();

        $this->load->view('admin/upload_slipgaji_pns/index', $data);
    }
    
    public function get_ajax()
    {
        $list = $this->um->get_datatables();
        $data = array();
        $no   = $this->input->post('start');

        foreach ($list as $field) {
            $no++;
            $row = array();
            
            // Kolom 1: No
            $row[] = $no;
            // Kolom 3: Tahun
            $row[] = isset($field->TAHUN) ? $field->TAHUN : ($field->tahun ?? '-');
            // Kolom 2: Bulan
            $row[] = isset($field->BULAN) ? $field->BULAN : ($field->bulan ?? '-');

            $id_param = isset($field->id) ? $field->id : ($field->BULAN . '-' . $field->TAHUN);
            $row[] = '<a href="' . base_url('index.php/admin/upload_slipgaji_pns/detail/' . $id_param) . '" class="btn btn-danger btn-sm btn-detail-slip"><i class="fa fa-receipt"></i> Detail</a>
            <a href="' . base_url('index.php/admin/upload_slipgaji_pns/delete/' . $id_param) . '" class="btn btn-danger btn-sm btn-delete-slip"><i class="fa fa-trash"></i> Hapus</a>';

            $data[] = $row;
        }

        $output = array(
            "draw"            => $this->input->post('draw'),
            "recordsTotal"    => $this->um->count_all(),
            "recordsFiltered" => $this->um->count_filtered(),
            "data"            => $data,
        );

        // Keluarkan sebagai JSON
        echo json_encode($output);
    }

    var $column_order_detail  = array(
        null,
        'karyawan.nama_asli',
        'payroll_pns.jabatan',
        'payroll_pns.nip',
        'payroll_pns.pendidikan',
        'payroll_pns.tgl_perhitungan',
        'payroll_pns.tahun',
        'payroll_pns.bulan',
        'payroll_pns.golongan',
        'payroll_pns.grade',
        'payroll_pns.gaji_pokok',
        'payroll_pns.tunjangan_istri_suami',
        'payroll_pns.tunjangan_anak',
        'payroll_pns.tunjangan_umum',
        'payroll_pns.tunjangan_fungsional',
        'payroll_pns.tunjangan_kompetensi',
        'payroll_pns.pembulatan',
        'payroll_pns.tunjangan_beras',
        'payroll_pns.tunj_pajak_penghasilan',
        'payroll_pns.uang_makan',
        'payroll_pns.remunerasi',
        'payroll_pns.pajak_remunerasi',
        'payroll_pns.sewa_lahan',
        'payroll_pns.p_umakan',
        'payroll_pns.bpjs',
        'payroll_pns.bpjs_kel',
        'payroll_pns.srd',
        'payroll_pns.p_peng',
        'payroll_pns.iuran',
        null
    );
    var $column_search_detail = array('payroll_pns.nip', 'karyawan.nama', 'karyawan.jabatan', 'payroll_pns.golongan', 'payroll_pns.grade');
    var $order_detail         = array('payroll_pns.id' => 'DESC');

    private function _get_datatables_query_detail()
    {
        $this->db_siap->select('payroll_pns.*, karyawan.nama AS nama_karyawan, karyawan.nama_asli, karyawan.jabatan AS jabatan_karyawan');
        $this->db_siap->from('payroll_pns');
        $this->db_siap->join('karyawan', 'karyawan.nip = payroll_pns.nip', 'left');

        // Filter Periode jika dikirim dari AJAX
        if ($this->input->post('bulan')) {
            $this->db_siap->where('payroll_pns.bulan', $this->input->post('bulan'));
        }
        if ($this->input->post('tahun')) {
            $this->db_siap->where('payroll_pns.tahun', $this->input->post('tahun'));
        }

        // Pencarian Field
        $searchInput = $this->input->post('search');
        $searchValue = is_array($searchInput) && isset($searchInput['value']) && is_string($searchInput['value']) ? $searchInput['value'] : '';
        $i = 0;
        foreach ($this->column_search_detail as $item) {
            if ($searchValue !== '') {
                if ($i === 0) {
                    $this->db_siap->group_start();
                    $this->db_siap->like($item, $searchValue);
                } else {
                    $this->db_siap->or_like($item, $searchValue);
                }

                if (count($this->column_search_detail) - 1 == $i) {
                    $this->db_siap->group_end();
                }
            }
            $i++;
        }

        // Sorting: strictly allowlist DataTables column index against $column_order_detail
        $orderPost = $this->input->post('order');
        $appliedSort = false;
        if (is_array($orderPost) && isset($orderPost[0]['column']) && (is_int($orderPost[0]['column']) || (is_string($orderPost[0]['column']) && ctype_digit($orderPost[0]['column'])))) {
            $colIdx = (int) $orderPost[0]['column'];
            $colName = $this->column_order_detail[$colIdx] ?? null;
            if ($colName !== null) {
                $dirRaw = strtolower(trim((string) ($orderPost[0]['dir'] ?? '')));
                $dir = $dirRaw === 'desc' ? 'DESC' : 'ASC';
                $this->db_siap->order_by($colName, $dir);
                $appliedSort = true;
            }
        }
        if (!$appliedSort && isset($this->order_detail)) {
            $order = $this->order_detail;
            $this->db_siap->order_by(key($order), $order[key($order)]);
        }
    }
    // Method khusus untuk merender isi modal rincian slip gaji 1 karyawan
    public function get_detail_karyawan($id = NULL)
    {
        if (!$id) {
            echo '<div class="alert alert-danger mb-0 text-center"><i class="fa fa-exclamation-triangle me-1"></i> ID tidak valid.</div>';
            return;
        }

        // Ambil data 1 baris berdasarkan ID dari model
        $data['detail'] = $this->um->get_detail_by_id($id);

        if (!$data['detail']) {
            echo '<div class="alert alert-warning mb-0 text-center"><i class="fa fa-exclamation-circle me-1"></i> Data slip gaji tidak ditemukan.</div>';
            return;
        }

        // Load tampilan partial untuk di dalam modal
        $this->load->view('admin/upload_slipgaji_pns/detail_partial', $data);
    }
    
    
    
    public function generate_url()
    {
        $nip     = $this->input->post('nip', TRUE);
        $periode = $this->input->post('periode', TRUE);

        if (empty($nip) || empty($periode)) {
            echo json_encode([
                'status' => false,
                'message' => 'Data tidak lengkap'
            ]);
            return;
        }

        // Pastikan slip ada
        $slip = $this->um->get_slip_periode_nip($nip, $periode);

        if (!$slip) {
            echo json_encode([
                'status' => false,
                'message' => 'Slip tidak ditemukan'
            ]);
            return;
        }

        $exp = time() + 300;

        $sig = Slip_signature::sign('pns', $nip, $periode, $exp);
        if ($sig === null) {
            echo json_encode([
                'status'  => false,
                'message' => 'Konfigurasi secret slip belum siap'
            ]);
            return;
        }

        $url = site_url(
    'admin/upload_slipgaji_pns/pdf_slip?' .
    http_build_query([
        'nip'     => $nip,
        'periode' => $periode,
        'exp'     => $exp,
        'sig'     => $sig
    ])
);

        echo json_encode([
            'status' => true,
            'url'    => $url
        ]);
    }
    
    public function pdf_pns($id)
    {
        $this->load->model('Upload_slipgaji_pns_model', 'um');

        // Ambil data slip
        $data['slip'] = $this->um->get_slip($id);

        if (!$data['slip']) {
            show_404();
        }

        // Load Dompdf
        require_once APPPATH . 'third_party/dompdf/autoload.inc.php';

        $options = new \Dompdf\Options();

        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new \Dompdf\Dompdf($options);

        // Generate HTML dari view
        $html = $this->load->view(
            'admin/upload_slipgaji_pns/pdf_pns',
            $data,
            TRUE
        );

        // Generate PDF
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        // Tampilkan PDF di browser
        $dompdf->stream(
            'Slip_Gaji_pns_' . $data['slip']->nip . '.pdf',
            array(
                'Attachment' => false
            )
        );
    }
    public function pdf_slip()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        // Ambil parameter
        $nip     = trim($this->input->get('nip', TRUE));
        $periode = trim($this->input->get('periode', TRUE));
        $exp     = $this->input->get('exp', TRUE);
        $sig     = $this->input->get('sig', TRUE);

        // Validasi parameter
        if (empty($nip) || empty($periode) || empty($exp) || empty($sig)) {
            show_error('Parameter tidak lengkap.', 400);
        }

        // Cek expired & signature
        if (!Slip_signature::verify('pns', $nip, $periode, $exp, $sig)) {
            log_message('info', sprintf('Rejected pdf_slip type=pns periode=%s ip=%s', preg_replace('/[^0-9-]/', '', $periode), $this->input->ip_address()));
            show_error('Signature tidak valid atau kadaluarsa.', 403);
        }
        log_message('info', sprintf('pdf_slip download type=pns nip=%s periode=%s ip=%s', preg_replace('/[^A-Za-z0-9._-]/', '', $nip), $periode, $this->input->ip_address()));

        // Ambil data
        $data['slip'] = $this->um->get_slip_periode_nip($nip, $periode);

        if (!$data['slip']) {
            show_error('Slip gaji tidak ditemukan.', 404);
        }

        require_once APPPATH.'third_party/dompdf/autoload.inc.php';

        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new \Dompdf\Dompdf($options);

        $html = $this->load->view(
            'admin/upload_slipgaji_pns/pdf',
            $data,
            TRUE
        );

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Slip_Gaji_'.$nip.'_'.$periode.'.pdf"');

        echo $dompdf->output();
        exit;
    }
    
    public function get_ajax_detail($iddata = NULL)
    {
        header('Content-Type: application/json');

        if (!$iddata) {
            echo json_encode(['draw' => 0, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => []]);
            return;
        }

        $list_data = $this->um->get_detail_by_period($iddata);
        $data_array = !empty($list_data) ? $list_data : array();

        $output = array(
            "draw"            => isset($_POST['draw']) ? intval($_POST['draw']) : 1,
            "recordsTotal"    => count($data_array),
            "recordsFiltered" => count($data_array),
            "data"            => $data_array
        );

        echo json_encode($output);
    }
    private function excelValue($worksheet, $cell)
    {
        $value = $worksheet->getCell($cell)->getValue();

        if ($value === null || $value === '') {
            return 0;
        }

        if (is_string($value)) {
            $value = str_replace(',', '', trim($value));

            // jika masih berupa formula, kembalikan 0
            if (substr($value, 0, 1) == '=') {
                return 0;
            }
        }

        return $value;
    }
    
    public function upload()
    {
        require_once APPPATH . 'third_party/PhpSpreadsheet/autoload.php';

        $config['upload_path']   = './uploads/slipgaji/';
        $config['allowed_types'] = 'xls|xlsx';
        $config['encrypt_name']  = TRUE;

        $this->load->library('upload', $config);

        if (!$this->upload->do_upload('file_excel')) {
            log_message('error', 'Upload_slipgaji_pns upload error: ' . strip_tags((string) $this->upload->display_errors('', '')));
            $this->session->set_flashdata('error', 'Gagal upload file Excel. Pastikan format .xls/.xlsx sesuai.');
            redirect('admin/upload_slipgaji_pns');
            return;
        }

        $upload = $this->upload->data();
        $file   = $upload['full_path'];

        $db_siap = $this->load->database('siap', TRUE);

        try {

            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file);
            $reader->setReadDataOnly(true);

            $objPHPExcel = $reader->load($file);
            $namaSheet = 'upload';

            if (!$objPHPExcel->sheetNameExists($namaSheet)) {
                unlink($file);
                die("Sheet <b>{$namaSheet}</b> tidak ditemukan.");
            }

            $worksheet = $objPHPExcel->getSheetByName($namaSheet);

            $highestRow = $worksheet->getHighestRow();
            $getCellval = function($col, $row) use ($worksheet) {
                $value = $worksheet->getCell($col . $row)->getValue();

                if (is_string($value)) {
                    $value = trim($value);
                }

                return $value;
            };
            $getCell = function($col, $row) use ($worksheet) {
                $value = $worksheet->getCell($col . $row)->getCalculatedValue();

                if (is_string($value)) {
                    $value = trim($value);
                }

                return $value;
            };
            $getValue = function($col, $row) use ($worksheet) {
                $value = $worksheet->getCell($col . $row)->getValue();

                if (is_string($value)) {
                    $value = trim($value);
                }

                return $value;
            };

            $getNumber = function($col, $row) use ($getCell) {
                $value = $getCell($col, $row);

                if ($value === null || $value === '') {
                    return 0;
                }

                return str_replace(',', '', $value);
            };

            for ($row = 3; $row <= $highestRow; $row++) {

                // Skip jika NIP kosong
                if (trim($worksheet->getCell('D' . $row)->getValue()) == '') {
                    continue;
                }

                $nip = $getCell('D', $row);

                if ($nip == '') {
                    continue;
                }

                $sql = "INSERT INTO payroll_pns
                (
                    bulan,
                    tahun,
                    nip,
                    nama_karyawan,
                    gaji_pokok,
                    tunjangan_istri_suami,
                    tunjangan_anak,
                    tunjangan_umum,
                    tunjangan_fungsional,
                    tunjangan_kompetensi,
                    pembulatan,
                    tunjangan_beras,
                    tunj_pajak_penghasilan,
                    uang_makan,
                    remunerasi,
                    jabatan,
                    golongan,
                    grade,
                    tgl_perhitungan,
                    pajak_remunerasi,
                    sewa_lahan,
                    p_umakan,
                    bpjs,
                    bpjs_kel,
                    srd,
                    p_peng,
                    iuran
                )
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";

                $db_siap->query($sql, array(
                    $getNumber('B', $row),
                    $getNumber('C', $row),
                    $getCell('D', $row),
                    $getCell('E', $row),
                    $getNumber('J', $row),
                    $getNumber('K', $row),

                    $getNumber('L', $row),
                    $getNumber('M', $row),
                    $getNumber('N', $row),
                    $getNumber('O', $row),
                    $getNumber('P', $row),
                    $getNumber('Q', $row),
                    $getNumber('R', $row),
                    $getNumber('S', $row),
                    $getNumber('T', $row),
                    $getCell('F', $row),
                    $getCell('H', $row),
                    $getCell('I', $row),
                    $getValue('U', $row),                    
                    $getValue('V', $row),                    
                    $getValue('W', $row),                    
                    $getValue('X', $row),                    
                    $getValue('Y', $row),                    
                    $getValue('Z', $row),                    
                    $getValue('AA', $row),                    
                    $getValue('AB', $row),                    
                    $getValue('AC', $row),                    
                ));
            }

            // Hapus file setelah selesai
            unlink($file);

            echo "Import berhasil dari sheet <b>{$namaSheet}</b>";

            redirect('admin/upload_slipgaji_pns');

        } catch (Exception $e) {

            if (file_exists($file)) {
                unlink($file);
            }

            log_message('error', 'Upload_slipgaji_pns import error: ' . $e->getMessage());
            $this->session->set_flashdata('error', 'Gagal memproses file Excel slip gaji PNS.');
            redirect('admin/upload_slipgaji_pns');
        }
    }
    
    public function detail($id_param = NULL)
    {
        if (!$id_param) {
            redirect('admin/upload_slipgaji_pns');
        }
        // print_r($id_param);

        // Pecah parameter bulan-tahun (Contoh: "01-2026")
        // $param = explode('-', $id_param);
        // $param = explode('-', $id_param);
        // $bulan = isset($param[0]) ? $param[0] : null;
        // $tahun = isset($param[1]) ? $param[1] : null;

        // Ambil data rincian dari model
        $data['details'] = $this->um->get_detail_by_period($id_param);
        // $data['bulan']   = $bulan;
        // $data['tahun']   = $tahun;

        // Tampilkan ke view detail
        $this->load->view('admin/upload_slipgaji_pns/detail', $data);
    }
    public function delete($id)
    {
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Method Not Allowed', 405);
            return;
        }

        $this->um->delete($id);

        $this->session->set_flashdata(
            'success',
            'Data berhasil dihapus.'
        );

        redirect('admin/upload_slipgaji_pns');
    }
}