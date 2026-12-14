<?php defined('BASEPATH') or exit('No direct script access allowed');

class Attendance extends CI_Controller
{
    protected $db_siap;
    public function __construct()
    {
        parent::__construct();
        $this->load->library('Signature_lib');
        $this->load->library('Jwt_lib');
        $this->load->model('Attendance_model');
        $this->load->model('User_model');
        $this->load->model('Karyawan_model');
        $this->load->config('qr_config');
        $this->load->helper('geo_helper');

        header('Content-Type: application/json');
        $this->db_siap = $this->load->database('siap', TRUE);
        date_default_timezone_set('Asia/Jakarta');
    }

    private function fake_gps_score(array $c)
    {
        $score  = 0;
        $reason = [];

        /* ========= ACCURACY ========= */

        // Terlalu sempurna (fake GPS rapi)
        if ($c['accuracy'] < 3) {
            $score += 2;
            $reason[] = 'accuracy_too_perfect';
        }

        // Masih normal: 3 - 50 m (no penalty)

        // Mulai buruk
        if ($c['accuracy'] > 50 && $c['accuracy'] <= 100) {
            $score += 1;
            $reason[] = 'accuracy_poor';
        }

        // Sangat buruk (di luar radius)
        if ($c['accuracy'] > 100) {
            $score += 2;
            $reason[] = 'accuracy_very_poor';
        }

        /* ========= TIMESTAMP ========= */

        if (!empty($c['gps_ts']) && abs(time() - $c['gps_ts']) > 180) {
            $score += 1;
            $reason[] = 'timestamp_drift';
        }

        /* ========= SPEED ========= */

        if (!empty($c['speed'])) {
            if ($c['speed'] > 30 && $c['speed'] <= 60) {
                $score += 1;
                $reason[] = 'speed_unusual';
            }

            if ($c['speed'] > 60) {
                $score += 3;
                $reason[] = 'speed_jump';
            }
        }

        /* ========= PROVIDER ========= */

        if (!in_array($c['provider'], ['gps', 'network', 'fused'])) {
            $score += 2;
            $reason[] = 'invalid_provider';
        }

        if ($c['provider'] === 'unknown') {
            $score += 1;
            $reason[] = 'provider_unknown';
        }

        /* ========= SNAP TO POINT ========= */

        if ($c['distance'] < 5 && $c['accuracy'] < 3) {
            $score += 1;
            $reason[] = 'snap_to_point';
        }

        return [
            'score'  => $score,
            'reason' => implode(',', array_unique($reason))
        ];
    }

