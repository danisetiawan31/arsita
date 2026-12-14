<?php defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__FILE__) . '/../libraries/Simrs_manual_tolerance.php';

/** Read-only SDM recap. One successful SIMRS doctor login date is one attendance day. */
class Rekap_absensi_dokter_model extends CI_Model
{
    const REGISTRY = 'simrs_active_sessions';
    private $schema_cache = array();

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->db->db_debug = false;
    }

    public function listing($mode, array $input = array())
    {
        $filters = self::normalize_filters($mode, $input);
        $result = array('ready' => false, 'setup_message' => null, 'mode' => $mode, 'filters' => $filters,
            'roster_available' => false, 'summary' => self::empty_summary(), 'rows' => array(),
            'pagination' => self::pagination(0, $filters['page'], $filters['per_page']),
            'server_time' => self::jakarta_now(), 'days' => array());
        try {
            $now = $this->prepare();
            $result['server_time'] = $now;
            list($start, $end) = self::bounds($mode, $filters);
            $result['days'] = self::calendar_days($start, $end, substr($now, 0, 10));
            list($from, $doctor) = $this->source();
            $roster = $this->roster_available();
            $result['roster_available'] = $roster;
            list($candidates, $candidate_bindings) = self::candidates($from, $doctor, $start, $end, $roster);
            list($search, $search_bindings) = self::search($filters['q']);
            list($aggregate, $aggregate_bindings) = self::aggregate_sql($start, $end, $now);
            $summary = $this->one('SELECT COUNT(DISTINCT c.pegawai_id_simrs) AS total_doctors,
                COUNT(DISTINCT CASE WHEN a.pegawai_id_simrs IS NOT NULL THEN c.pegawai_id_simrs END) AS present_doctors,
                COUNT(a.attendance_date) AS attendance_days, COALESCE(SUM(a.session_count), 0) AS total_sessions,
                COALESCE(SUM(CASE WHEN a.has_active_session = 1 OR a.latest_session_missing = 1 THEN 1 ELSE 0 END), 0) AS unfinished_days
                FROM (' . $candidates . ') c LEFT JOIN (' . $aggregate . ') a ON a.pegawai_id_simrs = c.pegawai_id_simrs' . $search,
                array_merge($candidate_bindings, $aggregate_bindings, $search_bindings));
            if (!$summary) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
            foreach (array_keys(self::empty_summary()) as $key) {
                if (!isset($summary[$key]) || !preg_match('/^[0-9]+$/D', (string) $summary[$key])) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
                $result['summary'][$key] = (int) $summary[$key];
            }
            $paging = self::pagination($result['summary']['total_doctors'], $filters['page'], $filters['per_page']);
            $result['pagination'] = $paging;
            $result['filters']['page'] = $paging['page'];
            $rows = $this->many('SELECT c.pegawai_id_simrs, c.nama_dokter FROM (' . $candidates . ') c' . $search .
                ' ORDER BY c.nama_dokter ASC, c.pegawai_id_simrs ASC LIMIT ' . $paging['per_page'] .
                ' OFFSET ' . (($paging['page'] - 1) * $paging['per_page']), array_merge($candidate_bindings, $search_bindings));
            $items = array();
            foreach ($rows as $row) {
                $id = self::positive_id($row['pegawai_id_simrs']);
                if ($id === null) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
                $items[$id] = array('pegawai_id_simrs' => $id, 'nama_dokter' => (string) $row['nama_dokter'],
                    'attendance_days' => 0, 'total_sessions' => 0, 'qr_days' => 0, 'tolerance_days' => 0,
                    'violation_days' => 0, 'days' => array());
            }
            // Aggregate only the paginated doctor IDs. Never load all raw sessions into PHP.
            if ($items) {
                // Include assistance dates before the visible daily range, so
                // an eighth assisted date cannot be mistaken for the first.
                foreach (self::months($start, $end) as $period) {
                    $tolerance = Simrs_manual_tolerance::batch($this->db, array_keys($items), $period, $now);
                    foreach ($items as $id => &$item) {
                        $item['tolerance_by_month'][$period] = $tolerance[$id];
                        if (!isset($item['tolerance'])) $item['tolerance'] = $tolerance[$id];
                    }
                    unset($item);
                }
                list($page_aggregate, $page_bindings) = self::aggregate_sql($start, $end, $now, array_keys($items));
                foreach ($this->many($page_aggregate . ' ORDER BY r.pegawai_id_simrs ASC, attendance_date ASC', $page_bindings) as $day) {
                    $id = (string) $day['pegawai_id_simrs'];
                    if (!isset($items[$id])) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
                    $attendance = self::attendance($day, $items[$id]['tolerance_by_month'][substr($day['attendance_date'], 0, 7)]);
                    $items[$id]['days'][$attendance['date']] = $attendance;
                    $items[$id]['attendance_days']++;
                    $items[$id]['total_sessions'] += $attendance['session_count'];
                    if ($attendance['attendance_method_status'] === 'qr') $items[$id]['qr_days']++;
                    elseif ($attendance['attendance_method_status'] === 'manual_within') $items[$id]['tolerance_days']++;
                    elseif ($attendance['attendance_method_status'] === 'manual_over') $items[$id]['violation_days']++;
                }
            }
            $result['rows'] = array_values($items);
            $result['ready'] = true;
        } catch (Exception $error) {
            $result['summary'] = self::empty_summary();
            $result['rows'] = array();
            $result['pagination'] = self::pagination(0, $filters['page'], $filters['per_page']);
            $result['setup_message'] = 'Rekap absensi dokter belum dapat dimuat. Silakan coba lagi atau hubungi IT.';
        }
        return $result;
    }

    public function detail($pegawai_id_simrs, $date, array $input = array())
    {
        $id = self::positive_id($pegawai_id_simrs);
        if ($id === null) throw new InvalidArgumentException('FILTER_INVALID');
        $input['date'] = $date;
        unset($input['date_from'], $input['date_to']); // Detail is one explicit date.
        $filters = self::normalize_filters('harian', $input);
        $result = array('ready' => false, 'setup_message' => null, 'pegawai_id_simrs' => $id,
            'nama_dokter' => 'Dokter #' . $id, 'date' => $filters['date'], 'attendance' => null,
            'tolerance' => Simrs_manual_tolerance::unavailable(substr($filters['date'], 0, 7)),
            'rows' => array(), 'roster_available' => false, 'server_time' => self::jakarta_now(),
            'pagination' => self::pagination(0, $filters['page'], $filters['per_page']));
        try {
            $now = $this->prepare();
            $result['server_time'] = $now;
            $tolerance = Simrs_manual_tolerance::batch($this->db, array($id), substr($filters['date'], 0, 7), $now);
            $result['tolerance'] = $tolerance[$id];
            list($start, $end) = self::bounds('harian', $filters);
            list($from, $doctor, $account, $manual, $location) = $this->source();
            $roster = $this->roster_available();
            $result['roster_available'] = $roster;
            list($candidates, $candidate_bindings) = self::candidates($from, $doctor, $start, $end, $roster);
            $name = $this->one('SELECT c.pegawai_id_simrs, c.nama_dokter FROM (' . $candidates . ') c WHERE c.pegawai_id_simrs = ? LIMIT 1',
                array_merge($candidate_bindings, array($id)));
            if ($name) $result['nama_dokter'] = (string) $name['nama_dokter'];
            list($aggregate, $aggregate_bindings) = self::aggregate_sql($start, $end, $now, array($id));
            $day = $this->one($aggregate, $aggregate_bindings);
            $total = 0;
            if ($day) {
                $result['attendance'] = self::attendance($day, $result['tolerance']);
                $total = $result['attendance']['session_count'];
            }
            $paging = self::pagination($total, $filters['page'], $filters['per_page']);
            $result['pagination'] = $paging;
            $select = 'SELECT r.id, r.login_ref, r.karyawan_id, r.pegawai_id_simrs, r.simrs_user_id,
                r.modul_id, r.unit_id, r.ruang_id, ' . $doctor . ' AS nama_dokter, ' . $account . ' AS nama_user,
                r.nama_modul, r.nama_unit, r.nama_ruang, r.login_method, r.client_ip, r.client_user_agent,
                r.logged_in_at, r.last_seen_at, r.expires_at, r.logout_at, r.logout_reason, r.status,
                CASE WHEN r.status = \'active\' AND r.expires_at <= ? THEN \'expired\' ELSE r.status END AS effective_status,
                ' . $manual['name'] . ' AS decided_by_name, ' . $manual['at'] . ' AS decided_at,
                ' . $manual['reason'] . ' AS reason, ' . $manual['note'] . ' AS decision_note, ' . $location . ' AS nama_lokasi';
            $rows = $this->many($select . $from . self::period_where() . ' AND r.pegawai_id_simrs = ?
                ORDER BY r.logged_in_at ASC, r.id ASC LIMIT ' . $paging['per_page'] .
                ' OFFSET ' . (($paging['page'] - 1) * $paging['per_page']), array($now, $start, $end, $id));
            foreach ($rows as &$row) {
                foreach (array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'modul_id', 'unit_id', 'ruang_id') as $key) {
                    $row[$key] = isset($row[$key]) ? (string) $row[$key] : null;
                }
            }
            unset($row);
            $result['rows'] = $rows;
            $result['ready'] = true;
        } catch (Exception $error) {
            $result['attendance'] = null;
            $result['rows'] = array();
            $result['pagination'] = self::pagination(0, $filters['page'], $filters['per_page']);
            $result['setup_message'] = 'Rincian absensi dokter belum dapat dimuat. Silakan coba lagi atau hubungi IT.';
        }
        return $result;
    }

    public static function normalize_filters($mode, array $input, $today = null)
    {
        if (!in_array($mode, array('harian', 'bulanan'), true)) throw new InvalidArgumentException('FILTER_INVALID');
        if ($today === null) $today = substr(self::jakarta_now(), 0, 10);
        $defaults = array('q' => '', 'page' => 1, 'per_page' => 20);
        $defaults[$mode === 'harian' ? 'date' : 'month'] = $mode === 'harian' ? $today : substr($today, 0, 7);
        $filters = array_intersect_key($input, $defaults) + $defaults;
        if ($mode === 'harian') {
            $filters['date_from'] = array_key_exists('date_from', $input) ? $input['date_from'] : $filters['date'];
            $filters['date_to'] = array_key_exists('date_to', $input) ? $input['date_to'] : $filters['date_from'];
        }
        foreach ($filters as $value) if (!is_string($value) && !is_int($value)) throw new InvalidArgumentException('FILTER_INVALID');
        $value = $filters[$mode === 'harian' ? 'date' : 'month'];
        if (!is_string($value) || !preg_match($mode === 'harian' ? '/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D' : '/^[1-9][0-9]{3}-[0-9]{2}$/D', $value)) {
            throw new InvalidArgumentException('FILTER_INVALID');
        }
        $date = DateTime::createFromFormat('!Y-m-d', $mode === 'harian' ? $value : $value . '-01', new DateTimeZone('Asia/Jakarta'));
        if (!$date || $date->format($mode === 'harian' ? 'Y-m-d' : 'Y-m') !== $value || $value === '9999-12-31' || $value === '9999-12') {
            throw new InvalidArgumentException('FILTER_INVALID');
        }
        if ($mode === 'harian') {
            foreach (array('date_from', 'date_to') as $key) {
                $value = $filters[$key];
                $date = is_string($value) && preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)
                    ? DateTime::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Jakarta')) : false;
                if (!$date || $date->format('Y-m-d') !== $value || $value === '9999-12-31') throw new InvalidArgumentException('FILTER_INVALID');
            }
            $from = new DateTime($filters['date_from'], new DateTimeZone('Asia/Jakarta'));
            $to = new DateTime($filters['date_to'], new DateTimeZone('Asia/Jakarta'));
            if ($from > $to || (int) $from->diff($to)->format('%a') > 91) throw new InvalidArgumentException('FILTER_INVALID');
            $filters['date'] = $filters['date_from']; // Preserve existing one-date clients.
        }
        if (strpos((string) $filters['q'], "\0") !== false) throw new InvalidArgumentException('FILTER_INVALID');
        $filters['q'] = trim((string) $filters['q']);
        if (!preg_match('/^.{0,100}$/usD', $filters['q'])) throw new InvalidArgumentException('FILTER_INVALID');
        if (!preg_match('/^[1-9][0-9]{0,6}$/D', (string) $filters['page']) || (int) $filters['page'] > 1000000 ||
            !in_array((string) $filters['per_page'], array('10', '20', '50'), true)) throw new InvalidArgumentException('FILTER_INVALID');
        $filters['page'] = (int) $filters['page'];
        $filters['per_page'] = (int) $filters['per_page'];
        return $filters;
    }

    private function prepare()
    {
        $required = array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'modul_id',
            'nama_modul', 'unit_id', 'ruang_id', 'nama_unit', 'nama_ruang', 'login_method', 'client_ip',
            'client_user_agent', 'logged_in_at', 'last_seen_at', 'expires_at', 'logout_at', 'logout_reason', 'status');
        if (!$this->has_columns(self::REGISTRY, $required)) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
        $clock = $this->one('SELECT NOW() AS server_time', array());
        if (!$clock || !isset($clock['server_time']) || !self::valid_datetime($clock['server_time'])) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
        return $clock['server_time'];
    }

    private function roster_available()
    {
        if (array_key_exists('__roster', $this->schema_cache)) return $this->schema_cache['__roster'];
        // Same .8 server, fixed schema identifier. No SIMRS connection and no writes.
        $columns = $this->many('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            array('db_karyawan_qr', 'karyawan'));
        $found = array();
        foreach ($columns as $column) if (isset($column['COLUMN_NAME'])) $found[] = strtolower($column['COLUMN_NAME']);
        $this->schema_cache['__roster'] = !array_diff(array('pegawai_id_simrs', 'nama', 'st_aktif', 'tipe_pegawai_id'), $found);
        return $this->schema_cache['__roster'];
    }

    private static function candidates($from, $doctor, $start, $end, $roster)
    {
        $historical = 'SELECT r.pegawai_id_simrs, NULL AS roster_name, MAX(' . $doctor . ') AS historical_name' .
            $from . self::period_where() . ' GROUP BY r.pegawai_id_simrs';
        $union = ($roster ? "SELECT e.PEGAWAI_ID_SIMRS AS pegawai_id_simrs,
            MAX(NULLIF(TRIM(e.nama), '')) AS roster_name, NULL AS historical_name
            FROM db_karyawan_qr.karyawan e WHERE e.st_aktif = 1 AND e.tipe_pegawai_id = 1
            AND e.PEGAWAI_ID_SIMRS > 0 GROUP BY e.PEGAWAI_ID_SIMRS UNION ALL " : '') . $historical;
        return array("SELECT d.pegawai_id_simrs, COALESCE(MAX(d.roster_name), MAX(d.historical_name),
            CONCAT('Dokter #', d.pegawai_id_simrs)) AS nama_dokter FROM (" . $union . ') d GROUP BY d.pegawai_id_simrs', array($start, $end));
    }

    private static function period_where()
    {
        // Lower period bound excludes NULL/zero DATETIME and only successfully activated registry rows are a source.
        return ' WHERE r.logged_in_at >= ? AND r.logged_in_at < ? AND r.pegawai_id_simrs > 0';
    }

    private static function aggregate_sql($start, $end, $now, array $ids = array())
    {
        $sql = "SELECT r.pegawai_id_simrs, DATE(r.logged_in_at) AS attendance_date,
            MIN(r.logged_in_at) AS first_login_at,
            MAX(CASE WHEN r.logout_at >= r.logged_in_at THEN r.logout_at ELSE NULL END) AS last_logout_at,
            COUNT(*) AS session_count,
            SUM(CASE WHEN r.login_method = 'manual' THEN 1 ELSE 0 END) AS manual_session_count,
            SUM(CASE WHEN r.login_method = 'qr' THEN 1 ELSE 0 END) AS qr_session_count,
            SUM(CASE WHEN r.login_method = 'password' THEN 1 ELSE 0 END) AS password_session_count,
            MAX(CASE WHEN r.status = 'active' AND (r.expires_at IS NULL OR r.expires_at > ?) THEN 1 ELSE 0 END) AS has_active_session,
            MAX(CASE WHEN r.logout_at IS NULL OR r.logout_at < r.logged_in_at THEN 1 ELSE 0 END) AS has_unrecorded_logout,
            MAX(CASE WHEN (r.logout_at IS NULL OR r.logout_at < r.logged_in_at) AND NOT EXISTS (
                SELECT 1 FROM simrs_active_sessions newer WHERE newer.pegawai_id_simrs = r.pegawai_id_simrs
                AND DATE(newer.logged_in_at) = DATE(r.logged_in_at)
                AND (newer.logged_in_at > r.logged_in_at OR (newer.logged_in_at = r.logged_in_at AND newer.id > r.id))
            ) THEN 1 ELSE 0 END) AS latest_session_missing
            FROM simrs_active_sessions r" . self::period_where();
        $bindings = array($now, $start, $end);
        if ($ids) {
            $sql .= ' AND r.pegawai_id_simrs IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')';
            $bindings = array_merge($bindings, $ids);
        }
        return array($sql . ' GROUP BY r.pegawai_id_simrs, DATE(r.logged_in_at)', $bindings);
    }

    private static function attendance(array $day, array $tolerance = array())
    {
        if (!isset($day['attendance_date'], $day['first_login_at'], $day['session_count']) ||
            !self::valid_datetime($day['first_login_at']) || !preg_match('/^[1-9][0-9]*$/D', (string) $day['session_count'])) {
            throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
        }
        $active = isset($day['has_active_session']) && (string) $day['has_active_session'] === '1';
        $unknown = isset($day['has_unrecorded_logout']) && (string) $day['has_unrecorded_logout'] === '1';
        $latest_missing = isset($day['latest_session_missing']) && (string) $day['latest_session_missing'] === '1';
        $last = isset($day['last_logout_at']) && self::valid_datetime($day['last_logout_at']) ? $day['last_logout_at'] : null;
        if ($last === null) { $unknown = true; $latest_missing = true; }
        $manual = isset($day['manual_session_count']) ? (int) $day['manual_session_count'] : 0;
        $qr = isset($day['qr_session_count']) ? (int) $day['qr_session_count'] : 0;
        $password = isset($day['password_session_count']) ? (int) $day['password_session_count'] : 0;
        $ordinal = null;
        if ($qr === 0 && $manual > 0 && !empty($tolerance['available']) && isset($tolerance['dates']) && is_array($tolerance['dates'])) {
            $position = array_search((string) $day['attendance_date'], $tolerance['dates'], true);
            if ($position !== false) $ordinal = $position + 1;
        }
        // Any successful QR on this WIB date wins; manual audit rows stay intact.
        $method = $qr > 0 ? 'qr' : ($manual > 0 ? ($ordinal === null ? 'unknown' : ($ordinal > 7 ? 'manual_over' : 'manual_within')) :
            ($password > 0 ? 'password' : 'unknown'));
        return array('date' => (string) $day['attendance_date'], 'first_login_at' => $day['first_login_at'],
            'last_logout_at' => $last, 'departure_at' => !$active && !$latest_missing ? $last : null,
            'session_count' => (int) $day['session_count'],
            'manual_session_count' => $manual, 'qr_session_count' => $qr, 'password_session_count' => $password,
            'tolerance_used' => $qr === 0 && $manual > 0, 'assistance_day_number' => $ordinal,
            'assistance_month' => substr($day['attendance_date'], 0, 7),
            'attendance_method_status' => $method, 'manual_over_limit' => $method === 'manual_over',
            'attendance_status' => $active ? 'active' : ($latest_missing ? 'unrecorded' : 'present'),
            'has_active_session' => $active, 'has_unrecorded_logout' => $unknown, 'latest_session_missing' => $latest_missing);
    }

    private function source()
    {
        $from = ' FROM simrs_active_sessions r';
        $doctor = array(); $account = array();
        $manual = array('name' => 'NULL', 'at' => 'NULL', 'reason' => 'NULL', 'note' => 'NULL'); $location = 'NULL';
        $sources = array(
            'simrs_login_requests' => array('alias' => 'rq', 'method' => null, 'fields' => array('nama_dokter', 'nama_user')),
            'simrs_access_logs' => array('alias' => 'q', 'method' => 'qr', 'fields' => array('nama_dokter', 'nama_user', 'nama_lokasi')),
            'simrs_access_manual_requests' => array('alias' => 'm', 'method' => 'manual',
                'fields' => array('nama_dokter', 'nama_user', 'decided_by_name', 'decided_at'))
        );
        foreach ($sources as $table => $source) {
            if (!$this->has_columns($table, array_merge(array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id'), $source['fields']))) continue;
            $alias = $source['alias'];
            // Exactly one matching identity snapshot, even if the optional audit has duplicates.
            $from .= ' LEFT JOIN ' . $table . ' ' . $alias . ' ON ' . $alias . '.id = (SELECT MAX(' . $alias . '_pick.id) FROM ' .
                $table . ' ' . $alias . '_pick WHERE ' . $alias . '_pick.login_ref = r.login_ref AND ' .
                $alias . '_pick.karyawan_id = r.karyawan_id AND ' . $alias . '_pick.pegawai_id_simrs = r.pegawai_id_simrs AND ' .
                $alias . '_pick.simrs_user_id = r.simrs_user_id)' .
                ($source['method'] === null ? '' : " AND r.login_method = '" . $source['method'] . "'");
            $doctor[] = "NULLIF(TRIM(" . $alias . ".nama_dokter), '')";
            $account[] = "NULLIF(TRIM(" . $alias . ".nama_user), '')";
            if ($alias === 'm') $manual = array('name' => 'm.decided_by_name', 'at' => 'm.decided_at',
                'reason' => $this->has_columns($table, array('reason')) ? 'm.reason' : 'NULL',
                'note' => $this->has_columns($table, array('decision_note')) ? 'm.decision_note' : 'NULL');
            if ($alias === 'q') $location = 'q.nama_lokasi';
        }
        $doctor[] = "CONCAT('Dokter #', r.pegawai_id_simrs)";
        $account[] = "CONCAT('Akun #', r.simrs_user_id)";
        return array($from, count($doctor) > 1 ? 'COALESCE(' . implode(', ', $doctor) . ')' : $doctor[0],
            count($account) > 1 ? 'COALESCE(' . implode(', ', $account) . ')' : $account[0], $manual, $location);
    }

    private static function search($q)
    {
        if ($q === '') return array('', array());
        $needle = '%' . str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $q) . '%';
        return array(" WHERE (c.nama_dokter LIKE ? ESCAPE '!' OR CAST(c.pegawai_id_simrs AS CHAR) = ?)", array($needle, $q));
    }

    private function has_columns($table, array $required)
    {
        if (!array_key_exists($table, $this->schema_cache)) {
            $this->schema_cache[$table] = false;
            if ($this->db->table_exists($table)) {
                $fields = $this->db->list_fields($table);
                if (!is_array($fields)) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
                $this->schema_cache[$table] = array_map('strtolower', $fields);
            }
        }
        return is_array($this->schema_cache[$table]) && !array_diff(array_map('strtolower', $required), $this->schema_cache[$table]);
    }

    private function one($sql, array $bindings)
    {
        $query = $this->db->query($sql, $bindings);
        if (!$query) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
        return $query->row_array();
    }

    private function many($sql, array $bindings)
    {
        $query = $this->db->query($sql, $bindings);
        if (!$query) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
        $rows = $query->result_array();
        if (!is_array($rows)) throw new RuntimeException('ATTENDANCE_UNAVAILABLE');
        return $rows;
    }

    private static function empty_summary()
    {
        return array('total_doctors' => 0, 'present_doctors' => 0, 'attendance_days' => 0, 'total_sessions' => 0, 'unfinished_days' => 0);
    }

    private static function pagination($total, $page, $per_page)
    {
        $pages = max(1, (int) ceil($total / $per_page));
        $page = min($page, $pages);
        return array('page' => $page, 'per_page' => $per_page, 'total' => $total, 'total_pages' => $pages,
            'has_previous' => $page > 1, 'has_next' => $page < $pages);
    }

    private static function positive_id($value)
    {
        return (is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) &&
            (float) $value <= 2147483647 ? (string) $value : null;
    }

    private static function bounds($mode, array $filters)
    {
        $start = new DateTime($mode === 'harian' ? $filters['date_from'] : $filters['month'] . '-01', new DateTimeZone('Asia/Jakarta'));
        $end = $mode === 'harian' ? new DateTime($filters['date_to'], new DateTimeZone('Asia/Jakarta')) : clone $start;
        $end->modify($mode === 'harian' ? '+1 day' : '+1 month');
        return array($start->format('Y-m-d') . ' 00:00:00', $end->format('Y-m-d') . ' 00:00:00');
    }

    private static function months($start, $end)
    {
        $date = new DateTime(substr($start, 0, 7) . '-01', new DateTimeZone('Asia/Jakarta'));
        $periods = array();
        while ($date->format('Y-m-d H:i:s') < $end) {
            $periods[] = $date->format('Y-m'); $date->modify('+1 month');
        }
        return $periods;
    }

    private static function calendar_days($start, $end, $today)
    {
        $day = new DateTime($start, new DateTimeZone('Asia/Jakarta'));
        $days = array();
        while ($day->format('Y-m-d H:i:s') < $end) {
            $date = $day->format('Y-m-d');
            $days[] = array('date' => $date, 'day' => (int) $day->format('j'), 'weekday' => (int) $day->format('w'), 'is_future' => $date > $today);
            $day->modify('+1 day');
        }
        return $days;
    }

    private static function jakarta_now()
    {
        $now = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
        return $now->format('Y-m-d H:i:s');
    }

    private static function valid_datetime($value)
    {
        if (!is_string($value)) return false;
        $date = DateTime::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('Asia/Jakarta'));
        return $date && $date->format('Y-m-d H:i:s') === $value;
    }
}
