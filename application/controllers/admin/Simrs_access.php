<?php defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__FILE__) . '/../../libraries/Simrs_admin_session.php';

class Simrs_access extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        date_default_timezone_set('Asia/Jakarta');
        $this->load->model('Simrs_manual_access_model', 'manual_access');
        $this->output->set_header('Cache-Control: no-store, private')->set_header('X-Content-Type-Options: nosniff');
    }

    public function index()
    {
        try {
            if (strtoupper($this->input->method()) !== 'GET') throw new UnexpectedValueException('METHOD_NOT_ALLOWED');
            $admin = $this->authorize();
            $ready = $this->manual_access->ready();
            $data = array('ready' => $ready, 'requests' => array(), 'history' => array());
            if ($ready) $data = array_merge($data, $this->manual_access->listing());
            $data['csrf_token'] = $this->csrf_token();
            $data['server_time'] = time(); $data['admin_name'] = $admin['name'];
            return $this->load->view('admin/simrs_access', $data);
        } catch (Exception $exception) {
            return $this->error_response($exception, true);
        }
    }

    public function data()
    {
        try {
            if (strtoupper($this->input->method()) !== 'GET') throw new UnexpectedValueException('METHOD_NOT_ALLOWED');
            $this->authorize();
            $ready = $this->manual_access->ready();
            $data = array('ready' => $ready, 'requests' => array(), 'history' => array());
            if ($ready) $data = array_merge($data, $this->manual_access->listing());
            $data['csrf_token'] = $this->csrf_token(); $data['server_time'] = time();
            return $this->response(true, 'Data permintaan akses SIMRS.', $data);
        } catch (Exception $exception) {
            return $this->error_response($exception);
        }
    }

    public function decide()
    {
        try {
            if (strtoupper($this->input->method()) !== 'POST') throw new UnexpectedValueException('METHOD_NOT_ALLOWED');
            $this->authorize();
            $provided = $this->input->post('csrf_token', false);
            if (!self::csrf_valid($provided, $this->session->userdata('simrs_manual_csrf'))) {
                throw new UnexpectedValueException('CSRF_INVALID');
            }
            $result = $this->manual_access->decide($this->input->post('request_id', false),
                $this->input->post('decision', false), $this->input->post('decision_note', false),
                $this->input->post('identity_confirmed', false) === '1', $this->admin_session());
            return $this->response(true, $result['status'] === 'approved'
                ? 'Permintaan disetujui. Akses berlaku satu jam sejak keputusan.' : 'Permintaan ditolak.',
                array('id' => (string) $result['id'], 'status' => $result['status'], 'access_expires_at' => $result['access_expires_at']));
        } catch (Exception $exception) {
            return $this->error_response($exception);
        }
    }

    public static function csrf_valid($provided, $expected)
    {
        return is_string($provided) && is_string($expected) && preg_match('/^[a-f0-9]{64}$/D', $expected)
            && preg_match('/^[a-f0-9]{64}$/D', $provided) && hash_equals($expected, $provided);
    }

    private function authorize()
    {
        $session = $this->admin_session();
        $id = Simrs_manual_access_model::positive_id($session['admin_id']);
        return Simrs_manual_access_model::authorize_approval($session, $id ? $this->manual_access->admin_user($id) : null);
    }

    private function admin_session()
    {
        $values = array();
        foreach (array('login', 'admin_login', 'admin_id', 'user_id', 'role', 'session_token') as $name) {
            $values[$name] = $this->session->userdata($name);
        }
        return $values;
    }

    private function csrf_token()
    {
        $token = $this->session->userdata('simrs_manual_csrf');
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            $token = bin2hex(random_bytes(32));
            $this->session->set_userdata('simrs_manual_csrf', $token);
        }
        return $token;
    }

    private function error_response(Exception $exception, $page = false)
    {
        $code = $exception->getMessage();
        $errors = array(
            'AUTH_REQUIRED' => array(401, 'Silakan login dan selesaikan MFA terlebih dahulu.'),
            'FORBIDDEN' => array(403, 'Menu ini hanya tersedia untuk admin atau Penyetuju Akses SIMRS.'),
            'AUTH_CHANGED' => array(401, 'Sesi atau pengaturan keamanan akun berubah. Silakan login kembali.'),
            'METHOD_NOT_ALLOWED' => array(405, 'Keputusan hanya dapat dikirim melalui formulir POST.'),
            'CSRF_INVALID' => array(403, 'Sesi formulir tidak valid. Muat ulang halaman sebelum mencoba kembali.'),
            'SCHEMA_MISSING' => array(503, 'Tabel permintaan manual belum tersedia. Jalankan SQL yang disediakan melalui pengelola database.'),
            'INVALID_INPUT' => array(400, 'Permintaan atau pilihan keputusan tidak valid.'),
            'IDENTITY_REQUIRED' => array(400, 'Konfirmasi pemeriksaan identitas dokter secara langsung sebelum menyetujui.'),
            'NOTE_REQUIRED' => array(400, 'Catatan keputusan wajib diisi, maksimal 500 karakter.'),
            'REASON_REQUIRED' => array(409, 'Alasan permintaan belum diisi. Dokter harus mengajukan ulang.'),
            'REQUEST_UNKNOWN' => array(404, 'Permintaan tidak ditemukan.'),
            'REQUEST_NOT_PENDING' => array(409, 'Permintaan telah diproses atau dibatalkan. Muat ulang daftar.'),
            'REQUEST_EXPIRED' => array(409, 'Permintaan telah kedaluwarsa. Dokter harus mengajukan ulang.'),
            'QR_ALREADY_APPROVED' => array(409, 'Login ini sudah disetujui melalui QR. Persetujuan manual dibatalkan.'),
            'MANUAL_TOLERANCE_UNAVAILABLE' => array(503, 'Penggunaan toleransi akses tanpa HP belum dapat diperiksa. Silakan coba kembali. Akses melalui QR ARSITA tetap tersedia.'),
            'DOCTOR_CHANGED' => array(409, 'Data atau mapping dokter berubah. Dokter harus login dan mengajukan ulang.'),
            'REQUEST_RECREATE' => array(409, 'Permintaan belum terhubung ke sesi browser yang sesuai. Dokter harus mengajukan ulang.')
        );
        if (!isset($errors[$code])) $code = 'SERVICE_UNAVAILABLE';
        $error = isset($errors[$code]) ? $errors[$code] : array(503, 'Layanan permintaan manual belum tersedia. Silakan coba kembali.');
        $data = Simrs_admin_session::handle($this->session, $code, $page);
        return $this->response(false, $error[1], $data, $code, $error[0]);
    }

    private function response($status, $message, $data = null, $code = null, $http_status = 200)
    {
        $body = array('status' => $status, 'message' => $message);
        if ($data !== null) $body['data'] = $data;
        if ($code !== null) $body['code'] = $code;
        return $this->output->set_content_type('application/json', 'utf-8')->set_status_header($http_status)
            ->set_output(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
