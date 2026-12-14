<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Signed URL / ticket helper for salary slip downloads and previews.
 */
class Slip_signature
{
    const PLACEHOLDER_SECRET = 'CHANGE_ME_SLIP_KEY';
    const DEFAULT_TTL_SECONDS = 60;

    /**
     * Returns the configured slip signing key, or null when missing/placeholder.
     *
     * @return string|null
     */
    public static function get_secret()
    {
        $secret = defined('SLIP_SECRET_KEY') ? (string) SLIP_SECRET_KEY : '';
        if ($secret === '' || $secret === self::PLACEHOLDER_SECRET) {
            return null;
        }
        return $secret;
    }

    /**
     * Normalizes employee/slip type into one of: pns, blu, thl.
     *
     * @param string|null $type
     * @return string|null
     */
    public static function normalize_type($type)
    {
        $norm = strtolower(trim((string) $type));
        if ($norm === 'pns' || $norm === 'pppk') {
            return 'pns';
        }
        if ($norm === 'blu' || $norm === 'p3k') {
            return 'blu';
        }
        if ($norm === 'thl') {
            return 'thl';
        }
        return null;
    }

    /**
     * Signs a slip download payload: type|nip|periode|exp.
     *
     * @param string $type
     * @param string $nip
     * @param string $periode
     * @param int $exp
     * @param string|null $secret
     * @return string|null
     */
    public static function sign($type, $nip, $periode, $exp, $secret = null)
    {
        $normType = self::normalize_type($type);
        $nip = trim((string) $nip);
        $periode = trim((string) $periode);
        if ($normType === null || $nip === '' || $periode === '') {
            return null;
        }

        $key = $secret !== null ? (string) $secret : self::get_secret();
        if ($key === null || $key === '' || $key === self::PLACEHOLDER_SECRET) {
            return null;
        }

        $payload = $normType . '|' . $nip . '|' . $periode . '|' . (int) $exp;
        return hash_hmac('sha256', $payload, $key);
    }

    /**
     * Verifies slip signature and expiration in constant time.
     *
     * @param string $type
     * @param string $nip
     * @param string $periode
     * @param mixed $exp
     * @param string $sig
     * @param int|null $now
     * @param string|null $secret
     * @return bool
     */
    public static function verify($type, $nip, $periode, $exp, $sig, $now = null, $secret = null)
    {
        $normType = self::normalize_type($type);
        $nip = trim((string) $nip);
        $periode = trim((string) $periode);
        $sig = trim((string) $sig);

        if ($normType === null || $nip === '' || $periode === '' || $sig === '') {
            return false;
        }

        $expStr = trim((string) $exp);
        if ($expStr === '' || !ctype_digit($expStr)) {
            return false;
        }

        $expInt = (int) $expStr;
        $currentTime = $now === null ? time() : (int) $now;
        if ($currentTime > $expInt) {
            return false;
        }

        $expected = self::sign($normType, $nip, $periode, $expInt, $secret);
        if ($expected === null) {
            return false;
        }

        return hash_equals($expected, $sig);
    }
}
