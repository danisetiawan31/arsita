<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Dashboard extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        // 🔥 cek login semua role
        if (!$this->session->userdata('login')) {
            redirect('admin/login');
        }

        if ($this->session->userdata('role') !== 'approver_simrs') {
            $this->load->model('Dashboard_model', 'dm');
            $this->load->model('Karyawan_model', 'km');
        }
    }

    public function index()
    {
        $role = $this->session->userdata('role');

        // data umum
        $data['user_name'] = $this->session->userdata('user_name');
        $data['role']      = $role;

        if ($role === 'approver_simrs') {
            $this->load->view('admin/dashboard', $data);
            return;
        }

        // the screen key card shows only while keys are turned on
        $this->load->config('qr_config');
        $this->load->library('Liveqr_kiosk_auth');
        $data['liveqr_keys_required'] = Liveqr_kiosk_auth::keys_required($this->config->item('liveqr_require_key'));

        $jumlah_karyawan = $this->km->get_jumlah_karyawan();

        $data['count_pns']         = $jumlah_karyawan['PNS'];
        $data['count_blu']         = $jumlah_karyawan['BLU'];
        $data['count_thl']         = $jumlah_karyawan['THL'];
        $data['count_outsourcing'] = $jumlah_karyawan['OUTSOURCING'];
        $data['count_zro'] = $jumlah_karyawan['ZRO'];

        $data['count_total_karyawan'] =
            $data['count_pns'] +
            $data['count_blu'] +
            $data['count_thl'] +
            $data['count_outsourcing'] +
            $data['count_zro'];

        // contoh: hanya admin yang lihat data cuti
        if ($role == 'admin') {
            $data['count_cuti'] = $this->dm->count_cuti_menunggu();
        } else {
            $data['count_cuti'] = null;
        }

        $this->load->view('admin/dashboard', $data);
    }

    public function count_cuti()
    {
        // 🔥 optional: hanya admin boleh akses
        if ($this->session->userdata('role') != 'admin') {
            echo json_encode(['count' => 0]);
            return;
        }

        $count = $this->dm->count_cuti_menunggu();
        echo json_encode(['count' => $count]);
    }
}
