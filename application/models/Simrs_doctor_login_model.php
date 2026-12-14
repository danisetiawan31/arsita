<?php defined('BASEPATH') or exit('No direct script access allowed');

class Simrs_doctor_login_conflict extends RuntimeException
{
    public $active_session;
    public function __construct($code, $active) { parent::__construct($code); $this->active_session = $active; }
}

class Simrs_doctor_login_model extends CI_Model
{
    private $qr;
    private $simrs;
    private $location_id;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->config('simrs_access');
        $this->load->library('Simrs_access_token');
        $this->load->model('Simrs_access_model', 'doctor_qr');
        $ci = &get_instance(); $this->qr = $ci->doctor_qr;
        $this->location_id = Simrs_doctor_login_token::positive_id($ci->config->item('simrs_access_location_id'));
        $this->db->db_debug = false;
    }

    public function ready()
    {
        return $this->db->table_exists('simrs_login_requests') && $this->db->table_exists('simrs_active_sessions');
    }

    public function authenticate($payload)
    {
        if (!is_array($payload) || !isset($payload['karyawan_id'])) throw new UnexpectedValueException('AUTH_INVALID');
        $id = Simrs_doctor_login_token::positive_id($payload['karyawan_id']);
        if ($id === null || (array_key_exists('exp', $payload) &&
            ((!is_int($payload['exp']) && (!is_string($payload['exp']) || !preg_match('/^[0-9]+$/D', $payload['exp'])))
            || (float) $payload['exp'] <= time()))) throw new UnexpectedValueException('AUTH_INVALID');
        $device = isset($payload['device_id']) ? $payload['device_id'] : null;
        if (!is_string($device) || $device === '' || strlen($device) > 100 || preg_match('/[\x00-\x1f\x7f]/', $device)) {
            throw new UnexpectedValueException('DEVICE_INVALID');
        }
        $registered = $this->qr->device($id);
        if (!$registered || !is_string($registered['device_id']) || !hash_equals($registered['device_id'], $device)) {
            throw new UnexpectedValueException('DEVICE_INVALID');
        }
        $doctor = $this->qr->doctor($id);
        if (!$doctor['eligible']) throw new UnexpectedValueException('NOT_ELIGIBLE');
        return array('karyawan_id' => $id, 'device_id' => $device, 'employee' => $doctor['employee']);
    }

    public function inspect(array $token, array $auth)
    {
        $request = $this->request($token['login_ref']);
        $this->waiting($request, $token);
        $this->bound_account($request, $auth);
        $this->nonce($token, false);
        $required = !Simrs_access_model::bypass($auth['employee']['ST_AKSES_SIMRS']);
        $this->location($required);
        return array('purpose' => 'simrs_doctor_login', 'login_ref' => $token['login_ref'],
            'location_required' => $required, 'expires_at' => $token['exp'],
            'desktop' => array('ip' => $request['desktop_ip'], 'user_agent' => $request['desktop_user_agent']));
    }

    public function claim(array $token, array $auth, array $gps, $ip)
    {
        if (!$this->db->trans_begin()) throw new RuntimeException('SERVICE_UNAVAILABLE');
        try {
            $request = $this->request($token['login_ref'], true);
            $this->waiting($request, $token);
            $nonce = $this->nonce($token, true);
            $auth = $this->current($auth);
            $this->bound_account($request, $auth);
            $evidence = $this->evidence($auth['employee'], $gps);
            $now = time(); $at = date('Y-m-d H:i:s', $now);
            $claim_until = min(strtotime($request['expires_at']), $now + 600);
            $values = array_merge($evidence, array('status' => 'claimed', 'karyawan_id' => $auth['karyawan_id'],
                'pegawai_id_simrs' => (int) $auth['employee']['PEGAWAI_ID_SIMRS'], 'device_id' => $auth['device_id'],
                'claim_expires_at' => date('Y-m-d H:i:s', $claim_until), 'phone_ip' => $ip,
                'st_akses_simrs' => Simrs_access_model::bypass($auth['employee']['ST_AKSES_SIMRS']) ? 1 : null));
            $saved = $this->db->where('id', $nonce['id'])->where('nonce', $token['nonce'])
                ->where('used_at IS NULL', null, false)->where('expired_at >', $at)
                ->update('q_nonces_simrs', array('used_at' => $at));
            if (!$saved) throw new RuntimeException('SERVICE_UNAVAILABLE');
            if ($this->db->affected_rows() !== 1) throw new UnexpectedValueException('QR_USED');
            $this->save($request['id'], $values);
            $this->commit();
            return array('purpose' => 'simrs_doctor_login', 'login_ref' => $token['login_ref'], 'state' => 'claimed', 'claim_expires_at' => $claim_until);
        } catch (Exception $error) { $this->db->trans_rollback(); throw $error; }
    }

    public function accounts($login_ref, array $auth)
    {
        $request = $this->owned($this->request($login_ref), $auth, true);
        $this->bound_account($request, $this->current($auth));
        $accounts = $this->account_rows((int) $request['pegawai_id_simrs']);
        if ($this->frozen($request)) {
            $accounts = array_values(array_filter($accounts, function ($row) use ($request) {
                return (int) $row['simrs_user_id'] === (int) $request['simrs_user_id'];
            }));
        }
        foreach ($accounts as &$account) unset($account['nama_dokter']);
        unset($account);
        return array('purpose' => 'simrs_doctor_login', 'state' => $request['status'], 'login_ref' => $login_ref,
            'location_required' => !Simrs_access_model::bypass($auth['employee']['ST_AKSES_SIMRS']),
            'account_locked' => $request['flow_mode'] === 'legacy',
            'accounts' => $accounts, 'active_session' => $this->active((int) $request['pegawai_id_simrs']));
    }

    public function authorize($login_ref, $user_id, $expected, $confirmed, array $gps, array $auth, $ip)
    {
        $user_id = Simrs_doctor_login_token::positive_id($user_id);
        if ($user_id === null || !is_bool($confirmed) || !self::session_id_valid($expected)) throw new InvalidArgumentException('INVALID_INPUT');
        $expected = $expected === null ? null : (string) $expected;
        if (!$this->db->trans_begin()) throw new RuntimeException('SERVICE_UNAVAILABLE');
        try {
            $request = $this->owned($this->request($login_ref, true), $auth, true);
            if (!in_array($request['status'], array('claimed', 'approved', 'needs_confirmation'), true)) throw new UnexpectedValueException('REQUEST_STATE');
            $auth = $this->current($auth);
            $this->bound_account($request, $auth);
            if (Simrs_access_model::bypass($auth['employee']['ST_AKSES_SIMRS']) !== Simrs_access_model::bypass($request['st_akses_simrs'])) {
                throw new UnexpectedValueException('SETTINGS_CHANGED');
            }
            $account = $this->account((int) $request['pegawai_id_simrs'], $user_id);
            if (!$account) throw new UnexpectedValueException('ACCOUNT_INVALID');
            $log = $this->row($this->db->get_where('simrs_access_logs', array('login_ref' => $login_ref), 1));
            if ($this->frozen($request, $log) && !$this->account_matches($request, $account)) throw new UnexpectedValueException('ACCOUNT_CHANGED');
            $active = $this->active((int) $request['pegawai_id_simrs'], true);
            self::confirm_session($active, $expected, $confirmed);
            $evidence = $this->evidence($auth['employee'], $gps);
            // External account reads and lock waits must not extend a claim deadline.
            $this->owned($request, $auth, true);
            $at = date('Y-m-d H:i:s');
            $values = array_merge($account, $evidence, array('status' => 'approved', 'expected_session_id' => $expected,
                'takeover_confirmed' => $confirmed ? 1 : 0, 'error_code' => null,
                'st_akses_simrs' => Simrs_access_model::bypass($auth['employee']['ST_AKSES_SIMRS']) ? 1 : null,
                'nama_dokter' => $account['nama_dokter'], 'phone_ip' => $ip,
                'approved_at' => !empty($request['approved_at']) ? $request['approved_at'] : $at));
            // A reconfirmation resumes the original attempt; it must not insert a
            // second audit row or consume another nonce.
            if (!$log && empty($request['simrs_login_id'])) {
                $data = array_merge($account, $evidence, array('login_ref' => $login_ref, 'nonce_id' => (int) $request['nonce_id'],
                    'karyawan_id' => $auth['karyawan_id'], 'pegawai_id_simrs' => (int) $request['pegawai_id_simrs'],
                    'st_akses_simrs' => $values['st_akses_simrs'],
                    'device_id' => $auth['device_id'], 'ip_address' => $ip, 'login_at' => $at));
                if (!$this->db->insert('simrs_access_logs', $data)) throw new RuntimeException('SERVICE_UNAVAILABLE');
            } elseif ($log && !$this->log_matches($log, $request, $account)) throw new UnexpectedValueException('ACCOUNT_CHANGED');
            $this->save($request['id'], $values);
            $this->commit();
            $public_account = $account; unset($public_account['nama_dokter']);
            return array('purpose' => 'simrs_doctor_login', 'state' => 'approved', 'login_ref' => $login_ref,
                'module' => array('id' => $account['modul_id'], 'name' => $account['nama_modul']), 'account' => $public_account);
        } catch (Exception $error) { $this->db->trans_rollback(); throw $error; }
    }

    public function status($login_ref, array $auth)
    {
        $request = $this->owned($this->request($login_ref), $auth, false);
        if (!in_array($request['status'], array('completed', 'cancelled', 'failed'), true)
            && (empty($request['expires_at']) || strtotime($request['expires_at']) <= time()
                || empty($request['claim_expires_at']) || strtotime($request['claim_expires_at']) <= time())) {
            throw new UnexpectedValueException('REQUEST_EXPIRED');
        }
        $data = array('purpose' => 'simrs_doctor_login', 'login_ref' => $login_ref,
            'state' => $request['status'], 'error_code' => $request['error_code']);
        if ($request['status'] === 'needs_confirmation') $data['active_session'] = $this->active((int) $request['pegawai_id_simrs']);
        return $data;
    }

    public function cancel($login_ref, array $auth)
    {
        if (!$this->db->trans_begin()) throw new RuntimeException('SERVICE_UNAVAILABLE');
        try {
            $request = $this->owned($this->request($login_ref, true), $auth, false);
            if (!in_array($request['status'], array('claimed', 'approved', 'needs_confirmation', 'cancelled'), true)) {
                throw new UnexpectedValueException('REQUEST_STATE');
            }
            if ($request['status'] !== 'cancelled') {
                if (!empty($request['nonce_id']) && !$this->db->where('id', $request['nonce_id'])
                    ->update('q_nonces_simrs', array('expired_at' => date('Y-m-d H:i:s')))) throw new RuntimeException('SERVICE_UNAVAILABLE');
                $this->save($request['id'], array('status' => 'cancelled', 'error_code' => 'CANCELLED_BY_PHONE'));
            }
            $this->commit();
            return array('purpose' => 'simrs_doctor_login', 'login_ref' => $login_ref, 'state' => 'cancelled');
        } catch (Exception $error) { $this->db->trans_rollback(); throw $error; }
    }

    public static function session_id_valid($id)
    {
        return $id === null || ((is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]{0,19}$/D', (string) $id)
            && (strlen((string) $id) < 20 || strcmp((string) $id, '18446744073709551615') <= 0));
    }

    public static function confirm_session($active, $expected, $confirmed)
    {
        $actual = $active ? (string) $active['id'] : null;
        if ($actual !== $expected) throw new Simrs_doctor_login_conflict($expected === null && $active ? 'SESSION_ACTIVE' : 'SESSION_CHANGED', $active);
        if ($active && $confirmed !== true) throw new Simrs_doctor_login_conflict('SESSION_ACTIVE', $active);
    }

    public function active($pegawai_id, $lock = false)
    {
        $query = $this->db->query("SELECT id, modul_id, nama_modul, unit_id, nama_unit, ruang_id, nama_ruang,
            client_ip, client_user_agent, logged_in_at, expires_at FROM simrs_active_sessions
            WHERE pegawai_id_simrs = ? AND active_slot = 1 AND status = 'active' AND expires_at > ? LIMIT 1" . ($lock ? ' FOR UPDATE' : ''),
            array($pegawai_id, date('Y-m-d H:i:s')));
        $row = $this->row($query);
        if ($row) $row['id'] = (string) $row['id'];
        return $row;
    }

    protected function account_rows($pegawai_id, $user_id = null)
    {
        if ($this->simrs === null) { $this->simrs = $this->load->database('simrs', true); $this->simrs->db_debug = false; }
        $sql = "SELECT u.USER_ID AS simrs_user_id, u.NAMA_USER AS nama_user,
            u.MODUL_ID AS modul_id, m.NAMA_MODUL AS nama_modul, u.UNIT_ID AS unit_id, n.NAMA_UNIT AS nama_unit,
            u.RUANG_ID AS ruang_id, r.NAMA_RUANG AS nama_ruang, p.NAMA_PEGAWAI AS nama_dokter
            FROM m_app_user u INNER JOIN m_pegawai p ON p.PEGAWAI_ID = u.PEGAWAI_ID
            INNER JOIN m_app_modul m ON m.MODUL_ID = u.MODUL_ID
            LEFT JOIN m_unit n ON n.UNIT_ID = u.UNIT_ID LEFT JOIN m_ruang r ON r.RUANG_ID = u.RUANG_ID
            WHERE u.PEGAWAI_ID = ? AND p.AKTIF = 1 AND p.TIPE_PEGAWAI_ID IN (1,2,3,18,19)";
        $binds = array($pegawai_id);
        if ($user_id !== null) { $sql .= ' AND u.USER_ID = ?'; $binds[] = $user_id; }
        $query = $this->simrs->query($sql . ' ORDER BY m.NAMA_MODUL, u.NAMA_USER LIMIT 200', $binds);
        if (!$query) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $rows = $query->result_array();
        foreach ($rows as &$row) {
            foreach (array('simrs_user_id', 'modul_id') as $id) {
                $row[$id] = Simrs_doctor_login_token::positive_id($row[$id]);
                if ($row[$id] === null) throw new UnexpectedValueException('ACCOUNT_INVALID');
            }
            foreach (array('unit_id', 'ruang_id') as $id) {
                if ($row[$id] === null || $row[$id] === '') $row[$id] = null;
                elseif ($row[$id] === 0 || $row[$id] === '0') $row[$id] = 0;
                else { $row[$id] = Simrs_doctor_login_token::positive_id($row[$id]); if ($row[$id] === null) throw new UnexpectedValueException('ACCOUNT_INVALID'); }
            }
        }
        unset($row);
        return $rows;
    }

    private function account($pegawai_id, $user_id)
    {
        $rows = $this->account_rows($pegawai_id, $user_id);
        return count($rows) === 1 ? $rows[0] : null;
    }

    private function account_matches(array $request, array $account)
    {
        foreach (array('simrs_user_id', 'modul_id', 'unit_id', 'ruang_id') as $key) {
            if (($request[$key] === null) !== ($account[$key] === null) || (string) $request[$key] !== (string) $account[$key]) return false;
        }
        return true;
    }

    // Password verification has already selected an account on the desktop.
    // The compact QR may claim that exact context only, never another doctor or module.
    private function bound_account(array $request, array $auth)
    {
        if ($request['flow_mode'] !== 'legacy') return;
        if ((string) $request['karyawan_id'] !== (string) $auth['karyawan_id']
            || (string) $request['pegawai_id_simrs'] !== (string) $auth['employee']['PEGAWAI_ID_SIMRS']) {
            throw new UnexpectedValueException('QR_OWNER_MISMATCH');
        }
        if (Simrs_access_model::bypass($request['st_akses_simrs']) !== Simrs_access_model::bypass($auth['employee']['ST_AKSES_SIMRS'])) {
            throw new UnexpectedValueException('SETTINGS_CHANGED');
        }
        $id = Simrs_doctor_login_token::positive_id($request['simrs_user_id']);
        $account = $id === null ? null : $this->account((int) $request['pegawai_id_simrs'], $id);
        if (!$account || !$this->account_matches($request, $account)
            || !is_string($request['nama_user']) || $request['nama_user'] !== $account['nama_user']) {
            throw new UnexpectedValueException('ACCOUNT_CHANGED');
        }
    }

    private function log_matches(array $log, array $request, array $account)
    {
        return $this->account_matches($log, $account) && (string) $log['karyawan_id'] === (string) $request['karyawan_id']
            && (string) $log['pegawai_id_simrs'] === (string) $request['pegawai_id_simrs']
            && (string) $log['nonce_id'] === (string) $request['nonce_id'];
    }

    private function frozen(array $request, $log = null)
    {
        return !empty($request['simrs_login_id']) || !empty($request['simrs_user_id']) || $log !== null;
    }

    private function current(array $auth)
    {
        $current = $this->authenticate(array('karyawan_id' => $auth['karyawan_id'], 'device_id' => $auth['device_id']));
        if ((string) $current['employee']['PEGAWAI_ID_SIMRS'] !== (string) $auth['employee']['PEGAWAI_ID_SIMRS']) {
            throw new UnexpectedValueException('NOT_ELIGIBLE');
        }
        return $current;
    }

    private function request($login_ref, $lock = false)
    {
        if (!Simrs_doctor_login_token::login_ref($login_ref)) throw new InvalidArgumentException('INVALID_INPUT');
        if (!$this->ready()) throw new RuntimeException('SCHEMA_MISSING');
        $row = $this->row($this->db->query('SELECT * FROM simrs_login_requests WHERE login_ref = ? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''), array($login_ref)));
        if (!$row || !in_array($row['flow_mode'], array('doctor', 'legacy'), true)) throw new UnexpectedValueException('REQUEST_UNKNOWN');
        return $row;
    }

    private function waiting(array $request, array $token)
    {
        if ($request['status'] !== 'waiting' || (string) $request['nonce_id'] !== (string) $token['nonce_id']) throw new UnexpectedValueException('QR_USED');
        if (empty($request['expires_at']) || strtotime($request['expires_at']) <= time()) throw new UnexpectedValueException('REQUEST_EXPIRED');
    }

    private function owned(array $request, array $auth, $must_live)
    {
        if ((string) $request['karyawan_id'] !== (string) $auth['karyawan_id']
            || (string) $request['pegawai_id_simrs'] !== (string) $auth['employee']['PEGAWAI_ID_SIMRS']) throw new UnexpectedValueException('QR_OWNER_MISMATCH');
        if (!is_string($request['device_id']) || !hash_equals($request['device_id'], $auth['device_id'])) {
            throw new UnexpectedValueException('QR_DEVICE_MISMATCH');
        }
        if ($must_live && (empty($request['expires_at']) || strtotime($request['expires_at']) <= time()
            || empty($request['claim_expires_at']) || strtotime($request['claim_expires_at']) <= time())) throw new UnexpectedValueException('REQUEST_EXPIRED');
        return $request;
    }

    private function nonce(array $token, $lock)
    {
        $row = $this->row($this->db->query('SELECT id, nonce, expired_at, used_at FROM q_nonces_simrs WHERE id = ? AND nonce = ? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''), array($token['nonce_id'], $token['nonce'])));
        if (!$row) throw new UnexpectedValueException('QR_UNKNOWN');
        if ($row['used_at'] !== null) throw new UnexpectedValueException('QR_USED');
        if (empty($row['expired_at']) || strtotime($row['expired_at']) <= time() || $token['exp'] <= time()) throw new UnexpectedValueException('QR_EXPIRED');
        return $row;
    }

    private function location($required)
    {
        if ($this->location_id === null) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $location = $this->qr->location($this->location_id);
        if ($required && (!$location || (string) $location['st_aktif_simrs'] !== '1'
            || !self::coordinate($location['lat'], 90) || !self::coordinate($location['lng'], 180)
            || !is_numeric($location['radius']) || !is_finite((float) $location['radius'])
            || (float) $location['radius'] < 0 || (float) $location['radius'] > 2147483647)) {
            throw new UnexpectedValueException('LOCATION_UNAVAILABLE');
        }
        return $location;
    }

    private function evidence(array $employee, array $gps)
    {
        $required = !Simrs_access_model::bypass($employee['ST_AKSES_SIMRS']);
        $location = $this->location($required);
        $lat = isset($gps['lat']) ? $gps['lat'] : null; $lng = isset($gps['lng']) ? $gps['lng'] : null;
        $accuracy = isset($gps['accuracy']) ? $gps['accuracy'] : null;
        if ($lat === null && $lng === null) { if ($required) throw new UnexpectedValueException('LOCATION_REQUIRED'); }
        elseif (!self::coordinate($lat, 90) || !self::coordinate($lng, 180)) throw new InvalidArgumentException('INVALID_INPUT');
        if ($accuracy !== null && (!self::numeric($accuracy) || (float) $accuracy < 0 || (float) $accuracy > 99999999.99)) throw new InvalidArgumentException('INVALID_INPUT');
        $distance = null;
        if ($lat !== null && $location && self::coordinate($location['lat'], 90) && self::coordinate($location['lng'], 180)) {
            $a = pow(sin(deg2rad((float) $location['lat'] - $lat) / 2), 2) + cos(deg2rad($lat)) * cos(deg2rad($location['lat'])) * pow(sin(deg2rad((float) $location['lng'] - $lng) / 2), 2);
            $a = max(0, min(1, $a)); $distance = 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
        }
        if ($required && ($distance === null || $distance > (float) $location['radius'])) throw new UnexpectedValueException('OUTSIDE_LOCATION');
        return array('location_id' => $location ? $this->location_id : null, 'nama_lokasi' => $location ? $location['name'] : null,
            'radius_m' => $location && is_numeric($location['radius']) ? (int) $location['radius'] : null,
            'scan_lat' => $lat === null ? null : round((float) $lat, 8), 'scan_lng' => $lng === null ? null : round((float) $lng, 8),
            'accuracy_m' => $accuracy === null ? null : round((float) $accuracy, 2), 'distance_m' => $distance === null ? null : round($distance, 2));
    }

    private static function numeric($value) { return (is_int($value) || is_float($value) || is_string($value)) && is_numeric($value) && is_finite((float) $value); }
    private static function coordinate($value, $bound) { return self::numeric($value) && abs((float) $value) <= $bound; }
    private function save($id, array $values) { if (!$this->db->where('id', $id)->update('simrs_login_requests', $values)) throw new RuntimeException('SERVICE_UNAVAILABLE'); }
    private function commit() { if (!$this->db->trans_status() || !$this->db->trans_commit()) throw new RuntimeException('SERVICE_UNAVAILABLE'); }
    private function row($query) { if (!$query) throw new RuntimeException('SERVICE_UNAVAILABLE'); return $query->row_array(); }
}
