<?php defined('BASEPATH') or exit('No direct script access allowed');

class Tracking extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        // 🔥 WAJIB (penyebab 500 paling sering)
        $this->load->library('jwt_lib');

        // optional tapi bagus
        $this->load->database();
    }

    public function save()
    {
        header('Content-Type: application/json');

        // 🔥 DEBUG MODE (hapus nanti kalau sudah aman)
        ini_set('display_errors', 1);
        error_reporting(E_ALL);

        try {

            $json = json_decode(file_get_contents("php://input"), true);
            if (!$json) {
                echo json_encode(['status' => false, 'message' => 'No data']);
                return;
            }

            /* ================= AUTH ================= */
            $auth = $this->input->get_request_header('Authorization');

            if (!$auth) {
                echo json_encode(['status' => false, 'message' => 'Missing auth']);
                return;
            }

            $jwt = preg_replace('/^Bearer\s+/', '', $auth);

            $user_payload = $this->jwt_lib->decode($jwt);

            if (!$user_payload || empty($user_payload['karyawan_id'])) {
                echo json_encode(['status' => false, 'message' => 'Invalid auth']);
                return;
            }

            $user_id = $user_payload['karyawan_id'];
            $device_id_token = $user_payload['device_id'] ?? null;

            /* ================= DEVICE CHECK ================= */
            $device = $this->db
                ->get_where('user_devices', ['karyawan_id' => $user_id])
                ->row();

            if (!$device) {
                echo json_encode(['status' => false, 'message' => 'Device tidak ditemukan']);
                return;
            }

            if (!$device_id_token || $device->device_id !== $device_id_token) {
                echo json_encode(['status' => false, 'message' => 'Device tidak sah']);
                return;
            }

            /* ================= GPS ================= */
            $lat = $json['lat'] ?? null;
            $lng = $json['lng'] ?? null;
            $accuracy = $json['accuracy'] ?? 999;

            if ($lat === null || $lng === null) {
                echo json_encode(['status' => false, 'message' => 'GPS tidak valid']);
                return;
            }

            if (!is_numeric($lat) || !is_numeric($lng)) {
                echo json_encode(['status' => false, 'message' => 'GPS invalid format']);
                return;
            }

            /* ================= ANTI SPAM (OPTIONAL) ================= */
            $last = $this->db
                ->where('karyawan_id', $user_id)
                ->order_by('created_at', 'DESC')
                ->get('tracking_logs')
                ->row();

            // if ($last && (time() - strtotime($last->created_at)) < 30) {
            //     // skip tanpa error (biar tidak spam DB)
            //     echo json_encode(['status' => true, 'message' => 'skip']);
            //     return;
            // }

            /* ================= SIMPAN ================= */
            $insert = $this->db->insert('tracking_logs', [
                'karyawan_id' => $user_id,
                'lat'         => $lat,
                'lng'         => $lng,
                'accuracy'    => $accuracy,
                'created_at'  => date('Y-m-d H:i:s')
            ]);

            if (!$insert) {
                echo json_encode([
                    'status' => false,
                    'message' => 'DB insert gagal'
                ]);
                return;
            }

            echo json_encode(['status' => true]);
        } catch (Throwable $e) {

            // 🔥 ini yang bikin kamu tau error asli (penyelamat hidup)
            echo json_encode([
                'status' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    public function save_batch()
    {
        header('Content-Type: application/json');

        try {

            $json = json_decode(file_get_contents("php://input"), true);
            if (!$json || empty($json['data'])) {
                echo json_encode(['status' => false, 'message' => 'No data']);
                return;
            }

            /* ================= AUTH ================= */
            $auth = $this->input->get_request_header('Authorization');
            if (!$auth) {
                echo json_encode(['status' => false, 'message' => 'Missing auth']);
                return;
            }

            $jwt = preg_replace('/^Bearer\s+/', '', $auth);
            $user_payload = $this->jwt_lib->decode($jwt);

            if (!$user_payload || empty($user_payload['karyawan_id'])) {
                echo json_encode(['status' => false, 'message' => 'Invalid auth']);
                return;
            }

            $user_id = $user_payload['karyawan_id'];
            $device_id_token = $user_payload['device_id'] ?? null;

            /* ================= DEVICE ================= */
            $device = $this->db
                ->get_where('user_devices', ['karyawan_id' => $user_id])
                ->row();

            if (!$device || $device->device_id !== $device_id_token) {
                echo json_encode(['status' => false, 'message' => 'Device tidak sah']);
                return;
            }

            /* ================= PREPARE INSERT ================= */
            $insert_data = [];

            foreach ($json['data'] as $row) {

                if (!isset($row['lat'], $row['lng'])) continue;

                $insert_data[] = [
                    'karyawan_id' => $user_id,
                    'lat'         => $row['lat'],
                    'lng'         => $row['lng'],
                    'accuracy'    => $row['accuracy'] ?? 999,
                    'created_at'  => date('Y-m-d H:i:s', $row['timestamp'] ?? time())
                ];
            }

            if (empty($insert_data)) {
                echo json_encode(['status' => false, 'message' => 'Data kosong']);
                return;
            }

            $this->db->insert_batch('tracking_logs', $insert_data);

            echo json_encode([
                'status' => true,
                'inserted' => count($insert_data)
            ]);
        } catch (Throwable $e) {
            echo json_encode([
                'status' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    public function history($user_id)
    {
        $date = $this->input->get('date') ?? date('Y-m-d');

        $data = $this->db
            ->where('karyawan_id', $user_id)
            ->where('DATE(created_at)', $date)
            ->order_by('created_at', 'ASC')
            ->get('tracking_logs')
            ->result();

        echo json_encode([
            'status' => true,
            'data' => $data
        ]);
    }
}
