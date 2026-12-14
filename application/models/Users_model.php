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

    public function has_mfa_enroll_columns()
    {
        return method_exists($this->db_absen, 'field_exists')
            && $this->db_absen->field_exists('mfa_enroll_token_hash', $this->table)
            && $this->db_absen->field_exists('mfa_enroll_expires_at', $this->table);
    }

    /**
     * Generates and stores a one-time MFA enrolment token for an admin/operator user.
     * Returns raw uppercase token once, or null if schema columns are absent or user not found.
     */
    public function issue_mfa_enrollment($id, $resetExistingMfa = true)
    {
        $user = $this->get_user((int) $id);
        if (!$user || !$this->has_mfa_enroll_columns()) {
            return null;
        }

        $rawToken = strtoupper(bin2hex(random_bytes(8)));
        $update = [
            'mfa_enroll_token_hash' => hash('sha256', $rawToken),
            'mfa_enroll_expires_at' => date('Y-m-d H:i:s', time() + 86400),
        ];
        if ($resetExistingMfa) {
            $update['mfa_enabled'] = 0;
            $update['mfa_secret'] = null;
            if ($this->db_absen->field_exists('last_otp_step', $this->table)) {
                $update['last_otp_step'] = null;
            }
        }

        $this->db_absen->where('id', (int) $id)->update($this->table, $update);
        return $rawToken;
    }

    // Update user
    public function update_user($id, $data)
    {
        $existing = $this->get_user((int) $id);
        $karyawanId = isset($data['karyawan_id']) ? (int) $data['karyawan_id'] : 0;
        $karyawan = $this->db_siap
            ->get_where('karyawan', ['karyawanid' => $karyawanId])
            ->row_array();

        $allowed = ['admin', 'user', 'approver_simrs'];
        $role = isset($data['role']) && in_array($data['role'], $allowed, true) ? $data['role'] : 'user';

        $update = [
            'karyawan_id' => $karyawanId,
            'username'    => isset($data['username']) ? trim((string) $data['username']) : '',
            'fullname'    => $karyawan ? $karyawan['nama'] : '',
            'role'        => $role,
        ];

        $passwordChanged = !empty($data['password']);
        if ($passwordChanged) {
            $update['password'] = password_hash((string) $data['password'], PASSWORD_BCRYPT);
        }

        $roleChanged = $existing && ((string) ($existing['role'] ?? '') !== (string) $role);
        if ($passwordChanged || $roleChanged) {
            $update['token'] = null;
        }

        $this->db_absen->where('id', (int) $id);
        $this->db_absen->update($this->table, $update);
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
