<?php defined('BASEPATH') or exit('No direct script access allowed');

class Login extends CI_Controller
{
    public function index()
    {
        // the Live QR screen links here with ?next=liveqr: come back to it, not the dashboard
        if ($this->input->get('next') === 'liveqr') {
            $this->session->set_userdata('login_next', ['to' => 'liveqr', 'until' => time() + 600]);
        }

        if ($this->session->userdata('login')) {
            $this->_redirect_by_role();
            return;
        }

        $this->load->view('admin/login_view');
    }

    public function proses()
    {
        if (isset($this->load)) {
            $this->load->library('Auth_throttle');
        }

        $username = $this->input->post('username', true);
        $password = $this->input->post('password', true);

        if (!$username || !$password) {
            $this->session->set_flashdata('error', 'Username & Password wajib diisi');
            redirect('admin/login');
            return;
        }

        // one attempt per picture, right or wrong
        $expected = (string) $this->session->userdata('captcha_code');
        $this->session->unset_userdata('captcha_code');
        $typed = strtoupper(trim((string) $this->input->post('captcha')));
        if ($expected === '' || !hash_equals($expected, $typed)) {
            $this->session->set_flashdata('error', 'Kode captcha salah');
            redirect('admin/login');
            return;
        }

        $ip = is_object($this->input) && method_exists($this->input, 'ip_address')
            ? (string) $this->input->ip_address()
            : '0.0.0.0';
        $identifier = strtolower(trim((string) $username));

        if (isset($this->auth_throttle) && !$this->auth_throttle->check_admin_allowed($this->db, $ip, $identifier, 'password')) {
            if (function_exists('log_message')) {
                log_message('info', 'Admin password login throttled identifier=' . $identifier . ' ip=' . $ip);
            }
            $this->session->set_flashdata('error', 'Terlalu banyak percobaan login gagal. Coba lagi nanti.');
            redirect('admin/login');
            return;
        }

        // ambil user tanpa filter role
        $user = $this->db
            ->where('username', $username)
            ->get('users')
            ->row();

        if (!$user || !password_verify($password, $user->password)) {
            if (isset($this->auth_throttle)) {
                $this->auth_throttle->record_admin_failure($this->db, $ip, $identifier, 'password');
            }
            if (function_exists('log_message')) {
                log_message('info', 'Admin password login failed identifier=' . $identifier . ' ip=' . $ip);
            }
            $this->session->set_flashdata('error', 'Login gagal');
            redirect('admin/login');
            return;
        }

        if (isset($this->auth_throttle)) {
            $this->auth_throttle->clear_admin_failures($this->db, $ip, $identifier, 'password');
        }

        // =============================
        // CEK MFA
        // =============================
        if (empty($user->mfa_secret) || $user->mfa_enabled == 0) {
            if (!property_exists($user, 'mfa_enroll_token_hash') || !property_exists($user, 'mfa_enroll_expires_at')) {
                $this->session->set_flashdata('error', 'Kolom aktivasi MFA belum tersedia. Hubungi pengelola sistem.');
                redirect('admin/login');
                return;
            }

            $hasValidToken = !empty($user->mfa_enroll_token_hash)
                && !empty($user->mfa_enroll_expires_at)
                && strtotime($user->mfa_enroll_expires_at) > time();

            if (!$hasValidToken) {
                $this->session->set_flashdata('error', 'Aktivasi MFA memerlukan kode satu kali yang valid dari Admin atau CLI.');
                redirect('admin/login');
                return;
            }

            $this->session->unset_userdata(['tmp_setup_mfa_verified', 'tmp_setup_mfa_secret']);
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
        $this->load->library('Auth_throttle');

        $userId = $this->session->userdata('tmp_user_id');
        $otp    = $this->input->post('otp', true);

        if (!$userId || !$otp) {
            redirect('admin/login');
            return;
        }

        $ip = is_object($this->input) && method_exists($this->input, 'ip_address')
            ? (string) $this->input->ip_address()
            : '0.0.0.0';
        $otpIdentifier = 'user:' . (int) $userId;

        if (isset($this->auth_throttle) && !$this->auth_throttle->check_admin_allowed($this->db, $ip, $otpIdentifier, 'otp')) {
            $this->session->set_flashdata('error', 'Terlalu banyak percobaan OTP salah. Coba lagi nanti.');
            redirect('admin/login/mfa');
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

        $matchedStep = null;
        if (method_exists($this->googleauthenticator, 'verifyCodeWithStep')) {
            $lastStep = property_exists($user, 'last_otp_step') ? $user->last_otp_step : null;
            $matchedStep = $this->googleauthenticator->verifyCodeWithStep(
                $user->mfa_secret,
                (string) $otp,
                1,
                $lastStep
            );
            $check = ($matchedStep !== false);
        } else {
            $check = $this->googleauthenticator->verifyCode(
                $user->mfa_secret,
                $otp,
                1
            );
        }

        if (!$check) {
            if (isset($this->auth_throttle)) {
                $this->auth_throttle->record_admin_failure($this->db, $ip, $otpIdentifier, 'otp');
            }
            if (function_exists('log_message')) {
                log_message('info', 'Admin OTP verification failed user_id=' . (int) $userId . ' ip=' . $ip);
            }
            $this->session->set_flashdata('error', 'OTP salah atau sudah digunakan');
            redirect('admin/login/mfa');
            return;
        }

        if (isset($this->auth_throttle)) {
            $this->auth_throttle->clear_admin_failures($this->db, $ip, $otpIdentifier, 'otp');
        }

        $extraUpdate = [];
        if ($matchedStep !== null && property_exists($user, 'last_otp_step')) {
            $extraUpdate['last_otp_step'] = (int) $matchedStep;
        }

        self::complete_mfa_session($this, $user, $extraUpdate);

        $this->session->unset_userdata('tmp_user_id');

        // redirect sesuai role
        $this->_redirect_by_role();
    }

    /**
     * Block internal static helpers (e.g. complete_mfa_session) from direct URL routing.
     */
    public function _remap($method, $params = [])
    {
        if (strcasecmp((string) $method, 'complete_mfa_session') === 0
            || strcasecmp((string) $method, 'landing') === 0
            || strncmp((string) $method, '_', 1) === 0
            || !method_exists($this, (string) $method)) {
            show_404();
            return;
        }
        call_user_func_array([$this, $method], $params);
    }

    /**
     * Issues rotated session + DB token with strict role-based privilege flags.
     */
    public static function complete_mfa_session($ci, $user, $extraUpdate = [])
    {
        $ci->session->sess_regenerate(TRUE);

        $sessionToken = bin2hex(random_bytes(32));
        $update = array_merge(['token' => $sessionToken], $extraUpdate);

        $ci->db->where('id', $user->id)->update('users', $update);

        $ci->session->set_userdata([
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
    }

    /** Where a signed-in account goes: the Live QR screen if it asked for that (admins only), else the dashboard. */
    public static function landing($ci)
    {
        $next = $ci->session->userdata('login_next');
        $ci->session->unset_userdata('login_next');
        $wantsScreen = is_array($next) && ($next['to'] ?? '') === 'liveqr' && (int) ($next['until'] ?? 0) >= time();
        return ($wantsScreen && $ci->session->userdata('role') === 'admin') ? 'admin/liveqr' : 'admin/dashboard';
    }

    // =============================
    // REDIRECT ROLE
    // =============================
    private function _redirect_by_role()
    {
        $role = $this->session->userdata('role');

        if ($role == 'admin') {
            redirect(self::landing($this));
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
