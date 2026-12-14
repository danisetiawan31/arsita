<?php defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__FILE__) . '/../../libraries/Simrs_admin_session.php';

/** SDM attendance reports from recorded SIMRS sessions; no attendance writes. */
class Rekap_absensi_dokter extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        date_default_timezone_set('Asia/Jakarta');
        $this->load->model('Simrs_manual_access_model', 'manual_access');
        $this->load->model('Rekap_absensi_dokter_model', 'doctor_attendance');
        $this->output->set_header('Cache-Control: no-store, private')
            ->set_header('X-Content-Type-Options: nosniff');
    }

    public function index() { return $this->render_report('harian'); }
    public function harian() { return $this->render_report('harian'); }
    public function bulanan() { return $this->render_report('bulanan'); }

    public function data()
    {
        try {
            $this->require_get();
            $this->authorize();
            $mode = $this->input->get('mode', false);
            if ($mode === null) $mode = 'harian';
            $filters = self::filter_params($mode, $this->query_values());
            return $this->response(true, 'Rekap absensi dokter.', $this->doctor_attendance->listing($mode, $filters));
        } catch (Exception $exception) { return $this->error_response($exception); }
    }

    public function detail()
    {
        try {
            $this->require_get();
            $this->authorize();
            $id = Simrs_manual_access_model::positive_id($this->input->get('pegawai_id_simrs', false));
            $date = $this->input->get('date', false);
            if ($id === null || !is_string($date)) throw new InvalidArgumentException('INVALID_INPUT');
            $values = $this->query_values();
            $values['date'] = $date;
            unset($values['date_from'], $values['date_to']);
            $filters = self::filter_params('harian', $values);
            return $this->response(true, 'Rincian absensi dokter.', $this->doctor_attendance->detail((string) $id,
                $filters['date'], array('page' => $filters['page'], 'per_page' => $filters['per_page'])));
        } catch (Exception $exception) { return $this->error_response($exception); }
    }

    public function export_excel()
    {
        try {
            $this->require_get();
            $this->authorize();
            $mode = $this->input->get('mode', false);
            if ($mode === null) $mode = 'harian';
            // Export the whole applied filter, independently of the visible page.
            $values = $this->query_values();
            $values['page'] = 1;
            $values['per_page'] = 50;
            $filters = self::filter_params($mode, $values);
            $report = $this->export_report($mode, $filters);
            $binary = $this->excel_binary($mode, $report);
            $period = $filters[$mode === 'harian' ? 'date' : 'month'];
            if ($mode === 'harian' && $filters['date_from'] !== $filters['date_to']) {
                $period = $filters['date_from'] . '_sd_' . $filters['date_to'];
            }
            $filename = 'Absensi_Dokter_' . ucfirst($mode) . '_' . $period . '.xlsx';
            return $this->output->set_status_header(200)
                ->set_content_type('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                ->set_header('Content-Disposition: attachment; filename="' . $filename . '"')
                ->set_header('Content-Transfer-Encoding: binary')
                ->set_output($binary);
        } catch (Exception $exception) { return $this->error_response($exception); }
    }

    private function export_report($mode, array $filters)
    {
        $report = null;
        $rows = array();
        $seen = array();
        $total = null;
        for ($page = 1, $pages = 1; $page <= $pages; $page++) {
            $filters['page'] = $page;
            $part = $this->doctor_attendance->listing($mode, $filters);
            if (empty($part['ready']) || !isset($part['summary']['total_doctors'], $part['pagination']['page'],
                $part['pagination']['total'], $part['pagination']['per_page'], $part['rows']) || !is_array($part['rows'])) {
                throw new RuntimeException('SERVICE_UNAVAILABLE');
            }
            if ($report === null) {
                $total = (int) $part['summary']['total_doctors'];
                if ($total < 0 || $total > 10000) throw new RuntimeException('EXPORT_TOO_LARGE');
                $pages = max(1, (int) ceil($total / 50));
                $report = $part;
                // Reject an oversized workbook before collecting every report page.
                if (!isset($report['days'], $report['summary']['attendance_days']) || !is_array($report['days'])
                    || !preg_match('/^[0-9]+$/D', (string) $report['summary']['attendance_days'])) {
                    throw new RuntimeException('SERVICE_UNAVAILABLE');
                }
                $cells = $mode === 'harian' ? ((int) $report['summary']['attendance_days'] + $total + 8) * 9 :
                    ($total + 8) * (count($report['days']) + 7) + ((int) $report['summary']['attendance_days'] + 8) * 9;
                if ($cells > 150000) throw new RuntimeException('EXPORT_TOO_LARGE');
            }
            if ((int) $part['pagination']['page'] !== $page || (int) $part['pagination']['per_page'] !== 50 ||
                (int) $part['pagination']['total'] !== $total || $part['summary'] !== $report['summary'] ||
                count($part['rows']) !== min(50, max(0, $total - (($page - 1) * 50)))) {
                throw new RuntimeException('REPORT_CHANGED');
            }
            foreach ($part['rows'] as $row) {
                $id = isset($row['pegawai_id_simrs']) ? Simrs_manual_access_model::positive_id($row['pegawai_id_simrs']) : null;
                if ($id === null || isset($seen[$id])) throw new RuntimeException('REPORT_CHANGED');
                $seen[$id] = true;
                $rows[] = $row;
            }
        }
        if (count($rows) !== $total) throw new RuntimeException('REPORT_CHANGED');
        $report['rows'] = $rows;
        $report['filters']['page'] = 1;
        return $report;
    }

    /** Isolated binary generation keeps writer errors out of downloaded files. */
    protected function excel_binary($mode, array $report)
    {
        $buffer_level = ob_get_level();
        $display_errors = ini_get('display_errors');
        $workbook = null;
        ob_start();
        ini_set('display_errors', '0');
        try {
            $this->load->library('doctor_attendance_excel');
            $workbook = $this->doctor_attendance_excel->create($mode, $report);
            if (!class_exists('ZipArchive')) PHPExcel_Settings::setZipClass(PHPExcel_Settings::PCLZIP);
            $writer = PHPExcel_IOFactory::createWriter($workbook, 'Excel2007');
            $writer->setPreCalculateFormulas(false);
            ob_clean();
            $writer->save('php://output');
            $binary = ob_get_contents();
            if (!is_string($binary) || substr($binary, 0, 4) !== "PK\x03\x04") {
                throw new RuntimeException('EXPORT_UNAVAILABLE');
            }
            return $binary;
        } catch (Throwable $exception) {
            throw new RuntimeException('EXPORT_UNAVAILABLE');
        } finally {
            while (ob_get_level() > $buffer_level) ob_end_clean();
            ini_set('display_errors', $display_errors);
            if ($workbook !== null) $workbook->disconnectWorksheets();
        }
    }

    public static function filter_params($mode, array $values, $today = null)
    {
        if (!is_string($mode) || !in_array($mode, array('harian', 'bulanan'), true)) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        return Rekap_absensi_dokter_model::normalize_filters($mode, $values, $today);
    }

    private function render_report($mode)
    {
        try {
            $this->require_get();
            $admin = $this->authorize();
            $filters = self::filter_params($mode, $this->query_values());
            return $this->load->view('admin/rekap_absensi_dokter', array('mode' => $mode,
                'admin_name' => $admin['name'], 'initial' => $this->doctor_attendance->listing($mode, $filters)));
        } catch (Exception $exception) { return $this->error_response($exception, true); }
    }

    private function query_values()
    {
        $values = array();
        foreach (array('date', 'date_from', 'date_to', 'month', 'q', 'page', 'per_page') as $key) {
            $value = $this->input->get($key, false);
            if ($value !== null) $values[$key] = $value;
        }
        return $values;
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
            'FORBIDDEN' => array(403, 'Rekap absensi dokter hanya tersedia untuk admin.'),
            'AUTH_CHANGED' => array(401, 'Sesi atau pengaturan keamanan admin berubah. Silakan login kembali.'),
            'METHOD_NOT_ALLOWED' => array(405, 'Gunakan GET untuk melihat rekap absensi dokter.'),
            'INVALID_INPUT' => array(400, 'Pilihan tanggal, bulan, dokter atau halaman tidak valid.'),
            'FILTER_INVALID' => array(400, 'Pilihan tanggal, bulan, dokter atau halaman tidak valid.'),
            'NOT_FOUND' => array(404, 'Rincian dokter tidak ditemukan untuk tanggal tersebut.'),
            'REPORT_CHANGED' => array(409, 'Data absensi berubah saat disiapkan. Silakan klik Export Excel kembali.'),
            'EXPORT_TOO_LARGE' => array(413, 'Data terlalu banyak untuk satu file Excel. Persempit pencarian dokter lalu coba lagi.'),
            'EXPORT_UNAVAILABLE' => array(503, 'File Excel belum dapat dibuat. Silakan coba kembali atau hubungi IT.'),
            'SCHEMA_MISSING' => array(503, 'Catatan login dan logout SIMRS belum tersedia. Hubungi IT.'),
            'SERVICE_UNAVAILABLE' => array(503, 'Rekap absensi dokter belum dapat dimuat. Silakan coba kembali.')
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
