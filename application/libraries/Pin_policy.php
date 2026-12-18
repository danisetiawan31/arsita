<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * One place for the PIN length rule, shared by api/Auth::reset_pin, admin/Master_Karyawan
 * and the public policy endpoint api/auth/pin_policy that the keypad pages read.
 */
class Pin_policy
{
    const DEFAULT_LENGTH = 6;
    const FLOOR_LENGTH   = 6;   // no PIN shorter than this, whatever the config says
    const CEILING_LENGTH = 20;  // the old reset_pin limit and the width of mpin in the local schema

    /** @var int */
    private $min = self::DEFAULT_LENGTH;
    /** @var int */
    private $max = self::DEFAULT_LENGTH;

    /**
     * CodeIgniter passes application/config/pin_policy.php (its $config array) to a library of the
     * same name, so the keys pin_min_length and pin_max_length arrive here when the library is
     * loaded with $this->load->library(). Tests may pass ['min' => int, 'max' => int].
     *
     * @param array|null $params null reads the config through get_instance()
     */
    public function __construct($params = null)
    {
        if (is_array($params)) {
            $min = array_key_exists('pin_min_length', $params) ? $params['pin_min_length']
                : (array_key_exists('min', $params) ? $params['min'] : null);
            $max = array_key_exists('pin_max_length', $params) ? $params['pin_max_length']
                : (array_key_exists('max', $params) ? $params['max'] : null);
        } else {
            $CI =& get_instance();
            // Third argument true: a missing file is not an error, the defaults apply.
            $CI->config->load('pin_policy', false, true);
            $min = $CI->config->item('pin_min_length');
            $max = $CI->config->item('pin_max_length');
        }
        $this->set($min, $max);
    }

    private function set($min, $max)
    {
        $min = $this->to_int($min);
        $max = $this->to_int($max);
        if ($min === null || $max === null
            || $min < self::FLOOR_LENGTH || $max < $min || $max > self::CEILING_LENGTH) {
            $min = self::DEFAULT_LENGTH;
            $max = self::DEFAULT_LENGTH;
        }
        $this->min = $min;
        $this->max = $max;
    }

    private function to_int($value)
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }
        return null;
    }

    public function min()
    {
        return $this->min;
    }

    public function max()
    {
        return $this->max;
    }

    /** @return array{pin_min_length:int,pin_max_length:int} */
    public function policy()
    {
        return ['pin_min_length' => $this->min, 'pin_max_length' => $this->max];
    }

    /** Short text for forms: "6 digit" or "6 sampai 8 digit". */
    public function describe()
    {
        return $this->min === $this->max
            ? $this->min . ' digit'
            : $this->min . ' sampai ' . $this->max . ' digit';
    }

    /**
     * @param mixed $pin
     * @return string|null an Indonesian error message, or null when the PIN is allowed
     */
    public function validate($pin)
    {
        if (!is_string($pin) || $pin === '') {
            return 'PIN baru wajib diisi';
        }
        if (!ctype_digit($pin)) {
            return 'PIN harus angka';
        }
        $len = strlen($pin);
        if ($len < $this->min || $len > $this->max) {
            return 'PIN harus ' . $this->describe();
        }
        return null;
    }
}
