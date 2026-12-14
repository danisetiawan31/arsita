<?php defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__FILE__) . '/../libraries/Simrs_manual_tolerance.php';

class Simrs_manual_access_conflict extends RuntimeException
{
    public $active_session;
    public function __construct($code, $active) { parent::__construct($code); $this->active_session = $active; }
}

class Simrs_manual_access_model extends CI_Model
{
    const TABLE = 'simrs_access_manual_requests';
    const ACCESS_SECONDS = 3600;
    private $db_siap;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->db_siap = $this->load->database('siap', true);
        $this->db->db_debug = false;
        $this->db_siap->db_debug = false;
    }

    public function ready()
    {
        try {
            if (!$this->db->table_exists(self::TABLE)) return false;
            $fields = $this->db->list_fields(self::TABLE);
            $required = array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'modul_id',
                'nama_user', 'nama_dokter', 'nama_modul', 'unit_id', 'ruang_id', 'nama_unit', 'nama_ruang',
                'st_akses_simrs', 'reason', 'status', 'requested_at', 'request_expires_at', 'source_ip',
                'decided_by_user_id', 'decided_by_name', 'decided_at', 'decision_note', 'access_expires_at', 'consumed_at');
            return is_array($fields) && !array_diff($required, $fields);
        } catch (Exception $exception) {
            return false;
        }
    }

    public function admin_user($id, $lock = false)
    {
        return $this->row($this->db->query("SELECT id, fullname, role, token, mfa_enabled,
            CASE WHEN mfa_secret IS NOT NULL AND mfa_secret <> '' THEN 1 ELSE 0 END AS mfa_configured
            FROM users WHERE id = ? LIMIT 1" . ($lock ? ' FOR UPDATE' : ''), array($id)));
    }

    public static function authorize(array $session, $user)
    {
        $admin_id = self::positive_id(isset($session['admin_id']) ? $session['admin_id'] : null);
        $user_id = self::positive_id(isset($session['user_id']) ? $session['user_id'] : null);
        $logged_in = isset($session['login']) && in_array($session['login'], array(true, 1, '1'), true);
        $admin_login = isset($session['admin_login']) && in_array($session['admin_login'], array(true, 1, '1'), true);
        if (!$logged_in || !$admin_login || $admin_id === null || $user_id !== $admin_id) {
            throw new UnexpectedValueException('AUTH_REQUIRED');
        }
        if (!isset($session['role']) || $session['role'] !== 'admin' || !$user || $user['role'] !== 'admin') {
            throw new UnexpectedValueException('FORBIDDEN');
        }
        $token = isset($session['session_token']) ? $session['session_token'] : null;
        if (!is_string($token) || strlen($token) < 32 || strlen($token) > 512
            || !isset($user['token']) || !is_string($user['token']) || !hash_equals($user['token'], $token)
            || (string) $user['id'] !== (string) $admin_id
            || (string) $user['mfa_enabled'] !== '1' || (string) $user['mfa_configured'] !== '1') {
            throw new UnexpectedValueException('AUTH_CHANGED');
        }
        return array('id' => $admin_id, 'name' => (string) $user['fullname']);
    }

    public static function authorize_approval(array $session, $user)
    {
        // Only this scope accepts a restricted approver; other SIMRS menus keep authorize().
        if (!isset($session['role']) || $session['role'] !== 'approver_simrs') {
            return self::authorize($session, $user);
        }
        $admin_id = self::positive_id(isset($session['admin_id']) ? $session['admin_id'] : null);
        $user_id = self::positive_id(isset($session['user_id']) ? $session['user_id'] : null);
        $logged_in = isset($session['login']) && in_array($session['login'], array(true, 1, '1'), true);
        $restricted_login = isset($session['admin_login']) && in_array($session['admin_login'], array(false, 0, '0'), true);
        if (!$logged_in || !$restricted_login || $admin_id === null || $user_id !== $admin_id) {
            throw new UnexpectedValueException('AUTH_REQUIRED');
        }
        if (!$user || !isset($user['role']) || $user['role'] !== 'approver_simrs') {
            throw new UnexpectedValueException('FORBIDDEN');
        }
        $token = isset($session['session_token']) ? $session['session_token'] : null;
        if (!is_string($token) || strlen($token) < 32 || strlen($token) > 512
            || !isset($user['token']) || !is_string($user['token']) || !hash_equals($user['token'], $token)
            || !isset($user['id']) || (string) $user['id'] !== (string) $admin_id
            || !isset($user['mfa_enabled'], $user['mfa_configured'])
            || (string) $user['mfa_enabled'] !== '1' || (string) $user['mfa_configured'] !== '1') {
            throw new UnexpectedValueException('AUTH_CHANGED');
        }
        return array('id' => $admin_id, 'name' => (string) $user['fullname']);
    }

    public static function positive_id($value)
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)
            || (float) $value > 2147483647) return null;
        return (int) $value;
    }

    public static function request_id($value)
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,19}$/D', (string) $value)) return null;
        $value = (string) $value;
        if (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0) return null;
        return $value;
    }

    public static function note($value)
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1 || strpos($value, "\0") !== false) {
            throw new InvalidArgumentException('NOTE_REQUIRED');
        }
        $value = trim($value);
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value, $unused);
        if ($value === '' || $length > 500) throw new InvalidArgumentException('NOTE_REQUIRED');
        return $value;
    }

    public function listing()
    {
        $at = date('Y-m-d H:i:s');
        $pending = $this->db->where('status', 'pending')->where('request_expires_at >', $at)
            ->order_by('requested_at', 'ASC')->order_by('id', 'ASC')->limit(100)->get(self::TABLE);
        $history = $this->db->group_start()->where('status !=', 'pending')->or_where('request_expires_at <=', $at)
            ->group_end()->order_by('requested_at', 'DESC')->order_by('id', 'DESC')->limit(50)->get(self::TABLE);
        if (!$pending || !$history) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $requests = $this->display_rows($pending->result_array());
        $history = $this->display_rows($history->result_array());
        $ids = array();
        foreach (array_merge($requests, $history) as $request) {
            $id = self::positive_id(isset($request['pegawai_id_simrs']) ? $request['pegawai_id_simrs'] : null);
            if ($id !== null) $ids[$id] = true;
        }
        $usage = Simrs_manual_tolerance::batch($this->db, array_keys($ids));
        foreach ($requests as &$request) $request['tolerance'] = isset($usage[$request['pegawai_id_simrs']]) ?
            $usage[$request['pegawai_id_simrs']] : Simrs_manual_tolerance::unavailable();
        unset($request);
        foreach ($history as &$request) $request['tolerance'] = isset($usage[$request['pegawai_id_simrs']]) ?
            $usage[$request['pegawai_id_simrs']] : Simrs_manual_tolerance::unavailable();
        unset($request);
        return array('requests' => $requests, 'history' => $history);
    }

    public function history($karyawan_id)
    {
        if (!$this->ready()) return array();
        $rows = $this->db->select('id, consumed_at AS login_at, nama_user, nama_modul, nama_unit, nama_ruang, st_akses_simrs')
            ->where('karyawan_id', $karyawan_id)->where('status', 'consumed')->where('consumed_at IS NOT NULL', null, false)
            ->order_by('consumed_at', 'DESC')->order_by('id', 'DESC')->limit(20)->get(self::TABLE);
        if (!$rows) return array();
        $items = $rows->result_array();
        foreach ($items as &$item) {
            $item['id'] = (string) $item['id'];
            $item['access_method'] = 'manual'; $item['location_required'] = false; $item['nama_lokasi'] = null;
            $item['st_akses_simrs'] = ($item['st_akses_simrs'] === 1 || $item['st_akses_simrs'] === '1') ? 1 : null;
        }
        unset($item);
        return $items;
    }

    public function decide($id, $decision, $note, $identity_confirmed, array $session, $expected_session_id = null, $takeover_confirmed = false)
    {
        // Legacy optional takeover arguments are intentionally ignored; only the doctor can consent on SIMRS.
        $id = self::request_id($id);
        if ($id === null || !in_array($decision, array('approve', 'reject'), true)) throw new InvalidArgumentException('INVALID_INPUT');
        $note = self::note($note);
        if ($decision === 'approve' && $identity_confirmed !== true) throw new InvalidArgumentException('IDENTITY_REQUIRED');
        if (!$this->ready()) throw new RuntimeException('SCHEMA_MISSING');
        if (!$this->db->trans_begin()) throw new RuntimeException('SERVICE_UNAVAILABLE');
        try {
            $admin_id = self::positive_id(isset($session['admin_id']) ? $session['admin_id'] : null);
            $admin = self::authorize_approval($session, $admin_id ? $this->admin_user($admin_id, true) : null);
            $request = $this->row($this->db->query('SELECT * FROM ' . self::TABLE . ' WHERE id = ? FOR UPDATE', array($id)));
            if (!$request) throw new UnexpectedValueException('REQUEST_UNKNOWN');
            if ($request['status'] !== 'pending') throw new UnexpectedValueException('REQUEST_NOT_PENDING');
            $expires = !empty($request['request_expires_at']) ? strtotime($request['request_expires_at']) : false;
            $now = time();
            if (!$expires || $expires <= $now) throw new UnexpectedValueException('REQUEST_EXPIRED');
            if ($decision === 'approve') {
                if (!is_string($request['reason']) || trim($request['reason']) === '') throw new UnexpectedValueException('REASON_REQUIRED');
                $this->validate_doctor($request);
                $qr = $this->row($this->db->query('SELECT id FROM simrs_access_logs WHERE login_ref = ? LIMIT 1', array($request['login_ref'])));
                if ($qr) throw new UnexpectedValueException('QR_ALREADY_APPROVED');
                $tolerance = Simrs_manual_tolerance::usage($this->db, $request['pegawai_id_simrs']);
                if (!$tolerance['available']) throw new RuntimeException('MANUAL_TOLERANCE_UNAVAILABLE');
            }
            // Snapshot the approving DB user and an absolute one-hour deadline.
            $at = date('Y-m-d H:i:s', $now);
            $values = array('status' => $decision === 'approve' ? 'approved' : 'rejected',
                'decided_by_user_id' => $admin['id'], 'decided_by_name' => $admin['name'],
                'decided_at' => $at, 'decision_note' => $note,
                'access_expires_at' => $decision === 'approve' ? date('Y-m-d H:i:s', $now + self::ACCESS_SECONDS) : null);
            // SDM grants access only. Device takeover consent belongs to the doctor on SIMRS.
            $this->update_browser_request($request, $decision, $at);
            $saved = $this->db->where('id', $id)->where('status', 'pending')->where('request_expires_at >', $at)
                ->update(self::TABLE, $values);
            if (!$saved) throw new RuntimeException('SERVICE_UNAVAILABLE');
            if ($this->db->affected_rows() !== 1) throw new UnexpectedValueException('REQUEST_NOT_PENDING');
            if (!$this->db->trans_status() || !$this->db->trans_commit()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            return array_merge($request, $values);
        } catch (Exception $exception) {
            $this->db->trans_rollback();
            throw $exception;
        }
    }

    protected function validate_doctor(array $request)
    {
        $query = $this->db_siap->select('karyawanid, PEGAWAI_ID_SIMRS, st_aktif, tipe_pegawai_id, ST_AKSES_SIMRS')
            ->get_where('karyawan', array('PEGAWAI_ID_SIMRS' => $request['pegawai_id_simrs']), 2);
        if (!$query) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $rows = $query->result_array();
        if (count($rows) !== 1 || (string) $rows[0]['karyawanid'] !== (string) $request['karyawan_id']
            || (string) $rows[0]['st_aktif'] !== '1' || (string) $rows[0]['tipe_pegawai_id'] !== '1'
            || self::policy_flag($rows[0]['ST_AKSES_SIMRS']) !== self::policy_flag($request['st_akses_simrs'])) {
            throw new UnexpectedValueException('DOCTOR_CHANGED');
        }
    }

    public function registry_ready()
    {
        if (!$this->db->table_exists('simrs_login_requests') || !$this->db->table_exists('simrs_active_sessions')) return false;
        $requests = $this->db->list_fields('simrs_login_requests');
        $sessions = $this->db->list_fields('simrs_active_sessions');
        return is_array($requests) && is_array($sessions)
            && !array_diff(array('browser_token_hash','flow_mode','expected_session_id','takeover_confirmed'), $requests)
            && !array_diff(array('active_slot','session_token_hash'), $sessions);
    }

    protected function active_session($pegawai_id, $lock = false)
    {
        $row = $this->row($this->db->query("SELECT id, modul_id, nama_modul, unit_id, nama_unit, ruang_id, nama_ruang,
            client_ip, client_user_agent, logged_in_at, expires_at FROM simrs_active_sessions
            WHERE pegawai_id_simrs = ? AND active_slot = 1 AND status = 'active' AND expires_at > ? LIMIT 1" . ($lock ? ' FOR UPDATE' : ''),
            array($pegawai_id, date('Y-m-d H:i:s'))));
        if ($row) $row['id'] = (string) $row['id'];
        return $row;
    }

    private function update_browser_request(array $manual, $decision, $at)
    {
        if (!$this->registry_ready()) return;
        $browser = $this->row($this->db->query('SELECT * FROM simrs_login_requests WHERE login_ref = ? LIMIT 1 FOR UPDATE', array($manual['login_ref'])));
        if (!$browser) return;
        if ($browser['flow_mode'] !== 'manual' || $browser['status'] !== 'waiting'
            || empty($browser['expires_at']) || strtotime($browser['expires_at']) <= time()) throw new UnexpectedValueException('REQUEST_RECREATE');
        foreach (array('karyawan_id','pegawai_id_simrs','simrs_user_id','modul_id','unit_id','ruang_id') as $key) {
            if (($browser[$key] === null) !== ($manual[$key] === null) || (string) $browser[$key] !== (string) $manual[$key]) {
                throw new UnexpectedValueException('REQUEST_RECREATE');
            }
        }
        $changes = array('status' => $decision === 'approve' ? 'approved' : 'cancelled',
            'expected_session_id' => null,
            'takeover_confirmed' => 0,
            'approved_at' => $decision === 'approve' ? $at : null);
        $saved = $this->db->where('id', $browser['id'])->where('status', 'waiting')->where('expires_at >', $at)
            ->update('simrs_login_requests', $changes);
        if (!$saved) throw new RuntimeException('SERVICE_UNAVAILABLE');
        if ($this->db->affected_rows() !== 1) throw new UnexpectedValueException('REQUEST_RECREATE');
    }

    private static function policy_flag($value)
    {
        if ($value === 1 || $value === '1') return 1;
        if ($value === null || $value === '' || $value === 0 || $value === '0') return null;
        throw new UnexpectedValueException('DOCTOR_CHANGED');
    }

    private function display_rows(array $rows)
    {
        foreach ($rows as &$row) {
            $row['id'] = (string) $row['id'];
            $row['request_expires_epoch'] = strtotime($row['request_expires_at']);
            $row['display_status'] = $row['status'] === 'pending' && $row['request_expires_epoch'] <= time() ? 'expired' : $row['status'];
            unset($row['login_ref']);
        }
        unset($row);
        return $rows;
    }

    private function row($query)
    {
        if (!$query) throw new RuntimeException('SERVICE_UNAVAILABLE');
        return $query->row_array();
    }
}