    //di semua lokasi anjungan qr bisa absen
    public function scan()
    {
        header('Content-Type: application/json');
        ini_set('display_errors', 1);
        ini_set('display_startup_errors', 1);
        error_reporting(E_ALL);

        $json = json_decode(file_get_contents('php://input'), true);
        if (!$json || empty($json['token'])) {
            echo json_encode(['status' => false, 'message' => 'Missing token']);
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
        $device = $this->db->get_where('user_devices', ['karyawan_id' => $user_id])->row();
        if (!$device || !$device_id_token || $device->device_id !== $device_id_token) {
            echo json_encode(['status' => false, 'message' => 'Device tidak sah']);
            return;
        }

        /* ================= BLACKLIST ================= */
        if ($this->db->get_where('fake_gps_blacklist', [
            'karyawan_id' => $user_id,
            'is_active' => 1
        ])->row()) {
            echo json_encode(['status' => false, 'message' => 'Akun diblokir (Fake GPS)']);
            return;
        }


        /* ================= QR TOKEN ================= */
        $payload = $this->signature_lib->verify($json['token']);
        if (!$payload) {
            echo json_encode(['status' => false, 'message' => 'Invalid token']);
            return;
        }

        $location_id = (int)($payload['location_id'] ?? 0);
        if (!$location_id) {
            echo json_encode(['status' => false, 'message' => 'Payload token tidak valid']);
            return;
        }

        $nonce = $payload['nonce'] ?? null;
        if (!$nonce) {
            echo json_encode(['status' => false, 'message' => 'Nonce tidak valid']);
            return;
        }

        // ambil nonce
        $row = $this->db->get_where('q_nonces', ['nonce' => $nonce])->row();

        if (!$row) {
            echo json_encode(['status' => false, 'message' => 'QR tidak dikenal']);
            return;
        }

        if ($row->used_at !== null) {
            echo json_encode(['status' => false, 'message' => 'QR sudah digunakan']);
            return;
        }

        if (strtotime($row->expired_at) < time()) {
            echo json_encode(['status' => false, 'message' => 'QR sudah kadaluarsa. Silahkan scan ulang']);
            return;
        }

        /* ================= QR EXPIRED ================= */
        $ttl   = (int) $this->config->item('qr_ttl_seconds');
        $drift = (int) $this->config->item('qr_allowed_drift_seconds');
        if (empty($payload['ts']) || (time() - (int)$payload['ts']) > ($ttl + $drift)) {
            echo json_encode(['status' => false, 'message' => 'QR expired']);
            return;
        }

        /* ================= GPS ================= */
        $lat = $json['lat'] ?? null;
        $lng = $json['lng'] ?? null;
        $accuracy = $json['accuracy'] ?? 999;
        $provider = $json['provider'] ?? 'unknown';
        if ($lat === null || $lng === null) {
            echo json_encode(['status' => false, 'message' => 'GPS tidak tersedia']);
            return;
        }

        /* ================= LOKASI ================= */
        $loc = $this->db
            ->where('id', $location_id)
            ->where('is_active', 1)
            ->get('attendance_locations')
            ->row();
        if (!$loc) {
            echo json_encode(['status' => false, 'message' => 'Lokasi tidak aktif']);
            return;
        }

        /* ================= HITUNG DISTANCE ================= */
        $distance = haversine_distance($lat, $lng, $loc->lat, $loc->lng);
        if ($distance > $loc->radius) {
            echo json_encode(['status' => false, 'message' => 'Di luar area presensi']);
            return;
        }

        /* ================= FAKE GPS SCORING ================= */
        $speed = 0;
        $last = $this->Attendance_model->last_attendance($user_id);
        if ($last && !empty($last->meta)) {
            $meta_last = json_decode($last->meta, true);
            if (isset($meta_last['lat'], $meta_last['lng'])) {
                $speed = calc_speed(
                    $meta_last['lat'],
                    $meta_last['lng'],
                    strtotime($last->scanned_at),
                    $lat,
                    $lng,
                    time()
                );
            }
        }

        $score_result = $this->fake_gps_score([
            'accuracy' => $accuracy,
            'provider' => $provider,
            'speed'    => $speed,
            'distance' => $distance
        ]);

        if ($score_result['score'] > 0) {
            $this->db->insert('fake_gps_logs', [
                'karyawan_id' => $user_id,
                'device_id'   => $device_id_token,
                'score'       => $score_result['score'],
                'reasons'     => $score_result['reason'],
                'lat'         => $lat,
                'lng'         => $lng,
                'accuracy'    => $accuracy,
                'provider'    => $provider,
                'ip_address'  => $this->input->ip_address(),
                'user_agent'  => $this->input->user_agent(),
                'created_at'  => date('Y-m-d H:i:s')
            ]);
        }

        if ($score_result['score'] >= 5) {
            $exists = $this->db
                ->where('karyawan_id', $user_id)
                // ->where('is_active', 1)
                ->get('fake_gps_blacklist')
                ->row();

            if ($exists) {
                // update record
                $this->db->where('id', $exists->id)->update('fake_gps_blacklist', [
                    'total_score' => $score_result['score'],
                    'reason' => $score_result['reason'],
                    'device_id' => $device_id_token,
                    'lat' => $lat,
                    'lng' => $lng,
                    'accuracy' => $accuracy,
                    'provider' => $provider,
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
            } else {
                // insert baru
                $this->db->insert('fake_gps_blacklist', [
                    'karyawan_id' => $user_id,
                    'device_id' => $device_id_token,
                    'total_score' => $score_result['score'],
                    'reason' => $score_result['reason'],
                    'lat' => $lat,
                    'lng' => $lng,
                    'accuracy' => $accuracy,
                    'provider' => $provider,
                    'is_active' => 1,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            }


            echo json_encode(['status' => false, 'message' => 'Lokasi terindikasi tidak valid']);
            return;
        }

        $seconds_since_last_scan = $last ? time() - strtotime($last->scanned_at) : null;
        if ($last && $seconds_since_last_scan < 30) {
            echo json_encode([
                'status' => false,
                'message' => 'Terlalu cepat melakukan scan ulang',
                'code' => 'SCAN_COOLDOWN',
                'retry_after_seconds' => (int) ceil(30 - $seconds_since_last_scan)
            ]);
            return;
        }

        /* ================= AUTO CLOSE SHIFT ================= */
        $auto_closed = $this->Attendance_model->auto_close_shifts($user_id);

        if ($auto_closed) {
            echo json_encode([
                'status' => true,
                'message' => 'Shift sebelumnya otomatis ditutup karena melewati batas waktu'
            ]);
            return;
        }

        /* ================= DETERMINE STATUS ================= */
        $status_data = $this->Attendance_model->determine_status($user_id);

        $status = $status_data['status'];
        $last_open_masuk = $status_data['last_masuk'];

        /* ================= VALIDASI JAM KERJA SESUAI SHIFT ================= */
        if ($status === 'pulang') {
            $karyawan = $this->db_siap->get_where('karyawan', ['karyawanid' => $user_id])->row();
            if (!$karyawan) {
                echo json_encode(['status' => false, 'message' => 'Data karyawan tidak ditemukan']);
                return;
            }

            $divisi = $this->db_siap->get_where('divisi', ['divisiid' => $karyawan->divisiid])->row();
            if (!$divisi) {
                echo json_encode(['status' => false, 'message' => 'Data divisi tidak ditemukan']);
                return;
            }

            // Ambil waktu masuk terakhir sebagai acuan
            $masuk_ts = strtotime($last_open_masuk->scanned_at);
            $today_masuk = date('Y-m-d', $masuk_ts);
            $day_of_week = date('N', $masuk_ts); // 1=Senin .. 7=Minggu

            // Tentukan shift
            if ($day_of_week == 5 && $divisi->jumat) {
                $shift_range = $divisi->jumat;
            } else {
                $shifts = array_filter([
                    $divisi->shift1 ?? null,
                    $divisi->shift2 ?? null,
                    $divisi->shift3 ?? null
                ]);
                $shift_range = null;

                foreach ($shifts as $range) {
                    if (!is_string($range) || strpos($range, '-') === false) continue;
                    list($start, $end) = explode('-', $range);
                    $start_ts = strtotime("$today_masuk $start");
                    $end_ts   = strtotime("$today_masuk $end");
                    if ($end_ts <= $start_ts) $end_ts = strtotime("+1 day", $end_ts);

                    if ($masuk_ts >= $start_ts && $masuk_ts <= $end_ts) {
                        $shift_range = $range;
                        break;
                    }
                }

                if (!$shift_range) $shift_range = $divisi->shift1; // fallback
            }

            list($shift_start, $shift_end) = explode('-', $shift_range);
            $shift_start_ts = strtotime("$today_masuk $shift_start");
            $shift_end_ts   = strtotime("$today_masuk $shift_end");
            if ($shift_end_ts <= $shift_start_ts) $shift_end_ts = strtotime("+1 day", $shift_end_ts);

            $now = time();

            // Minimal 3 jam kerja
            $durasi = $now - $masuk_ts;
            if ($durasi < 10800) {
                $menit_sisa = ceil((10800 - $durasi) / 60);
                echo json_encode([
                    'status' => false,
                    'message' => "Belum memenuhi minimal 3 jam kerja (sisa ±{$menit_sisa} menit)"
                ]);
                return;
            }
        }

        /* ================= SIMPAN PRESENSI ================= */
        $meta = [
            'lat'      => $lat,
            'lng'      => $lng,
            'accuracy' => $accuracy,
            'provider' => $provider,
            'distance' => round($distance),
            'location' => $loc->name,
            'ip'       => $this->input->ip_address(),
            'ua'       => $this->input->user_agent()
        ];

        $saved = $this->Attendance_model->insert_qr_attendance(
            $user_id,
            'loc_' . $location_id,
            $status,
            $meta,
            date('Y-m-d H:i:s')
        );
        if (!$saved['status']) {
            echo json_encode($saved);
            return;
        }

        /* ================= MARK NONCE TERPAKAI & BUAT QR BARU ================= */
        if (!$this->Attendance_model->mark_nonce_used($nonce)) {
            echo json_encode([
                'status' => false,
                'message' => 'QR sudah digunakan (race condition)'
            ]);
            return;
        }
        /* ================= RESPONSE AKHIR ================= */
        echo json_encode([
            'status'  => true,
            'message' => $status === 'masuk'
                ? 'Absen masuk berhasil'
                : 'Absen pulang berhasil'
        ]);
        return;
    }

    public function status_today()
    {
        $auth = $this->input->get_request_header('Authorization');
        if (!$auth) {
            echo json_encode(['status' => false, 'message' => 'no auth']);
            return;
        }

        $jwt = preg_replace('/^Bearer\s+/', '', $auth);
        $user = $this->jwt_lib->decode($jwt);

        if (!$user || empty($user['karyawan_id'])) {
            echo json_encode(['status' => false, 'message' => 'invalid token']);
            return;
        }

        $data = $this->Attendance_model->get_today_summary($user['karyawan_id']);

        echo json_encode([
            'status' => true,
            'waktu_masuk' => $data['masuk'],
            'waktu_pulang' => $data['pulang'],
            'shift' => $data['shift'],
            'tanggal_presensi' => $data['tanggal_presensi'] ?? date('Y-m-d')
        ]);
    }

    public function today_summary()
    {
        header('Content-Type: application/json');
        $user_id = $this->auth_user_id(); // sesuai sistem kamu
        $summary = $this->Attendance_model->get_today_summary($user_id);


        echo json_encode([
            'status' => true,
            'data' => $summary
        ]);
    }

    public function history()
    {
        $auth = $this->input->get_request_header('Authorization');
        if (!$auth) {
            echo json_encode(['status' => false, 'message' => 'Missing auth']);
            return;
        }
        $jwt = preg_replace('/^Bearer\s+/', '', $auth);

        $user = $this->jwt_lib->decode($jwt);
        if (!$user || !isset($user['karyawan_id'])) {
            echo json_encode(['status' => false, 'message' => 'Invalid auth']);
            return;
        }

        echo json_encode([
            'status' => true,
            'data' => $this->Attendance_model->history($user['karyawan_id'])
        ]);
    }

    public function manual()
    {
        header('Content-Type: application/json');

        /* ================= AUTH ================= */
        $auth = $this->input->get_request_header('Authorization');
        if (!$auth) {
            echo json_encode(['status' => false, 'message' => 'Missing auth']);
            return;
        }

        $jwt  = preg_replace('/^Bearer\s+/', '', $auth);
        $user = $this->jwt_lib->decode($jwt);

        if (!$user || empty($user['karyawan_id'])) {
            echo json_encode(['status' => false, 'message' => 'Invalid token']);
            return;
        }

        $user_id = $user['karyawan_id'];

        /* ================= INPUT ================= */
        $json = json_decode(file_get_contents('php://input'), true);
        if (!$json) {
            echo json_encode(['status' => false, 'message' => 'Invalid JSON']);
            return;
        }

        $status   = $json['status'] ? $json['status'] : null; // masuk | pulang
        $reason   = $json['reason'] ? $json['reason'] : null;
        $date     = $json['date'] ? $json['date'] : date('Y-m-d');
        $time     = $json['time'] ? $json['time'] : null;
        $event_id = $json['event_id'] ? $json['event_id'] : 'manual';

        /* ================= VALIDASI ================= */
        if (!in_array($status, ['masuk', 'pulang'])) {
            echo json_encode(['status' => false, 'message' => 'Status harus masuk atau pulang']);
            return;
        }

        if (!$time || !preg_match('/^\d{2}:\d{2}$/', $time)) {
            echo json_encode(['status' => false, 'message' => 'Format jam harus HH:MM']);
            return;
        }

        // normalisasi jam → HH:MM:SS
        $time .= ':00';

        // gabungkan tanggal + jam
        $scanned_at = $date . ' ' . $time;

        /* ================= CEK DUPLIKASI ================= */
        $summary = $this->Attendance_model->get_summary_by_date($user_id, $date);

        if ($status === 'masuk' && !empty($summary['masuk'])) {
            echo json_encode(['status' => false, 'message' => 'Jam masuk sudah terisi di tanggal ini']);
            return;
        }

        if ($status === 'pulang' && !empty($summary['pulang'])) {
            echo json_encode(['status' => false, 'message' => 'Jam pulang sudah terisi di tanggal ini']);
            return;
        }

        /* ================= META ================= */
        $meta = [
            'manual'      => true,
            'reason'      => $reason,
            'ip'          => $this->input->ip_address(),
            'user_agent'  => $this->input->user_agent(),
            'lat'         => $json['lat'] ?? null,
            'lng'         => $json['lng'] ?? null,
            'created_by'  => $user_id
        ];

        /* ================= SAVE ================= */
        $this->Attendance_model->insert_attendance(
            $user_id,
            $event_id,
            $status,
            $meta,
            'manual',
            $reason,
            $scanned_at // ⬅️ PENTING: jam manual benar-benar disimpan
        );

        echo json_encode([
            'status'  => true,
            'message' => 'Pengajuan presensi manual berhasil'
        ]);
    }

    public function cuti_submit()
    {
        try {
            // Ambil Authorization Header
            $auth = $this->input->get_request_header('Authorization');
            if (!$auth) {
                echo json_encode([
                    'status' => false,
                    'message' => 'Missing auth'
                ]);
                exit;
            }

            // Ambil JWT
            $jwt = preg_replace('/^Bearer\s+/', '', $auth);

            // Decode JWT (HASIL ARRAY)
            $user = $this->jwt_lib->decode($jwt);

            if (!$user || !isset($user['karyawan_id'])) {
                echo json_encode([
                    'status' => false,
                    'message' => 'Invalid auth'
                ]);
                exit;
            }

            $karyawan_id = $user['karyawan_id'];

            // Ambil JSON body
            $input = json_decode(file_get_contents("php://input"), true);
            if (!$input) {
                echo json_encode([
                    'status' => false,
                    'message' => 'Payload JSON tidak valid'
                ]);
                exit;
            }

            $type   = $input['type'] ?? null;
            $start  = $input['start_date'] ?? null;
            $end    = $input['end_date'] ?? null;
            $reason = $input['reason'] ?? null;

            if (!$type || !$start || !$end || !$reason) {
                echo json_encode([
                    'status' => false,
                    'message' => 'Data tidak lengkap'
                ]);
                return;
            }

            // ================= VALIDASI FORMAT & TANGGAL =================
            $startTs = strtotime($start);
            $endTs   = strtotime($end);

            if (!$startTs || !$endTs) {
                echo json_encode([
                    'status' => false,
                    'message' => 'Format tanggal tidak valid'
                ]);
                return;
            }

            // ❌ Tanggal selesai < tanggal mulai
            if ($endTs < $startTs) {
                echo json_encode([
                    'status' => false,
                    'message' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai'
                ]);
                return;
            }

            // ================= CEK TABRAKAN CUTI =================
            $this->db->where('karyawan_id', $karyawan_id);
            $this->db->where_in('status', ['Menunggu', 'Disetujui']);
            $this->db->where('tgl_mulai <=', $end);
            $this->db->where('tgl_selesai >=', $start);

            $cek = $this->db->get('cuti')->num_rows();

            if ($cek > 0) {
                echo json_encode([
                    'status' => false,
                    'message' => 'Tanggal cuti bertabrakan dengan pengajuan sebelumnya'
                ]);
                return;
            }

            // Simpan ke DB
            $this->db->insert('cuti', [
                'karyawan_id' => $karyawan_id,
                'tipe_cuti'   => $type,
                'tgl_mulai'   => $start,
                'tgl_selesai' => $end,
                'alasan'      => $reason,
                'status'      => 'Menunggu',
                'created_at'  => date('Y-m-d H:i:s')
            ]);

            echo json_encode([
                'status' => true,
                'message' => 'Pengajuan cuti berhasil dikirim'
            ]);
            exit;
        } catch (Throwable $e) {
            echo json_encode([
                'status' => false,
                'message' => 'Server error',
                'error' => $e->getMessage()
            ]);
            exit;
        }
    }

    public function cuti_history()
    {
        header('Content-Type: application/json');

        try {
            // ===== AMBIL TOKEN =====
            $auth = $this->input->get_request_header('Authorization');
            if (!$auth) {
                echo json_encode([
                    'status' => false,
                    'message' => 'Missing auth'
                ]);
                return;
            }

            $jwt = preg_replace('/^Bearer\s+/', '', $auth);
            $user = $this->jwt_lib->decode($jwt);

            if (!$user || !isset($user['karyawan_id'])) {
                echo json_encode([
                    'status' => false,
                    'message' => 'Invalid auth'
                ]);
                return;
            }

            // ===== QUERY CUTI =====
            $this->db->select('id, tipe_cuti, tgl_mulai, tgl_selesai, status, alasan_ditolak, created_at');
            $this->db->from('cuti');
            $this->db->where('karyawan_id', $user['karyawan_id']);
            $this->db->order_by('created_at', 'DESC');

            $data = $this->db->get()->result_array();

            echo json_encode([
                'status' => true,
                'data' => $data
            ]);
            return;
        } catch (Throwable $e) {
            echo json_encode([
                'status' => false,
                'message' => 'Server error',
                'error' => $e->getMessage()
            ]);
            return;
        }
    }

    public function cuti_batal()
    {
        $auth = $this->input->get_request_header('Authorization');
        if (!$auth) {
            echo json_encode(['status' => false, 'message' => 'Missing auth']);
            return;
        }

        $jwt = preg_replace('/^Bearer\s+/', '', $auth);
        $user = $this->jwt_lib->decode($jwt);

        if (!$user || !isset($user['karyawan_id'])) {
            echo json_encode(['status' => false, 'message' => 'Invalid auth']);
            return;
        }

        $input = json_decode(file_get_contents("php://input"), true);
        if (!$input || empty($input['id'])) {
            echo json_encode(['status' => false, 'message' => 'ID tidak valid']);
            return;
        }

        $cuti = $this->db
            ->where('id', $input['id'])
            ->where('karyawan_id', $user['karyawan_id'])
            ->where('status', 'Menunggu')
            ->get('cuti')
            ->row();

        if (!$cuti) {
            echo json_encode([
                'status' => false,
                'message' => 'Data tidak ditemukan atau tidak bisa dibatalkan'
            ]);
            return;
        }

        // hapus (atau bisa update status = Dibatalkan)
        $this->db->where('id', $cuti->id)->delete('cuti');

        echo json_encode([
            'status' => true,
            'message' => 'Pengajuan berhasil dibatalkan'
        ]);
    }

    // ============================
    // JADWAL KERJA BULANAN (NEW)
    // ============================
    public function jadwal()
    {
        $auth = $this->input->get_request_header('Authorization');
        if (!$auth) {
            echo json_encode(['status' => false, 'message' => 'no auth']);
            return;
        }

        $jwt  = preg_replace('/^Bearer\s+/', '', $auth);
        $user = $this->jwt_lib->decode($jwt);

        if (!$user || empty($user['karyawan_id'])) {
            echo json_encode(['status' => false, 'message' => 'invalid token']);
            return;
        }

        $bulan = $this->input->get('bulan') ?? date('m');
        $tahun = $this->input->get('tahun') ?? date('Y');

        /* ================= JADWAL KERJA ================= */
        $this->db->select('tanggal, jam_masuk, jam_pulang, shift');
        $this->db->from('jadwal_kerja');
        $this->db->where('karyawan_id', $user['karyawan_id']);
        $this->db->where('MONTH(tanggal)', $bulan);
        $this->db->where('YEAR(tanggal)', $tahun);
        $jadwal = $this->db->get()->result();

        $data = [];

        foreach ($jadwal as $j) {
            $data[$j->tanggal] = [
                'tanggal'    => $j->tanggal,
                'jam_masuk'  => $j->jam_masuk,
                'jam_pulang' => $j->jam_pulang,
                'shift'      => $j->shift
            ];
        }

        /* ================= CUTI ================= */
        $this->db->select('tipe_cuti, tgl_mulai, tgl_selesai, alasan, status');
        $this->db->from('cuti');
        $this->db->where('karyawan_id', $user['karyawan_id']);
        $this->db->where('status', 'disetujui');
        $this->db->where('MONTH(tgl_mulai) <=', $bulan);
        $this->db->where('MONTH(tgl_selesai) >=', $bulan);
        $this->db->where('YEAR(tgl_mulai) <=', $tahun);
        $this->db->where('YEAR(tgl_selesai) >=', $tahun);
        $cuti = $this->db->get()->result();

        foreach ($cuti as $c) {
            $start = strtotime($c->tgl_mulai);
            $end   = strtotime($c->tgl_selesai);

            while ($start <= $end) {
                $tgl = date('Y-m-d', $start);

                // hanya masuk bulan & tahun yg diminta
                if (date('m', $start) == $bulan && date('Y', $start) == $tahun) {
                    $data[$tgl] = [
                        'tanggal'   => $tgl,
                        'tipe_cuti' => $c->tipe_cuti,
                        'aslasan'    => $c->alasan,
                        'status'    => $c->status
                    ];
                }

                $start = strtotime('+1 day', $start);
            }
        }

        ksort($data); // urut tanggal

        echo json_encode([
            'status'     => true,
            'bulan'      => (int)$bulan,
            'tahun'      => (int)$tahun,
            'total_hari' => count($data),
            'data'       => array_values($data)
        ]);
    }

    public function me()
    {
        $user = $this->profile_identity_user();
        if (!$user) return;

        // ===== AMBIL DATA KARYAWAN =====
        $data = $this->profile_data($user['karyawan_id']);
        if (!$data) {
            $this->profile_error('User tidak ditemukan');
            return;
        }

        echo json_encode([
            'status' => true,
            'data' => $data,
            'options' => $this->profile_options()
        ]);
    }

    public function update_profile()
    {
        header('Content-Type: application/json');
        if (strtoupper($this->input->method()) !== 'POST') {
            $this->profile_identity_error('Gunakan metode POST untuk menyimpan profil.', 'METHOD_NOT_ALLOWED', 405);
            return;
        }
        $user = $this->profile_identity_user();
        if (!$user) return;

        $karyawan_id = $user['karyawan_id'];
        $current = $this->profile_data($karyawan_id);
        if (!$current) {
            $this->profile_error('User tidak ditemukan');
            return;
        }

        $input = json_decode($this->input->raw_input_stream, true);
        if (!is_array($input) || !$input) {
            $this->profile_error('Invalid input');
            return;
        }

        // Hanya kolom profil yang boleh disimpan; identitas akun berasal dari JWT.
        $text_fields = [
            'nama' => ['Nama', 255],
            'nama_asli' => ['Nama asli', 255],
            'email' => ['Email', 254],
            'telpon' => ['Telepon', 30],
            'jabatan' => ['Jabatan', 255],
            'nip' => ['NIP', 50]
        ];
        $data = [];

        foreach ($text_fields as $field => $rule) {
            $value = array_key_exists($field, $input) ? $input[$field] : ($current[$field] ?? '');
            if ($value !== null && !is_string($value)) {
                $this->profile_error($rule[0] . ' tidak valid');
                return;
            }
            $value = trim($value ?? '');
            $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
            if ($length > $rule[1]) {
                $this->profile_error($rule[0] . ' maksimal ' . $rule[1] . ' karakter');
                return;
            }
            $data[$field] = !array_key_exists($field, $input) && ($current[$field] ?? null) === null
                ? null : $value;
        }

        if ($data['nama'] === null || $data['nama'] === '') {
            $this->profile_error('Nama wajib diisi');
            return;
        }
        if ($data['email'] !== null && $data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $this->profile_error('Format email tidak valid');
            return;
        }
        if ($data['telpon'] !== null && $data['telpon'] !== '' && !preg_match('/^[0-9+().\-\s]+$/', $data['telpon'])) {
            $this->profile_error('Format telepon tidak valid');
            return;
        }

        $birth_date = array_key_exists('tgllahir', $input) ? $input['tgllahir'] : $current['tgllahir'];
        if ($birth_date === null || $birth_date === '') {
            $data['tgllahir'] = null;
        } else {
            if (!is_string($birth_date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $birth_date, $parts)
                || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                || $birth_date > date('Y-m-d')) {
                $this->profile_error('Tanggal lahir tidak valid');
                return;
            }
            $data['tgllahir'] = $birth_date;
        }

        $gender = array_key_exists('jeniskelamin', $input) ? $input['jeniskelamin'] : $current['jeniskelamin'];
        if ($gender === null) $gender = '';
        if (!in_array($gender, ['', 'L', 'P'], true)) {
            $this->profile_error('Jenis kelamin tidak valid');
            return;
        }
        $data['jeniskelamin'] = !array_key_exists('jeniskelamin', $input) && $current['jeniskelamin'] === null
            ? null : $gender;

        $status = array_key_exists('status_pegawai', $input) ? $input['status_pegawai'] : $current['status_pegawai'];
        if ($status === '' || $status === null) {
            $data['status_pegawai'] = null;
        } elseif (!in_array($status, $this->profile_statuses(), true)) {
            $this->profile_error('Status pegawai tidak valid');
            return;
        } else {
            $data['status_pegawai'] = $status;
        }

        foreach (['divisiid', 'tipe_pegawai_id'] as $field) {
            $value = array_key_exists($field, $input) ? $input[$field] : $current[$field];
            if ($value === '' || $value === null) {
                $data[$field] = null;
                continue;
            }
            if ((!is_string($value) && !is_int($value))
                || !preg_match('/^[1-9]\d*$/', (string) $value)
                || filter_var($value, FILTER_VALIDATE_INT) === false) {
                $this->profile_error($field === 'divisiid' ? 'Divisi tidak valid' : 'Tipe pegawai tidak valid');
                return;
            }
            $data[$field] = (int) $value;
        }

        if ($data['divisiid'] !== null) {
            $division = $this->db_siap->select('divisiid')
                ->get_where('divisi', ['divisiid' => $data['divisiid']])->row();
            if (!$division) {
                $this->profile_error('Divisi tidak ditemukan');
                return;
            }
        }

        $type = $this->Karyawan_model->get_tipe_pegawai_by_id($data['tipe_pegawai_id']);
        if ($data['tipe_pegawai_id'] !== null && !$type) {
            $this->profile_error('Tipe pegawai tidak ditemukan');
            return;
        }
        $type_name = $type ? $type->ket_tipe_pegawai : null;

        if ($data['nip'] !== null && $data['nip'] !== '' && $data['nip'] !== (string) ($current['nip'] ?? '')) {
            $duplicate_nip = $this->db_siap->where('nip', $data['nip'])
                ->where('karyawanid !=', $karyawan_id)->count_all_results('karyawan');
            if ($duplicate_nip > 0) {
                $this->profile_error('NIP sudah digunakan pegawai lain');
                return;
            }
        }

        $sip_data = $this->profile_sip_update($input, $current, $data['tipe_pegawai_id']);
        if ($sip_data === false) return;
        $data = array_merge($data, $sip_data);
        $nik_data = $this->profile_nik_update($input, $current, $karyawan_id);
        if ($nik_data === false) return;
        $data = array_merge($data, $nik_data);

        // Perbarui klaim profil tanpa mengganti identitas maupun perangkat login.
        $payload = $user;
        unset($payload['nik'], $payload['NIK']);
        $payload['nipkar'] = $data['nip'];
        $payload['jenispegawai'] = $data['status_pegawai'];
        $payload['tipe_pegawai_id'] = $data['tipe_pegawai_id'];
        $payload['ket_tipe_pegawai'] = $type_name;
        $token = $this->jwt_lib->encode($payload);

        $update_data = $data;
        $update_data['token'] = $token;
        $updated = $this->db_siap->where('karyawanid', $karyawan_id)
            ->update('karyawan', $update_data);
        if (!$updated) {
            $this->profile_error('Gagal update profile');
            return;
        }

        $this->session->set_userdata([
            'tipe_pegawai_id' => $data['tipe_pegawai_id'],
            'ket_tipe_pegawai' => $type_name
        ]);

        echo json_encode([
            'status' => true,
            'message' => 'Profil berhasil diperbarui',
            'data' => $this->profile_data($karyawan_id),
            'token' => $token
        ]);
    }

    private $profile_sip_columns_available = null;
    private $profile_nik_column_available = null;

    private function profile_data($karyawan_id)
    {
        $sip_available = $this->profile_sip_available();
        $nik_available = $this->profile_nik_available();
        $fields = 'karyawanid, nama, nama_asli, tgllahir, email, telpon, jabatan, jeniskelamin, nip, status_pegawai, divisiid, tipe_pegawai_id, user_photo';
        if ($sip_available) $fields .= ', nomor_sip, sip_berlaku_sampai';
        if ($nik_available) $fields .= ', nik';

        $data = $this->db_siap
            ->select($fields)
            ->get_where('karyawan', ['karyawanid' => $karyawan_id])->row_array();
        if (!$data) return null;

        $data['divisiid'] = !empty($data['divisiid']) ? (int) $data['divisiid'] : null;
        $data['tipe_pegawai_id'] = !empty($data['tipe_pegawai_id']) ? (int) $data['tipe_pegawai_id'] : null;
        $division = $data['divisiid'] !== null
            ? $this->db_siap->select('namadiv')->get_where('divisi', ['divisiid' => $data['divisiid']])->row()
            : null;
        $data['divisi'] = $division ? $division->namadiv : '-';

        $type = $this->Karyawan_model->get_tipe_pegawai_by_id($data['tipe_pegawai_id']);
        $data['ket_tipe_pegawai'] = $type ? $type->ket_tipe_pegawai : null;
        $data['photo_url'] = $this->profile_photo_url($data['user_photo'], $data['jeniskelamin']);
        $data['requires_sip'] = $this->profile_requires_sip($data['tipe_pegawai_id']);
        $data['sip_available'] = $sip_available;
        $data['nik_available'] = $nik_available;
        $data['nik'] = $nik_available ? ($data['nik'] ?? null) : null;
        if (!$data['requires_sip'] || !$sip_available) {
            $data['nomor_sip'] = null;
            $data['sip_berlaku_sampai'] = null;
        } else {
            $data['nomor_sip'] = $data['nomor_sip'] ?? null;
            $data['sip_berlaku_sampai'] = $data['sip_berlaku_sampai'] ?? null;
        }
        $data['sip_source'] = 'arsita';
        $data['sip_simrs_available'] = false;
        $data['sip_simrs_message'] = '';
        $data['sip_expected'] = null;
        $data['sip_mirror_synced'] = false;
        if ($data['tipe_pegawai_id'] === 1) {
            // Doctor SIP is read through the stored mapping, never a client-supplied ID/NIP.
            $sip = $this->profile_simrs_service()->doctor_sip($karyawan_id);
            $data['sip_source'] = 'simrs';
            $data['sip_simrs_available'] = $sip['available'];
            $data['sip_simrs_message'] = $sip['message'];
            $data['sip_expected'] = $sip['expected'];
            $data['sip_mirror_synced'] = $sip['mirror_synced'];
            $data['nomor_sip'] = $sip['available'] ? $sip['number'] : null;
        }
        return $data;
    }

    public function update_simrs_sip()
    {
        if (strtoupper($this->input->method()) !== 'POST') {
            $this->profile_identity_error('Gunakan metode POST untuk menyimpan nomor SIP.', 'METHOD_NOT_ALLOWED', 405);
            return;
        }
        $user = $this->profile_identity_user();
        if (!$user) return;
        $input = json_decode($this->input->raw_input_stream, true);
        if (!is_array($input) || !array_key_exists('nomor_sip', $input) || !array_key_exists('expected_sip', $input)
            || count(array_diff(array_keys($input), ['nomor_sip', 'expected_sip'])) > 0) {
            $this->profile_identity_error('Permintaan perubahan SIP tidak valid.', 'INVALID_INPUT', 400);
            return;
        }
        $service = $this->profile_simrs_service();
        try {
            $saved = $service->save_doctor_sip($user['karyawan_id'], $input['nomor_sip'], $input['expected_sip']);
            echo json_encode([
                'status' => true,
                'message' => $saved['mirror_synced'] ? 'Nomor SIP berhasil disimpan di SIMRS dan ARSITA.' : 'Nomor SIP berhasil disimpan di SIMRS.',
                'data' => ['nomor_sip' => $saved['number'], 'sip_expected' => $saved['expected'], 'sip_mirror_synced' => $saved['mirror_synced']],
                'warning' => $saved['warning']
            ]);
        } catch (Exception $error) {
            $code = $error->getMessage();
            $known = ['INVALID_INPUT', 'NOT_FOUND', 'NOT_ELIGIBLE', 'MAPPING_REQUIRED', 'MAPPING_CONFLICT',
                'SIMRS_NOT_ELIGIBLE', 'DATA_CHANGED', 'SERVICE_UNAVAILABLE', 'SAVE_UNCERTAIN'];
            if (!in_array($code, $known, true)) $code = 'SERVICE_UNAVAILABLE';
            $http = in_array($code, ['SERVICE_UNAVAILABLE', 'SAVE_UNCERTAIN'], true) ? 503
                : ($code === 'DATA_CHANGED' ? 409 : ($code === 'INVALID_INPUT' ? 400 : 403));
            $this->profile_identity_error(Profile_simrs_model::message($code), $code, $http);
        }
    }

    private function profile_simrs_service()
    {
        if (!isset($this->profile_simrs)) $this->load->model('Profile_simrs_model', 'profile_simrs');
        return $this->profile_simrs;
    }

    private function profile_identity_user()
    {
        $this->output->set_content_type('application/json', 'utf-8')->set_header('Cache-Control: no-store, private');
        $header = $this->input->get_request_header('Authorization', false);
        if (!is_string($header) || strlen($header) > 8192 || !preg_match('/^Bearer\s+(\S+)$/iD', $header, $match)) {
            $this->profile_identity_error('Sesi tidak valid. Silakan login kembali.', 'AUTH_INVALID', 401);
            return null;
        }
        $user = $this->jwt_lib->decode($match[1]);
        $id = is_array($user) && isset($user['karyawan_id']) ? $user['karyawan_id'] : null;
        $valid_id = (is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]*$/D', (string) $id)
            && filter_var($id, FILTER_VALIDATE_INT) !== false;
        if (!$valid_id || (isset($user['exp']) && ((!is_int($user['exp']) && (!is_string($user['exp']) || !ctype_digit($user['exp'])))
            || (float) $user['exp'] <= time())) || (is_array($user) && array_key_exists('exp', $user) && $user['exp'] === null)) {
            $this->profile_identity_error('Sesi tidak valid. Silakan login kembali.', 'AUTH_INVALID', 401);
            return null;
        }
        $device_id = $user['device_id'] ?? null;
        if (!is_string($device_id) || $device_id === '' || strlen($device_id) > 100 || preg_match('/[\x00-\x1f\x7f]/', $device_id)) {
            $this->profile_identity_error('Perangkat tidak valid. Silakan login kembali.', 'DEVICE_INVALID', 401);
            return null;
        }
        $device_result = $this->db->select('device_id')->get_where('user_devices', ['karyawan_id' => (int) $id], 1);
        $device = $device_result ? $device_result->row_array() : null;
        if (!$device || !is_string($device['device_id']) || !hash_equals($device['device_id'], $device_id)) {
            $this->profile_identity_error('Perangkat tidak valid. Silakan login kembali.', 'DEVICE_INVALID', 401);
            return null;
        }
        $employee_result = $this->db_siap->select('karyawanid, st_aktif')->get_where('karyawan', ['karyawanid' => (int) $id], 1);
        $employee = $employee_result ? $employee_result->row_array() : null;
        if (!$employee || (string) $employee['st_aktif'] !== '1') {
            $this->profile_identity_error('Akun pegawai tidak aktif. Harap hubungi Admin SDM.', 'NOT_ELIGIBLE', 403);
            return null;
        }
        $user['karyawan_id'] = (int) $id;
        return $user;
    }

    private function profile_identity_error($message, $code, $status)
    {
        $this->output->set_status_header($status)->set_content_type('application/json', 'utf-8')
            ->set_header('Cache-Control: no-store, private');
        echo json_encode(['status' => false, 'message' => $message, 'code' => $code]);
    }

    private function profile_nik_available()
    {
        if ($this->profile_nik_column_available === null) $this->profile_nik_column_available = $this->db_siap->field_exists('nik', 'karyawan');
        return $this->profile_nik_column_available;
    }

    private function profile_nik_update(array $input, array $current, $karyawan_id)
    {
        if (!array_key_exists('nik', $input)) return [];
        $nik = $input['nik'];
        if ($nik !== null && !is_string($nik)) {
            $this->profile_error('NIK harus berupa teks berisi 16 digit angka.');
            return false;
        }
        $nik = trim($nik ?? '');
        if (!$this->profile_nik_available()) {
            if ($nik !== '') {
                $this->profile_error('Penyimpanan NIK belum tersedia. Muat ulang profil sebelum mencoba kembali.');
                return false;
            }
            return [];
        }
        if ($nik !== '' && (!preg_match('/^[0-9]{16}$/D', $nik) || $nik === '0000000000000000')) {
            $this->profile_error('NIK harus berisi tepat 16 digit angka dan tidak boleh seluruhnya nol.');
            return false;
        }
        if ($nik !== '' && $nik !== (string) ($current['nik'] ?? '')) {
            $duplicate = $this->db_siap->where('nik', $nik)->where('karyawanid !=', $karyawan_id)->count_all_results('karyawan');
            if ($duplicate > 0) {
                $this->profile_error('NIK sudah digunakan akun lain. Periksa kembali NIK yang Anda masukkan.');
                return false;
            }
        }
        return ['nik' => $nik === '' ? null : $nik];
    }

    public function upload_profile_photo()
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = $this->profile_authenticated_user();
        if (!$user) return;

        if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
            $this->profile_photo_error('Pilih foto terlebih dahulu.');
            return;
        }

        $upload = $_FILES['photo'];
        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE => 'Ukuran file melebihi batas server.',
                UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas yang diizinkan.',
                UPLOAD_ERR_PARTIAL => 'Foto hanya terunggah sebagian. Coba lagi.',
                UPLOAD_ERR_NO_FILE => 'Pilih foto terlebih dahulu.',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara upload tidak tersedia.',
                UPLOAD_ERR_CANT_WRITE => 'Server gagal menyimpan foto sementara.',
                UPLOAD_ERR_EXTENSION => 'Upload foto dihentikan oleh konfigurasi server.'
            ];
            $this->profile_photo_error($messages[$upload['error']] ?? 'Upload foto gagal.');
            return;
        }

        if (!is_uploaded_file($upload['tmp_name']) || $upload['size'] > 204800) {
            $this->profile_photo_error('Ukuran foto hasil crop maksimal 200 KB.');
            return;
        }

        $image = @getimagesize($upload['tmp_name']);
        if (!$image
            || $image['mime'] !== 'image/jpeg'
            || $image[0] > 4096
            || $image[1] > 4096
            || $image[0] * $image[1] > 16777216) {
            $this->profile_photo_error('Foto crop harus JPEG, maksimal 4096 x 4096 piksel dan 16 megapiksel.');
            return;
        }
        if (class_exists('finfo')) {
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            if ($fileInfo->file($upload['tmp_name']) !== 'image/jpeg') {
                $this->profile_photo_error('Format file foto tidak valid.');
                return;
            }
        }

        $directory = FCPATH . 'uploads/foto_profile/';
        if (!is_dir($directory) || !is_writable($directory)) {
            log_message('error', 'Folder uploads/foto_profile tidak tersedia atau tidak dapat ditulis.');
            $this->profile_photo_error('Folder penyimpanan foto belum siap. Hubungi administrator.', 500);
            return;
        }

        $employeeId = (int) $user['karyawan_id'];
        $current = $this->db_siap
            ->select('user_photo, jeniskelamin')
            ->get_where('karyawan', ['karyawanid' => $employeeId])
            ->row_array();
        if (!$current) {
            $this->profile_photo_error('User tidak ditemukan.', 404);
            return;
        }

        $filename = bin2hex(random_bytes(16)) . '.jpg';
        if (!move_uploaded_file($upload['tmp_name'], $directory . $filename)) {
            $this->profile_photo_error('Server gagal menyimpan foto. Silakan coba lagi.', 500);
            return;
        }

        $updated = $this->db_siap
            ->where('karyawanid', $employeeId)
            ->update('karyawan', ['user_photo' => $filename]);
        if (!$updated) {
            if (!unlink($directory . $filename)) {
                log_message('error', 'Gagal membersihkan foto profil baru setelah update database gagal.');
            }
            $this->profile_photo_error('Gagal menyimpan foto profil ke database.', 500);
            return;
        }

        $this->delete_profile_photo_file($current['user_photo'], $directory);
        $photoUrl = $this->profile_photo_url($filename, $current['jeniskelamin']);
        echo json_encode([
            'status' => true,
            'message' => 'Foto profil berhasil diperbarui.',
            'user_photo' => $filename,
            'photo_url' => $photoUrl
        ]);
    }

    public function profile_photo()
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = $this->profile_authenticated_user();
        if (!$user) return;

        $profile = $this->db_siap
            ->select('user_photo, jeniskelamin')
            ->get_where('karyawan', ['karyawanid' => (int) $user['karyawan_id']])
            ->row_array();
        if (!$profile) {
            $this->profile_photo_error('User tidak ditemukan.', 404);
            return;
        }

        echo json_encode([
            'status' => true,
            'user_photo' => $profile['user_photo'],
            'photo_url' => $this->profile_photo_url($profile['user_photo'], $profile['jeniskelamin'])
        ]);
    }

