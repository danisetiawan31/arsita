<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Slipgaji_thl extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        $method = $this->router->fetch_method();
        if ($method !== 'pdf' && $method !== 'generate_url') {
            if (!$this->session->userdata('login')) {
                redirect('admin/login');
            }
            if (!$this->session->userdata('admin_login')) {
                show_error('Akses ditolak', 403);
            }
        }

        $this->load->library('Slip_signature');
        $this->load->model('Upload_slipgaji_thl_model', 'um');
    }

    public function index()
    {
        echo "Slipgaji Controller OK";
    }

    public function generate_url()
    {
        
    
        if (!$this->session->userdata('login') || !$this->session->userdata('admin_login')) {
            $this->output->set_status_header(403);
            echo json_encode([
                'status'  => false,
                'message' => 'Unauthorized'
            ]);
            return;
        }

        $nip     = $this->input->post('nip', TRUE);
        $periode = $this->input->post('periode', TRUE);

        if (empty($nip) || empty($periode)) {
            echo json_encode([
                'status'  => false,
                'message' => 'Data tidak lengkap'
            ]);
            return;
        }

        $exp = time() + 300;
        $sig = Slip_signature::sign('thl', $nip, $periode, $exp);
        if ($sig === null) {
            echo json_encode([
                'status'  => false,
                'message' => 'Konfigurasi secret slip belum siap'
            ]);
            return;
        }

        echo json_encode([
            'status' => true,
            'url' => site_url(
                'admin/slipgaji_thl/pdf?' .
                http_build_query([
                    'nip'      => $nip,
                    'periode'  => $periode,
                    'exp'      => $exp,
                    'sig'      => $sig
                ])
            )
        ]);
    }

    public function pdf()
    {
        while (ob_get_level()) {
            ob_end_clean();
        }

        $nip     = $this->input->get('nip', TRUE);
        $periode = $this->input->get('periode', TRUE);
        $exp     = $this->input->get('exp', TRUE);
        $sig     = $this->input->get('sig', TRUE);

        if (!$nip || !$periode || !$exp || !$sig) {
            show_error('Parameter tidak lengkap', 400);
        }

        if (!Slip_signature::verify('thl', $nip, $periode, $exp, $sig)) {
            show_error('Signature tidak valid atau kadaluarsa', 403);
        }

        $data['slip'] = $this->um->get_slip_periode_nip($nip, $periode);

        if (!$data['slip']) {
            show_error('Slip tidak ditemukan', 404);
        }

        require_once APPPATH . 'third_party/dompdf/autoload.inc.php';

        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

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
        header('Content-Disposition: inline; filename="Slip_'.$nip.'_'.$periode.'.pdf"');

        echo $dompdf->output();
    }
}