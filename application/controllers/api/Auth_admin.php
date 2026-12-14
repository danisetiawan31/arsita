<?php defined('BASEPATH') or exit('No direct script access allowed');

class Auth_admin extends CI_Controller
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

        $this->load->model('User_model');
        $this->load->library('Jwt_lib');
        header('Content-Type: application/json; charset=utf-8');
    }


    public function login()
    {
        $input = json_decode(file_get_contents('php://input'), true);

        if (empty($input['pin'])) {
            return $this->json(false, 'PIN wajib diisi');
        }

        $admin = $this->User_model->find_by_pin($input['pin']);
        if (!$admin) {
            return $this->json(false, 'PIN admin salah');
        }

        $payload = [
            'user_id' => $admin->karyawanid,
            'role'    => 'admin',
            'iat'     => time()
        ];

        $token = $this->jwt_lib->encode($payload);
        $this->User_model->save_token($admin->karyawanid, $token);

        $this->json(true, 'Login admin berhasil', [
            'token' => $token,
            'user' => [
                'id' => $admin->karyawanid,
                'nama' => $admin->nama
            ]
        ]);
    }

    private function json($status, $msg, $data = [])
    {
        echo json_encode(compact('status') + ['message' => $msg] + $data);
    }
}
