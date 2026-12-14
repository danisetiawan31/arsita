<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Users extends CI_Controller
{
    protected $db_siap;
    protected $db_absen;

    public function __construct()
    {
        parent::__construct();

        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }

        $this->load->library('pagination');
        $this->load->model('Users_model', 'um');
    }

    // List semua user
    public function index()
    {
        $limit = 10;

        // Ambil keyword & page dari GET
        $keyword = $this->input->get('q');
        $page = $this->input->get('per_page');

        $start = $page ? $page : 0;

        // Total data
        $total = $this->um->count_users($keyword);

        // Config pagination
        $config['base_url'] = base_url('index.php/admin/users');
        $config['total_rows'] = $total;
        $config['per_page'] = $limit;

        // CI pagination menggunakan query string.
        $config['page_query_string'] = true;
        $config['query_string_segment'] = 'per_page';

        // Supaya filter pencarian tidak hilang.
        if ($keyword) {
            $config['reuse_query_string'] = true;
        }

        // Bootstrap style
        $config['full_tag_open'] = '<ul class="pagination justify-content-center">';
        $config['full_tag_close'] = '</ul>';

        $config['first_link'] = 'First';
        $config['last_link'] = 'Last';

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

        $config['attributes'] = array(
            'class' => 'page-link'
        );

        $this->pagination->initialize($config);

        // Ambil data
        $data['users'] = $this->um->get_users_limit(
            $limit,
            $start,
            $keyword
        );

        $data['pagination'] = $this->pagination->create_links();
        $data['keyword'] = $keyword;
        $data['karyawan'] = $this->um->get_karyawan();

        $this->load->view('admin/users/index', $data);
    }

    // Form tambah user
    public function add()
    {
        if (!$this->input->post()) {
            redirect('admin/users');
            return;
        }

        $data = array(
            'karyawan_id' => $this->input->post('karyawan_id'),
            'username' => $this->input->post('username'),
            'password' => $this->input->post('password'),
            'role' => $this->input->post('role'),
            'created_at' => date('Y-m-d H:i:s')
        );

        $this->um->add_user($data);

        $this->session->set_flashdata(
            'success',
            'Data user berhasil ditambahkan.'
        );

        redirect('admin/users');
    }

    // Form edit user
    public function edit($id)
    {
        $data['user'] = $this->um->get_user($id);

        if ($this->input->post()) {
            $this->um->update_user(
                $id,
                $this->input->post()
            );

            $this->session->set_flashdata(
                'success',
                'Data user berhasil diperbarui.'
            );

            redirect('admin/users');
            return;
        }

        $this->load->view('admin/users/edit', $data);
    }

    // Hapus user
    public function delete($id)
    {
        $this->um->delete_user($id);

        $this->session->set_flashdata(
            'success',
            'Data user berhasil dihapus.'
        );

        redirect('admin/users');
    }
}
