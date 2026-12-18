<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Photo storage for the Rust API, which runs on another machine and cannot write to this machine's
 * uploads/foto_profile folder. The API sends the photo here over the LAN, and this controller stays the only
 * writer of that folder. The API keeps updating karyawan.user_photo itself (as it does today).
 *
 *   POST /index.php/api/photo_store/put     body = the JPEG bytes          -> {"status":true,"name":"<32 hex>.jpg"}
 *   GET  /index.php/api/photo_store/file?name=<name>                       -> the JPEG
 *   POST /index.php/api/photo_store/remove?name=<name>                     -> {"status":true,"removed":true|false}
 *
 * Every call carries X-Arsita-Timestamp (unix seconds, +-60 s) and X-Arsita-Signature, the hex HMAC-SHA256 of
 *   "<action>\n<timestamp>\n<subject>"   with subject = sha256 hex of the body (put) or the file name (file, remove)
 * keyed with photo_handoff_secret (qr_config.php). Without that secret the controller answers 404, so a server
 * that has not opted in exposes nothing. Also restrict the path to the API machine in the web server
 * (see the Apache snippet in the deployment notes), because the public tunnel reaches this controller too.
 *
 * Validation matches Attendance::upload_profile_photo: JPEG, at most 200 KB, at most 4096 x 4096 and 16 megapixels.
 */
class Photo_store extends CI_Controller
{
    const MAX_BYTES = 204800;
    const SKEW_SECONDS = 60;
    const NAME_PATTERN = '/^[a-f0-9]{32}\.jpg$/D';

    private $secret = '';

    public function __construct()
    {
        parent::__construct();
        date_default_timezone_set('Asia/Jakarta');
        $this->load->config('qr_config');
        $secret = (string) $this->config->item('photo_handoff_secret');
        $this->secret = (stripos($secret, 'CHANGE_ME') === 0) ? '' : $secret;
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        if ($this->secret === '') {
            $this->fail(404, 'Not found');
        }
    }

    public function put()
    {
        $this->require_method('POST');
        $body = $this->read_body();
        $this->require_signature('put', hash('sha256', $body));
        $this->check_jpeg($body);

        $directory = FCPATH . 'uploads/foto_profile/';
        if (!is_dir($directory) || !is_writable($directory)) {
            log_message('error', 'Folder uploads/foto_profile tidak tersedia atau tidak dapat ditulis.');
            $this->fail(500, 'Folder penyimpanan foto belum siap.');
        }
        $name = bin2hex(random_bytes(16)) . '.jpg';
        $handle = @fopen($directory . $name, 'xb');
        if ($handle === false) {
            $this->fail(500, 'Gagal menyimpan foto.');
        }
        $written = fwrite($handle, $body);
        fclose($handle);
        if ($written !== strlen($body)) {
            @unlink($directory . $name);
            $this->fail(500, 'Gagal menyimpan foto.');
        }
        @chmod($directory . $name, 0644);
        $this->json(['status' => true, 'name' => $name]);
    }

    public function file()
    {
        $this->require_method('GET');
        $name = $this->requested_name();
        $this->require_signature('file', $name);
        $path = FCPATH . 'uploads/foto_profile/' . $name;
        if (!is_file($path)) {
            $this->fail(404, 'Foto tidak ditemukan.');
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    public function remove()
    {
        $this->require_method('POST');
        $name = $this->requested_name();
        $this->require_signature('remove', $name);
        $path = FCPATH . 'uploads/foto_profile/' . $name;
        $removed = is_file($path) && @unlink($path);
        $this->json(['status' => true, 'removed' => $removed]);
    }

    private function require_method($method)
    {
        if ($this->input->server('REQUEST_METHOD') !== $method) {
            header('Allow: ' . $method);
            $this->fail(405, 'Method not allowed');
        }
    }

    private function read_body()
    {
        $length = (int) $this->input->server('CONTENT_LENGTH');
        if ($length > self::MAX_BYTES) {
            $this->fail(413, 'Ukuran foto maksimal 200 KB.');
        }
        $body = (string) file_get_contents('php://input', false, null, 0, self::MAX_BYTES + 1);
        if ($body === '') {
            $this->fail(400, 'Foto kosong.');
        }
        if (strlen($body) > self::MAX_BYTES) {
            $this->fail(413, 'Ukuran foto maksimal 200 KB.');
        }
        return $body;
    }

    private function requested_name()
    {
        $name = (string) $this->input->get('name');
        if (!preg_match(self::NAME_PATTERN, $name)) {
            $this->fail(400, 'Nama file tidak valid.');
        }
        return $name;
    }

    private function require_signature($action, $subject)
    {
        $timestamp = (string) $this->input->get_request_header('X-Arsita-Timestamp');
        $signature = (string) $this->input->get_request_header('X-Arsita-Signature');
        if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::SKEW_SECONDS) {
            $this->fail(401, 'Tanda tangan tidak valid.');
        }
        $expected = hash_hmac('sha256', $action . "\n" . $timestamp . "\n" . $subject, $this->secret);
        if (!hash_equals($expected, strtolower($signature))) {
            $this->fail(401, 'Tanda tangan tidak valid.');
        }
    }

    private function check_jpeg($bytes)
    {
        $image = @getimagesizefromstring($bytes);
        if (!$image
            || $image['mime'] !== 'image/jpeg'
            || $image[0] > 4096
            || $image[1] > 4096
            || $image[0] * $image[1] > 16777216) {
            $this->fail(422, 'Foto harus JPEG, maksimal 4096 x 4096 piksel dan 16 megapiksel.');
        }
        if (class_exists('finfo')) {
            $info = new finfo(FILEINFO_MIME_TYPE);
            if ($info->buffer($bytes) !== 'image/jpeg') {
                $this->fail(422, 'Format file foto tidak valid.');
            }
        }
    }

    private function json($data, $status = 200)
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;
    }

    private function fail($status, $message)
    {
        $this->json(['status' => false, 'message' => $message], $status);
    }
}
