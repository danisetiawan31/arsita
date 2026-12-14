<?php defined('BASEPATH') or exit('No direct script access allowed');

/** Verifies the separate, owner-bound SIMRS login challenge. */
class Simrs_access_token
{
    private $settings;

    public function __construct($settings = null)
    {
        if (is_array($settings)) {
            $this->settings = $settings;
            return;
        }
        $ci = &get_instance();
        $ci->load->config('simrs_access');
        $this->settings = array();
        foreach (array('secret', 'ttl', 'max_pending_seconds', 'clock_drift_seconds', 'purpose', 'version') as $name) {
            $this->settings[$name] = $ci->config->item('simrs_access_' . $name);
        }
    }

    public function available()
    {
        return is_string($this->setting('secret', '')) && strlen($this->setting('secret', '')) >= 32;
    }

    public function verify($token, $now = null)
    {
        if (!$this->available()) {
            throw new RuntimeException('Integrasi SIMRS belum dikonfigurasi.');
        }
        if (!is_string($token) || strlen($token) > 12000
            || !preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/D', $token, $parts)) {
            $this->invalid();
        }
        $encoded = $parts[1];
        $padding = (4 - strlen($encoded) % 4) % 4;
        $json = base64_decode(strtr($encoded, '-_', '+/') . str_repeat('=', $padding), true);
        if ($json === false || !hash_equals(hash_hmac('sha256', $json, $this->setting('secret', '')), $parts[2])) {
            $this->invalid();
        }
        $payload = json_decode($json, true);
        if (!is_array($payload) || json_last_error() !== JSON_ERROR_NONE) {
            $this->invalid();
        }
        $required = array('v', 'purpose', 'login_ref', 'nonce', 'nonce_id', 'iat', 'exp', 'session_exp',
            'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'nama_user', 'nama_dokter',
            'modul_id', 'nama_modul', 'unit_id', 'nama_unit', 'ruang_id', 'nama_ruang', 'location_id');
        foreach ($required as $name) {
            if (!array_key_exists($name, $payload)) $this->invalid();
        }
        if ($payload['v'] !== (int) $this->setting('version', 1)
            || $payload['purpose'] !== $this->setting('purpose', 'simrs_access')
            || !is_string($payload['login_ref']) || !preg_match('/^[a-f0-9]{64}$/D', $payload['login_ref'])
            || !is_string($payload['nonce']) || !preg_match('/^[a-f0-9]{24}$/D', $payload['nonce'])) {
            $this->invalid();
        }
        foreach (array('nonce_id', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'modul_id') as $name) {
            $payload[$name] = self::positive_id($payload[$name]);
            if ($payload[$name] === null) $this->invalid();
        }
        foreach (array('unit_id', 'ruang_id', 'location_id') as $name) {
            if ($payload[$name] !== null) {
                $payload[$name] = $name !== 'location_id' && ($payload[$name] === 0 || $payload[$name] === '0')
                    ? 0 : self::positive_id($payload[$name]);
                if ($payload[$name] === null) $this->invalid();
            }
        }
        foreach (array('iat', 'exp', 'session_exp') as $name) {
            if (!is_int($payload[$name]) || $payload[$name] < 1) $this->invalid();
        }
        $now = $now === null ? time() : $now;
        $ttl = max(1, (int) $this->setting('ttl', 23));
        $pending = max($ttl, (int) $this->setting('max_pending_seconds', 600));
        $drift = max(0, (int) $this->setting('clock_drift_seconds', 5));
        if ($payload['iat'] > $now + $drift
            || $payload['exp'] <= $payload['iat'] || $payload['exp'] - $payload['iat'] > $ttl
            || $payload['session_exp'] < $payload['exp']
            || $payload['session_exp'] - $payload['iat'] > $pending) {
            $this->invalid();
        }
        if ($payload['exp'] <= $now || $payload['session_exp'] <= $now) {
            throw new InvalidArgumentException('QR_EXPIRED');
        }
        $limits = array('nama_user' => 150, 'nama_dokter' => 255, 'nama_modul' => 255, 'nama_unit' => 255, 'nama_ruang' => 255);
        foreach ($limits as $name => $limit) {
            if ($payload[$name] === null && in_array($name, array('nama_modul', 'nama_unit', 'nama_ruang'), true)) continue;
            if (!is_string($payload[$name]) || preg_match('//u', $payload[$name]) !== 1
                || preg_match('/[\x00-\x1f\x7f]/', $payload[$name])
                || self::text_length($payload[$name]) > $limit) {
                $this->invalid();
            }
        }
        return $payload;
    }

    public static function positive_id($value)
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)) return null;
        if (strlen((string) $value) > 10 || (float) $value > 2147483647) return null;
        return (int) $value;
    }

    private static function text_length($value)
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value, $unused);
    }

    private function setting($name, $default)
    {
        return isset($this->settings[$name]) ? $this->settings[$name] : $default;
    }

    private function invalid()
    {
        throw new InvalidArgumentException('QR_INVALID');
    }
}
