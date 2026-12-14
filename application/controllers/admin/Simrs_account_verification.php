<?php defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__FILE__) . '/../../libraries/Simrs_admin_session.php';

class Simrs_account_verification extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        date_default_timezone_set('Asia/Jakarta');
        $this->load->model('Simrs_manual_access_model', 'manual_access');
        $this->load->model('Simrs_account_verification_model', 'account_verification');
        $this->output->set_header('Cache-Control: no-store, private')
            ->set_header('X-Content-Type-Options: nosniff');
    }

    public function index()
    {
        try {
            $this->require_method('GET');
            $admin = $this->authorize();
            $initial = $this->listing();
            $initial['csrf_token'] = $this->csrf_token();
            return $this->load->view('admin/simrs_account_verification',
                array('initial' => $initial, 'admin_name' => $admin['name']));
        } catch (Exception $exception) {
            return $this->error_response($exception, true);
        }
    }

    public function data()
    {
        try {
            $this->require_method('GET');
            $this->authorize();
            $data = $this->listing();
            $data['csrf_token'] = $this->csrf_token();
            return $this->response(true, 'Data verifikasi akun SIMRS.', $data);
        } catch (Exception $exception) {
            return $this->error_response($exception);
        }
    }

    public function verify()
    {
        try {
            $this->require_method('POST');
            $admin = $this->authorize();
            if (!self::csrf_valid($this->input->post('csrf_token', false),
                $this->session->userdata('simrs_account_verification_csrf'))) {
                throw new UnexpectedValueException('CSRF_INVALID');
            }
            $result = $this->account_verification->verify($this->input->post('karyawan_id', false));
            if (isset($result['status']) && $result['status'] === 'verified') {
                $item = isset($result['item']) ? $result['item'] : array();
                log_message('info', 'SIMRS account mapping verified: admin_id=' . (int) $admin['id']
                    . ', karyawan_id=' . (isset($item['karyawan_id']) ? (int) $item['karyawan_id'] : 0)
                    . ', pegawai_id_simrs=' . (isset($item['pegawai_id_simrs']) ? (int) $item['pegawai_id_simrs'] : 0));
            }
            return $this->response(true, isset($result['message']) ? $result['message'] : 'Verifikasi akun SIMRS selesai.', $result);
        } catch (Exception $exception) {
            return $this->error_response($exception);
        }
    }

    public function policy()
    {
        try {
            $this->require_method('POST');
            $admin = $this->authorize();
            if (!self::csrf_valid($this->input->post('csrf_token', false),
                $this->session->userdata('simrs_account_verification_csrf'))) {
                throw new UnexpectedValueException('CSRF_INVALID');
            }
            $id = $this->input->post('karyawan_id', false);
            $required = $this->input->post('qr_required', false);
            $expected = $this->input->post('expected_policy', false);
            if (Simrs_manual_access_model::positive_id($id) === null || !is_string($required)
                || !in_array($required, array('yes', 'no'), true) || !is_string($expected)
                || !in_array($expected, array('required', 'bypass'), true)) {
                throw new InvalidArgumentException('INVALID_INPUT');
            }
            // Posted raw flags, mappings and NIK values never become authority.
            $result = $this->account_verification->update_policy($id, $required, $expected);
            if (isset($result['status']) && $result['status'] === 'updated') {
                log_message('info', 'SIMRS QR policy updated: admin_id=' . (int) $admin['id']
                    . ', karyawan_id=' . (int) $id . ', qr_required=' . $required);
            }
            return $this->response(true, isset($result['message']) ? $result['message'] : 'Pengaturan kewajiban QR selesai.', $result);
        } catch (Exception $exception) {
            return $this->error_response($exception);
        }
    }

    public static function csrf_valid($provided, $expected)
    {
        return is_string($provided) && is_string($expected)
            && preg_match('/^[a-f0-9]{64}$/D', $expected)
            && preg_match('/^[a-f0-9]{64}$/D', $provided) && hash_equals($expected, $provided);
    }

    public static function filter_params(array $values)
    {
        $q = isset($values['q']) ? $values['q'] : '';
        if (!is_string($q) || preg_match('//u', $q) !== 1 || strpos($q, "\0") !== false) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        $q = trim($q);
        $length = function_exists('mb_strlen') ? mb_strlen($q, 'UTF-8') : preg_match_all('/./us', $q, $unused);
        if ($length > 100) throw new InvalidArgumentException('INVALID_INPUT');
        $page = isset($values['page']) ? $values['page'] : '1';
        $per_page = isset($values['per_page']) ? $values['per_page'] : '20';
        foreach (array($page, $per_page) as $value) {
            if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,6}$/D', (string) $value)) {
                throw new InvalidArgumentException('INVALID_INPUT');
            }
        }
        if ((int) $page > 1000000 || !in_array((int) $per_page, array(10, 20, 50), true)) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        $status = isset($values['status']) ? $values['status'] : 'all';
        if (!is_string($status) || !in_array($status, array('all', 'unmapped', 'mapped'), true)) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        return array($q, (int) $page, (int) $per_page, $status);
    }

    private function listing()
    {
        $values = array();
        foreach (array('q', 'page', 'per_page', 'status') as $name) $values[$name] = $this->input->get($name, false);
        $arguments = self::filter_params($values);
        return $this->account_verification->listing($arguments[0], $arguments[1], $arguments[2], $arguments[3]);
    }

    private function require_method($expected)
    {
        if (strtoupper($this->input->method()) !== $expected) throw new UnexpectedValueException('METHOD_NOT_ALLOWED');
    }

    private function authorize()
    {
        $session = array();
        foreach (array('login', 'admin_login', 'admin_id', 'user_id', 'role', 'session_token') as $name) {
            $session[$name] = $this->session->userdata($name);
        }
        $id = Simrs_manual_access_model::positive_id($session['admin_id']);
        return Simrs_manual_access_model::authorize($session, $id ? $this->manual_access->admin_user($id) : null);
    }

    private function csrf_token()
    {
        $token = $this->session->userdata('simrs_account_verification_csrf');
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            $token = bin2hex(random_bytes(32));
            $this->session->set_userdata('simrs_account_verification_csrf', $token);
        }
        return $token;
    }

    private function error_response(Exception $exception, $page = false)
    {
        $code = $exception->getMessage();
        $errors = array(
            'AUTH_REQUIRED' => array(401, 'Silakan login admin dan selesaikan MFA terlebih dahulu.'),
            'FORBIDDEN' => array(403, 'Menu verifikasi akun SIMRS hanya tersedia untuk admin.'),
            'AUTH_CHANGED' => array(401, 'Sesi atau pengaturan keamanan admin berubah. Silakan login kembali.'),
            'METHOD_NOT_ALLOWED' => array(405, 'Gunakan GET untuk melihat data dan POST untuk menyimpan perubahan.'),
            'CSRF_INVALID' => array(403, 'Sesi formulir tidak valid. Muat ulang halaman sebelum mencoba kembali.'),
            'INVALID_INPUT' => array(400, 'Pilihan pegawai atau filter tidak valid.'),
            'SCHEMA_MISSING' => array(503, 'Kolom NIK atau mapping ARSITA belum tersedia. Hubungi IT untuk menyiapkan data.'),
            'POLICY_SCHEMA_MISSING' => array(503, 'Pengaturan kewajiban QR belum tersedia. Hubungi IT.'),
            'POLICY_INVALID' => array(409, 'Nilai pengaturan kewajiban QR perlu diperiksa IT. Pengaturan tidak diubah.'),
            'NOT_FOUND' => array(404, 'Data pegawai tidak ditemukan. Hubungi IT.'),
            'NOT_ELIGIBLE' => array(409, 'Verifikasi tersedia untuk dokter aktif. Hubungi IT untuk memeriksa data pegawai.'),
            'INVALID_NIK' => array(409, 'NIK belum diisi atau tidak valid. Hubungi IT untuk memperbaiki data.'),
            'NO_MATCH' => array(409, 'NIK dokter tidak ditemukan di SIMRS. Hubungi IT.'),
            'DUPLICATE_NIK' => array(409, 'NIK tercatat pada lebih dari satu pegawai. Hubungi IT untuk memeriksa data.'),
            'SIMRS_NOT_ELIGIBLE' => array(409, 'Pegawai SIMRS tidak aktif atau bukan dokter. Hubungi IT.'),
            'MAPPING_CONFLICT' => array(409, 'Mapping SIMRS berbeda atau sudah terhubung ke pegawai lain. Hubungi IT.'),
            'DATA_CHANGED' => array(409, 'Data atau pengaturan pegawai berubah. Muat ulang daftar sebelum mencoba kembali.'),
            'BUSY' => array(409, 'Verifikasi lain sedang diproses. Silakan coba kembali.'),
            'SERVICE_UNAVAILABLE' => array(503, 'Layanan verifikasi SIMRS belum dapat dihubungi. Silakan coba kembali atau hubungi IT.')
        );
        if (!isset($errors[$code])) $code = 'SERVICE_UNAVAILABLE';
        $data = Simrs_admin_session::handle($this->session, $code, $page);
        return $this->response(false, $errors[$code][1], $data, $code, $errors[$code][0]);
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
