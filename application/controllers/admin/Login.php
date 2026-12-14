<?php defined('BASEPATH') or exit('No direct script access allowed');

class Login extends CI_Controller
{
    public function index()
    {
        if ($this->session->userdata('login')) {
            $this->_redirect_by_role();
            return;
        }

        $this->load->view('admin/login_view');
    }

    public function proses()
    {
        $username = $this->input->post('username', true);
        $password = $this->input->post('password', true);

        if (!$username || !$password) {
            $this->session->set_flashdata('error', 'Username & Password wajib diisi');
            redirect('admin/login');
            return;
        }

        // 🔥 ambil user tanpa filter role
        $user = $this->db
            ->where('username', $username)
            ->get('users')
            ->row();

        if (!$user || !password_verify($password, $user->password)) {
            $this->session->set_flashdata('error', 'Login gagal');
            redirect('admin/login');
            return;
        }

        // =============================
        // CEK MFA
        // =============================
        if (empty($user->mfa_secret) || $user->mfa_enabled == 0) {

            $this->session->set_userdata([
                'tmp_setup_mfa' => $user->id
            ]);

            redirect('admin/mfa/force_setup');
            return;
        }

        // sementara simpan user id untuk OTP
        $this->session->set_userdata([
            'tmp_user_id' => $user->id
        ]);

        redirect('admin/login/mfa');
    }

    // =============================
    // FORM OTP
    // =============================
    public function mfa()
    {
        if (!$this->session->userdata('tmp_user_id')) {
            redirect('admin/login');
            return;
        }

        $data['server_time'] = time();
        $this->load->view('admin/mfa_login_view', $data);
    }

    // =============================
    // PROSES OTP
    // =============================
    public function mfa_proses()
    {
        $this->load->library('GoogleAuthenticator');

        $userId = $this->session->userdata('tmp_user_id');
        $otp    = $this->input->post('otp', true);

        if (!$userId || !$otp) {
            redirect('admin/login');
            return;
        }

        $user = $this->db
            ->where('id', $userId)
            ->get('users')
            ->row();

        if (!$user) {
            redirect('admin/login');
            return;
        }

        $check = $this->googleauthenticator->verifyCode(
            $user->mfa_secret,
            $otp,
            2
        );

        if (!$check) {
            $this->session->set_flashdata('error', 'OTP salah');
            redirect('admin/login/mfa');
            return;
        }

        // =============================
        // LOGIN BERHASIL
        // =============================
        $this->session->sess_regenerate(TRUE);

        $sessionToken = bin2hex(random_bytes(32));

        // update token device
        $this->db->where('id', $user->id)->update('users', [
            'token' => $sessionToken
        ]);

        // simpan session login
        $this->session->set_userdata([
            'login'         => true,
            'admin_login'   => ($user->role == 'admin'),
            'user_login'    => ($user->role == 'user'),
            'user_id'       => $user->id,
            'admin_id'      => $user->id,
            'user_name'     => $user->fullname,
            'admin_name'    => $user->fullname,
            'role'          => $user->role,
            'session_token' => $sessionToken
        ]);

        $this->session->unset_userdata('tmp_user_id');

        // redirect sesuai role
        $this->_redirect_by_role();
    }

    // =============================
    // REDIRECT ROLE
    // =============================
    private function _redirect_by_role()
    {
        $role = $this->session->userdata('role');

        if ($role == 'admin') {
            redirect('admin/dashboard');
        } elseif ($role == 'user' || $role == 'approver_simrs') {
            redirect('admin/dashboard');
        } else {
            redirect('admin/login');
        }
    }

    // =============================
    // LOGOUT
    // =============================
    public function logout()
    {
        $this->session->sess_destroy();
        redirect('admin/login');
    }
}
