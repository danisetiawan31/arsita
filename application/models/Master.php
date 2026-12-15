<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Master extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }
        $this->load->model('master/Master_karyawan_model', 'Karyawan_model');
    }

    // Halaman dashboard
    public function index()
    {
        $data['admin_name'] = $this->session->userdata('admin_name');
        $data['total_karyawan'] = $this->Karyawan_model->total_karyawan();
        $this->load->view('admin/master', $data);
    }
}
