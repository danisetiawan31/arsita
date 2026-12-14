<?php defined('BASEPATH') or exit('No direct script access allowed');

class Auth extends CI_Controller
{

    public function __construct()
    {
        parent::__construct();
        header("Access-Control-Allow-Origin:*");
        header("Access-Control-Allow-Headers: Content-Type,Authorization");
        header("Access-Control-Allow-Methods: GET,POST,OPTIONS");
        if ($_SERVER['REQUEST_METHOD'] == "OPTIONS") {
            exit();
        }

        // $this->load->model('User_model');
        $this->load->model('Karyawan_model');
        $this->load->library('Jwt_lib');
        header('Content-Type: application/json; charset=utf-8');
    }

    // ============ LOGIN MENGGUNAKAN PIN ============
    public function login_pin()
    {
        $raw = file_get_contents("php://input");
        $input = json_decode($raw, true);

        if (!$input || !isset($input['pin'])) {
            echo json_encode(["status" => false, "message" => "PIN tidak boleh kosong"]);
            return;
        }

        if (!isset($input['device_id'])) {
            echo json_encode(["status" => false, "message" => "Device tidak terdeteksi"]);
            return;
        }

        $pin = $input["pin"];
        $device_id = $input["device_id"];

        $u = $this->Karyawan_model->find_by_pin($pin);
        if (!$u) {
            echo json_encode(["status" => false, "message" => "PIN salah"]);
            return;
        }

        // cek apakah user sudah punya device terdaftar
        $row = $this->db->get_where("user_devices", ["karyawan_id" => $u->karyawanid])->row();

        if ($row) {
            // Jika perangkat berbeda → tolak login
            if ($row->device_id !== $device_id) {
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
                "ip" => $this->input->ip_address()
            ], ["karyawan_id" => $row->id]);
        } else {
            // jika pertama kali login → simpan device
            $this->db->insert("user_devices", [
                "karyawan_id" => $u->karyawanid,
                "device_id" => $device_id,
                "user_agent" => $this->input->user_agent(),
                "ip" => $this->input->ip_address()                
            ]);
        }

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
        $authHeader = $this->input->get_request_header('Authorization');
        if (!$authHeader) {
            return $this->_json(false, 'Unauthorized', 401);
        }

        $jwt = preg_replace('/^Bearer\s+/', '', $authHeader);

        $payload = $this->jwt_lib->decode($jwt);
        if (!$payload || !isset($payload['karyawan_id'])) {
            return $this->_json(false, 'Token tidak valid', 401);
        }

        $userId = $payload['karyawan_id'];

        $input = json_decode($this->input->raw_input_stream, true);
        $pin   = $input['pin'] ?? null;

        if (!$pin) return $this->_json(false, 'PIN wajib diisi');
        if (!ctype_digit($pin)) return $this->_json(false, 'PIN harus angka');
        if (strlen($pin) < 6) return $this->_json(false, 'PIN minimal 6 digit');

        $pin_sha256 = hash('sha256', $pin);
        $pin_bcrypt = password_hash($pin, PASSWORD_BCRYPT);

        $ok = $this->Karyawan_model->reset_pin($userId, $pin_sha256, $pin_bcrypt);

        if (!$ok) {
            return $this->_json(false, 'Gagal reset PIN');
        }

        return $this->_json(true, 'PIN berhasil diperbarui, silakan login ulang');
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
