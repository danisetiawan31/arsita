<?php defined('BASEPATH') or exit('No direct script access allowed');
class Locations extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }
        $this->load->database();
    }

    public function index()
    {
        $data['rows'] = $this->db
            ->order_by('name', 'asc')
            ->get('attendance_locations')
            ->result();

        $this->load->view('admin/locations', $data);
    }

    public function save()
    {
        $this->db->insert('attendance_locations', [
            'name'   => $this->input->post('name'),
            'lat'    => $this->input->post('lat'),
            'lng'    => $this->input->post('lng'),
            'radius' => $this->input->post('radius')
        ]);
        redirect('admin/locations');
    }
}
