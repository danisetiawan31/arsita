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
    // public function index()
    // {
    //     $data['admin_name'] = $this->session->userdata('admin_name');
    //     $data['total_karyawan'] = $this->Karyawan_model->total_karyawan();
    //     $data['total_karyawan_non_aktif'] = $this->Karyawan_model->total_karyawan_non_aktif();
    //     $this->load->view('admin/master', $data);
    // }

    public function index()
    {
        $data['admin_name'] = $this->session->userdata('admin_name');

        // ===============================
        // REKAP STATUS KEPEGAWAIAN
        // ===============================
        $rekap = $this->Karyawan_model->get_rekap_status_pegawai();

        $data['count_pns']         = $rekap['PNS'];
        $data['count_magang']      = $rekap['MAGANG'];
        $data['count_pppk']        = $rekap['PPPK'];
        $data['count_blu']         = $rekap['BLU'];
        $data['count_thl']         = $rekap['THL'];
        $data['count_mou']         = $rekap['MOU'];
        $data['count_outsourcing'] = $rekap['OUTSOURCING'];
        $data['count_zro']         = $rekap['BELUM_ADA_STATUS'];

        // ===============================
        // STATUS DATA PEGAWAI
        // ===============================
        $data['total_karyawan'] =
            $this->Karyawan_model->total_karyawan();

        $data['total_karyawan_non_aktif'] =
            $this->Karyawan_model->total_karyawan_non_aktif();

        $data['total_semua_karyawan'] =
            $data['total_karyawan'] +
            $data['total_karyawan_non_aktif'];

        $this->load->view('admin/master', $data);
    }
}
