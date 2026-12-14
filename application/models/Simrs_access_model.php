<?php defined('BASEPATH') or exit('No direct script access allowed');

/** SIMRS approvals are isolated from q_nonces and attendance. */
class Simrs_access_model extends CI_Model
{
    private $db_siap;

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->db_siap = $this->load->database('siap', true);
        // Errors are returned as JSON by this API, never as database error pages.
        $this->db->db_debug = false;
        $this->db_siap->db_debug = false;
    }

    public function device($karyawan_id)
    {
        return $this->row($this->db->get_where('user_devices', array('karyawan_id' => $karyawan_id), 1));
    }

    public function doctor($karyawan_id)
    {
        $employee = $this->row($this->db_siap
            ->select('karyawanid, nama, PEGAWAI_ID_SIMRS, ST_AKSES_SIMRS, tipe_pegawai_id, st_aktif, user_photo, jeniskelamin')
            ->get_where('karyawan', array('karyawanid' => $karyawan_id), 1));
        if (!$employee) return array('eligible' => false, 'message' => 'Data pegawai tidak ditemukan.', 'employee' => null);
        $reason = null;
        $mapped_id = Simrs_access_token::positive_id($employee['PEGAWAI_ID_SIMRS']);
        if ((int) $employee['st_aktif'] !== 1) $reason = 'Akun pegawai tidak aktif.';
        elseif ((int) $employee['tipe_pegawai_id'] !== 1) $reason = 'Scan akses SIMRS tersedia untuk akun dokter.';
        elseif ($mapped_id === null) $reason = 'Akun SIMRS Anda belum terverifikasi. Harap hubungi Admin SDM untuk verifikasi akun SIMRS.';
        else {
            // Match the SIMRS issuer: do not silently choose between duplicate mappings,
            // including a duplicate that happens to be inactive.
            $matches = $this->db_siap->select('karyawanid')
                ->get_where('karyawan', array('PEGAWAI_ID_SIMRS' => $mapped_id), 2);
            if (!$matches) throw new RuntimeException('SERVICE_UNAVAILABLE');
            if ($matches->num_rows() !== 1) $reason = 'Mapping pegawai SIMRS tidak unik. Hubungi admin.';
        }
        return array('eligible' => $reason === null, 'message' => $reason ?: 'Akun dokter terhubung ke SIMRS.', 'employee' => $employee);
    }

    public function location($id)
    {
        if ($id === null) return null;
        return $this->row($this->db->select('id, name, lat, lng, radius, st_aktif_simrs')
            ->get_where('attendance_locations', array('id' => $id), 1));
    }

    public function nonce(array $payload)
    {
        return $this->row($this->db->get_where('q_nonces_simrs', array(
            'id' => $payload['nonce_id'], 'nonce' => $payload['nonce']
        ), 1));
    }

    public function approval($login_ref)
    {
        return $this->row($this->db->get_where('simrs_access_logs', array('login_ref' => $login_ref), 1));
    }

    public function history($karyawan_id)
    {
        // Optional page arguments keep the original twenty-item model contract
        // available to existing callers. The phone history requests pagination.
        $arguments = func_get_args();
        if (isset($arguments[1]) && is_array($arguments[1])) {
            $paging = $arguments[1];
            $page = isset($paging['page']) ? max(1, (int) $paging['page']) : 1;
            $page_size = isset($paging['page_size']) ? min(50, max(1, (int) $paging['page_size'])) : 20;
            $period = self::history_period(isset($paging['month']) ? $paging['month'] : null,
                isset($paging['date']) ? $paging['date'] : null);
            $has_manual = $this->db->table_exists('simrs_access_manual_requests');
            $has_registry = $this->db->table_exists('simrs_active_sessions');
            $sources = array();
            $empty_session = 'NULL AS session_status, NULL AS client_ip, NULL AS client_user_agent,
                NULL AS last_seen_at, NULL AS session_expires_at, NULL AS logout_at, NULL AS logout_reason';
            $without_registry = function ($alias) use ($has_registry) {
                return $has_registry ? ' AND NOT EXISTS (SELECT 1 FROM simrs_active_sessions existing_session
                    WHERE existing_session.login_ref = ' . $alias . '.login_ref
                    AND existing_session.karyawan_id = ' . $alias . '.karyawan_id)' : '';
            };
            $sources[] = array('select' => "q.id, q.login_at, q.nama_user, q.nama_modul, q.nama_unit, q.nama_ruang,
                q.nama_lokasi, q.st_akses_simrs, NULL AS decided_by_name, 'qr' AS access_method,
                'qr' AS history_source, " . $empty_session,
                'from' => ' FROM simrs_access_logs q',
                'time' => 'q.login_at',
                'where' => ' WHERE q.karyawan_id = ?' . $without_registry('q'));
            if ($has_manual) {
                $sources[] = array('select' => "m.id, m.consumed_at AS login_at, m.nama_user, m.nama_modul, m.nama_unit, m.nama_ruang,
                    NULL AS nama_lokasi, m.st_akses_simrs, m.decided_by_name, 'manual' AS access_method,
                    'manual' AS history_source, " . $empty_session,
                    'from' => ' FROM simrs_access_manual_requests m',
                    'time' => 'm.consumed_at',
                    'where' => " WHERE m.karyawan_id = ? AND m.status = 'consumed' AND m.consumed_at IS NOT NULL" . $without_registry('m'));
            }
            if ($has_registry) {
                $manual_name = $has_manual ? 'm.nama_user' : 'NULL';
                $manual_flag = $has_manual ? 'm.st_akses_simrs' : 'NULL';
                $manual_admin = $has_manual ? 'm.decided_by_name' : 'NULL';
                $sources[] = array('select' => "r.id, r.logged_in_at AS login_at,
                    COALESCE(q.nama_user, " . $manual_name . ", CONCAT('Akun ', r.simrs_user_id)) AS nama_user,
                    r.nama_modul, r.nama_unit, r.nama_ruang, q.nama_lokasi,
                    CASE WHEN r.login_method = 'password' THEN 1 WHEN r.login_method = 'manual' THEN " . $manual_flag . " ELSE q.st_akses_simrs END AS st_akses_simrs,
                    " . $manual_admin . " AS decided_by_name,
                    CASE WHEN r.login_method = 'password' THEN 'password' WHEN r.login_method = 'manual' THEN 'manual' ELSE 'qr' END AS access_method,
                    'registry' AS history_source, r.status AS session_status, r.client_ip, r.client_user_agent,
                    r.last_seen_at, r.expires_at AS session_expires_at, r.logout_at, r.logout_reason",
                    'from' => ' FROM simrs_active_sessions r
                        LEFT JOIN simrs_access_logs q ON q.login_ref = r.login_ref AND q.karyawan_id = r.karyawan_id' .
                        ($has_manual ? ' LEFT JOIN simrs_access_manual_requests m ON m.login_ref = r.login_ref AND m.karyawan_id = r.karyawan_id' : ''),
                    'where' => ' WHERE r.karyawan_id = ?', 'time' => 'r.logged_in_at');
            }
            $total = 0;
            $union = array(); $bindings = array();
            foreach ($sources as $source) {
                if ($period === null) {
                    $count = $this->row($this->db->query('SELECT COUNT(*) AS total' . $source['from'] . $source['where'], array($karyawan_id)));
                    if (!$count || !isset($count['total'])) throw new RuntimeException('SERVICE_UNAVAILABLE');
                    $total += (int) $count['total'];
                } else {
                    // The registry de-duplication above checks the complete
                    // identity, even if its replacement login is another month.
                    $source['where'] .= ' AND ' . $source['time'] . ' >= ? AND ' . $source['time'] . ' < ?';
                }
                $union[] = 'SELECT ' . $source['select'] . $source['from'] . $source['where'];
                $bindings[] = $karyawan_id;
                if ($period !== null) { $bindings[] = $period['month_start']; $bindings[] = $period['month_end']; }
            }
            $combined = '(' . implode(' UNION ALL ', $union) . ') own_history';
            $calendar = null; $filter = ''; $page_bindings = $bindings;
            if ($period !== null) {
                $calendar_query = $this->db->query('SELECT DATE(login_at) AS date, COUNT(*) AS count FROM ' . $combined . '
                    GROUP BY DATE(login_at) ORDER BY date ASC', $bindings);
                if (!$calendar_query) throw new RuntimeException('SERVICE_UNAVAILABLE');
                $days = $calendar_query->result_array();
                if (!is_array($days)) throw new RuntimeException('SERVICE_UNAVAILABLE');
                $calendar = array('month' => $period['month'], 'total_access' => 0, 'days' => array());
                foreach ($days as $day) {
                    $count = (int) $day['count'];
                    $calendar['days'][] = array('date' => (string) $day['date'], 'count' => $count);
                    $calendar['total_access'] += $count;
                    if ($period['date'] === null || $day['date'] === $period['date']) $total += $count;
                }
                if ($period['date'] !== null) {
                    $filter = ' WHERE login_at >= ? AND login_at < ?';
                    $page_bindings[] = $period['start']; $page_bindings[] = $period['end'];
                }
            }
            $page = min($page, max(1, (int) ceil($total / $page_size)));
            $offset = ($page - 1) * $page_size;
            $query = $this->db->query('SELECT * FROM ' . $combined . $filter . '
                ORDER BY login_at DESC, CAST(id AS UNSIGNED) DESC, history_source ASC
                LIMIT ' . $page_size . ' OFFSET ' . $offset, $page_bindings);
            if (!$query) throw new RuntimeException('SERVICE_UNAVAILABLE');
            $items = $query->result_array();
            foreach ($items as &$item) {
                $item['id'] = (string) $item['id'];
                $item['history_key'] = $item['history_source'] . ':' . $item['id'];
                $manual = $item['access_method'] === 'manual';
                if (!$manual) $item['st_akses_simrs'] = self::bypass($item['st_akses_simrs']) ? 1 : null;
                $item['location_required'] = $manual ? false : $item['st_akses_simrs'] !== 1;
                if ($manual) $item['nama_lokasi'] = null;
            }
            unset($item);
            $result = array('items' => $items, 'page' => $page, 'page_size' => $page_size, 'total' => $total,
                'has_more' => $offset + count($items) < $total);
            if ($calendar !== null) { $result['calendar'] = $calendar; $result['selected_date'] = $period['date']; }
            return $result;
        }
        $query = $this->db->select('id, login_at, nama_user, nama_modul, nama_unit, nama_ruang, nama_lokasi, st_akses_simrs')
            ->where('karyawan_id', $karyawan_id)->order_by('login_at', 'DESC')->order_by('id', 'DESC')
            ->limit(20)->get('simrs_access_logs');
        if (!$query) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $items = $query->result_array();
        foreach ($items as &$item) {
            $item['id'] = (int) $item['id'];
            $item['st_akses_simrs'] = self::bypass($item['st_akses_simrs']) ? 1 : null;
            $item['location_required'] = $item['st_akses_simrs'] !== 1;
            $item['access_method'] = 'qr';
        }
        unset($item);
        // This optional table is installed separately. Its absence must never
        // interrupt existing QR history or add a dependency to QR approval.
        if ($this->db->table_exists('simrs_access_manual_requests')) {
            $manual_query = $this->db
                ->select('id, consumed_at AS login_at, nama_user, nama_modul, nama_unit, nama_ruang, st_akses_simrs, decided_by_name')
                ->where('karyawan_id', $karyawan_id)->where('status', 'consumed')
                ->where('consumed_at IS NOT NULL', null, false)
                ->order_by('consumed_at', 'DESC')->order_by('id', 'DESC')
                ->limit(20)->get('simrs_access_manual_requests');
            if ($manual_query) {
                foreach ($manual_query->result_array() as $manual) {
                    $manual['id'] = (string) $manual['id'];
                    $manual['nama_lokasi'] = null;
                    $manual['access_method'] = 'manual';
                    // An admin-approved exception is not evidence of GPS validation
                    // and does not change the doctor's original location setting.
                    $manual['location_required'] = false;
                    $items[] = $manual;
                }
            }
        }
        usort($items, function ($left, $right) {
            $by_time = strcmp((string) $right['login_at'], (string) $left['login_at']);
            if ($by_time !== 0) return $by_time;
            $by_id = strnatcmp((string) $right['id'], (string) $left['id']);
            return $by_id !== 0 ? $by_id : strcmp($left['access_method'], $right['access_method']);
        });
        return array_slice($items, 0, 20);
    }

    /** SQL DATETIME values already use the application's Jakarta wall clock. */
    public static function history_period($month = null, $date = null)
    {
        if ($month === null && $date === null) return null;
        if (!is_string($month) || !preg_match('/^(20[0-9]{2}|2100)-(0[1-9]|1[0-2])$/D', $month)) throw new InvalidArgumentException('INVALID_INPUT');
        if ($date !== null && (!is_string($date) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)
            || substr($date, 0, 7) !== $month || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        $zone = new DateTimeZone('Asia/Jakarta');
        $month_start = new DateTime($month . '-01 00:00:00', $zone); $month_end = clone $month_start; $month_end->modify('+1 month');
        $start = $date === null ? clone $month_start : new DateTime($date . ' 00:00:00', $zone);
        $end = clone $start; $end->modify($date === null ? '+1 month' : '+1 day');
        return array('month' => $month, 'date' => $date, 'month_start' => $month_start->format('Y-m-d H:i:s'),
            'month_end' => $month_end->format('Y-m-d H:i:s'), 'start' => $start->format('Y-m-d H:i:s'), 'end' => $end->format('Y-m-d H:i:s'));
    }

    public static function bypass($value)
    {
        return $value === 1 || $value === '1';
    }

    public static function same_context(array $log, array $payload)
    {
        foreach (array('login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'nama_user', 'nama_dokter',
            'modul_id', 'nama_modul', 'unit_id', 'nama_unit', 'ruang_id', 'nama_ruang', 'location_id') as $field) {
            if (!array_key_exists($field, $log) || !array_key_exists($field, $payload)) return false;
            if ($log[$field] === null || $payload[$field] === null) {
                if ($log[$field] !== $payload[$field]) return false;
            } elseif ((string) $log[$field] !== (string) $payload[$field]) return false;
        }
        return true;
    }

    /** Consume and log together; an existing matching login_ref never consumes another nonce. */
    public function approve(array $payload, array $employee, array $evidence, $device_id, $ip_address)
    {
        if (!$this->db->trans_begin()) throw new RuntimeException('SERVICE_UNAVAILABLE');
        try {
            $nonce = $this->row($this->db->query(
                'SELECT id, nonce, expired_at, used_at FROM q_nonces_simrs WHERE id = ? AND nonce = ? FOR UPDATE',
                array($payload['nonce_id'], $payload['nonce'])
            ));
            if (!$nonce) throw new UnexpectedValueException('QR_UNKNOWN');
            $log = $this->approval($payload['login_ref']);
            if ($log) {
                if (!self::same_context($log, $payload)) throw new UnexpectedValueException('LOGIN_CONTEXT_MISMATCH');
                $this->db->trans_rollback();
                return array('log' => $log, 'idempotent' => true);
            }
            if ($nonce['used_at'] !== null) throw new UnexpectedValueException('QR_USED');
            $expires_at = !empty($nonce['expired_at']) ? strtotime($nonce['expired_at']) : false;
            if (!$expires_at || $expires_at <= time() || $payload['exp'] <= time() || $payload['session_exp'] <= time()) {
                throw new UnexpectedValueException('QR_EXPIRED');
            }
            // Read the current mapping and exemption immediately before saving.
            $current = $this->doctor($payload['karyawan_id']);
            if (!$current['eligible'] || (int) $current['employee']['PEGAWAI_ID_SIMRS'] !== $payload['pegawai_id_simrs']) {
                throw new UnexpectedValueException('NOT_ELIGIBLE');
            }
            if (self::bypass($current['employee']['ST_AKSES_SIMRS']) !== self::bypass($employee['ST_AKSES_SIMRS'])) {
                throw new UnexpectedValueException('SETTINGS_CHANGED');
            }
            $at = date('Y-m-d H:i:s');
            $updated = $this->db->where('id', $payload['nonce_id'])->where('nonce', $payload['nonce'])
                ->where('used_at IS NULL', null, false)->where('expired_at >', $at)
                ->update('q_nonces_simrs', array('used_at' => $at));
            if (!$updated) throw new RuntimeException('SERVICE_UNAVAILABLE');
            if ($this->db->affected_rows() !== 1) throw new UnexpectedValueException('QR_USED');
            $data = array();
            foreach (array('login_ref', 'nonce_id', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id',
                'nama_user', 'nama_dokter', 'modul_id', 'nama_modul', 'unit_id', 'nama_unit', 'ruang_id', 'nama_ruang', 'location_id') as $field) {
                $data[$field] = $payload[$field];
            }
            $data = array_merge($data, $evidence, array(
                'st_akses_simrs' => self::bypass($current['employee']['ST_AKSES_SIMRS']) ? 1 : null,
                'device_id' => $device_id, 'ip_address' => $ip_address, 'login_at' => $at
            ));
            if (!$this->db->insert('simrs_access_logs', $data)) throw new RuntimeException('SERVICE_UNAVAILABLE');
            $data['id'] = $this->db->insert_id();
            if (!$this->db->trans_status() || !$this->db->trans_commit()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            return array('log' => $data, 'idempotent' => false);
        } catch (Exception $exception) {
            $this->db->trans_rollback();
            // A concurrent refresh may have approved the same login_ref on another
            // nonce. Read after rollback, so no losing nonce consumption persists.
            if (get_class($exception) === 'RuntimeException') {
                $existing = $this->approval($payload['login_ref']);
                if ($existing && self::same_context($existing, $payload)) {
                    return array('log' => $existing, 'idempotent' => true);
                }
            }
            throw $exception;
        }
    }

    private function row($query)
    {
        if (!$query) throw new RuntimeException('SERVICE_UNAVAILABLE');
        return $query->row_array();
    }
}
