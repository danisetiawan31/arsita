<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Payroll extends CI_Controller {

    /**
     * Issues a short-lived signed download URL for the authenticated employee's salary slip.
     * The employee's PIN is asked again for every URL.
     */
    public function slip_ticket()
    {
        $this->output->set_content_type('application/json', 'utf-8')
            ->set_header('Cache-Control: no-store, private');

        if (strtoupper((string) $this->input->method()) !== 'POST') {
            return $this->ticket_error('Gunakan metode POST.', 405);
        }

        $this->load->library('Jwt_lib');
        $this->load->library('Employee_auth');
        $this->load->library('Slip_signature');
        $this->load->library('Auth_throttle');
        $this->load->database();
        $this->load->helper('url');
        $dbSiap = $this->load->database('siap', TRUE);

        $employee = $this->authenticate_employee($dbSiap);
        if (!$employee) {
            return;
        }

        $input = json_decode((string) $this->input->raw_input_stream, true);
        if (!is_array($input)) {
            $input = [];
        }
        $periode = isset($input['periode']) ? trim((string) $input['periode']) : trim((string) $this->input->post('periode', true));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            return $this->ticket_error('Format periode tidak valid (YYYY-MM).', 400);
        }

        if (!$this->confirm_pin($employee, isset($input['pin']) ? $input['pin'] : $this->input->post('pin'))) {
            return;
        }

        $nip = trim((string) ($employee['nip'] ?? ''));
        if ($nip === '') {
            return $this->ticket_error('NIP pegawai belum tersedia.', 400);
        }

        if ((int) ($employee['slip_verified'] ?? 0) !== 1) {
            return $this->ticket_error('Perubahan NIP atau status pegawai Anda memerlukan verifikasi admin sebelum mengunduh slip gaji.', 403);
        }

        $statusRaw = trim((string) ($employee['status_pegawai'] ?? ''));
        if ($statusRaw === '') {
            $statusRaw = trim((string) ($employee['jenispegawai'] ?? ''));
        }
        $slipType = Slip_signature::normalize_type($statusRaw);
        if ($slipType === null) {
            return $this->ticket_error('Slip gaji tidak tersedia untuk jenis pegawai ini.', 403);
        }

        $exp = time() + Slip_signature::DEFAULT_TTL_SECONDS;
        $sig = Slip_signature::sign($slipType, $nip, $periode, $exp);
        if ($sig === null) {
            log_message('error', 'SLIP_SECRET_KEY belum dikonfigurasi dengan benar.');
            return $this->ticket_error('Layanan slip gaji belum siap.', 503);
        }

        $endpointMap = [
            'pns' => 'client_web/api/download-slip-pns/index.php',
            'blu' => 'client_web/api/download-slip/index.php',
            'thl' => 'client_web/api/download-slip-thl/index.php',
        ];
        $url = base_url($endpointMap[$slipType]) . '?' . http_build_query([
            'nip'     => $nip,
            'periode' => $periode,
            'exp'     => $exp,
            'sig'     => $sig,
        ]);

        $ip = is_object($this->input) && method_exists($this->input, 'ip_address')
            ? (string) $this->input->ip_address()
            : '-';
        log_message('info', sprintf(
            'Slip ticket issued karyawan_id=%d type=%s periode=%s ip=%s',
            (int) $employee['karyawanid'],
            $slipType,
            $periode,
            $ip
        ));

        return $this->output->set_status_header(200)->set_output(json_encode([
            'status'  => true,
            'type'    => $slipType,
            'periode' => $periode,
            'exp'     => $exp,
            'url'     => $url,
        ]));
    }

    private function authenticate_employee($dbSiap)
    {
        $auth = $this->employee_auth->authenticate($this, $dbSiap);
        if (empty($auth['ok'])) {
            $this->ticket_error($auth['message'] ?? 'Sesi tidak valid. Silakan login kembali.', (int) ($auth['http'] ?? 401));
            return null;
        }

        if (!method_exists($dbSiap, 'field_exists') || !$dbSiap->field_exists('slip_verified', 'karyawan')) {
            $this->ticket_error('Skema verifikasi slip gaji belum tersedia. Hubungi IT.', 503);
            return null;
        }

        $empRow = $dbSiap
            ->select('karyawanid, nip, status_pegawai, jenispegawai, st_aktif, slip_verified, pin')
            ->get_where('karyawan', ['karyawanid' => (int) $auth['user']['karyawan_id']], 1);
        $employee = $empRow ? $empRow->row_array() : null;
        if (!$employee || (string) $employee['st_aktif'] !== '1') {
            $this->ticket_error('Akun pegawai tidak aktif.', 403);
            return null;
        }

        return $employee;
    }

    /**
     * Checks the PIN against the stored bcrypt hash, within the attempt limit.
     * A wrong PIN is 403, not 401: the employee web app logs out on 401.
     */
    private function confirm_pin(array $employee, $pin)
    {
        $pin = is_string($pin) || is_int($pin) ? (string) $pin : '';
        if ($pin === '' || strlen($pin) > 72) {
            $this->ticket_error('Masukkan PIN Anda untuk membuka slip gaji.', 400);
            return false;
        }

        $karyawanId = (int) $employee['karyawanid'];
        $attempt = $this->auth_throttle->begin_slip_attempt($this->db, $karyawanId);
        if (empty($attempt['available'])) {
            log_message('error', 'Slip PIN check unavailable: android_pin_attempts');
            $this->ticket_error('Layanan slip gaji belum siap.', 503);
            return false;
        }
        if (empty($attempt['allowed'])) {
            log_message('error', 'Slip PIN throttled for karyawan_id=' . $karyawanId);
            $this->ticket_error('Terlalu banyak percobaan PIN. Silakan coba lagi dalam 15 menit.', 429);
            return false;
        }

        $hash = (string) ($employee['pin'] ?? '');
        if ($hash === '' || !password_verify($pin, $hash)) {
            // The code lets the page keep the PIN form open; other refusals close it.
            $this->ticket_error('PIN salah. Jika lupa PIN, hubungi SDM.', 403, 'PIN_INVALID');
            return false;
        }

        $this->auth_throttle->release_slip_attempt($this->db, $attempt);
        return true;
    }

    private function ticket_error($message, $status = 400, $code = null)
    {
        $body = [
            'status'  => false,
            'message' => $message,
        ];
        if ($code !== null) {
            $body['code'] = $code;
        }
        return $this->output
            ->set_status_header($status)
            ->set_output(json_encode($body));
    }

    public function download_slip() {
        // 1. Cek Autentikasi User
        $id_user = $this->session->userdata('user_id');
        if (!$id_user) {
            return $this->output
                ->set_status_header(401)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Sesi login telah berakhir. Silakan login kembali.'
                ]));
        }

        // 2. Ambil & Sanitasi Input Periode
        $periode = $this->input->get('periode', TRUE); // XSS Filtering

        if (empty($periode) || !preg_match('/^\d{4}-\d{2}$/', $periode)) {
            return $this->output
                ->set_status_header(400)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Format periode tidak valid (gunakan format YYYY-MM).'
                ]));
        }

        // 3. Sanitasi Nama File (Mencegah Path Traversal Vulnerability)
        $clean_user = preg_replace('/[^a-zA-Z0-9_]/', '', $id_user);
        $clean_periode = preg_replace('/[^0-9-]/', '', $periode);
        $fileName = "{$clean_user}_{$clean_periode}.pdf";

        // Lokasi absolut file
        $filePath = FCPATH . "uploads/slip_gaji/" . $fileName;

        // 4. Pengecekan & Stream File
        if (file_exists($filePath) && is_file($filePath)) {
            // Bersihkan output buffer jika ada isi HTML/Space sebelum file
            if (ob_get_level()) {
                ob_end_clean();
            }

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="Slip_Gaji_' . $clean_periode . '.pdf"');
            header('Content-Length: ' . filesize($filePath));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');

            readfile($filePath);
            exit;
        } else {
            // Jika file PDF tidak ditemukan
            return $this->output
                ->set_status_header(404)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => "Slip gaji periode {$clean_periode} belum diterbitkan."
                ]));
        }
    }
}