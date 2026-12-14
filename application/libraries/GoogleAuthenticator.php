<?php
class GoogleAuthenticator
{
    private $codeLength = 6;

    public function createSecret($length = 32)
    {
        $validChars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= $validChars[random_int(0, 31)];
        }
        return $secret;
    }

    public function getCode($secret, $timeSlice = null)
    {
        if ($timeSlice === null) {
            $timeSlice = floor(time() / 30);
        }

        $secretKey = $this->base32Decode($secret);
        $time = pack('N*', 0) . pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $time, $secretKey, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncatedHash = substr($hash, $offset, 4);
        $value = unpack('N', $truncatedHash)[1];
        $value &= 0x7FFFFFFF;

        return str_pad($value % pow(10, $this->codeLength), $this->codeLength, '0', STR_PAD_LEFT);
    }

    public function verifyCode($secret, $code, $discrepancy = 1)
    {
        $currentSlice = floor(time() / 30);

        for ($i = -$discrepancy; $i <= $discrepancy; $i++) {
            if (hash_equals($this->getCode($secret, $currentSlice + $i), $code)) {
                return true;
            }
        }

        return false;
    }

    private function base32Decode($secret)
    {
        $base32chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = strtoupper($secret);

        $binaryString = '';
        for ($i = 0; $i < strlen($secret); $i++) {
            $currentChar = strpos($base32chars, $secret[$i]);
            $binaryString .= str_pad(decbin($currentChar), 5, '0', STR_PAD_LEFT);
        }

        $chunks = str_split($binaryString, 8);
        $decoded = '';
        foreach ($chunks as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }

        return $decoded;
    }

    public function getQRCodeGoogleUrl($issuer, $account, $secret)
    {
        $otpauth = "otpauth://totp/{$issuer}:{$account}?secret={$secret}&issuer={$issuer}";
        return "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($otpauth);
    }
}
