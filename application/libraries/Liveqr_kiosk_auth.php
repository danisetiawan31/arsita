<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Signed HttpOnly cookie helper for provisioned LiveQR kiosk screens.
 */
class Liveqr_kiosk_auth
{
    const COOKIE_NAME = 'arsita_liveqr_kiosk';
    const DEFAULT_TTL_SECONDS = 2592000; // 30 days

    // 8 characters from 31 (no 0/O, 1/I/L): about 8.5e11 keys. Short enough to type on a
    // screen PC; safe because guesses are limited per address and stored hashes are keyed.
    const KEY_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    const KEY_LENGTH = 8;

    // Screen keys are off unless the server's qr_config turns them on.
    public static function keys_required($value)
    {
        return $value !== null && $value !== false;
    }

    /** A new random key, e.g. K7M9QX2A. */
    public static function generate_key()
    {
        $key = '';
        for ($i = 0; $i < self::KEY_LENGTH; $i++) {
            $key .= self::KEY_ALPHABET[random_int(0, strlen(self::KEY_ALPHABET) - 1)];
        }
        return $key;
    }

    /** K7M9QX2A -> K7M9-QX2A, for showing to a person. */
    public static function format_key($key)
    {
        return substr($key, 0, 4) . '-' . substr($key, 4);
    }

    /** What a person typed -> the key: upper case, without spaces or hyphens. Null if it cannot be a key. */
    public static function normalize_key($typed)
    {
        $key = preg_replace('/[\s-]+/', '', strtoupper((string) $typed));
        return preg_match('/^[' . self::KEY_ALPHABET . ']{' . self::KEY_LENGTH . '}$/', $key) === 1 ? $key : null;
    }

    /** Sends (or, with a past time, clears) the screen cookie. */
    public static function send_cookie($value, $expires)
    {
        $secure = function_exists('is_https') ? is_https() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie(self::COOKIE_NAME, $value, [
            'expires'  => (int) $expires,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * Derives a domain-separated HMAC key from qr_secret.
     *
     * @param string $qrSecret
     * @return string|null
     */
    public static function derive_signing_key($qrSecret)
    {
        $qrSecret = (string) $qrSecret;
        if ($qrSecret === '') {
            return null;
        }
        return hash_hmac('sha256', 'liveqr_kiosk_cookie_v1', $qrSecret, true);
    }

    /**
     * The value stored for a key. Keyed with a secret that is not in the database, so a
     * copy of the database alone does not let anyone work the short keys out.
     * Changing qr_secret therefore also makes every key unusable: create new ones.
     *
     * @param string $typedKey as typed or generated
     * @param string $qrSecret
     * @return string|null null when the key is malformed or there is no secret
     */
    public static function hash_kiosk_key($typedKey, $qrSecret)
    {
        $key = self::normalize_key($typedKey);
        if ($key === null || (string) $qrSecret === '') {
            return null;
        }
        return hash_hmac('sha256', $key, hash_hmac('sha256', 'liveqr_kiosk_key_v2', (string) $qrSecret, true));
    }

    /**
     * Builds a signed cookie value bound to kiosk ID and key prefix.
     *
     * @param int $kioskId
     * @param string $keyHash
     * @param string $qrSecret
     * @param int|null $exp
     * @return string|null
     */
    public static function issue_cookie_value($kioskId, $keyHash, $qrSecret, $exp = null)
    {
        $signingKey = self::derive_signing_key($qrSecret);
        $kioskId = (int) $kioskId;
        $keyHash = strtolower(trim((string) $keyHash));
        if ($signingKey === null || $kioskId <= 0 || strlen($keyHash) !== 64) {
            return null;
        }

        $expInt = $exp === null ? (time() + self::DEFAULT_TTL_SECONDS) : (int) $exp;
        $payload = json_encode([
            'kid' => $kioskId,
            'kh'  => substr($keyHash, 0, 16),
            'exp' => $expInt,
        ]);
        if ($payload === false) {
            return null;
        }

        $encoded = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $encoded, $signingKey);
        return $encoded . '.' . $sig;
    }

    /**
     * Verifies a kiosk cookie string and returns its parsed payload, or null.
     *
     * @param string $cookieValue
     * @param string $qrSecret
     * @param int|null $now
     * @return array|null
     */
    public static function verify_cookie_value($cookieValue, $qrSecret, $now = null)
    {
        $signingKey = self::derive_signing_key($qrSecret);
        if ($signingKey === null || !is_string($cookieValue) || $cookieValue === '') {
            return null;
        }

        $parts = explode('.', $cookieValue);
        if (count($parts) !== 2) {
            return null;
        }
        list($encoded, $sig) = $parts;
        if ($encoded === '' || $sig === '') {
            return null;
        }

        $expectedSig = hash_hmac('sha256', $encoded, $signingKey);
        if (!hash_equals($expectedSig, $sig)) {
            return null;
        }

        $padded = str_pad(strtr($encoded, '-_', '+/'), strlen($encoded) + ((4 - strlen($encoded) % 4) % 4), '=');
        $rawJson = base64_decode($padded, true);
        if ($rawJson === false) {
            return null;
        }

        $data = json_decode($rawJson, true);
        if (!is_array($data) || empty($data['kid']) || empty($data['kh']) || empty($data['exp'])) {
            return null;
        }

        $currentTime = $now === null ? time() : (int) $now;
        if ((int) $data['exp'] < $currentTime) {
            return null;
        }

        return [
            'kid' => (int) $data['kid'],
            'kh'  => (string) $data['kh'],
            'exp' => (int) $data['exp'],
        ];
    }
}