    public function delete_profile_photo()
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = $this->profile_authenticated_user();
        if (!$user) return;

        $employeeId = (int) $user['karyawan_id'];
        $current = $this->db_siap
            ->select('user_photo, jeniskelamin')
            ->get_where('karyawan', ['karyawanid' => $employeeId])
            ->row_array();
        if (!$current) {
            $this->profile_photo_error('User tidak ditemukan.', 404);
            return;
        }

        $updated = $this->db_siap
            ->where('karyawanid', $employeeId)
            ->update('karyawan', ['user_photo' => null]);
        if (!$updated) {
            $this->profile_photo_error('Gagal menghapus foto profil dari database.', 500);
            return;
        }

        $this->delete_profile_photo_file($current['user_photo'], FCPATH . 'uploads/foto_profile/');
        $photoUrl = $this->profile_photo_url(null, $current['jeniskelamin']);
        echo json_encode([
            'status' => true,
            'message' => 'Foto profil dihapus. Foto default sudah dipakai.',
            'user_photo' => null,
            'photo_url' => $photoUrl
        ]);
    }

    private function profile_authenticated_user()
    {
        $auth = $this->input->get_request_header('Authorization');
        $jwt = $auth ? preg_replace('/^Bearer\s+/', '', $auth) : '';
        $user = $jwt ? $this->jwt_lib->decode($jwt) : null;
        if (!$user || empty($user['karyawan_id'])) {
            $this->profile_photo_error('Sesi tidak valid. Silakan login kembali.', 401);
            return null;
        }
        return $user;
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

    private function delete_profile_photo_file($filename, $directory)
    {
        if (!is_string($filename) || !preg_match('/^[a-f0-9]{32}\.jpg$/', $filename)) return;
        $path = $directory . $filename;
        if (is_file($path) && !unlink($path)) {
            log_message('error', 'Gagal menghapus file foto profil lama: ' . $filename);
        }
    }

    private function profile_photo_error($message, $statusCode = 400)
    {
        $this->output
            ->set_status_header($statusCode)
            ->set_content_type('application/json', 'utf-8')
            ->set_output(json_encode(['status' => false, 'message' => $message]));
    }

    private function profile_sip_available()
    {
        if ($this->profile_sip_columns_available === null) {
            $this->profile_sip_columns_available = $this->db_siap->field_exists('nomor_sip', 'karyawan')
                && $this->db_siap->field_exists('sip_berlaku_sampai', 'karyawan');
        }
        return $this->profile_sip_columns_available;
    }

    private function profile_requires_sip($tipe_pegawai_id)
    {
        return in_array((int) $tipe_pegawai_id, [1, 2, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17], true);
    }

    private function profile_sip_update(array $input, array $current, $new_type_id)
    {
        // Izin SIP mengikuti tipe tersimpan dan tipe hasil simpan, bukan klaim dari request.
        if (!$current['requires_sip'] || !$this->profile_requires_sip($new_type_id)) return [];

        if ((int) $current['tipe_pegawai_id'] === 1 && array_key_exists('nomor_sip', $input)) {
            $number = $input['nomor_sip'];
            if (($number !== null && !is_string($number)) || trim($number ?? '') !== (string) ($current['nomor_sip'] ?? '')) {
                $this->profile_error('Gunakan tombol Simpan Nomor SIP untuk memperbarui SIP dokter di SIMRS.');
                return false;
            }
            unset($input['nomor_sip']);
        }

        if (!$current['sip_available']) {
            foreach (['nomor_sip', 'sip_berlaku_sampai'] as $field) {
                if (array_key_exists($field, $input) && $input[$field] !== null
                    && (!is_string($input[$field]) || trim($input[$field]) !== '')) {
                    $this->profile_error('Data SIP belum dapat disimpan. Hubungi admin.');
                    return false;
                }
            }
            return [];
        }

        $data = [];
        if (array_key_exists('nomor_sip', $input)) {
            $number = $input['nomor_sip'];
            if ($number !== null && !is_string($number)) {
                $this->profile_error('Nomor SIP tidak valid');
                return false;
            }
            $number = trim($number ?? '');
            $length = function_exists('mb_strlen') ? mb_strlen($number, 'UTF-8') : strlen($number);
            if ($length > 100) {
                $this->profile_error('Nomor SIP maksimal 100 karakter');
                return false;
            }
            $data['nomor_sip'] = $number === '' ? null : $number;
        }

        if (array_key_exists('sip_berlaku_sampai', $input)) {
            $expiry = $input['sip_berlaku_sampai'];
            if ($expiry !== null && !is_string($expiry)) {
                $this->profile_error('Tanggal kedaluwarsa SIP tidak valid');
                return false;
            }
            $expiry = trim($expiry ?? '');
            if ($expiry !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $expiry, $parts)
                || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]))) {
                $this->profile_error('Tanggal kedaluwarsa SIP tidak valid');
                return false;
            }
            $data['sip_berlaku_sampai'] = $expiry === '' ? null : $expiry;
        }

        return $data;
    }

    private function profile_options()
    {
        return [
            'divisi' => $this->db_siap->select('divisiid, namadiv')
                ->order_by('namadiv', 'ASC')->get('divisi')->result_array(),
            'tipe_pegawai' => $this->db_siap->select('tipe_pegawai_id, ket_tipe_pegawai')
                ->order_by('tipe_pegawai_id', 'ASC')->get('tipe_pegawai')->result_array(),
            'status_pegawai' => $this->profile_statuses()
        ];
    }

    private function profile_statuses()
    {
        return ['PNS', 'CPNS', 'PPPK', 'BLU', 'THL', 'MOU', 'OUTSOURCING', 'MAGANG'];
    }

    private function profile_error($message)
    {
        echo json_encode(['status' => false, 'message' => $message]);
    }
}
