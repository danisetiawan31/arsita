<?php defined('BASEPATH') or exit('No direct script access allowed');
class Auth_karyawan extends CI_Controller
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

        $this->load->model('Karyawan_model');
        $this->load->library('Jwt_lib');
        header('Content-Type: application/json; charset=utf-8');
    }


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

        $u = $this->User_model->find_by_pin($pin);
        if (!$u) {
            echo json_encode(["status" => false, "message" => "PIN salahh"]);
            return;
        }

        // cek apakah user sudah punya device terdaftar
        $row = $this->db->get_where("user_devices", ["user_id" => $u->id])->row();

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
            ], ["id" => $row->id]);
        } else {
            // jika pertama kali login → simpan device
            $this->db->insert("user_devices", [
                "user_id" => $u->id,
                "device_id" => $device_id,
                "user_agent" => $this->input->user_agent(),
                "ip" => $this->input->ip_address()
            ]);
        }

        // buat JWT
        $payload = [
            "user_id" => $u->id,
            "device_id" => $device_id,
            "iat" => time()
        ];

        $token = $this->jwt_lib->encode($payload);
        $this->User_model->save_token($u->id, $token);

        echo json_encode([
            "status" => true,
            "message" => "Login berhasil",
            "token" => $token,
            "user" => ["id" => $u->id, "fullname" => $u->fullname]
        ]);
    }


    // private function json($status, $msg, $data = [])
    // {
    //     echo json_encode(compact('status') + ['message' => $msg] + $data);
    // }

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
