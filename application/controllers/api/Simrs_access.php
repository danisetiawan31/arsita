<?php defined('BASEPATH') or exit('No direct script access allowed');

/** Phone verification for SIMRS login. This controller never records attendance. */
class Simrs_access extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        date_default_timezone_set('Asia/Jakarta');
        $this->load->config('simrs_access');
        $this->load->library('Jwt_lib');
        $this->load->library('Employee_auth');
        $this->load->library('Simrs_access_token');
        $this->load->model('Simrs_access_model', 'simrs_access');
        $this->output->set_content_type('application/json', 'utf-8')
            ->set_header('Cache-Control: no-store, private')
            ->set_header('X-Content-Type-Options: nosniff');
    }

    public function me()
    {
        return $this->run('GET', function () {
            $auth = $this->authenticated_user();
            $doctor = $this->simrs_access->doctor($auth['karyawan_id']);
            $employee = $doctor['employee'];
            $bypass = $employee && Simrs_access_model::bypass($employee['ST_AKSES_SIMRS']);
            $photo = $employee && isset($employee['user_photo']) ? $employee['user_photo'] : null;
            $photo_url = base_url('assets/image/' . ($employee && isset($employee['jeniskelamin']) && strtoupper($employee['jeniskelamin']) === 'P' ? 'icon_cewe.png' : 'icon_cowo.png'));
            if (is_string($photo) && preg_match('/^[a-f0-9]{32}\.jpg$/D', $photo) && is_file(FCPATH . 'uploads/foto_profile/' . $photo)) {
                $photo_url = base_url('uploads/foto_profile/' . $photo);
            }
            return $this->success('Informasi koneksi SIMRS.', array(
                'eligible' => $doctor['eligible'], 'eligibility_message' => $doctor['message'],
                'karyawan_id' => $auth['karyawan_id'], 'nama' => $employee ? $employee['nama'] : '', 'photo_url' => $photo_url,
                'pegawai_id_simrs' => $employee ? Simrs_access_token::positive_id($employee['PEGAWAI_ID_SIMRS']) : null,
                'qr_required' => !$bypass, 'login_mode' => $bypass ? 'password' : 'qr',
                'location_required' => !$bypass, 'st_akses_simrs' => $bypass ? 1 : null,
                'tolerance' => $this->tolerance_info($employee, $doctor['eligible'])
            ));
        });
    }

    public function history()
    {
        return $this->run('GET', function () {
            $auth = $this->authenticated_user();
            $page_input = method_exists($this->input, 'get') ? $this->input->get('page', false) : null;
            $size_input = method_exists($this->input, 'get') ? $this->input->get('page_size', false) : null;
            $month_input = method_exists($this->input, 'get') ? $this->input->get('month', false) : null;
            $date_input = method_exists($this->input, 'get') ? $this->input->get('date', false) : null;
            $page = $page_input === null ? 1 : Simrs_access_token::positive_id($page_input);
            $page_size = $size_input === null ? 20 : Simrs_access_token::positive_id($size_input);
            if ($page === null || $page_size === null || $page_size > 50) throw new InvalidArgumentException('INVALID_INPUT');
            $period = Simrs_access_model::history_period($month_input, $date_input);
            $paging = array('page' => $page, 'page_size' => $page_size);
            if ($period !== null) { $paging['month'] = $period['month']; $paging['date'] = $period['date']; }
            $history = $this->simrs_access->history($auth['karyawan_id'], $paging);
            // Legacy collaborators may still return the original list shape.
            $data = isset($history['items']) ? $history : array('items' => $history, 'page' => 1,
                'page_size' => 20, 'total' => count($history), 'has_more' => false);
            $data['limit'] = $data['page_size'];
            return $this->success('Riwayat akses SIMRS Anda.', $data);
        });
    }

    private function tolerance_info($employee, $eligible)
    {
        require_once dirname(__FILE__) . '/../../libraries/Simrs_manual_tolerance.php';
        $unknown = Simrs_manual_tolerance::unavailable();
        if (!$eligible || !is_array($employee) || !isset($employee['PEGAWAI_ID_SIMRS'])) return $unknown;
        // A missing summary must never interrupt normal QR access or imply zero usage.
        if (!isset($this->db) || !is_object($this->db)) return $unknown;
        try { return Simrs_manual_tolerance::usage($this->db, $employee['PEGAWAI_ID_SIMRS']); }
        catch (Exception $exception) { return $unknown; }
    }

    public function inspect()
    {
        return $this->run('POST', function () {
            $input = $this->input_data();
            $challenge = $this->challenge($input);
            $this->location_for($challenge['payload'], $challenge['location_required']);
            return $this->success($challenge['log'] ? 'QR sudah disetujui untuk sesi login ini.' : 'QR SIMRS valid.',
                $this->challenge_data($challenge));
        });
    }

    public function scan()
    {
        return $this->run('POST', function () {
            $input = $this->input_data();
            $challenge = $this->challenge($input);
            if ($challenge['log']) {
                return $this->approval_response($challenge, $challenge['log'], true);
            }
            $location = $this->location_for($challenge['payload'], $challenge['location_required']);
            $gps = $this->gps($input, $challenge['location_required']);
            $distance = null;
            if ($location && $gps['lat'] !== null && $this->valid_coordinate($location['lat'], 90)
                && $this->valid_coordinate($location['lng'], 180)) {
                $distance = self::distance($gps['lat'], $gps['lng'], (float) $location['lat'], (float) $location['lng']);
            }
            if ($challenge['location_required'] && ($distance === null || $distance > (float) $location['radius'])) {
                throw new UnexpectedValueException('OUTSIDE_LOCATION');
            }
            $evidence = array(
                'nama_lokasi' => $location ? $location['name'] : null,
                'radius_m' => $location && is_numeric($location['radius']) ? (int) $location['radius'] : null,
                'scan_lat' => $gps['lat'], 'scan_lng' => $gps['lng'], 'accuracy_m' => $gps['accuracy'],
                'distance_m' => $distance === null ? null : round($distance, 2)
            );
            $result = $this->simrs_access->approve($challenge['payload'], $challenge['employee'], $evidence,
                $challenge['auth']['device_id'], $challenge['auth']['ip_address']);
            return $this->approval_response($challenge, $result['log'], $result['idempotent']);
        });
    }

    private function authenticated_user()
    {
        $header = $this->input->get_request_header('Authorization', false);
        if (!$header) throw new UnexpectedValueException('AUTH_REQUIRED');
        if (!is_string($header) || strlen($header) > 8192 || !preg_match('/^Bearer\s+(\S+)$/iD', $header, $match)) {
            throw new UnexpectedValueException('AUTH_INVALID');
        }
        $payload = $this->jwt_lib->decode($match[1]);
        if (!is_array($payload) || !isset($payload['karyawan_id'])) throw new UnexpectedValueException('AUTH_INVALID');
        $id = Simrs_access_token::positive_id($payload['karyawan_id']);
        // Existing ARSITA PIN sessions have no exp claim; respect it whenever supplied.
        if ($id === null || (array_key_exists('exp', $payload)
            && ((!is_int($payload['exp']) && (!is_string($payload['exp']) || !ctype_digit($payload['exp'])))
                || (float) $payload['exp'] <= time()))) {
            throw new UnexpectedValueException('AUTH_INVALID');
        }
        $device_id = isset($payload['device_id']) ? $payload['device_id'] : null;
        if (!is_string($device_id) || $device_id === '' || strlen($device_id) > 100
            || preg_match('/[\x00-\x1f\x7f]/', $device_id)) throw new UnexpectedValueException('DEVICE_INVALID');
        $device = $this->simrs_access->device($id);
        if (!$device || !is_string($device['device_id']) || !hash_equals($device['device_id'], $device_id)) {
            throw new UnexpectedValueException('DEVICE_INVALID');
        }
        if (isset($this->employee_auth) && !$this->employee_auth->verify_active_and_token($this, $id, $match[1])) {
            throw new UnexpectedValueException('AUTH_INVALID');
        }
        $ip = $this->input->ip_address();
        if (!is_string($ip) || strlen($ip) > 45 || !filter_var($ip, FILTER_VALIDATE_IP)) $ip = null;
        return array('karyawan_id' => $id, 'device_id' => $device_id, 'ip_address' => $ip);
    }

    private function challenge(array $input)
    {
        $auth = $this->authenticated_user();
        if (!isset($input['token'])) throw new InvalidArgumentException('QR_INVALID');
        $payload = $this->simrs_access_token->verify($input['token']);
        $doctor = $this->simrs_access->doctor($auth['karyawan_id']);
        if (!$doctor['eligible']) throw new UnexpectedValueException('NOT_ELIGIBLE');
        $employee = $doctor['employee'];
        if ($payload['karyawan_id'] !== $auth['karyawan_id']
            || $payload['pegawai_id_simrs'] !== (int) $employee['PEGAWAI_ID_SIMRS']) {
            throw new UnexpectedValueException('QR_OWNER_MISMATCH');
        }
        $nonce = $this->simrs_access->nonce($payload);
        if (!$nonce) throw new UnexpectedValueException('QR_UNKNOWN');
        $log = $this->simrs_access->approval($payload['login_ref']);
        if ($log && !Simrs_access_model::same_context($log, $payload)) {
            throw new UnexpectedValueException('LOGIN_CONTEXT_MISMATCH');
        }
        if (!$log) {
            if ($nonce['used_at'] !== null) throw new UnexpectedValueException('QR_USED');
            $expires_at = !empty($nonce['expired_at']) ? strtotime($nonce['expired_at']) : false;
            if (!$expires_at || $expires_at <= time()) throw new UnexpectedValueException('QR_EXPIRED');
        }
        return array('auth' => $auth, 'employee' => $employee, 'payload' => $payload, 'log' => $log,
            'location_required' => !Simrs_access_model::bypass($employee['ST_AKSES_SIMRS']));
    }

    private function location_for(array $payload, $required)
    {
        $configured_id = Simrs_access_token::positive_id($this->config->item('simrs_access_location_id'));
        if ($payload['location_id'] !== null && $payload['location_id'] !== $configured_id) {
            throw new UnexpectedValueException('QR_INVALID');
        }
        $location = $this->simrs_access->location($payload['location_id']);
        if ($required && (!$location || (int) $location['st_aktif_simrs'] !== 1
            || !$this->valid_coordinate($location['lat'], 90) || !$this->valid_coordinate($location['lng'], 180)
            || !is_numeric($location['radius']) || !is_finite((float) $location['radius'])
            || (float) $location['radius'] < 0 || (float) $location['radius'] > 2147483647)) {
            throw new UnexpectedValueException('LOCATION_UNAVAILABLE');
        }
        return $location;
    }

    private function gps(array $input, $required)
    {
        $lat = array_key_exists('lat', $input) ? $input['lat'] : null;
        $lng = array_key_exists('lng', $input) ? $input['lng'] : null;
        $accuracy = array_key_exists('accuracy', $input) ? $input['accuracy'] : null;
        if ($lat === null && $lng === null) {
            if ($required) throw new UnexpectedValueException('LOCATION_REQUIRED');
        } elseif (!$this->valid_coordinate($lat, 90) || !$this->valid_coordinate($lng, 180)) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        if ($accuracy !== null && (!$this->numeric_value($accuracy) || (float) $accuracy < 0 || (float) $accuracy > 99999999.99)) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        return array('lat' => $lat === null ? null : round((float) $lat, 8),
            'lng' => $lng === null ? null : round((float) $lng, 8),
            'accuracy' => $accuracy === null ? null : round((float) $accuracy, 2));
    }

    private function valid_coordinate($value, $bound)
    {
        return $this->numeric_value($value) && abs((float) $value) <= $bound;
    }

    private function numeric_value($value)
    {
        return (is_int($value) || is_float($value) || is_string($value))
            && is_numeric($value) && is_finite((float) $value);
    }

    public static function distance($lat, $lng, $target_lat, $target_lng)
    {
        $dlat = deg2rad($target_lat - $lat);
        $dlng = deg2rad($target_lng - $lng);
        $a = sin($dlat / 2) * sin($dlat / 2)
            + cos(deg2rad($lat)) * cos(deg2rad($target_lat)) * sin($dlng / 2) * sin($dlng / 2);
        $a = max(0, min(1, $a));
        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function input_data()
    {
        $raw = $this->input->raw_input_stream;
        if (!is_string($raw) || strlen($raw) > 16000) throw new InvalidArgumentException('INVALID_INPUT');
        $input = json_decode($raw, true);
        if (!is_array($input) || json_last_error() !== JSON_ERROR_NONE) throw new InvalidArgumentException('INVALID_INPUT');
        return $input;
    }

    private function challenge_data(array $challenge)
    {
        $payload = $challenge['payload'];
        return array('purpose' => 'simrs_access', 'login_ref' => $payload['login_ref'],
            'approved' => $challenge['log'] !== null, 'location_required' => $challenge['location_required'],
            'expires_at' => $payload['exp'], 'module' => array('id' => $payload['modul_id'], 'name' => $payload['nama_modul']),
            'nama_dokter' => $payload['nama_dokter'], 'nama_user' => $payload['nama_user']);
    }

    private function approval_response(array $challenge, array $log, $idempotent)
    {
        $data = $this->challenge_data($challenge);
        $data['approved'] = true;
        $data['idempotent'] = (bool) $idempotent;
        $data['log_id'] = (int) $log['id'];
        $data['login_at'] = $log['login_at'];
        return $this->success('QR disetujui. Lanjutkan pada halaman login SIMRS.', $data);
    }

    private function run($method, $callback)
    {
        try {
            if (strtoupper($this->input->method()) !== $method) {
                return $this->response(false, 'Metode permintaan tidak didukung.', null, 'METHOD_NOT_ALLOWED', 405);
            }
            return $callback();
        } catch (Exception $exception) {
            $code = $exception->getMessage();
            $errors = array(
                'AUTH_REQUIRED' => array(401, 'Silakan login ARSITA terlebih dahulu.'),
                'AUTH_INVALID' => array(401, 'Sesi ARSITA tidak valid atau kedaluwarsa. Silakan login kembali.'),
                'DEVICE_INVALID' => array(401, 'Perangkat tidak sesuai dengan akun ARSITA.'),
                'NOT_ELIGIBLE' => array(403, 'Akun dokter belum memenuhi syarat koneksi SIMRS. Hubungi admin.'),
                'QR_OWNER_MISMATCH' => array(403, 'QR login ini bukan milik akun Anda. Gunakan akun ARSITA yang sesuai dengan akun dokter di SIMRS.'),
                'QR_INVALID' => array(400, 'QR akses SIMRS tidak valid.'),
                'QR_EXPIRED' => array(400, 'QR sudah kedaluwarsa. Scan QR terbaru pada halaman SIMRS.'),
                'QR_UNKNOWN' => array(400, 'QR akses SIMRS tidak dikenal.'),
                'QR_USED' => array(409, 'QR sudah digunakan. Periksa halaman SIMRS atau scan QR terbaru.'),
                'LOGIN_CONTEXT_MISMATCH' => array(409, 'Konteks login SIMRS berubah. Ulangi login SIMRS.'),
                'SETTINGS_CHANGED' => array(409, 'Pengaturan dokter berubah. Periksa QR dan scan kembali.'),
                'LOCATION_UNAVAILABLE' => array(503, 'Lokasi akses SIMRS belum tersedia. Hubungi admin.'),
                'LOCATION_REQUIRED' => array(403, 'Aktifkan GPS dan izinkan akses lokasi untuk scan SIMRS.'),
                'OUTSIDE_LOCATION' => array(403, 'Anda berada di luar area akses SIMRS.'),
                'INVALID_INPUT' => array(400, 'Data permintaan atau koordinat tidak valid.')
            );
            if (!isset($errors[$code])) $code = 'SERVICE_UNAVAILABLE';
            $error = isset($errors[$code]) ? $errors[$code] : array(503, 'Layanan akses SIMRS belum tersedia. Silakan coba kembali.');
            return $this->response(false, $error[1], null, $code, $error[0]);
        }
    }

    private function success($message, array $data)
    {
        return $this->response(true, $message, $data);
    }

    private function response($status, $message, $data = null, $code = null, $http_status = 200)
    {
        $body = array('status' => $status, 'message' => $message);
        if ($data !== null) $body['data'] = $data;
        if ($code !== null) $body['code'] = $code;
        return $this->output->set_status_header($http_status)
            ->set_output(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
