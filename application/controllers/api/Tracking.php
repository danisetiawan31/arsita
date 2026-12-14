<?php defined('BASEPATH') or exit('No direct script access allowed');

class Tracking extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        // 🔥 WAJIB (penyebab 500 paling sering)
        $this->load->library('jwt_lib');
        $this->load->library('Employee_auth');

        // optional tapi bagus
        $this->load->database();
    }

    public function save()
    {
        header('Content-Type: application/json');

        try {

            $json = json_decode(file_get_contents("php://input"), true);
            if (!$json) {
                echo json_encode(['status' => false, 'message' => 'No data']);
                return;
            }

            /* ================= AUTH ================= */
            $authRes = $this->employee_auth->authenticate($this);
            if (empty($authRes['ok'])) {
                http_response_code((int) ($authRes['http'] ?? 401));
                echo json_encode(['status' => false, 'message' => $authRes['message'] ?? 'Invalid auth']);
                return;
            }
            $user_id = (int) $authRes['user']['karyawan_id'];
            $device_id_token = $authRes['user']['device_id'];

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
            log_message('error', 'Tracking::save error: ' . $e->getMessage());
            $this->output->set_status_header(500);
            echo json_encode([
                'status'  => false,
                'message' => 'Terjadi kesalahan pada server'
            ]);
        }
    }

    public function save_batch()
    {
        header('Content-Type: application/json');

        try {

            $json = json_decode(file_get_contents("php://input"), true);
            if (!$json || empty($json['data']) || !is_array($json['data'])) {
                $this->output->set_status_header(400);
                echo json_encode(['status' => false, 'message' => 'No data']);
                return;
            }

            if (count($json['data']) > 100) {
                $this->output->set_status_header(400);
                echo json_encode(['status' => false, 'message' => 'Jumlah data batch melebihi batas maksimal (100)']);
                return;
            }

            /* ================= AUTH ================= */
            $authRes = $this->employee_auth->authenticate($this);
            if (empty($authRes['ok'])) {
                http_response_code((int) ($authRes['http'] ?? 401));
                echo json_encode(['status' => false, 'message' => $authRes['message'] ?? 'Invalid auth']);
                return;
            }
            $user_id = (int) $authRes['user']['karyawan_id'];

            /* ================= PREPARE INSERT ================= */
            $insert_data = [];

            foreach ($json['data'] as $row) {

                if (!is_array($row) || !isset($row['lat'], $row['lng']) || !is_numeric($row['lat']) || !is_numeric($row['lng'])) continue;

                $insert_data[] = [
                    'karyawan_id' => $user_id,
                    'lat'         => $row['lat'],
                    'lng'         => $row['lng'],
                    'accuracy'    => isset($row['accuracy']) && is_numeric($row['accuracy']) ? $row['accuracy'] : 999,
                    'created_at'  => date('Y-m-d H:i:s', isset($row['timestamp']) && is_numeric($row['timestamp']) ? (int) $row['timestamp'] : time())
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
            log_message('error', 'Tracking::save_batch error: ' . $e->getMessage());
            $this->output->set_status_header(500);
            echo json_encode([
                'status'  => false,
                'message' => 'Terjadi kesalahan pada server'
            ]);
        }
    }

    public function history($user_id = null)
    {
        header('Content-Type: application/json');

        if (!$this->session->userdata('login') || !$this->session->userdata('admin_login')) {
            $this->output->set_status_header(401);
            echo json_encode([
                'status'  => false,
                'message' => 'Unauthorized'
            ]);
            return;
        }

        if ($user_id === null || !ctype_digit((string) $user_id) || (int) $user_id <= 0) {
            $this->output->set_status_header(400);
            echo json_encode([
                'status'  => false,
                'message' => 'User tidak valid'
            ]);
            return;
        }

        $date = $this->input->get('date') ?? date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
            $this->output->set_status_header(400);
            echo json_encode([
                'status'  => false,
                'message' => 'Format tanggal tidak valid'
            ]);
            return;
        }

        $data = $this->db
            ->where('karyawan_id', (int) $user_id)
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
