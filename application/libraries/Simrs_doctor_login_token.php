<?php defined('BASEPATH') or exit('No direct script access allowed');

/** Anonymous desktop challenge; doctor identity is established only by phone authentication. */
class Simrs_doctor_login_token
{
    private $settings;

    public function __construct($settings = null)
    {
        if (is_array($settings)) { $this->settings = $settings; return; }
        $ci = &get_instance();
        $ci->load->config('simrs_access');
        $this->settings = array('secret' => $ci->config->item('simrs_access_secret'),
            'ttl' => $ci->config->item('simrs_access_ttl'),
            'clock_drift_seconds' => $ci->config->item('simrs_access_clock_drift_seconds'));
    }

    public function verify($token, $now = null)
    {
        $secret = isset($this->settings['secret']) ? $this->settings['secret'] : null;
        if (!is_string($secret) || strlen($secret) < 32) throw new RuntimeException('SERVICE_UNAVAILABLE');
        if (!is_string($token) || strlen($token) > 3000
            || !preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/D', $token, $match)) $this->invalid();
        $json = base64_decode(strtr($match[1], '-_', '+/') . str_repeat('=', (4 - strlen($match[1]) % 4) % 4), true);
        if ($json === false || !hash_equals(hash_hmac('sha256', $json, $secret), $match[2])) $this->invalid();
        $payload = json_decode($json, true);
        $fields = array('v', 'purpose', 'login_ref', 'nonce_id', 'nonce', 'iat', 'exp');
        if (!is_array($payload) || json_last_error() !== JSON_ERROR_NONE || count($payload) !== count($fields)) $this->invalid();
        foreach ($fields as $field) if (!array_key_exists($field, $payload)) $this->invalid();
        if ($payload['v'] !== 1 || $payload['purpose'] !== 'simrs_doctor_login'
            || !self::login_ref($payload['login_ref']) || !is_string($payload['nonce'])
            || !preg_match('/^[a-f0-9]{24}$/D', $payload['nonce'])) $this->invalid();
        $payload['nonce_id'] = self::positive_id($payload['nonce_id']);
        if ($payload['nonce_id'] === null || !is_int($payload['iat']) || !is_int($payload['exp'])) $this->invalid();
        $now = $now === null ? time() : $now;
        $ttl = isset($this->settings['ttl']) ? (int) $this->settings['ttl'] : 23;
        $drift = isset($this->settings['clock_drift_seconds']) ? (int) $this->settings['clock_drift_seconds'] : 15;
        if ($payload['iat'] < 1 || $payload['iat'] > $now + max(0, min(15, $drift))
            || $payload['exp'] <= $payload['iat'] || $payload['exp'] - $payload['iat'] > max(1, min(23, $ttl))) $this->invalid();
        if ($payload['exp'] <= $now) throw new UnexpectedValueException('QR_EXPIRED');
        return $payload;
    }

    public static function positive_id($value)
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)
            || (float) $value > 2147483647) return null;
        return (int) $value;
    }

    public static function login_ref($value)
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    private function invalid() { throw new InvalidArgumentException('QR_INVALID'); }
}
