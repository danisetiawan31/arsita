<?php defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__FILE__) . '/../../libraries/Simrs_admin_session.php';

class Simrs_access_monitor extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        date_default_timezone_set('Asia/Jakarta');
        $this->load->model('Simrs_manual_access_model', 'manual_access');
        $this->load->model('Simrs_access_monitor_model', 'access_monitor');
        $this->output->set_header('Cache-Control: no-store, private')
            ->set_header('X-Content-Type-Options: nosniff');
    }

    public function index()
    {
        try {
            $this->require_get();
            $admin = $this->authorize();
            return $this->load->view('admin/simrs_access_monitor', array(
                'initial' => $this->listing(), 'admin_name' => $admin['name']));
        } catch (Exception $exception) { return $this->error_response($exception, true); }
    }

    public function data()
    {
        try {
            $this->require_get();
            $this->authorize();
            return $this->response(true, 'Riwayat akses dokter SIMRS.', $this->listing());
        } catch (Exception $exception) { return $this->error_response($exception); }
    }

    public static function filter_params(array $values, $today = null)
    {
        if ($today === null) $today = (new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        $filters = array('date_from' => $today, 'date_to' => $today, 'q' => '', 'method' => 'all',
            'status' => 'all', 'module_id' => 'all', 'page' => 1, 'per_page' => 20);
        foreach ($filters as $key => $default) if (isset($values[$key])) $filters[$key] = $values[$key];
        $dates = array();
        foreach (array('date_from', 'date_to') as $key) {
            if (!is_string($filters[$key]) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $filters[$key]) ||
                ($key === 'date_to' && $filters[$key] === '9999-12-31')) {
                throw new InvalidArgumentException('INVALID_INPUT');
            }
            $date = DateTime::createFromFormat('!Y-m-d', $filters[$key], new DateTimeZone('Asia/Jakarta'));
            $errors = DateTime::getLastErrors();
            if (!$date || $date->format('Y-m-d') !== $filters[$key] ||
                (is_array($errors) && ($errors['warning_count'] || $errors['error_count']))) {
                throw new InvalidArgumentException('INVALID_INPUT');
            }
            $dates[$key] = $date;
        }
        if ($dates['date_from'] > $dates['date_to'] || $dates['date_from']->diff($dates['date_to'])->days > 365) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        if (!is_string($filters['q']) || strpos($filters['q'], "\0") !== false || preg_match('//u', $filters['q']) !== 1) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        $filters['q'] = trim($filters['q']);
        $length = function_exists('mb_strlen') ? mb_strlen($filters['q'], 'UTF-8') : preg_match_all('/./us', $filters['q'], $unused);
        if ($length > 100) throw new InvalidArgumentException('INVALID_INPUT');
        foreach (array('method' => array('all', 'qr', 'manual', 'password'),
            'status' => array('all', 'active', 'closed', 'expired')) as $key => $allowed) {
            if (!is_string($filters[$key]) || !in_array($filters[$key], $allowed, true)) {
                throw new InvalidArgumentException('INVALID_INPUT');
            }
        }
        if ($filters['module_id'] !== 'all') {
            $id = Simrs_manual_access_model::positive_id($filters['module_id']);
            if ($id === null) throw new InvalidArgumentException('INVALID_INPUT');
            $filters['module_id'] = (string) $id;
        }
        foreach (array('page', 'per_page') as $key) {
            if ((!is_string($filters[$key]) && !is_int($filters[$key])) ||
                !preg_match('/^[1-9][0-9]{0,6}$/D', (string) $filters[$key])) {
                throw new InvalidArgumentException('INVALID_INPUT');
            }
            $filters[$key] = (int) $filters[$key];
        }
        if ($filters['page'] > 1000000 || !in_array($filters['per_page'], array(10, 20, 50), true)) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        return $filters;
    }

    private function listing()
    {
        $values = array();
        foreach (array('date_from', 'date_to', 'q', 'method', 'status', 'module_id', 'page', 'per_page') as $key) {
            $values[$key] = $this->input->get($key, false);
        }
        return $this->access_monitor->listing(self::filter_params($values));
    }

    private function require_get()
    {
        if (strtoupper($this->input->method()) !== 'GET') throw new UnexpectedValueException('METHOD_NOT_ALLOWED');
    }

    private function authorize()
    {
        $session = array();
        foreach (array('login', 'admin_login', 'admin_id', 'user_id', 'role', 'session_token') as $key) {
            $session[$key] = $this->session->userdata($key);
        }
        $id = Simrs_manual_access_model::positive_id($session['admin_id']);
        return Simrs_manual_access_model::authorize($session, $id ? $this->manual_access->admin_user($id) : null);
    }

    private function error_response(Exception $exception, $page = false)
    {
        $errors = array(
            'AUTH_REQUIRED' => array(401, 'Silakan login admin dan selesaikan MFA terlebih dahulu.'),
            'FORBIDDEN' => array(403, 'Monitoring akses SIMRS hanya tersedia untuk admin.'),
            'AUTH_CHANGED' => array(401, 'Sesi atau pengaturan keamanan admin berubah. Silakan login kembali.'),
            'METHOD_NOT_ALLOWED' => array(405, 'Gunakan GET untuk melihat monitoring akses SIMRS.'),
            'INVALID_INPUT' => array(400, 'Filter tidak valid. Gunakan rentang tanggal maksimal 366 hari dan pilihan yang tersedia.'),
            'FILTER_INVALID' => array(400, 'Filter tidak valid. Gunakan rentang tanggal maksimal 366 hari dan pilihan yang tersedia.'),
            'SCHEMA_MISSING' => array(503, 'Data riwayat sesi SIMRS belum tersedia. Hubungi IT.'),
            'SERVICE_UNAVAILABLE' => array(503, 'Data monitoring SIMRS belum dapat dimuat. Silakan coba kembali.')
        );
        $code = isset($errors[$exception->getMessage()]) ? $exception->getMessage() : 'SERVICE_UNAVAILABLE';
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
