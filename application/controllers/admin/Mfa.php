<?php defined('BASEPATH') OR exit('No direct script access allowed');

class Mfa extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('GoogleAuthenticator');
        $this->load->library('Auth_throttle');
    }

    private function abort_setup($message = null)
    {
        $this->session->unset_userdata([
            'tmp_setup_mfa',
            'tmp_setup_mfa_verified',
            'tmp_setup_mfa_secret',
        ]);
        if ($message !== null) {
            $this->session->set_flashdata('error', $message);
        }
        redirect('admin/login');
    }

    private function validate_enrollment_state($user)
    {
        if (!$user || !property_exists($user, 'mfa_enroll_token_hash') || !property_exists($user, 'mfa_enroll_expires_at')) {
            $this->abort_setup('Kolom aktivasi MFA belum tersedia. Hubungi pengelola sistem.');
            return false;
        }
        $hasValidToken = !empty($user->mfa_enroll_token_hash)
            && !empty($user->mfa_enroll_expires_at)
            && strtotime($user->mfa_enroll_expires_at) > time();
        if (!$hasValidToken) {
            $this->abort_setup('Aktivasi MFA memerlukan kode satu kali yang valid dari Admin atau CLI.');
            return false;
        }
        return true;
    }

    // =============================
    // FORCE SETUP (Step 1: Activation Code -> Step 2: QR Secret)
    // =============================
    public function force_setup()
    {
        $userId = (int) $this->session->userdata('tmp_setup_mfa');
        if ($userId <= 0) {
            redirect('admin/login');
            return;
        }

        $user = $this->db->where('id', $userId)->get('users')->row();
        if (!$this->validate_enrollment_state($user)) {
            return;
        }

        $verifiedUserId = (int) $this->session->userdata('tmp_setup_mfa_verified');
        $pendingSecret  = (string) $this->session->userdata('tmp_setup_mfa_secret');
        $enrollVerified = ($verifiedUserId === $userId && $pendingSecret !== '');

        $data['enrollVerified'] = $enrollVerified;
        $data['qrCodeUrl'] = $enrollVerified
            ? $this->googleauthenticator->getQRCodeGoogleUrl('Arsita', $user->username, $pendingSecret)
            : null;

        $this->load->view('admin/mfa_force_setup_view', $data);
    }

    // =============================
    // VERIFY ACTIVATION CODE (BEFORE GENERATING/SHOWING SECRET)
    // =============================
    public function verify_enroll_token()
    {
        $userId      = (int) $this->session->userdata('tmp_setup_mfa');
        $enrollToken = trim((string) $this->input->post('enroll_token', true));

        if ($userId <= 0) {
            redirect('admin/login');
            return;
        }

        $ip = is_object($this->input) && method_exists($this->input, 'ip_address')
            ? (string) $this->input->ip_address()
            : '0.0.0.0';
        $tokenIdentifier = 'setup_token:' . $userId;

        if (isset($this->auth_throttle) && !$this->auth_throttle->check_admin_allowed($this->db, $ip, $tokenIdentifier, 'otp')) {
            $this->session->set_flashdata('error', 'Terlalu banyak percobaan kode aktivasi salah. Coba lagi nanti.');
            redirect('admin/mfa/force_setup');
            return;
        }

        $user = $this->db->where('id', $userId)->get('users')->row();
        if (!$this->validate_enrollment_state($user)) {
            return;
        }

        if ($enrollToken === '' || !hash_equals((string) $user->mfa_enroll_token_hash, hash('sha256', $enrollToken))) {
            $this->session->unset_userdata(['tmp_setup_mfa_verified', 'tmp_setup_mfa_secret']);
            if (isset($this->auth_throttle)) {
                $this->auth_throttle->record_admin_failure($this->db, $ip, $tokenIdentifier, 'otp');
            }
            $this->session->set_flashdata('error', 'Kode aktivasi MFA tidak valid.');
            redirect('admin/mfa/force_setup');
            return;
        }

        if (isset($this->auth_throttle)) {
            $this->auth_throttle->clear_admin_failures($this->db, $ip, $tokenIdentifier, 'otp');
        }

        // Generate a fresh secret only after activation code verification; keep in session until OTP confirmed.
        $freshSecret = $this->googleauthenticator->createSecret(32);
        $this->session->set_userdata([
            'tmp_setup_mfa_verified' => $userId,
            'tmp_setup_mfa_secret'   => $freshSecret,
        ]);

        redirect('admin/mfa/force_setup');
    }

    // =============================
    // VERIFY SETUP OTP & ACTIVATE
    // =============================
    public function verify_force_setup()
    {
        $userId         = (int) $this->session->userdata('tmp_setup_mfa');
        $verifiedUserId = (int) $this->session->userdata('tmp_setup_mfa_verified');
        $pendingSecret  = (string) $this->session->userdata('tmp_setup_mfa_secret');
        $otp            = (string) $this->input->post('otp', true);

        if ($userId <= 0) {
            redirect('admin/login');
            return;
        }
        if ($verifiedUserId !== $userId || $pendingSecret === '') {
            $this->session->set_flashdata('error', 'Verifikasi kode aktivasi MFA terlebih dahulu.');
            redirect('admin/mfa/force_setup');
            return;
        }
        if ($otp === '') {
            $this->session->set_flashdata('error', 'Kode OTP wajib diisi.');
            redirect('admin/mfa/force_setup');
            return;
        }

        $ip = is_object($this->input) && method_exists($this->input, 'ip_address')
            ? (string) $this->input->ip_address()
            : '0.0.0.0';
        $otpIdentifier = 'setup:' . $userId;

        if (isset($this->auth_throttle) && !$this->auth_throttle->check_admin_allowed($this->db, $ip, $otpIdentifier, 'otp')) {
            $this->session->set_flashdata('error', 'Terlalu banyak percobaan OTP salah. Coba lagi nanti.');
            redirect('admin/mfa/force_setup');
            return;
        }

        $user = $this->db->where('id', $userId)->get('users')->row();
        if (!$this->validate_enrollment_state($user)) {
            return;
        }

        $matchedStep = null;
        if (method_exists($this->googleauthenticator, 'verifyCodeWithStep')) {
            $lastStep = property_exists($user, 'last_otp_step') ? $user->last_otp_step : null;
            $matchedStep = $this->googleauthenticator->verifyCodeWithStep(
                $pendingSecret,
                $otp,
                1,
                $lastStep
            );
            $check = ($matchedStep !== false);
        } else {
            $check = $this->googleauthenticator->verifyCode(
                $pendingSecret,
                $otp,
                1
            );
        }

        if (!$check) {
            if (isset($this->auth_throttle)) {
                $this->auth_throttle->record_admin_failure($this->db, $ip, $otpIdentifier, 'otp');
            }
            $this->session->set_flashdata('error', 'OTP salah');
            redirect('admin/mfa/force_setup');
            return;
        }

        if (isset($this->auth_throttle)) {
            $this->auth_throttle->clear_admin_failures($this->db, $ip, $otpIdentifier, 'otp');
        }

        $enableUpdate = [
            'mfa_enabled'           => 1,
            'mfa_secret'            => $pendingSecret,
            'mfa_enroll_token_hash' => null,
            'mfa_enroll_expires_at' => null,
        ];
        if ($matchedStep !== null && property_exists($user, 'last_otp_step')) {
            $enableUpdate['last_otp_step'] = (int) $matchedStep;
        }

        $this->db->where('id', $userId)->update('users', $enableUpdate);

        if (!class_exists('Login', false) && is_file(__DIR__ . '/Login.php')) {
            require_once __DIR__ . '/Login.php';
        }
        Login::complete_mfa_session($this, $user);

        $this->session->unset_userdata([
            'tmp_setup_mfa',
            'tmp_setup_mfa_verified',
            'tmp_setup_mfa_secret',
        ]);

        redirect(Login::landing($this));
    }
}
