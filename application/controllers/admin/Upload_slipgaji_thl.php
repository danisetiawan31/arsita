<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Upload_slipgaji_thl extends CI_Controller
{
    protected $db_siap;

    public function __construct()
    {
        parent::__construct();
        $allowUser = ['generate_url', 'pdf_thl'];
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
        $this->load->model('Upload_slipgaji_thl_model', 'um');
        $this->db_siap = $this->load->database('siap', TRUE);
    }

    public function index()
    {
        $limit = 10;
        $start = $this->input->get('per_page') ? $this->input->get('per_page') : 0;

        // Jumlah data
        $total = $this->um->count_all();

        // Pagination
        $config['base_url'] = base_url('index.php/admin/upload_slipgaji_thl');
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

        $this->load->view('admin/upload_slipgaji_thl/index', $data);
    }
    
    public function get_ajax()
    {
        $list = $this->um->get_datatables();
        $data = array();
        $no   = $this->input->post('start');

        foreach ($list as $field) {
    $no++;

    $row = array();

    // No
    $row[] = $no;

    // Tahun
    $row[] = $field->TAHUN ?? '-';

    // Bulan
    $row[] = $field->BULAN ?? '-';

    // Parameter detail: MM-YYYY
    $id_param_tahun = str_pad(
        $field->bulan_a,
        2,
        '0',
        STR_PAD_LEFT
    ) . '-' . $field->TAHUN;

    // ID untuk hapus
    $id_param = $field->id;

    $row[] = '
        <a href="' . base_url(
            'index.php/admin/upload_slipgaji_thl/detail/' . $id_param
        ) . '" class="btn btn-danger btn-sm btn-detail-slip">
            <i class="fa fa-receipt"></i> Detail
        </a>

        <a href="' . base_url(
            'index.php/admin/upload_slipgaji_thl/delete/' . $id_param_tahun
        ) . '" class="btn btn-danger btn-sm btn-delete-slip">
            <i class="fa fa-trash"></i> Hapus
        </a>
    ';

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

    var $column_search_detail = array('payroll_thl.nip', 'karyawan.nama', 'karyawan.jabatan', 'payroll_thl.golongan', 'payroll_thl.grade');
    var $order_detail         = array('payroll_thl.id' => 'DESC');

    private function _get_datatables_query_detail()
    {
        $this->db_siap->select('payroll_thl.*, karyawan.nama AS nama_karyawan, karyawan.nama_asli, karyawan.jabatan AS jabatan_karyawan');
        $this->db_siap->from('payroll_thl');
        $this->db_siap->join('karyawan', 'karyawan.nip = payroll_thl.nip', 'left');

        // Filter Periode jika dikirim dari AJAX
        if ($this->input->post('bulan')) {
            $this->db_siap->where('payroll_thl.bulan', $this->input->post('bulan'));
        }
        if ($this->input->post('tahun')) {
            $this->db_siap->where('payroll_thl.tahun', $this->input->post('tahun'));
        }

        // Pencarian Field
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

        // Sorting
        if ($this->input->post('order')) {
            $this->db_siap->order_by($this->input->post('order')['0']['column'], $this->input->post('order')['0']['dir']);
        } else if (isset($this->order_detail)) {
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
        $this->load->view('admin/upload_slipgaji_thl/detail_partial', $data);
    }
    // public function pdf_thl($id)
    // {
    //     $this->load->model('Upload_slipgaji_thl_model', 'um');

    //     $data['slip'] = $this->um->get_slip($id);

    //     if (!$data['slip']) {
    //         show_404();
    //     }

    //     // Load Dompdf
    //     require_once APPPATH.'third_party/dompdf/autoload.inc.php';

    //     $dompdf = new Dompdf\Dompdf();

    //     $html = $this->load->view('admin/upload_slipgaji_thl/pdf_thl', $data, TRUE);

    //     $dompdf->loadHtml($html);
    //     $dompdf->setPaper('A4', 'portrait');
    //     $dompdf->render();

    //     $dompdf->stream('Slip_Gaji_'.$data['slip']->nip.'.pdf', array(
    //         'Attachment' => false
    //     ));
    // }
    public function pdf_thl($id)
    {
        $this->load->model('Upload_slipgaji_yhl_model', 'um');

        // Ambil data slip
        $data['slip'] = $this->um->get_slip($id);

        if (!$data['slip']) {
            show_404();
        }

        // Load Dompdf
        require_once APPPATH . 'third_party/dompdf/autoload.inc.php';

        $options = new \Dompdf\Options();

        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new \Dompdf\Dompdf($options);

        // Generate HTML dari view
        $html = $this->load->view(
            'admin/upload_slipgaji_thl/pdf_thl',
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

        $payload = $nip.'|'.$periode.'|'.$exp;

        $sig = hash_hmac(
            'sha256',
            $payload,
            SLIP_SECRET_KEY
        );

        $url = site_url(
            'admin/slipgaji/pdf?' .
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

        // Cek expired
        if (time() > (int)$exp) {
            show_error('Link sudah kadaluarsa.', 403);
        }

        // Validasi signature
        $payload = $nip . '|' . $periode . '|' . $exp;

        $expected = hash_hmac(
            'sha256',
            $payload,
            'RSUP_DRSITANALA_SECRET_2026'
        );

        if (!hash_equals($expected, $sig)) {
            show_error('Signature tidak valid.', 403);
        }

        // Ambil data
        $data['slip'] = $this->um->get_slip_periode_nip($nip, $periode);

        if (!$data['slip']) {
            show_error('Slip gaji tidak ditemukan.', 404);
        }

        require_once APPPATH.'third_party/dompdf/autoload.inc.php';

        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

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
    public function pdf()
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

    // Cek expired
    if (time() > (int)$exp) {
        show_error('Link sudah kadaluarsa.', 403);
    }

    // Validasi signature
    $payload = $nip . '|' . $periode . '|' . $exp;

    $expected = hash_hmac(
        'sha256',
        $payload,
        SLIP_SECRET_KEY
    );

    if (!hash_equals($expected, $sig)) {
        show_error('Signature tidak valid.', 403);
    }

    // Ambil data
    $data['slip'] = $this->um->get_slip_periode_nip($nip, $periode);

    if (!$data['slip']) {
        show_error('Slip gaji tidak ditemukan.', 404);
    }

    require_once APPPATH.'third_party/dompdf/autoload.inc.php';

    $options = new \Dompdf\Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', true);

    $dompdf = new \Dompdf\Dompdf($options);

    $html = $this->load->view(
        'admin/upload_slipgaji_thl/pdf_thl',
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
        require_once APPPATH . 'third_party/PHPExcel/PHPExcel.php';
        require_once APPPATH . 'third_party/PHPExcel/PHPExcel/IOFactory.php';

        $config['upload_path']   = './uploads/slipgaji/';
        $config['allowed_types'] = 'xls|xlsx';
        $config['encrypt_name']  = TRUE;

        $this->load->library('upload', $config);

        if (!$this->upload->do_upload('file_excel')) {
            die($this->upload->display_errors());
        }

        $upload = $this->upload->data();
        $file   = $upload['full_path'];

        $db_siap = $this->load->database('siap', TRUE);

        try {

            $reader = PHPExcel_IOFactory::createReaderForFile($file);
            $reader->setReadDataOnly(false);

            $objPHPExcel = $reader->load($file);
            $worksheet   = $objPHPExcel->getActiveSheet();

            $highestRow = $worksheet->getHighestRow();

            $getCell = function($col, $row) use ($worksheet) {
                $value = $worksheet->getCell($col . $row)->getValue();

                if (is_string($value)) {
                    $value = trim($value);
                }

                return $value;
            };
            
            $getCalculated = function($col, $row) use ($worksheet) {
                $value = $worksheet->getCell($col . $row)->getCalculatedValue();

                if (is_string($value)) {
                    $value = trim($value);
                }

                return $value;
            };
            $getDate = function($col, $row) use ($worksheet) {
                $value = $worksheet->getCell($col . $row)->getValue();

                if ($value instanceof PHPExcel_RichText) {
                    $value = $value->getPlainText();
                }

                if (is_numeric($value)) {
                    return PHPExcel_Shared_Date::ExcelToPHPObject($value);
                }

                if ($value instanceof DateTime) {
                    return $value;
                }

                return null;
            };
            $getNumber = function($col, $row) use ($getCell) {
                $value = $getCell($col, $row);

                if ($value === null || $value === '') {
                    return 0;
                }

                return str_replace(',', '', $value);
            };

            for ($row = 8; $row <= $highestRow; $row++) {

                // Skip jika NIP kosong
                if (trim($worksheet->getCell('A'.$row)->getValue()) == '') {
                    continue;
                }

                $sql = "INSERT INTO payroll_thl
                (
                        nip,
                        jabatan,
                        pendidikan,
                        gt,
                        tmt,
                        tgl_perhitungan,
                        tahun,
                        bulan,
                        golongan,
                        koding,
                        grade,
                        insentif,
                        gapok_p3k,
                        uang_makan,
                        tunjangan_beras,
                        tunjangan_bpjs_kesehatan,
                        tunjangan_bpjs_tk,
                        bruto,
                        pembayaran_bpjs_kesehatan,
                        pembayaran_bpjs_tk,
                        pendapatan_bpjs,
                        potongan_uang_makan,
                        total_potongan,
                        pendapatan_setelah_potongan,
                        pajak,
                        netto,
                        dplk_bri,
                        sewa_lahan_asset,
                        take_home_pay,
                        pajak_insertif,
                        iuran_bpjskes,
                        iuran_bpjskesrs
                )
                
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
                
                $tmt = $worksheet->getCell('I'.$row)->getValue();

                if (is_numeric($tmt)) {
                    $tmt = date('Y-m-d', PHPExcel_Shared_Date::ExcelToPHP($tmt));
                } else {
                    $tmt = null;
                }

                $tgl_perhitungan = $worksheet->getCell('K'.$row)->getValue();

                if (is_numeric($tgl_perhitungan)) {
                    $tgl_perhitungan = date('Y-m-d', PHPExcel_Shared_Date::ExcelToPHP($tgl_perhitungan));
                } else {
                    $tgl_perhitungan = null;
                }
                $nip = $getNumber('F',$row);

                if ($nip == '') {
                    continue;
                }
                
                $tanggal_mulai = $getDate('J', $row);
                $tanggal_akhir = $getDate('K', $row);

                $tahun = 0;
                $bulan = 0;

                if ($tanggal_mulai && $tanggal_akhir) {
                    $diff = $tanggal_mulai->diff($tanggal_akhir);

                    $tahun = $diff->y;
                    $bulan = $diff->m;
                }

                $db_siap->query($sql, array(
                    $nip,
                    $getCell('E', $row),
                    $getCell('G', $row),
                    $getCell('H', $row),
                    $tmt,
                    $tgl_perhitungan,
                    $tahun,
                    $bulan,
                    '',
                    '',
                    '',
                    '',
                    $getCalculated('S', $row),
                    $getCalculated('T', $row),
                    '',
                    $getNumber('V', $row),
                    $getCalculated('W', $row),
                    $getCalculated('X', $row),
                    $getCalculated('AA', $row),
                    $getCalculated('AD', $row),
                    '',
                    '',
                    '',
                    '',
                    '',
                    $getCalculated('AG', $row),
                    $getNumber('AH', $row),
                    '',
                    $getCalculated('AK', $row),
                    '',
                    '',
                    ''

                ));
                
            }

            echo "Import berhasil";
            redirect('admin/upload_slipgaji_thl');

        } catch (Exception $e) {
            echo $e->getMessage();
        }
    }
    
    public function detail($id_param = NULL)
    {
        if (!$id_param) {
            redirect('admin/upload_slipgaji_thl');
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
        $this->load->view('admin/upload_slipgaji_thl/detail', $data);
    }
    public function delete($id)
    {
        $this->um->delete($id);

        $this->session->set_flashdata(
            'success',
            'Data berhasil dihapus.'
        );

        redirect('admin/upload_slipgaji_thl');
    }
}