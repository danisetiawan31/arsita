<?php defined('BASEPATH') or exit('No direct script access allowed');

class Karyawan_model extends CI_Model
{

    protected $db_siap;
    private $has_pin_hmac = null;

    public function __construct()
    {
        parent::__construct();
        $this->db_siap = $this->load->database('siap', TRUE);
        $cfg = $this->resolve_config();
        if ($cfg) {
            $cfg->load('qr_config');
        }
        date_default_timezone_set('Asia/Jakarta');
    }

    private function resolve_config()
    {
        if (property_exists($this, 'config') && $this->config) {
            return $this->config;
        }
        if (function_exists('get_instance')) {
            $ci = &get_instance();
            if ($ci && isset($ci->config)) {
                return $ci->config;
            }
        }
        return null;
    }

    public function pin_pepper()
    {
        $cfg = $this->resolve_config();
        if (!$cfg) {
            return '';
        }
        $cfg->load('qr_config');
        $pepper = (string) $cfg->item('pin_pepper');
        if ($pepper === '') {
            $pepper = (string) $cfg->item('pin_pepper', 'qr_config');
        }
        if ($pepper === '' || strpos($pepper, 'CHANGE_ME_') === 0) {
            return '';
        }
        return $pepper;
    }

    public function pin_hmac($pin)
    {
        $pepper = $this->pin_pepper();
        if ($pepper === '') {
            return null;
        }
        return hash_hmac('sha256', (string) $pin, $pepper);
    }

    public function has_pin_hmac_column()
    {
        if ($this->has_pin_hmac === null) {
            $this->has_pin_hmac = method_exists($this->db_siap, 'field_exists')
                ? $this->db_siap->field_exists('pin_hmac', 'karyawan')
                : false;
        }
        return $this->has_pin_hmac;
    }

    public function find_by_pin($pin)
    {
        $pin = (string) $pin;
        $hmac = $this->pin_hmac($pin);
        $useHmac = ($hmac !== null && $this->has_pin_hmac_column());

        if ($useHmac) {
            $candidate = $this->db_siap
                ->where('pin_hmac', $hmac)
                ->get('karyawan')
                ->row();

            if ($candidate && !empty($candidate->pin) && password_verify($pin, $candidate->pin)) {
                return $candidate;
            }
        }

        // Legacy fallback: upgrade matching pin_sha256 rows to peppered HMAC on login
        $sha_pin = hash('sha256', $pin);
        $candidate = $this->db_siap
            ->where('pin_sha256', $sha_pin)
            ->get('karyawan')
            ->row();

        if ($candidate && !empty($candidate->pin) && password_verify($pin, $candidate->pin)) {
            if ($useHmac) {
                $this->db_siap
                    ->where('karyawanid', $candidate->karyawanid)
                    ->update('karyawan', [
                        'pin_hmac'   => $hmac,
                        'pin_sha256' => null,
                    ]);
            }
            return $candidate;
        }

        return null;
    }

    public function get_tipe_pegawai_by_id($tipe_pegawai_id)
    {
        if (!$tipe_pegawai_id) return null;

        return $this->db_siap
            ->select('ket_tipe_pegawai')
            ->get_where('tipe_pegawai', ['tipe_pegawai_id' => (int) $tipe_pegawai_id])
            ->row();
    }

    public function save_token($id, $token)
    {
        return $this->db_siap
            ->where('karyawanid', $id)
            ->update('karyawan', ['token' => $token]);
    }

    /**
     * Ambil data karyawan berdasarkan ID
     */

