<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Shared Bearer JWT, bound device, active-status, and stored-token validator
 * for employee API endpoints.
 */
class Employee_auth
{
    /**
     * Extracts raw Bearer token from Authorization header.
     *
     * @param CI_Controller $ci
     * @return string|null
     */
    public function extract_bearer($ci)
    {
        $header = $ci->input->get_request_header('Authorization', false);
        if (!is_string($header) || strlen($header) > 8192 || !preg_match('/^Bearer\s+(\S+)$/iD', $header, $match)) {
            return null;
        }
        return $match[1];
    }

    /**
     * Authenticates an employee API request.
     * Returns decoded payload array (with integer karyawan_id) on success,
     * or array('error_code' => ..., 'http' => ..., 'message' => ...) on failure.
     *
     * @param CI_Controller $ci
     * @param object|null $dbSiap
     * @return array
     */
    public function authenticate($ci, $dbSiap = null)
    {
        $rawToken = $this->extract_bearer($ci);
        if ($rawToken === null) {
            return $this->fail(401, 'AUTH_INVALID', 'Sesi tidak valid. Silakan login kembali.');
        }

        try {
            $user = $ci->jwt_lib->decode($rawToken);
        } catch (Throwable $e) {
            $user = false;
        }

        $id = is_array($user) && isset($user['karyawan_id']) ? $user['karyawan_id'] : null;
        $validId = (is_int($id) || is_string($id))
            && preg_match('/^[1-9][0-9]*$/D', (string) $id)
            && filter_var($id, FILTER_VALIDATE_INT) !== false;

        $expInvalid = !is_array($user)
            || !array_key_exists('exp', $user)
            || $user['exp'] === null
            || (!is_int($user['exp']) && (!is_string($user['exp']) || !ctype_digit($user['exp'])))
            || (float) $user['exp'] <= time();

        if (!$validId || $expInvalid) {
            return $this->fail(401, 'AUTH_INVALID', 'Sesi tidak valid atau kedaluwarsa. Silakan login kembali.');
        }

        $karyawanId = (int) $id;
        $deviceId = isset($user['device_id']) ? $user['device_id'] : null;
        if (!is_string($deviceId) || $deviceId === '' || strlen($deviceId) > 100 || preg_match('/[\x00-\x1f\x7f]/', $deviceId)) {
            return $this->fail(401, 'DEVICE_INVALID', 'Perangkat tidak valid. Silakan login kembali.');
        }

        $deviceRes = $ci->db->select('device_id')->get_where('user_devices', ['karyawan_id' => $karyawanId], 1);
        $device = $deviceRes ? $deviceRes->row_array() : null;
        if (!$device || !is_string($device['device_id']) || !hash_equals($device['device_id'], $deviceId)) {
            return $this->fail(401, 'DEVICE_INVALID', 'Perangkat tidak valid. Silakan login kembali.');
        }

        $siap = $dbSiap ?: (isset($ci->db_siap) ? $ci->db_siap : null);
        if (!$siap) {
            $siap = $ci->load->database('siap', true);
        }

        $empRes = $siap->select('karyawanid, st_aktif, token')->get_where('karyawan', ['karyawanid' => $karyawanId], 1);
        $emp = $empRes ? $empRes->row_array() : null;
        if (!$emp || (string) ($emp['st_aktif'] ?? '') !== '1') {
            return $this->fail(403, 'NOT_ELIGIBLE', 'Akun pegawai tidak aktif. Harap hubungi Admin SDM.');
        }

        $storedToken = isset($emp['token']) ? (string) $emp['token'] : '';
        if ($storedToken === '' || !hash_equals($storedToken, $rawToken)) {
            return $this->fail(401, 'AUTH_REVOKED', 'Sesi telah berakhir. Silakan login kembali.');
        }

        $user['karyawan_id'] = $karyawanId;
        $user['_raw_token'] = $rawToken;
        return ['ok' => true, 'user' => $user];
    }

    /**
     * Verifies active status and stored token revocation for endpoints that
     * perform their own device/doctor lookup (e.g. SIMRS controllers).
     *
     * @param CI_Controller $ci
     * @param int $karyawanId
     * @param string $rawToken
     * @return bool
     */
    public function verify_active_and_token($ci, $karyawanId, $rawToken)
    {
        if (!is_string($rawToken) || $rawToken === '' || (int) $karyawanId <= 0) {
            return false;
        }
        $siap = isset($ci->db_siap) && $ci->db_siap ? $ci->db_siap : $ci->load->database('siap', true);
        $empRes = $siap->select('karyawanid, st_aktif, token')->get_where('karyawan', ['karyawanid' => (int) $karyawanId], 1);
        $emp = $empRes ? $empRes->row_array() : null;
        if (!$emp || (string) ($emp['st_aktif'] ?? '') !== '1') {
            return false;
        }
        $storedToken = isset($emp['token']) ? (string) $emp['token'] : '';
        return $storedToken !== '' && hash_equals($storedToken, $rawToken);
    }

    private function fail($http, $code, $message)
    {
        return [
            'ok'         => false,
            'http'       => $http,
            'error_code' => $code,
            'message'    => $message,
        ];
    }
}
