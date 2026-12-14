<?php defined('BASEPATH') or exit('No direct script access allowed');

class Jwt_lib
{
    protected $key;
    public function __construct()
    {
        $CI = &get_instance();
        $CI->config->load('qr_config');
        $this->key = $CI->config->item('qr_secret');
    }

    public function encode(array $payload)
    {
        $hdr = rtrim(strtr(base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])), '+/', '-_'), '=');
        $body = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $hdr . '.' . $body, $this->key);
        return $hdr . '.' . $body . '.' . $sig;
    }

    public function decode($token)
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) return false;
        list($hdr, $body, $sig) = $parts;
        $calc = hash_hmac('sha256', $hdr . '.' . $body, $this->key);
        if (!hash_equals($calc, $sig)) return false;
        $json = base64_decode(str_pad(strtr($body, '-_', '+/'), strlen($body) % 4, '='));
        return json_decode($json, true);
    }
}
