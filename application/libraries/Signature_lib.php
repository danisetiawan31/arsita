<?php defined('BASEPATH') or exit('No direct script access allowed');

class Signature_lib
{
    protected $secret;
    public function __construct($params = null)
    {
        if (is_array($params) && array_key_exists('secret', $params)) {
            if (!is_string($params['secret']) || $params['secret'] === '') {
                throw new RuntimeException('QR secret is not configured.');
            }
            $this->secret = $params['secret'];
            return;
        }
        $CI = &get_instance();
        $CI->config->load('qr_config');
        $this->secret = $CI->config->item('qr_secret');
    }

    public function sign(array $payload)
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $sig  = hash_hmac('sha256', $json, $this->secret);
        $b64  = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        return $b64 . '.' . $sig;
    }

    public function verify($token)
    {
        if (strpos($token, '.') === false) return false;
        list($b64, $sig) = explode('.', $token, 2);
        $json = base64_decode(str_pad(strtr($b64, '-_', '+/'), strlen($b64) % 4, '='));
        if ($json === false) return false;
        $calc = hash_hmac('sha256', $json, $this->secret);
        if (!hash_equals($calc, $sig)) return false;
        $payload = json_decode($json, true);
        return is_array($payload) ? $payload : false;
    }
}
