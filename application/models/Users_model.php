<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Users_model extends CI_Model
{
    protected $db_siap;
    protected $db_absen;
    protected $table = 'users'; // nama tabel user

    public function __construct()
    {
        parent::__construct();

        $this->db_siap  = $this->load->database('siap', TRUE);    // DB karyawan
        $this->db_absen = $this->load->database('default', TRUE); // DB absen

        date_default_timezone_set('Asia/Jakarta');
    }

    // Ambil semua user
    public function get_all_users()
    {
        return $this->db_absen->get($this->table)->result_array();
    }

    // Ambil user by ID
    public function get_user($id)
    {
        return $this->db_absen->get_where($this->table, ['id' => $id])->row_array();
    }

    // Tambah user
    public function add_user($data)
    {
        // ambil nama dari DB siap
        $karyawan = $this->db_siap
            ->get_where('karyawan', ['karyawanid' => $data['karyawan_id']])
            ->row_array();

        $data['fullname'] = $karyawan ? $karyawan['nama'] : '';

        // validasi role
        $allowed = ['admin', 'user', 'approver_simrs'];
        if (!in_array($data['role'], $allowed)) {
            $data['role'] = 'user';
        }

        // hash password
        $data['password'] = password_hash($data['password'], PASSWORD_BCRYPT);

        $this->db_absen->insert($this->table, $data);
    }

    // Update user
    public function update_user($id, $data)
    {
        // ambil nama dari DB
        $karyawan = $this->db_siap
            ->get_where('karyawan', ['karyawanid' => $data['karyawan_id']])
            ->row_array();

        $data['fullname'] = $karyawan ? $karyawan['nama'] : '';

        // validasi role
        $allowed = ['admin', 'user', 'approver_simrs'];
        if (!in_array($data['role'], $allowed)) {
            $data['role'] = 'user';
        }

        if (!empty($data['password'])) {
            $data['password'] = password_hash($data['password'], PASSWORD_BCRYPT);
        } else {
            unset($data['password']);
        }

        $this->db_absen->where('id', $id);
        $this->db_absen->update($this->table, $data);
    }

    // Delete user
    public function delete_user($id)
    {
        $this->db_absen->delete($this->table, ['id' => $id]);
    }

    public function count_users($keyword = null)
    {
        if ($keyword) {
            $this->db_absen->group_start();
            $this->db_absen->like('username', $keyword);
            $this->db_absen->or_like('fullname', $keyword);
            $this->db_absen->or_like('role', $keyword);
            $this->db_absen->group_end();
        }

        return $this->db_absen->count_all_results($this->table);
    }

    public function get_users_limit($limit, $start, $keyword = null)
    {
        if ($keyword) {
            $this->db_absen->group_start();
            $this->db_absen->like('username', $keyword);
            $this->db_absen->or_like('fullname', $keyword);
            $this->db_absen->or_like('role', $keyword);
            $this->db_absen->group_end();
        }

        return $this->db_absen
            ->limit($limit, $start)
            ->get($this->table)
            ->result_array();
    }

    public function get_karyawan()
    {
        return $this->db_siap
            ->select('karyawanid, nama')
            ->where('st_aktif', 1) // opsional: hanya aktif
            ->order_by('nama', 'ASC')
            ->get('karyawan')
            ->result_array();
    }
}
