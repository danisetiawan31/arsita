<?php defined('BASEPATH') or exit('No direct script access allowed');

class Device extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }

        $this->load->model('Device_model');
        $this->load->model('Karyawan_model');
    }

    public function index()
    {
        $this->load->view('admin/device');
    }

    // ================= FILTER + PAGINATION =================
    public function filter()
    {
        $karyawanId = $this->input->get('karyawan');
        $divisiId   = $this->input->get('divisi');
        $status     = $this->input->get('status') ?: 'all';

        $page   = max(1, (int) $this->input->get('page'));
        $limit  = 10;
        $offset = ($page - 1) * $limit;

        $devices = $this->Device_model
            ->get_all_with_karyawan($karyawanId, $divisiId, $status, $limit, $offset);

        $total = $this->Device_model
            ->count_all_with_karyawan($karyawanId, $divisiId, $status);

        $data = [
            'devices' => $devices,
            'pagination' => [
                'current' => $page,
                'total'   => max(1, ceil($total / $limit))
            ]
        ];

        $this->load->view('admin/device_table', $data);
    }

    // ================= SELECT2 =================
    public function search_karyawan()
    {
        echo json_encode([
            'results' => $this->Karyawan_model->search_karyawan(
                $this->input->get('q')
            ),
            'pagination' => ['more' => false]
        ]);
    }

    public function search_divisi()
    {
        echo json_encode([
            'results' => $this->Device_model->search_divisi(
                $this->input->get('q')
            ),
            'pagination' => ['more' => false]
        ]);
    }

    public function reset($karyawanId)
    {
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Method Not Allowed', 405);
            return;
        }

        $this->Device_model->delete_by_karyawan($karyawanId);
        $this->Karyawan_model->clear_token($karyawanId);
        $this->session->set_flashdata('success', 'Device berhasil direset');
        redirect('admin/device');
    }
}
