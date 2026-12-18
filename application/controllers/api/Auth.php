<?php defined('BASEPATH') or exit('No direct script access allowed');

class Auth extends CI_Controller
{

    public function __construct()
    {
        parent::__construct();
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string) $_SERVER['HTTP_ORIGIN']) : '';
        $allowedOrigins = $this->config->item('cors_allowed_origins');
        if (!is_array($allowedOrigins)) {
            $allowedOrigins = [];
        }
        $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
        if ($host !== '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $allowedOrigins[] = $scheme . '://' . $host;
        }
        if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
        }
        header('Access-Control-Allow-Headers: Content-Type,Authorization');
        header('Access-Control-Allow-Methods: GET,POST,OPTIONS');
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            exit();
        }

        // $this->load->model('User_model');
        $this->load->database();
        $this->load->model('Karyawan_model');
        $this->load->library('Jwt_lib');
        $this->load->library('Employee_auth');
        $this->load->library('Auth_throttle');
        header('Content-Type: application/json; charset=utf-8');
    }

    protected function throttle_sleep($seconds)
    {
        if ($seconds > 0) {
            sleep((int) $seconds);
        }
    }

    // ============ LOGIN MENGGUNAKAN PIN ============
    public function login_pin()
    {
        $raw = (isset($this->input->raw_input_stream) && $this->input->raw_input_stream !== '')
            ? $this->input->raw_input_stream
            : file_get_contents("php://input");
        $input = json_decode($raw, true);

        if (!$input || !isset($input['pin'])) {
            echo json_encode(["status" => false, "message" => "PIN tidak boleh kosong"]);
            return;
        }

        if (!isset($input['device_id'])) {
            echo json_encode(["status" => false, "message" => "Device tidak terdeteksi"]);
            return;
        }

        $pin = is_string($input["pin"]) || is_int($input["pin"]) ? (string) $input["pin"] : '';
        $device_id = is_string($input["device_id"]) ? trim($input["device_id"]) : '';
        if (!preg_match('/^[A-Za-z0-9._:-]{1,100}$/D', $device_id)) {
            echo json_encode(["status" => false, "message" => "Format device_id tidak valid"]);
            return;
        }

        $ip = (string) $this->input->ip_address();
        $throttle = $this->auth_throttle->begin_pin_attempt($this->db, $ip, $device_id);
        if (empty($throttle['available'])) {
            log_message('error', 'PIN login unavailable: pin_login_attempts table missing');
            http_response_code(503);
            echo json_encode([
                "status" => false,
                "message" => "Layanan login sementara tidak tersedia."
            ]);
            return;
        }
        if (!empty($throttle['global_alarm'])) {
            log_message('error', 'ALERT: High global volume of failed PIN login attempts');
            if (!empty($throttle['delay_seconds'])) {
                $this->throttle_sleep((int) $throttle['delay_seconds']);
            }
        }
        if (empty($throttle['allowed'])) {
            log_message('error', 'PIN login throttled for IP ' . $ip . ' device ' . $device_id);
            http_response_code(429);
            echo json_encode([
                "status" => false,
                "message" => "Terlalu banyak percobaan PIN gagal. Silakan tunggu beberapa menit."
            ]);
            return;
        }

        $u = $this->Karyawan_model->find_by_pin($pin);
        if (!$u || (isset($u->st_aktif) && (string) $u->st_aktif !== '1')) {
            log_message('info', 'PIN login failed from IP ' . $ip . ' device ' . $device_id);
            echo json_encode(["status" => false, "message" => "PIN salah"]);
            return;
        }

        // cek apakah user sudah punya device terdaftar
        $row = $this->db->get_where("user_devices", ["karyawan_id" => $u->karyawanid])->row();

        if ($row) {
            // Jika perangkat berbeda → tolak login (tetap tercatat sebagai percobaan gagal)
            if ($row->device_id !== $device_id) {
                log_message('info', 'PIN login device mismatch for karyawan ' . (int) $u->karyawanid . ' from IP ' . $ip);
                echo json_encode([
                    "status" => false,
                    "message" => "Akun ini sudah dikunci ke perangkat lain.\nHubungi admin untuk reset device."
                ]);
                return;
            }

            // update last_seen jika device sama
            $this->db->update("user_devices", [
                "last_seen" => date("Y-m-d H:i:s"),
                "user_agent" => $this->input->user_agent(),
                "ip" => $ip
            ], ["karyawan_id" => $u->karyawanid]);
        } else {
            // jika pertama kali login → simpan device
            $this->db->insert("user_devices", [
                "karyawan_id" => $u->karyawanid,
                "device_id" => $device_id,
                "user_agent" => $this->input->user_agent(),
                "ip" => $ip
            ]);
        }

        // Hapus hanya baris percobaan saat ini agar kegagalan sebelumnya tetap terhitung
        $this->auth_throttle->remove_pin_attempt($this->db, $throttle['attempt_id'] ?? null);

        // Simpan tipe pegawai untuk sesi login client.
        $tipe_pegawai_id = !empty($u->tipe_pegawai_id) ? (int) $u->tipe_pegawai_id : null;
        $tipe_pegawai = $this->Karyawan_model->get_tipe_pegawai_by_id($tipe_pegawai_id);
        $ket_tipe_pegawai = $tipe_pegawai ? $tipe_pegawai->ket_tipe_pegawai : null;
        $profile_missing_fields = [];
        if ($tipe_pegawai_id === null || !$tipe_pegawai) {
            $profile_missing_fields[] = 'tipe_pegawai_id';
        }
        $jeniskelamin = strtoupper(trim((string) ($u->jeniskelamin ?? '')));
        if (!in_array($jeniskelamin, ['L', 'P'], true)) {
            $profile_missing_fields[] = 'jeniskelamin';
        }
        $this->session->set_userdata([
            'tipe_pegawai_id' => $tipe_pegawai_id,
            'ket_tipe_pegawai' => $ket_tipe_pegawai
        ]);

        // buat JWT
        $payload = [
            "karyawan_id" => $u->karyawanid,
            "nipkar" => $u->nip,
            "device_id" => $device_id,
            "jenispegawai" => $u->status_pegawai,
            "tipe_pegawai_id" => $tipe_pegawai_id,
            "ket_tipe_pegawai" => $ket_tipe_pegawai,
            "iat" => time()
        ];

        $token = $this->jwt_lib->encode($payload);
        $this->Karyawan_model->save_token($u->karyawanid, $token);

        echo json_encode([
            "status" => true,
            "message" => "Login berhasil",
            "token" => $token,
            "profile_missing_fields" => $profile_missing_fields,
            // "user" => ["id" => $u->karyawanid, "fullname" => $u->nama]
            "user" => ["id" => $u->karyawanid, 
                        "fullname" => $u->nama, 
                        "nipkar" => $u->nip,
                        "jenispeg" => $u->jenispegawai,
                        "photo_url" => $this->profile_photo_url($u->user_photo, $u->jeniskelamin)]
        ]);
    }

    private function profile_photo_url($filename, $gender)
    {
        if (is_string($filename)
            && preg_match('/^[a-f0-9]{32}\.jpg$/', $filename)
            && is_file(FCPATH . 'uploads/foto_profile/' . $filename)) {
            return base_url('uploads/foto_profile/' . rawurlencode($filename));
        }

        $defaultPhoto = strtoupper((string) $gender) === 'P' ? 'icon_cewe.png' : 'icon_cowo.png';
        return base_url('assets/image/' . $defaultPhoto);
    }

    public function reset_pin()
    {
        $auth = $this->employee_auth->authenticate($this);
        if (empty($auth['ok'])) {
            return $this->_json(false, $auth['message'], $auth['http']);
        }

        $userId = (int) $auth['user']['karyawan_id'];
        $input  = json_decode($this->input->raw_input_stream, true);
        if (!is_array($input)) {
            return $this->_json(false, 'Payload tidak valid', 400);
        }

        $oldPin = isset($input['old_pin']) ? (string) $input['old_pin'] : (isset($input['current_pin']) ? (string) $input['current_pin'] : '');
        $pin    = isset($input['pin']) ? (string) $input['pin'] : '';

        if ($oldPin === '') return $this->_json(false, 'PIN lama wajib diisi', 400);
        $this->load->library('Pin_policy', null, 'pin_rule');
        $pinError = $this->pin_rule->validate($pin);
        if ($pinError !== null) return $this->_json(false, $pinError, 400);

        $ip = (string) $this->input->ip_address();
        $resetQuota = $this->auth_throttle->consume_pin_reset_attempt($this->db, $userId, $ip);
        if (empty($resetQuota['available'])) {
            return $this->_json(false, 'Layanan ubah PIN sementara tidak tersedia.', 503);
        }
        if (empty($resetQuota['allowed'])) {
            return $this->_json(false, 'Terlalu banyak percobaan ubah PIN. Silakan coba lagi dalam 24 jam.', 429);
        }

        $emp = $this->Karyawan_model->get_pin_hash_by_id($userId);
        if (!$emp || empty($emp->pin) || !password_verify($oldPin, $emp->pin)) {
            return $this->_json(false, 'PIN lama tidak sesuai', 403);
        }

        if ($this->Karyawan_model->pin_in_use($pin)) {
            return $this->_json(false, 'PIN tidak dapat digunakan. Silakan pilih PIN lain.', 400);
        }

        $pin_sha256 = hash('sha256', $pin);
        $pin_bcrypt = password_hash($pin, PASSWORD_BCRYPT);

        $ok = $this->Karyawan_model->reset_pin($userId, $pin_sha256, $pin_bcrypt, $pin);

        if (!$ok) {
            return $this->_json(false, 'Gagal reset PIN', 500);
        }

        return $this->_json(true, 'PIN berhasil diperbarui, silakan login ulang');
    }

    // ============ ATURAN PANJANG PIN (publik, tidak berisi data rahasia) ============
    public function pin_policy()
    {
        $this->load->library('Pin_policy', null, 'pin_rule');
        $policy = $this->pin_rule->policy();
        $this->output
            ->set_status_header(200)
            ->set_header('Cache-Control: no-store')
            ->set_output(json_encode([
                'status'         => true,
                'pin_min_length' => $policy['pin_min_length'],
                'pin_max_length' => $policy['pin_max_length'],
            ]));
    }

    private function _json($status, $msg, $code = 200)
    {
        $this->output
            ->set_status_header($code)
            ->set_output(json_encode([
                'status'  => $status,
                'message' => $msg
            ]));
    }
}