    public function get_by_id($karyawan_id)
    {
        if (!$karyawan_id) return null;

        return $this->db_siap
            ->select('
                karyawanid,
                nip,
                nama,
                divisiid,
                jabatan,
                status_pegawai
            ')
            ->from('karyawan')
            ->where('karyawanid', $karyawan_id)
            ->limit(1)
            ->get()
            ->row();
    }
    public function get_jumlah_karyawan()
    {
        $query = $this->db_siap->query(" SELECT SUM(CASE WHEN status_pegawai = 'PNS' THEN 1 ELSE 0 END) AS PNS, 
        SUM(CASE WHEN status_pegawai = 'BLU' THEN 1 ELSE 0 END) AS BLU, 
        SUM(CASE WHEN status_pegawai = 'THL' THEN 1 ELSE 0 END) AS THL, 
        SUM(CASE WHEN status_pegawai IS NULL THEN 1 ELSE 0 END) AS ZRO, 
        SUM(CASE WHEN status_pegawai = 'OUTSOURCING' THEN 1 ELSE 0 END) AS OUTSOURCING 
        FROM karyawan WHERE st_aktif = 1 ");

        $row = $query->row_array();

        return [
            'PNS'         => (int) $row['PNS'],
            'BLU'         => (int) $row['BLU'],
            'THL'         => (int) $row['THL'],
            'OUTSOURCING' => (int) $row['OUTSOURCING'],
            'ZRO' => (int) $row['ZRO']
        ];
    }
    public function is_shift_malam_now($user_id)
    {
        $row = $this->db_siap
            ->select('d.shift3')
            ->from('karyawan k')
            ->join('divisi d', 'd.divisiid = k.divisiid', 'left')
            ->where('k.karyawanid', $user_id)
            ->limit(1)
            ->get()
            ->row();

        if (!$row || empty($row->shift3)) {
            return false; // divisi tanpa shift malam
        }

        [$start, $end] = explode('-', $row->shift3);
        $now = date('H:i');

        // shift lintas tanggal (malam)
        if ($end < $start) {
            return ($now >= $start || $now < $end);
        }

        return false;
    }

    public function pin_in_use($pin)
    {
        $pin = (string) $pin;
        $hmac = $this->pin_hmac($pin);
        if ($hmac !== null && $this->has_pin_hmac_column()) {
            $cnt = $this->db_siap->where('pin_hmac', $hmac)->count_all_results('karyawan');
            if ($cnt > 0) {
                return true;
            }
        }
        $sha = hash('sha256', $pin);
        if ($this->db_siap->where('pin_sha256', $sha)->count_all_results('karyawan') > 0) {
            return true;
        }
        return $this->db_siap->where('mpin', $pin)->count_all_results('karyawan') > 0;
    }

    public function get_pin_hash_by_id($userId)
    {
        return $this->db_siap
            ->select('karyawanid, pin, mpin')
            ->where('karyawanid', (int) $userId)
            ->limit(1)
            ->get('karyawan')
            ->row();
    }

    public function clear_token($userId)
    {
        return $this->db_siap
            ->where('karyawanid', (int) $userId)
            ->update('karyawan', ['token' => null]);
    }

    public function reset_pin($userId, $pin_sha256, $pin_bcrypt, $plainPin = null)
    {
        $update = [
            'pin'   => $pin_bcrypt,
            'token' => null,
        ];

        $hmac = $plainPin !== null ? $this->pin_hmac($plainPin) : null;
        if ($hmac !== null && $this->has_pin_hmac_column()) {
            $update['pin_hmac']   = $hmac;
            $update['pin_sha256'] = null;
        } else {
            $update['pin_sha256'] = $pin_sha256;
        }

        // Decision D8: keep plaintext mpin synchronized for shared systems
        if ($plainPin !== null) {
            $update['mpin'] = $plainPin;
        }

        $ok = $this->db_siap
            ->where('karyawanid', (int) $userId)
            ->update('karyawan', $update);

        if ($ok) {
            // The old PIN must stop working in the Android app too.
            $this->load->library('Android_sessions');
            $this->android_sessions->revoke($userId);
        }

        return $ok;
    }

    public function search_karyawan($keyword)
    {
        return $this->db_siap
            ->select('karyawanid AS id, nama AS text')
            ->where('st_aktif', 1)
            ->like('nama', $keyword)
            ->limit(20)
            ->get('karyawan')
            ->result();
    }
}
