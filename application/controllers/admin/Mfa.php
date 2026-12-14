<?php defined('BASEPATH') OR exit('No direct script access allowed');

class Mfa extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('GoogleAuthenticator');
    }

    // =============================
    // FORCE SETUP QR
    // =============================
    public function force_setup()
    {
        $userId = $this->session->userdata('tmp_setup_mfa');

        if (!$userId) {
            redirect('admin/login');
            return;
        }

        $user = $this->db->where('id', $userId)->get('users')->row();

        if (!$user) {
            redirect('admin/login');
            return;
        }

        if (empty($user->mfa_secret)) {
            $secret = $this->googleauthenticator->createSecret(32);

            $this->db->where('id', $userId)->update('users', [
                'mfa_secret' => $secret
            ]);
        } else {
            $secret = $user->mfa_secret;
        }

        $data['qrCodeUrl'] = $this->googleauthenticator->getQRCodeGoogleUrl(
            'Arsita',
            $user->username,
            $secret
        );

        $this->load->view('admin/mfa_force_setup_view', $data);
    }

    // =============================
    // VERIFY SETUP
    // =============================
    public function verify_force_setup()
    {
        $userId = $this->session->userdata('tmp_setup_mfa');
        $otp    = $this->input->post('otp', true);

        if (!$userId || !$otp) {
            redirect('admin/login');
            return;
        }

        $user = $this->db->where('id', $userId)->get('users')->row();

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
            redirect('admin/mfa/force_setup');
            return;
        }

        // Aktifkan MFA
        $this->db->where('id', $userId)->update('users', [
            'mfa_enabled' => 1
        ]);

        // Login otomatis
        $this->session->sess_regenerate(TRUE);

        if ($user->role === 'approver_simrs') {
            // This role receives an authenticated session without admin privileges.
            $sessionToken = bin2hex(random_bytes(32));
            $this->db->where('id', $user->id)->update('users', ['token' => $sessionToken]);
            $this->session->set_userdata([
                'login' => true,
                'admin_login' => false,
                'user_login' => false,
                'user_id' => $user->id,
                'admin_id' => $user->id,
                'user_name' => $user->fullname,
                'admin_name' => $user->fullname,
                'role' => $user->role,
                'session_token' => $sessionToken
            ]);
        } else {
            $this->session->set_userdata([
                'admin_login' => true,
                'admin_id'    => $user->id,
                'admin_name'  => $user->fullname
            ]);
        }

        $this->session->unset_userdata('tmp_setup_mfa');

        redirect('admin/dashboard');
    }
}
