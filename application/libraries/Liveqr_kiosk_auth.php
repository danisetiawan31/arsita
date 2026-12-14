<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Signed HttpOnly cookie helper for provisioned LiveQR kiosk screens.
 */
class Liveqr_kiosk_auth
{
    const COOKIE_NAME = 'arsita_liveqr_kiosk';
    const DEFAULT_TTL_SECONDS = 2592000; // 30 days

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
     * Hashes a raw kiosk key for database lookup.
     *
     * @param string $rawKey
     * @return string
     */
    public static function hash_kiosk_key($rawKey)
    {
        return hash('sha256', trim((string) $rawKey));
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
