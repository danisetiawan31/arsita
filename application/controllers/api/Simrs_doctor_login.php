<?php defined('BASEPATH') or exit('No direct script access allowed');

class Simrs_doctor_login extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        date_default_timezone_set('Asia/Jakarta');
        $this->load->library('Jwt_lib');
        $this->load->library('Employee_auth');
        $this->load->library('Simrs_doctor_login_token');
        $this->load->model('Simrs_doctor_login_model', 'doctor_login');
        $this->output->set_content_type('application/json', 'utf-8')->set_header('Cache-Control: no-store, private')
            ->set_header('X-Content-Type-Options: nosniff');
    }

    public function inspect() { return $this->run('inspect'); }
    public function claim() { return $this->run('claim'); }
    public function accounts() { return $this->run('accounts'); }
    public function authorize() { return $this->run('authorize'); }
    public function status() { return $this->run('status'); }
    public function cancel() { return $this->run('cancel'); }

    private function run($action)
    {
        try {
            if (strtoupper($this->input->method()) !== 'POST') throw new UnexpectedValueException('METHOD_NOT_ALLOWED');
            $auth = $this->authenticated();
            $raw = $this->input->raw_input_stream;
            if (!is_string($raw) || strlen($raw) > 6000) throw new InvalidArgumentException('INVALID_INPUT');
            $input = json_decode($raw, true);
            if (!is_array($input) || json_last_error() !== JSON_ERROR_NONE) throw new InvalidArgumentException('INVALID_INPUT');
            $ip = $this->input->ip_address();
            if (!is_string($ip) || strlen($ip) > 45 || !filter_var($ip, FILTER_VALIDATE_IP)) $ip = null;
            if ($action === 'inspect' || $action === 'claim') {
                $token = $this->simrs_doctor_login_token->verify(isset($input['token']) ? $input['token'] : null);
                $data = $action === 'inspect' ? $this->doctor_login->inspect($token, $auth)
                    : $this->doctor_login->claim($token, $auth, $input, $ip);
            } else {
                $ref = isset($input['login_ref']) ? $input['login_ref'] : null;
                if (!Simrs_doctor_login_token::login_ref($ref)) throw new InvalidArgumentException('INVALID_INPUT');
                if ($action === 'authorize') {
                    $data = $this->doctor_login->authorize($ref, isset($input['simrs_user_id']) ? $input['simrs_user_id'] : null,
                        isset($input['expected_session_id']) ? $input['expected_session_id'] : null,
                        isset($input['takeover_confirmed']) ? $input['takeover_confirmed'] : false, $input, $auth, $ip);
                } else $data = $this->doctor_login->$action($ref, $auth);
            }
            return $this->respond(true, $action === 'authorize' ? 'Login disetujui. Periksa layar SIMRS.' : 'Permintaan diproses.', $data);
        } catch (Exception $error) {
            $code = $error->getMessage();
            $errors = array(
                'AUTH_REQUIRED' => array(401, 'Silakan login ARSITA terlebih dahulu.'),
                'AUTH_INVALID' => array(401, 'Sesi ARSITA tidak valid atau kedaluwarsa. Silakan login kembali.'),
                'DEVICE_INVALID' => array(401, 'Perangkat tidak sesuai dengan akun ARSITA.'),
                'NOT_ELIGIBLE' => array(403, 'Akun dokter belum aktif atau mapping SIMRS belum sesuai. Hubungi admin.'),
                'QR_OWNER_MISMATCH' => array(403, 'QR login ini bukan milik akun Anda. Gunakan akun ARSITA yang sesuai dengan akun dokter di SIMRS.'),
                'QR_DEVICE_MISMATCH' => array(403, 'Permintaan login ini sudah terhubung ke perangkat lain. Pindai QR terbaru menggunakan perangkat yang sesuai.'),
                'QR_INVALID' => array(400, 'QR Login Dokter tidak valid.'),
                'QR_EXPIRED' => array(400, 'QR kedaluwarsa. Scan QR terbaru pada layar SIMRS.'),
                'QR_UNKNOWN' => array(400, 'QR Login Dokter tidak dikenal.'),
                'QR_USED' => array(409, 'QR sudah diklaim atau telah diganti. Periksa layar SIMRS.'),
                'REQUEST_UNKNOWN' => array(404, 'Permintaan login tidak ditemukan.'),
                'REQUEST_EXPIRED' => array(409, 'Waktu pemilihan login habis. Mulai login kembali pada layar SIMRS.'),
                'REQUEST_STATE' => array(409, 'Permintaan sudah diproses dan tidak dapat diubah.'),
                'ACCOUNT_INVALID' => array(403, 'Akun modul tidak tersedia untuk dokter ini.'),
                'ACCOUNT_CHANGED' => array(409, 'Akun atau unit yang dipilih berubah. Mulai login kembali.'),
                'SETTINGS_CHANGED' => array(409, 'Pengaturan dokter berubah. Mulai login kembali.'),
                'LOCATION_REQUIRED' => array(403, 'Aktifkan GPS dan izinkan akses lokasi.'),
                'LOCATION_UNAVAILABLE' => array(503, 'Lokasi akses SIMRS belum tersedia. Hubungi admin.'),
                'OUTSIDE_LOCATION' => array(403, 'Anda berada di luar area akses SIMRS.'),
                'SESSION_ACTIVE' => array(409, 'Dokter masih login pada PC lain. Konfirmasi sesi yang akan diganti.'),
                'SESSION_CHANGED' => array(409, 'Sesi aktif berubah. Periksa PC yang tercantum dan konfirmasi kembali.'),
                'SCHEMA_MISSING' => array(503, 'Tabel Login Dokter belum tersedia. Hubungi admin.'),
                'METHOD_NOT_ALLOWED' => array(405, 'Gunakan permintaan POST.'),
                'INVALID_INPUT' => array(400, 'Data permintaan tidak valid.')
            );
            if (!isset($errors[$code])) $code = 'SERVICE_UNAVAILABLE';
            $details = isset($errors[$code]) ? $errors[$code] : array(503, 'Layanan Login Dokter belum tersedia. Silakan coba kembali.');
            $data = $error instanceof Simrs_doctor_login_conflict ? array('active_session' => $error->active_session) : null;
            return $this->respond(false, $details[1], $data, $code, $details[0]);
        }
    }

    private function authenticated()
    {
        $header = $this->input->get_request_header('Authorization', false);
        if (!$header) throw new UnexpectedValueException('AUTH_REQUIRED');
        if (!is_string($header) || strlen($header) > 8192 || !preg_match('/^Bearer\s+(\S+)$/iD', $header, $match)) {
            throw new UnexpectedValueException('AUTH_INVALID');
        }
        $auth = $this->doctor_login->authenticate($this->jwt_lib->decode($match[1]));
        if (isset($this->employee_auth) && !$this->employee_auth->verify_active_and_token($this, $auth['karyawan_id'], $match[1])) {
            throw new UnexpectedValueException('AUTH_INVALID');
        }
        return $auth;
    }

    private function respond($status, $message, $data = null, $code = null, $http_status = 200)
    {
        $body = array('status' => $status, 'message' => $message);
        if ($data !== null) $body['data'] = $data;
        if ($code !== null) $body['code'] = $code;
        return $this->output->set_status_header($http_status)->set_output(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
