<?php defined('BASEPATH') or exit('No direct script access allowed');

class Liveqr extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->library('Signature_lib');
        $this->load->library('Liveqr_kiosk_auth');
        $this->load->config('qr_config');
        $this->load->database();
        $this->load->helper('url');
        date_default_timezone_set('Asia/Jakarta');
    }

    private function _authorize_liveqr()
    {
        if ($this->session->userdata('login') && $this->session->userdata('admin_login')) {
            return [
                'mode'  => 'admin',
                'label' => (string) ($this->session->userdata('admin_name') ?: 'Admin'),
            ];
        }

        // Rollout switch: `$config['liveqr_require_key'] = false;` keeps screens working
        // until each one has a key. Anyone with the address can then display a QR.
        if ($this->config->item('liveqr_require_key') === false) {
            return ['mode' => 'open', 'label' => 'Layar QR'];
        }

        $cookieVal = isset($_COOKIE[Liveqr_kiosk_auth::COOKIE_NAME])
            ? (string) $_COOKIE[Liveqr_kiosk_auth::COOKIE_NAME]
            : '';
        if ($cookieVal === '') {
            return null;
        }

        $qrSecret = (string) $this->config->item('qr_secret');
        $parsed = Liveqr_kiosk_auth::verify_cookie_value($cookieVal, $qrSecret);
        if (!$parsed) {
            return null;
        }

        $kiosk = $this->db->get_where('liveqr_kiosks', [
            'id'        => $parsed['kid'],
            'is_active' => 1,
        ])->row();

        if (!$kiosk || !hash_equals(substr((string) $kiosk->key_hash, 0, 16), $parsed['kh'])) {
            return null;
        }

        return [
            'mode'  => 'kiosk',
            'id'    => (int) $kiosk->id,
            'label' => (string) $kiosk->name,
        ];
    }

    private function _set_kiosk_cookie($value, $expires)
    {
        $secure = function_exists('is_https') ? is_https() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie(Liveqr_kiosk_auth::COOKIE_NAME, $value, [
            'expires'  => (int) $expires,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public function index()
    {
        $auth = $this->_authorize_liveqr();
        if (!$auth) {
            $data['error'] = $this->session->flashdata('liveqr_error');
            $this->load->view('admin/live_qr_kiosk_login_view', $data);
            return;
        }

        $data['auth_mode']    = $auth['mode'];
        $data['display_name'] = $auth['label'];

        // ambil lokasi
        $data['locations'] = $this->db
            ->where('is_active', 1)
            ->order_by('name', 'asc')
            ->get('attendance_locations')
            ->result();

        $this->load->view('admin/live_qr_view', $data);
    }

    public function kiosk_login()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            redirect('admin/liveqr');
            return;
        }

        $rawKey = trim((string) $this->input->post('kiosk_key', false));
        if ($rawKey === '') {
            $this->session->set_flashdata('liveqr_error', 'Kunci kiosk wajib diisi.');
            redirect('admin/liveqr');
            return;
        }

        $keyHash = Liveqr_kiosk_auth::hash_kiosk_key($rawKey);
        $kiosk = $this->db->get_where('liveqr_kiosks', [
            'key_hash'  => $keyHash,
            'is_active' => 1,
        ])->row();

        if (!$kiosk || !hash_equals((string) $kiosk->key_hash, $keyHash)) {
            $this->session->set_flashdata('liveqr_error', 'Kunci kiosk tidak valid atau tidak aktif.');
            redirect('admin/liveqr');
            return;
        }

        $exp = time() + Liveqr_kiosk_auth::DEFAULT_TTL_SECONDS;
        $qrSecret = (string) $this->config->item('qr_secret');
        $cookieVal = Liveqr_kiosk_auth::issue_cookie_value($kiosk->id, $kiosk->key_hash, $qrSecret, $exp);
        if ($cookieVal === null) {
            $this->session->set_flashdata('liveqr_error', 'Konfigurasi kunci layar belum siap.');
            redirect('admin/liveqr');
            return;
        }

        $this->db->where('id', $kiosk->id)->update('liveqr_kiosks', [
            'last_used_at' => date('Y-m-d H:i:s'),
        ]);
        $this->_set_kiosk_cookie($cookieVal, $exp);
        redirect('admin/liveqr');
    }

    public function kiosk_logout()
    {
        $this->_set_kiosk_cookie('', time() - 3600);
        redirect('admin/liveqr');
    }

    public function token($location_id = null)
    {
        header('Content-Type: application/json');

        if (!$this->_authorize_liveqr()) {
            $this->output->set_status_header(401);
            echo json_encode([
                'status'  => false,
                'message' => 'Unauthorized'
            ]);
            return;
        }

        if (!$location_id) {
            echo json_encode([
                'status' => false,
                'message' => 'Location required'
            ]);
            return;
        }

        // cek lokasi aktif
        $loc = $this->db->get_where('attendance_locations', [
            'id'        => $location_id,
            'is_active' => 1
        ])->row();

        if (!$loc) {
            echo json_encode([
                'status' => false,
                'message' => 'Invalid location'
            ]);
            return;
        }

        $now = time();

        // TTL QR
        $ttl = (int)$this->config->item('qr_ttl_seconds');
        if ($ttl <= 0) $ttl = 5;

        $exp = $now + $ttl;

        // generate nonce
        $nonce = bin2hex(random_bytes(12));

        // simpan nonce
        $this->db->insert('q_nonces', [
            'nonce'      => $nonce,
            'created_at' => date('Y-m-d H:i:s', $now),
            'expired_at' => date('Y-m-d H:i:s', $exp)
        ]);

        // payload
        $payload = [
            'event_id'    => 'loc_' . $location_id, // 🔥 penting
            'location_id' => $location_id,
            'ts'          => $now,
            'exp'         => $exp,
            'nonce'       => $nonce
        ];

        // sign token
        $token = $this->signature_lib->sign($payload);

        // QR URL
        $qr_url = base_url(
            'index.php/api/attendance/scan?token=' . urlencode($token)
        );

        // no cache
        $this->output
            ->set_header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0')
            ->set_header('Pragma: no-cache');

        echo json_encode([
            'status' => true,
            'qr_url' => $qr_url,
            'exp'    => $exp,
            'nonce'  => $nonce
        ]);
    }

    public function check_nonce($nonce = null)
    {
        header('Content-Type: application/json');

        if (!$this->_authorize_liveqr()) {
            $this->output->set_status_header(401);
            echo json_encode([
                'status'  => false,
                'message' => 'Unauthorized'
            ]);
            return;
        }

        // nonce kosong → paksa ganti QR
        if (!$nonce) {
            echo json_encode([
                'status'  => true,
                'used'    => true,
                'expired' => true
            ]);
            return;
        }

        $row = $this->db->get_where('q_nonces', ['nonce' => $nonce])->row();

        // nonce tidak dikenal → anggap invalid
        if (!$row) {
            echo json_encode([
                'status'  => true,
                'used'    => true,
                'expired' => true
            ]);
            return;
        }

        $used    = ($row->used_at !== null);
        $expired = (strtotime($row->expired_at) < time());

        echo json_encode([
            'status'     => true,
            'used'       => $used,
            'expired'    => $expired,
            'created_at' => $row->created_at,
            'expired_at' => $row->expired_at
        ]);
    }
}
