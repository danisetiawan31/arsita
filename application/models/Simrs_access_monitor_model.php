<?php defined('BASEPATH') or exit('No direct script access allowed');

/** Read-only monitoring of completed desktop logins, never phone approvals. */
class Simrs_access_monitor_model extends CI_Model
{
    const REGISTRY = 'simrs_active_sessions';

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->db->db_debug = false;
    }

    public function listing(array $input = array())
    {
        $filters = self::normalize_filters($input);
        $result = array('ready' => false, 'setup_message' => null, 'summary' => self::empty_summary(),
            'filters' => $filters, 'rows' => array(), 'pagination' => self::pagination(0, $filters['page'], $filters['per_page']),
            'options' => array('modules' => array()), 'server_time' => self::jakarta_now());
        try {
            $required = array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'modul_id',
                'nama_modul', 'unit_id', 'ruang_id', 'nama_unit', 'nama_ruang', 'login_method', 'client_ip',
                'client_user_agent', 'logged_in_at', 'last_seen_at', 'expires_at', 'logout_at', 'logout_reason', 'status');
            if (!$this->has_columns(self::REGISTRY, $required)) {
                $result['setup_message'] = 'Data monitoring SIMRS belum tersedia. Hubungi IT untuk memeriksa tabel sesi SIMRS.';
                return $result;
            }
            // Use one database-clock snapshot for all filters and status calculations.
            $clock = $this->one('SELECT NOW() AS server_time', array());
            if (!$clock || !isset($clock['server_time']) || !self::valid_datetime($clock['server_time'])) {
                throw new RuntimeException('MONITOR_UNAVAILABLE');
            }
            $now = $clock['server_time'];
            $result['server_time'] = $now;
            list($from, $doctor, $account, $manual, $location) = $this->source();
            list($where, $bindings) = self::where_clause($filters, $now, $doctor, $account);
            $summary = $this->one("SELECT COUNT(*) AS total_logins,
                COALESCE(SUM(CASE WHEN r.status = 'active' AND r.expires_at > ? THEN 1 ELSE 0 END), 0) AS active_sessions,
                COALESCE(SUM(CASE WHEN r.status = 'closed' THEN 1 ELSE 0 END), 0) AS closed_sessions,
                COALESCE(SUM(CASE WHEN r.status = 'active' AND r.expires_at <= ? THEN 1 ELSE 0 END), 0) AS expired_sessions" .
                $from . $where, array_merge(array($now, $now), $bindings));
            if (!$summary || !isset($summary['total_logins'])) throw new RuntimeException('MONITOR_UNAVAILABLE');
            foreach (array_keys(self::empty_summary()) as $key) {
                if (!isset($summary[$key]) || !preg_match('/^[0-9]+$/D', (string) $summary[$key])) {
                    throw new RuntimeException('MONITOR_UNAVAILABLE');
                }
                $result['summary'][$key] = (int) $summary[$key];
            }
            $paging = self::pagination($result['summary']['total_logins'], $filters['page'], $filters['per_page']);
            $result['pagination'] = $paging;
            $result['filters']['page'] = $paging['page'];
            $offset = ($paging['page'] - 1) * $paging['per_page'];
            $select = "SELECT r.id, r.login_ref, r.karyawan_id, r.pegawai_id_simrs, r.simrs_user_id,
                r.modul_id, r.unit_id, r.ruang_id, " . $doctor . ' AS nama_dokter, ' . $account . " AS nama_user,
                r.nama_modul, r.nama_unit, r.nama_ruang, r.login_method, r.client_ip, r.client_user_agent,
                r.logged_in_at, r.last_seen_at, r.expires_at, r.logout_at, r.logout_reason, r.status,
                CASE WHEN r.status = 'active' AND r.expires_at <= ? THEN 'expired' ELSE r.status END AS effective_status,
                " . $manual['name'] . ' AS decided_by_name, ' . $manual['at'] . ' AS decided_at, ' . $location . ' AS nama_lokasi';
            $rows = $this->many($select . $from . $where . ' ORDER BY r.logged_in_at DESC, r.id DESC LIMIT ' .
                $paging['per_page'] . ' OFFSET ' . $offset, array_merge(array($now), $bindings));
            foreach ($rows as &$row) {
                foreach (array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id', 'modul_id', 'unit_id', 'ruang_id') as $key) {
                    $row[$key] = isset($row[$key]) ? (string) $row[$key] : null;
                }
            }
            unset($row);
            $result['rows'] = $rows;
            $modules = $this->many("SELECT r.modul_id AS id,
                COALESCE(MAX(NULLIF(TRIM(r.nama_modul), '')), CONCAT('Modul ', r.modul_id)) AS name
                FROM simrs_active_sessions r WHERE r.modul_id > 0 GROUP BY r.modul_id ORDER BY name ASC, r.modul_id ASC", array());
            foreach ($modules as &$module) $module['id'] = (string) $module['id'];
            unset($module);
            $result['options']['modules'] = $modules;
            $result['ready'] = true;
        } catch (Exception $exception) {
            // A failed query is not an empty attendance report. Never return partial counts.
            $result['summary'] = self::empty_summary();
            $result['rows'] = array();
            $result['pagination'] = self::pagination(0, $filters['page'], $filters['per_page']);
            $result['options']['modules'] = array();
            $result['setup_message'] = 'Data monitoring SIMRS belum dapat dimuat. Silakan coba lagi atau hubungi IT.';
        }
        return $result;
    }

    public static function normalize_filters(array $input, $today = null)
    {
        if ($today === null) $today = substr(self::jakarta_now(), 0, 10);
        $defaults = array('date_from' => $today, 'date_to' => $today, 'q' => '', 'method' => 'all',
            'status' => 'all', 'module_id' => 'all', 'page' => 1, 'per_page' => 20);
        $filters = array_intersect_key($input, $defaults) + $defaults;
        foreach ($filters as $value) if (!is_string($value) && !is_int($value)) throw new InvalidArgumentException('FILTER_INVALID');
        $zone = new DateTimeZone('Asia/Jakarta');
        $dates = array();
        foreach (array('date_from', 'date_to') as $key) {
            if (!is_string($filters[$key]) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $filters[$key])) {
                throw new InvalidArgumentException('FILTER_INVALID');
            }
            $date = DateTime::createFromFormat('!Y-m-d', $filters[$key], $zone);
            if (!$date || $date->format('Y-m-d') !== $filters[$key]) throw new InvalidArgumentException('FILTER_INVALID');
            $dates[$key] = $date;
        }
        $days = (int) $dates['date_from']->diff($dates['date_to'])->format('%r%a');
        // MySQL DATETIME cannot represent the exclusive upper bound after this date.
        if ($days < 0 || $days >= 366 || $filters['date_to'] === '9999-12-31') throw new InvalidArgumentException('FILTER_INVALID');
        if (strpos((string) $filters['q'], "\0") !== false) throw new InvalidArgumentException('FILTER_INVALID');
        $filters['q'] = trim((string) $filters['q']);
        if (!preg_match('/^.{0,100}$/usD', $filters['q'])) {
            throw new InvalidArgumentException('FILTER_INVALID');
        }
        if (!in_array($filters['method'], array('all', 'qr', 'manual', 'password'), true) ||
            !in_array($filters['status'], array('all', 'active', 'closed', 'expired'), true)) throw new InvalidArgumentException('FILTER_INVALID');
        if ($filters['module_id'] !== 'all') {
            if (!preg_match('/^[1-9][0-9]{0,9}$/D', (string) $filters['module_id']) || (float) $filters['module_id'] > 2147483647) {
                throw new InvalidArgumentException('FILTER_INVALID');
            }
            $filters['module_id'] = (string) $filters['module_id'];
        }
        if (!preg_match('/^[1-9][0-9]{0,6}$/D', (string) $filters['page']) || (int) $filters['page'] > 1000000 ||
            !in_array((string) $filters['per_page'], array('10', '20', '50'), true)) throw new InvalidArgumentException('FILTER_INVALID');
        $filters['page'] = (int) $filters['page'];
        $filters['per_page'] = (int) $filters['per_page'];
        return $filters;
    }

    private function source()
    {
        $from = ' FROM simrs_active_sessions r';
        $doctor = array(); $account = array();
        $manual = array('name' => 'NULL', 'at' => 'NULL'); $location = 'NULL';
        $sources = array(
            'simrs_login_requests' => array('alias' => 'rq', 'method' => null, 'fields' => array('nama_dokter', 'nama_user')),
            'simrs_access_logs' => array('alias' => 'q', 'method' => 'qr', 'fields' => array('nama_dokter', 'nama_user', 'nama_lokasi')),
            'simrs_access_manual_requests' => array('alias' => 'm', 'method' => 'manual',
                'fields' => array('nama_dokter', 'nama_user', 'decided_by_name', 'decided_at'))
        );
        foreach ($sources as $table => $source) {
            $required = array_merge(array('id', 'login_ref', 'karyawan_id', 'pegawai_id_simrs', 'simrs_user_id'), $source['fields']);
            if (!$this->has_columns($table, $required)) continue;
            $alias = $source['alias'];
            // MAX(primary key) makes even an accidentally duplicated audit non-multiplying.
            // Match all identity columns so a stale or unrelated audit cannot supply a name.
            $from .= ' LEFT JOIN ' . $table . ' ' . $alias . ' ON ' . $alias . '.id = (SELECT MAX(' . $alias . '_pick.id) FROM ' .
                $table . ' ' . $alias . '_pick WHERE ' . $alias . '_pick.login_ref = r.login_ref AND ' .
                $alias . '_pick.karyawan_id = r.karyawan_id AND ' . $alias . '_pick.pegawai_id_simrs = r.pegawai_id_simrs AND ' .
                $alias . '_pick.simrs_user_id = r.simrs_user_id)' .
                ($source['method'] === null ? '' : " AND r.login_method = '" . $source['method'] . "'");
            $doctor[] = "NULLIF(TRIM(" . $alias . ".nama_dokter), '')";
            $account[] = "NULLIF(TRIM(" . $alias . ".nama_user), '')";
            if ($alias === 'm') $manual = array('name' => 'm.decided_by_name', 'at' => 'm.decided_at');
            if ($alias === 'q') $location = 'q.nama_lokasi';
        }
        $doctor[] = "CONCAT('Dokter #', r.pegawai_id_simrs)";
        $account[] = "CONCAT('Akun #', r.simrs_user_id)";
        return array($from, count($doctor) > 1 ? 'COALESCE(' . implode(', ', $doctor) . ')' : $doctor[0],
            count($account) > 1 ? 'COALESCE(' . implode(', ', $account) . ')' : $account[0], $manual, $location);
    }

    private static function where_clause(array $filters, $now, $doctor, $account)
    {
        $end = new DateTime($filters['date_to'], new DateTimeZone('Asia/Jakarta'));
        $end->modify('+1 day');
        $where = ' WHERE r.logged_in_at >= ? AND r.logged_in_at < ?';
        $bindings = array($filters['date_from'] . ' 00:00:00', $end->format('Y-m-d') . ' 00:00:00');
        if ($filters['q'] !== '') {
            $needle = '%' . str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $filters['q']) . '%';
            $where .= ' AND (' . $doctor . " LIKE ? ESCAPE '!' OR " . $account . " LIKE ? ESCAPE '!' OR r.client_ip LIKE ? ESCAPE '!')";
            $bindings = array_merge($bindings, array($needle, $needle, $needle));
        }
        if ($filters['method'] !== 'all') { $where .= ' AND r.login_method = ?'; $bindings[] = $filters['method']; }
        if ($filters['module_id'] !== 'all') { $where .= ' AND r.modul_id = ?'; $bindings[] = $filters['module_id']; }
        if ($filters['status'] === 'closed') { $where .= " AND r.status = 'closed'"; }
        elseif ($filters['status'] === 'active' || $filters['status'] === 'expired') {
            $where .= " AND r.status = 'active' AND r.expires_at " . ($filters['status'] === 'active' ? '>' : '<=') . ' ?';
            $bindings[] = $now;
        }
        return array($where, $bindings);
    }

    private function has_columns($table, array $required)
    {
        if (!$this->db->table_exists($table)) return false;
        $fields = $this->db->list_fields($table);
        if (!is_array($fields)) throw new RuntimeException('MONITOR_UNAVAILABLE');
        return !array_diff($required, $fields);
    }

    private function one($sql, array $bindings)
    {
        $query = $this->db->query($sql, $bindings);
        if (!$query) throw new RuntimeException('MONITOR_UNAVAILABLE');
        return $query->row_array();
    }

    private function many($sql, array $bindings)
    {
        $query = $this->db->query($sql, $bindings);
        if (!$query) throw new RuntimeException('MONITOR_UNAVAILABLE');
        $rows = $query->result_array();
        if (!is_array($rows)) throw new RuntimeException('MONITOR_UNAVAILABLE');
        return $rows;
    }

    private static function empty_summary()
    {
        return array('total_logins' => 0, 'active_sessions' => 0, 'closed_sessions' => 0, 'expired_sessions' => 0);
    }

    private static function pagination($total, $page, $per_page)
    {
        $pages = max(1, (int) ceil($total / $per_page));
        $page = min($page, $pages);
        return array('page' => $page, 'per_page' => $per_page, 'total' => $total, 'total_pages' => $pages,
            'has_previous' => $page > 1, 'has_next' => $page < $pages, 'has_more' => $page < $pages);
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
