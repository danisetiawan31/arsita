<?php defined('BASEPATH') or exit('No direct script access allowed');

class Liveqr extends CI_Controller
{
    // How long one attendance QR lives, in seconds. Fixed, not a setting: the Android API and
    // the other screens must use the same value, or their checks disagree. Must equal
    // Attendance::QR_TTL_SECONDS in controllers/api/Attendance.php.
    const QR_TTL_SECONDS = 15;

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

        // a key works for its own location only, and only while that location is active
        $location = empty($kiosk->location_id) ? null : $this->db->get_where('attendance_locations', [
            'id'        => (int) $kiosk->location_id,
            'is_active' => 1,
        ])->row();
        if (!$location) {
            return null;
        }

        return [
            'mode'          => 'kiosk',
            'id'            => (int) $kiosk->id,
            'label'         => (string) $kiosk->name,
            'location_id'   => (int) $location->id,
            'location_name' => (string) $location->name,
        ];
    }

    protected function _set_kiosk_cookie($value, $expires)
    {
        Liveqr_kiosk_auth::send_cookie($value, $expires);
    }

    public function index()
    {
        $auth = $this->_authorize_liveqr();
        if (!$auth) {
            $data['error'] = $this->session->flashdata('liveqr_error');
            if (isset($_COOKIE[Liveqr_kiosk_auth::COOKIE_NAME])) {
                // the key was disabled, its location removed, or it expired
                $this->_set_kiosk_cookie('', time() - 3600);
                $data['error'] = $data['error'] ?: 'Aktivasi layar ini sudah dicabut atau kedaluwarsa. Masukkan kunci untuk mengaktifkan kembali.';
            }
            $this->load->view('admin/live_qr_kiosk_login_view', $data);
            return;
        }

        $data['auth_mode']    = $auth['mode'];
        $data['display_name'] = $auth['label'];

        // ambil lokasi: a screen with a key is fixed to its own location
        $this->db->where('is_active', 1);
        if ($auth['mode'] === 'kiosk') {
            $this->db->where('id', $auth['location_id']);
        }
        $data['locations'] = $this->db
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

        $this->load->library('Auth_throttle');
        $ip = (string) $this->input->ip_address();
        $who = 'ip:' . $ip;   // per address, so one visitor cannot lock the others out
        if (!$this->auth_throttle->check_admin_allowed($this->db, $ip, $who, 'kiosk')) {
            $this->session->set_flashdata('liveqr_error', 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.');
            redirect('admin/liveqr');
            return;
        }

        $key = Liveqr_kiosk_auth::normalize_key($this->input->post('kiosk_key', false));
        $qrSecret = (string) $this->config->item('qr_secret');
        $keyHash = $key === null ? null : Liveqr_kiosk_auth::hash_kiosk_key($key, $qrSecret);
        if ($qrSecret === '') {
            $this->session->set_flashdata('liveqr_error', 'Konfigurasi kunci layar belum siap.');
            redirect('admin/liveqr');
            return;
        }

        $kiosk = $keyHash === null ? null : $this->db->get_where('liveqr_kiosks', [
            'key_hash'  => $keyHash,
            'is_active' => 1,
        ])->row();
        $location = (!$kiosk || empty($kiosk->location_id)) ? null : $this->db->get_where('attendance_locations', [
            'id'        => (int) $kiosk->location_id,
            'is_active' => 1,
        ])->row();

        if (!$kiosk || !$location || !hash_equals((string) $kiosk->key_hash, (string) $keyHash)) {
            $this->auth_throttle->record_admin_failure($this->db, $ip, $who, 'kiosk');
            $this->session->set_flashdata('liveqr_error', 'Kunci tidak valid atau tidak aktif.');
            redirect('admin/liveqr');
            return;
        }

        $this->auth_throttle->clear_admin_failures($this->db, $ip, $who, 'kiosk');
        $exp = time() + Liveqr_kiosk_auth::DEFAULT_TTL_SECONDS;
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

    /** A fresh CSRF token for the password prompt, since this page can stay open for days. */
    public function csrf()
    {
        $this->output
            ->set_content_type('application/json')
            ->set_header('Cache-Control: no-store')
            ->set_output(json_encode([
                'name' => $this->security->get_csrf_token_name(),
                'hash' => $this->security->get_csrf_hash(),
            ]));
    }

    /**
     * Every button in the header of the screen asks for a password first.
     * admin mode:  the password of the signed-in administrator; actions: keys, logout.
     * kiosk mode:  username and password of any administrator; action: leave.
     */
    public function confirm()
    {
        $reply = function ($ok, $text, $redirect = null) {
            $this->output->set_content_type('application/json')->set_header('Cache-Control: no-store')
                ->set_output(json_encode(['ok' => $ok, 'message' => $text, 'redirect' => $redirect]));
        };

        $auth = strtoupper((string) $this->input->method()) === 'POST' ? $this->_authorize_liveqr() : null;
        $action = (string) $this->input->post('action');
        $allowed = ['admin' => ['keys', 'logout'], 'kiosk' => ['leave']];
        if (!$auth || !isset($allowed[$auth['mode']]) || !in_array($action, $allowed[$auth['mode']], true)) {
            $this->output->set_status_header(403);
            return $reply(false, 'Tidak diizinkan.');
        }

        $password = (string) $this->input->post('password', false);
        if ($auth['mode'] === 'admin') {
            $user = $this->db->get_where('users', ['id' => (int) $this->session->userdata('admin_id')])->row();
            $who = 'confirm:' . (int) $this->session->userdata('admin_id');
        } else {
            $username = trim((string) $this->input->post('username'));
            $user = $username === '' ? null : $this->db->get_where('users', ['username' => $username, 'role' => 'admin'])->row();
            $who = 'confirm:' . strtolower($username);
        }

        $this->load->library('Auth_throttle');
        $ip = (string) $this->input->ip_address();
        if (!$this->auth_throttle->check_admin_allowed($this->db, $ip, $who, 'confirm')) {
            return $reply(false, 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.');
        }

        // always verify something, so a wrong username takes as long as a wrong password
        $hash = $user ? (string) $user->password : '$2y$12$lrcK662UF62j.C/8St9AUOIw1qdkxeW7ocuUwUhTcvK6.UOARYUZa';
        if ($password === '' || !password_verify($password, $hash) || !$user || $user->role !== 'admin') {
            $this->auth_throttle->record_admin_failure($this->db, $ip, $who, 'confirm');
            return $reply(false, 'Password salah.');
        }
        $this->auth_throttle->clear_admin_failures($this->db, $ip, $who, 'confirm');

        if ($action === 'logout') {
            $this->session->sess_destroy();
            return $reply(true, '', base_url('index.php/admin/login'));
        }
        if ($action === 'leave') {
            $this->_set_kiosk_cookie('', time() - 3600);
            return $reply(true, '', base_url('index.php/admin/liveqr'));
        }
        return $reply(true, '', base_url('index.php/admin/kiosk_keys'));
    }

    /**
     * Service worker for the QR screen. When the screen is reloaded (or the PC
     * restarts) while the server cannot be reached, the browser would stop on its
     * own error page; this shows a waiting page that keeps retrying instead.
     * It stores nothing and contains nothing secret, so it needs no key.
     */
    public function sw()
    {
        $path = (string) parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
        $script = <<<'JS'
const WAIT = '<!DOCTYPE html><meta charset="utf-8"><meta http-equiv="refresh" content="5">'
    + '<title>Live QR</title><body style="margin:0;height:100vh;display:flex;align-items:center;'
    + 'justify-content:center;background:#0f172a;color:#f8fafc;font:600 28px system-ui,sans-serif;text-align:center">'
    + '<p>Koneksi terputus.<br>Menyambung kembali...</p>';
const waiting = () => new Response(WAIT, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', e => {
    if (e.request.mode !== 'navigate' || e.request.method !== 'GET') return;
    e.respondWith(fetch(e.request).then(r => r.status >= 500 ? waiting() : r, waiting));
});
JS;
        $this->output
            ->set_content_type('application/javascript', 'utf-8')
            ->set_header('Cache-Control: no-cache')
            // lets the worker control the screen's own address, one level above this file
            ->set_header('Service-Worker-Allowed: ' . preg_replace('#/sw/?$#', '', $path))
            ->set_output($script);
    }

    public function token($location_id = null)
    {
        header('Content-Type: application/json');

        $auth = $this->_authorize_liveqr();
        if (!$auth) {
            $this->output->set_status_header(401);
            echo json_encode([
                'status'  => false,
                'message' => 'Unauthorized'
            ]);
            return;
        }

        if ($auth['mode'] === 'kiosk' && (int) $location_id !== $auth['location_id']) {
            $this->output->set_status_header(403);
            echo json_encode([
                'status'  => false,
                'message' => 'Forbidden location'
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
        $ttl = self::QR_TTL_SECONDS;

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
