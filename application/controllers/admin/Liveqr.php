<?php defined('BASEPATH') or exit('No direct script access allowed');

class Liveqr extends CI_Controller
{
    protected $db_siap;
    public function __construct()
    {
        parent::__construct();

        // 🔐 CEK LOGIN ADMIN
        // if (!$this->session->userdata('admin_login')) {
        //     redirect('admin/login');
        //     exit;
        // }

        $this->load->library('Signature_lib');
        $this->load->config('qr_config');
        $this->load->database();
        $this->load->helper('url', 'geo');
        $this->db_siap = $this->load->database('siap', TRUE);
        date_default_timezone_set('Asia/Jakarta');
    }

    public function index()
    {
        // ambil karyawan yg belum punya hash bcrypt
        $karyawan = $this->db_siap
            ->select('karyawanid, mpin')
            ->where('mpin IS NOT NULL')
            ->where('(pin IS NULL OR pin = "")')
            ->get('karyawan')
            ->result();

        foreach ($karyawan as $k) {
            if (!empty($k->mpin)) {
                // hash bcrypt untuk autentikasi
                $bcrypt = password_hash($k->mpin, PASSWORD_DEFAULT);

                // hash SHA256 untuk pencarian cepat
                $sha_pin = hash('sha256', $k->mpin);

                // update kedua kolom sekaligus
                $this->db_siap
                    ->where('karyawanid', $k->karyawanid)
                    ->update('karyawan', [
                        'pin' => $bcrypt,
                        'pin_sha256' => $sha_pin
                    ]);
            }
        }

        // ambil lokasi
        $data['locations'] = $this->db
            ->where('is_active', 1)
            ->order_by('name', 'asc')
            ->get('attendance_locations')
            ->result();

        $this->load->view('admin/live_qr_view', $data);
    }

    public function token($location_id = null)
    {
        header('Content-Type: application/json');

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
