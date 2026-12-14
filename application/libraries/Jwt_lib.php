<?php defined('BASEPATH') or exit('No direct script access allowed');

class Jwt_lib
{
    const DEFAULT_TTL_SECONDS = 604800; // 7 days (Decision D7)

    protected $key;

    public function __construct($key = null)
    {
        if ($key !== null) {
            $this->key = (string) $key;
            return;
        }
        $CI = &get_instance();
        $CI->config->load('qr_config');
        $secret = (string) $CI->config->item('jwt_secret');
        if ($secret === '') {
            $secret = (string) $CI->config->item('jwt_secret', 'qr_config');
        }
        if ($secret === '' || strpos($secret, 'CHANGE_ME_') === 0) {
            $this->key = '';
            return;
        }
        $this->key = $secret;
    }

    public function encode(array $payload, $ttlSeconds = self::DEFAULT_TTL_SECONDS)
    {
        if ($this->key === '') {
            throw new RuntimeException('JWT secret is not configured.');
        }

        $now = time();
        if (!isset($payload['iat'])) {
            $payload['iat'] = $now;
        }
        $ttl = (int) $ttlSeconds;
        if ($ttl <= 0) {
            $ttl = self::DEFAULT_TTL_SECONDS;
        }
        $payload['exp'] = $now + $ttl;

        $hdr = rtrim(strtr(base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])), '+/', '-_'), '=');
        $body = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $hdr . '.' . $body, $this->key);
        return $hdr . '.' . $body . '.' . $sig;
    }

    public function decode($token, $now = null)
    {
        if ($this->key === '' || !is_string($token) || $token === '') {
            return false;
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return false;
        }
        list($hdr, $body, $sig) = $parts;
        if ($hdr === '' || $body === '' || $sig === '') {
            return false;
        }

        $calc = hash_hmac('sha256', $hdr . '.' . $body, $this->key);
        if (!hash_equals($calc, $sig)) {
            return false;
        }

        $padded = str_pad(strtr($body, '-_', '+/'), strlen($body) + ((4 - strlen($body) % 4) % 4), '=');
        $json = base64_decode($padded, true);
        if ($json === false) {
            return false;
        }

        $data = json_decode($json, true);
        if (!is_array($data)) {
            return false;
        }

        if (!isset($data['exp']) || (!is_int($data['exp']) && (!is_string($data['exp']) || !ctype_digit($data['exp'])))) {
            return false;
        }

        $currentTime = $now === null ? time() : (int) $now;
        if ((int) $data['exp'] <= $currentTime) {
            return false;
        }

        return $data;
    }
}
