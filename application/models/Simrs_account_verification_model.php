<?php defined('BASEPATH') or exit('No direct script access allowed');

/** Verify identity only. Account/module permissions remain owned by SIMRS. */
class Simrs_account_verification_model extends CI_Model
{
    // Retain the legacy lock name so in-flight old/new verification requests serialize.
    const LOCK_NAME = 'db_karyawan_qr.simrs_nip_verification';
    private $db_siap;
    private $db_simrs;
    private $schema_cache;
    private $local_schema_cache;

    public function __construct($db_siap = null, $db_simrs = null)
    {
        parent::__construct();
        $this->db_siap = $db_siap ?: $this->load->database('siap', true);
        $this->db_simrs = $db_simrs ?: $this->load->database('simrs', true);
        $this->db_siap->db_debug = false;
        $this->db_simrs->db_debug = false;
    }

    public function ready()
    {
        $schema = $this->schema();
        return $schema['ready'];
    }

    public static function normalize_nik($value)
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1 || preg_match('/[\p{Cc}\p{Cf}]/u', $value)) return null;
        // Match MySQL TRIM exactly: outer ASCII spaces only, no numeric casting.
        $value = trim($value, ' ');
        return preg_match('/^[0-9]{16}$/D', $value) && $value !== '0000000000000000' ? $value : null;
    }

    public static function message($code)
    {
        $messages = array(
            'SCHEMA_MISSING' => 'Kolom NIK atau struktur data verifikasi belum tersedia. Hubungi IT.',
            'NOT_FOUND' => 'Data pegawai tidak ditemukan. Muat ulang daftar atau hubungi IT.',
            'NOT_ELIGIBLE' => 'Verifikasi hanya tersedia untuk dokter ARSITA yang aktif. Hubungi IT.',
            'INVALID_NIK' => 'NIK belum terisi atau belum valid. Hubungi IT untuk memeriksa data pegawai.',
            'DUPLICATE_NIK' => 'NIK ditemukan pada lebih dari satu identitas pegawai. Hubungi IT; mapping tidak diubah.',
            'NO_MATCH' => 'NIK belum ditemukan pada dokter SIMRS yang aktif. Hubungi IT.',
            'SIMRS_NOT_ELIGIBLE' => 'Pegawai SIMRS belum aktif sebagai dokter. Hubungi IT.',
            'MAPPING_CONFLICT' => 'Mapping yang ada berbeda atau sudah digunakan pegawai lain. Hubungi IT; mapping tidak diubah.',
            'DATA_CHANGED' => 'Data pegawai berubah saat diperiksa. Muat ulang daftar dan hubungi IT bila berulang.',
            'BUSY' => 'Verifikasi lain sedang diproses. Silakan coba kembali.',
            'INVALID_INPUT' => 'Permintaan verifikasi tidak valid.',
            'POLICY_SCHEMA_MISSING' => 'Pengaturan kewajiban QR belum tersedia. Hubungi IT.',
            'POLICY_INVALID' => 'Nilai pengaturan kewajiban QR perlu diperiksa IT. Pengaturan tidak diubah.',
            'SERVICE_UNAVAILABLE' => 'Layanan verifikasi belum dapat dihubungi. Silakan coba kembali atau hubungi IT.'
        );
        return isset($messages[$code]) ? $messages[$code] : $messages['SERVICE_UNAVAILABLE'];
    }

    public function listing($q = '', $page = 1, $per_page = 20, $status = 'all')
    {
        if (!is_string($q) || strlen($q) > 400 || preg_match('//u', $q) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $q)
            || !in_array($status, array('all', 'mapped', 'unmapped'), true)) throw new InvalidArgumentException('INVALID_INPUT');
        $page = self::positive_id($page); $per_page = self::positive_id($per_page);
        if ($page === null || $per_page === null || $per_page > 50) throw new InvalidArgumentException('INVALID_INPUT');
        $schema = $this->schema();
        $empty = array('ready' => $schema['ready'], 'setup_message' => $schema['message'], 'rows' => array(),
            'pagination' => array('page' => 1, 'per_page' => $per_page, 'total' => 0, 'has_more' => false),
            'summary' => array('total' => 0, 'mapped' => 0, 'unmapped' => 0));
        if (!$schema['base_ready']) return $empty;
        $q = trim($q);
        $where = ' WHERE st_aktif = 1 '; $binds = array();
        // $where = ' WHERE st_aktif = 1 AND tipe_pegawai_id = 1'; $binds = array();
        if ($q !== '') {
            // Search names/employee IDs, never place a full NIK in generated URLs or DTOs.
            $where .= " AND (nama LIKE ? ESCAPE '!' OR CAST(karyawanid AS CHAR) = ?)";
            $binds = array('%' . str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $q) . '%', $q);
        }
        $summary_rows = $this->rows($this->db_siap, 'SELECT COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN PEGAWAI_ID_SIMRS IS NOT NULL THEN 1 ELSE 0 END), 0) AS mapped FROM karyawan' . $where, $binds);
        if (!$summary_rows) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $total_all = (int) $summary_rows[0]['total']; $mapped = (int) $summary_rows[0]['mapped'];
        $total = $status === 'mapped' ? $mapped : ($status === 'unmapped' ? $total_all - $mapped : $total_all);
        if ($status !== 'all') $where .= $status === 'mapped' ? ' AND PEGAWAI_ID_SIMRS IS NOT NULL' : ' AND PEGAWAI_ID_SIMRS IS NULL';
        $page = min($page, max(1, (int) ceil($total / $per_page)));
        $offset = ($page - 1) * $per_page;
        $projection = 'karyawanid, nama, tipe_pegawai_id, st_aktif, PEGAWAI_ID_SIMRS, ' . ($schema['nik_exists'] ? 'nik AS nik' : 'NULL AS nik')
            . ', ' . ($schema['policy_exists'] ? 'ST_AKSES_SIMRS' : 'NULL AS ST_AKSES_SIMRS');
        $doctors = $this->rows($this->db_siap, 'SELECT ' . $projection . ' FROM karyawan' . $where .
            ' ORDER BY nama ASC, karyawanid ASC LIMIT ' . $per_page . ' OFFSET ' . $offset, $binds);
        $items = array();
        foreach ($doctors as $employee) $items[] = $this->item($employee, $this->assess($employee, $schema['ready'], false));
        return array('ready' => $schema['ready'], 'setup_message' => $schema['message'], 'rows' => $items,
            'pagination' => array('page' => $page, 'per_page' => $per_page, 'total' => $total, 'has_more' => $offset + count($items) < $total),
            'summary' => array('total' => $total_all, 'mapped' => $mapped, 'unmapped' => $total_all - $mapped));
    }

    public function verify($karyawan_id)
    {
        $karyawan_id = self::positive_id($karyawan_id);
        if ($karyawan_id === null) throw new InvalidArgumentException('INVALID_INPUT');
        if (!$this->ready()) throw new RuntimeException('SCHEMA_MISSING');
        $locked = false; $transaction = false;
        try {
            // No unique mapping index exists. Serialize cooperating verification
            // requests before locking different employee rows.
            $lock = $this->rows($this->db_siap, 'SELECT GET_LOCK(?, 5) AS acquired', array(self::LOCK_NAME));
            if (!$lock || !array_key_exists('acquired', $lock[0]) || $lock[0]['acquired'] === null) throw new RuntimeException('SERVICE_UNAVAILABLE');
            if ((string) $lock[0]['acquired'] !== '1') throw new UnexpectedValueException('BUSY');
            $locked = true;
            if (!$this->db_siap->trans_begin()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            $transaction = true;
            $employee = $this->doctor_row($karyawan_id, true);
            if (!$employee) throw new UnexpectedValueException('NOT_FOUND');
            if ((string) $employee['st_aktif'] !== '1' || (string) $employee['tipe_pegawai_id'] !== '1') throw new UnexpectedValueException('NOT_ELIGIBLE');
            $first = $this->assess($employee, true, true);
            $this->require_match($first);
            // This is a fresh, separately read remote snapshot, not a distributed
            // transaction. SIMRS is queried with SELECT only throughout.
            $current = $this->doctor_row($karyawan_id, true);
            if (!$current || self::normalize_nik($current['nik']) !== self::normalize_nik($employee['nik'])
                || $current['PEGAWAI_ID_SIMRS'] !== $employee['PEGAWAI_ID_SIMRS']
                || (string) $current['st_aktif'] !== '1' || (string) $current['tipe_pegawai_id'] !== '1') throw new UnexpectedValueException('DATA_CHANGED');
            $second = $this->assess($current, true, true);
            $this->require_match($second);
            if ($second['candidate_id'] !== $first['candidate_id']) throw new UnexpectedValueException('DATA_CHANGED');
            $already = $second['status'] === 'already_mapped';
            if (!$already) {
                $saved = $this->db_siap->query('UPDATE karyawan SET PEGAWAI_ID_SIMRS = ?
                    WHERE karyawanid = ? AND PEGAWAI_ID_SIMRS IS NULL AND st_aktif = 1 AND tipe_pegawai_id = 1
                    AND BINARY TRIM(nik) = BINARY ?', array($second['candidate_id'], $karyawan_id, self::normalize_nik($current['nik'])));
                if (!$saved) throw new RuntimeException('SERVICE_UNAVAILABLE');
                if ($this->db_siap->affected_rows() !== 1) throw new UnexpectedValueException('DATA_CHANGED');
                $current['PEGAWAI_ID_SIMRS'] = $second['candidate_id'];
            }
            if (!$this->db_siap->trans_status() || !$this->db_siap->trans_commit()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            $transaction = false;
            $second['status'] = 'already_mapped'; $second['code'] = null;
            $second['message'] = 'Identitas dokter sesuai dan akun ARSITA sudah terhubung ke SIMRS.';
            return array('status' => $already ? 'already_mapped' : 'verified',
                'message' => $already ? 'Akun dokter sudah terverifikasi dan terhubung ke SIMRS.' : 'Akun dokter berhasil diverifikasi dan dihubungkan ke SIMRS.',
                'item' => $this->item($current, $second));
        } catch (Exception $exception) {
            if ($transaction) $this->db_siap->trans_rollback();
            throw $exception;
        } finally {
            if ($locked) {
                // Release also follows all rejections and rollbacks. A lost
                // connection releases its advisory lock on the database server.
                $this->db_siap->query('SELECT RELEASE_LOCK(?) AS released', array(self::LOCK_NAME));
            }
        }
    }

    /** Only the explicit yes/no choice may change this flag, never a mapping. */
    public function update_policy($karyawan_id, $qr_required, $expected_policy)
    {
        $karyawan_id = self::positive_id($karyawan_id);
        if ($karyawan_id === null || !is_string($qr_required) || !in_array($qr_required, array('yes', 'no'), true)
            || !is_string($expected_policy) || !in_array($expected_policy, array('required', 'bypass'), true)) {
            throw new InvalidArgumentException('INVALID_INPUT');
        }
        $schema = $this->local_schema();
        if (!$schema['base_ready'] || !$schema['policy_exists']) throw new RuntimeException('POLICY_SCHEMA_MISSING');
        $transaction = false;
        try {
            if (!$this->db_siap->trans_begin()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            $transaction = true;
            $rows = $this->rows($this->db_siap, 'SELECT karyawanid, nama, tipe_pegawai_id, st_aktif, PEGAWAI_ID_SIMRS, ST_AKSES_SIMRS
                FROM karyawan WHERE karyawanid = ? FOR UPDATE', array($karyawan_id));
            if (count($rows) !== 1) throw new UnexpectedValueException('NOT_FOUND');
            $employee = $rows[0];
            if ((string) $employee['st_aktif'] !== '1' || (string) $employee['tipe_pegawai_id'] !== '1') throw new UnexpectedValueException('NOT_ELIGIBLE');
            $policy = $this->policy_item($employee);
            if (!$policy['policy_available']) throw new UnexpectedValueException('POLICY_INVALID');
            if ($policy['policy_version'] !== $expected_policy) throw new UnexpectedValueException('DATA_CHANGED');
            // ST=1 permits the normal SIMRS username/password login. NULL
            // requires the ARSITA QR and location checks at SIMRS login.
            $desired = $qr_required === 'yes' ? null : 1;
            $unchanged = $policy['qr_required'] === ($qr_required === 'yes');
            if (!$unchanged) {
                $where = $expected_policy === 'required' ? 'ST_AKSES_SIMRS IS NULL' : 'ST_AKSES_SIMRS = 1';
                $saved = $this->db_siap->query('UPDATE karyawan SET ST_AKSES_SIMRS = ?
                    WHERE karyawanid = ? AND st_aktif = 1 AND tipe_pegawai_id = 1 AND ' . $where,
                    array($desired, $karyawan_id));
                if (!$saved) throw new RuntimeException('SERVICE_UNAVAILABLE');
                if ($this->db_siap->affected_rows() !== 1) throw new UnexpectedValueException('DATA_CHANGED');
                $employee['ST_AKSES_SIMRS'] = $desired;
            }
            if (!$this->db_siap->trans_status() || !$this->db_siap->trans_commit()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            $transaction = false;
            return array('status' => $unchanged ? 'unchanged' : 'updated',
                'message' => $unchanged ? 'Pengaturan kewajiban QR sudah sesuai.' : 'Pengaturan kewajiban QR berhasil disimpan.',
                'item' => array_merge(array('karyawan_id' => (int) $employee['karyawanid'], 'nama' => (string) $employee['nama'],
                    'pegawai_id_simrs' => $employee['PEGAWAI_ID_SIMRS']), $this->policy_item($employee)));
        } catch (Exception $exception) {
            if ($transaction) $this->db_siap->trans_rollback();
            throw $exception;
        }
    }

    private function local_schema()
    {
        if ($this->local_schema_cache !== null) return $this->local_schema_cache;
        $columns = $this->rows($this->db_siap, 'SHOW COLUMNS FROM karyawan');
        $fields = array();
        foreach ($columns as $column) if (isset($column['Field'])) $fields[] = strtolower($column['Field']);
        $base = !array_diff(array('karyawanid', 'nama', 'tipe_pegawai_id', 'st_aktif', 'pegawai_id_simrs'), $fields);
        $nik = in_array('nik', $fields, true);
        $this->local_schema_cache = array('base_ready' => $base, 'nik_exists' => $nik,
            'policy_exists' => in_array('st_akses_simrs', $fields, true));
        return $this->local_schema_cache;
    }

    private function schema()
    {
        if ($this->schema_cache !== null) return $this->schema_cache;
        $local = $this->local_schema();
        $ready = $local['base_ready'] && $local['nik_exists'];
        if ($ready) {
            $columns = $this->rows($this->db_simrs, 'SHOW COLUMNS FROM m_pegawai'); $fields = array();
            foreach ($columns as $column) if (isset($column['Field'])) $fields[] = strtolower($column['Field']);
            $ready = !array_diff(array('pegawai_id', 'nik', 'nama_pegawai', 'aktif', 'tipe_pegawai_id'), $fields);
        }
        $this->schema_cache = array_merge($local, array('ready' => $ready,
            'message' => $ready ? '' : self::message('SCHEMA_MISSING')));
        return $this->schema_cache;
    }

    private function doctor_row($id, $lock)
    {
        $schema = $this->local_schema();
        $rows = $this->rows($this->db_siap, 'SELECT karyawanid, nama, nik AS nik, tipe_pegawai_id, st_aktif, PEGAWAI_ID_SIMRS, '
            . ($schema['policy_exists'] ? 'ST_AKSES_SIMRS' : 'NULL AS ST_AKSES_SIMRS')
            . ' FROM karyawan WHERE karyawanid = ?' . ($lock ? ' FOR UPDATE' : ''), array($id));
        return count($rows) === 1 ? $rows[0] : null;
    }

    private function assess(array $employee, $ready, $lock)
    {
        $result = array('status' => 'schema_missing', 'code' => 'SCHEMA_MISSING', 'message' => self::message('SCHEMA_MISSING'),
            'candidate_id' => null, 'candidate_name' => null, 'accounts_count' => 0);
        if (!$ready) return $result;
        $nik = self::normalize_nik(isset($employee['nik']) ? $employee['nik'] : null);
        if ($nik === null) return $this->rejected($result, 'invalid', 'INVALID_NIK');
        $qr = $this->rows($this->db_siap, 'SELECT karyawanid FROM karyawan WHERE st_aktif = 1 AND tipe_pegawai_id = 1
            AND BINARY TRIM(nik) = BINARY ?
            ORDER BY karyawanid ASC' . ($lock ? ' LOCK IN SHARE MODE' : ''), array($nik));
        // Identity matching follows active doctors on both sides. Mapping-ID
        // ownership below still includes every employee, including inactive rows.
        if (count($qr) !== 1 || (string) $qr[0]['karyawanid'] !== (string) $employee['karyawanid']) return $this->rejected($result, 'duplicate_nik', 'DUPLICATE_NIK');
        $simrs = $this->rows($this->db_simrs, 'SELECT p.PEGAWAI_ID AS pegawai_id, p.NAMA_PEGAWAI AS nama_pegawai,
            p.AKTIF AS aktif, p.TIPE_PEGAWAI_ID AS tipe_pegawai_id FROM m_pegawai p
            WHERE p.AKTIF = 1 AND p.TIPE_PEGAWAI_ID IN (1,2,3,18,19)
            AND BINARY TRIM(p.NIK) = BINARY ? ORDER BY p.PEGAWAI_ID ASC', array($nik));
        if (!$simrs) return $this->rejected($result, 'no_match', 'NO_MATCH');
        if (count($simrs) !== 1) return $this->rejected($result, 'duplicate_nik', 'DUPLICATE_NIK');
        $candidate = $simrs[0]; $id = self::positive_id($candidate['pegawai_id']);
        if ($id === null) return $this->rejected($result, 'invalid', 'INVALID_NIK');
        $result['candidate_id'] = $id; $result['candidate_name'] = (string) $candidate['nama_pegawai'];
        if ((string) $candidate['aktif'] !== '1' || !in_array((int) $candidate['tipe_pegawai_id'], array(1, 2, 3, 18, 19), true)) return $this->rejected($result, 'simrs_not_eligible', 'SIMRS_NOT_ELIGIBLE');
        $owners = $this->rows($this->db_siap, 'SELECT karyawanid FROM karyawan WHERE PEGAWAI_ID_SIMRS = ?
            ORDER BY karyawanid ASC' . ($lock ? ' LOCK IN SHARE MODE' : ''), array($id));
        foreach ($owners as $owner) if ((string) $owner['karyawanid'] !== (string) $employee['karyawanid']) return $this->rejected($result, 'mapping_conflict', 'MAPPING_CONFLICT');
        $mapping = $employee['PEGAWAI_ID_SIMRS'];
        if ($mapping !== null && self::positive_id($mapping) !== $id) return $this->rejected($result, 'mapping_conflict', 'MAPPING_CONFLICT');
        $accounts = $this->rows($this->db_simrs, 'SELECT COUNT(DISTINCT u.USER_ID) AS total FROM m_app_user u
            INNER JOIN m_app_modul m ON m.MODUL_ID = u.MODUL_ID WHERE u.PEGAWAI_ID = ?', array($id));
        if (!$accounts || !isset($accounts[0]['total'])) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $result['accounts_count'] = (int) $accounts[0]['total'];
        $result['status'] = $mapping === null ? 'ready' : 'already_mapped'; $result['code'] = null;
        $result['message'] = $mapping === null ? 'NIK cocok dengan satu dokter SIMRS. Akun siap diverifikasi.' : 'Identitas dokter sesuai dan akun ARSITA sudah terhubung ke SIMRS.';
        return $result;
    }

    private function rejected(array $result, $status, $code)
    {
        $result['status'] = $status; $result['code'] = $code; $result['message'] = self::message($code);
        return $result;
    }

    private function require_match(array $assessment)
    {
        if ($assessment['code'] !== null) throw new UnexpectedValueException($assessment['code']);
    }

    private function item(array $employee, array $assessment)
    {
        $raw = isset($employee['nik']) && is_string($employee['nik']) ? trim($employee['nik'], ' ') : '';
        $nik = self::normalize_nik($raw);
        $labels = array('schema_missing' => 'Belum tersedia', 'invalid' => 'NIK belum valid', 'duplicate_nik' => 'NIK tidak unik',
            'no_match' => 'Tidak ditemukan', 'simrs_not_eligible' => 'SIMRS belum aktif', 'mapping_conflict' => 'Perlu diperiksa IT',
            'ready' => 'Siap diverifikasi', 'already_mapped' => 'Sudah terhubung');
        $nik_status = $raw === '' ? 'missing' : ($nik === null ? 'invalid' : ($assessment['status'] === 'duplicate_nik' ? 'duplicate' : 'valid'));
        $characters = array();
        if ($nik !== null) preg_match_all('/./us', $nik, $characters);
        $masked = $nik === null ? ($raw === '' ? '' : '********') :
            (count($characters[0]) <= 4 ? str_repeat('*', count($characters[0])) : str_repeat('*', count($characters[0]) - 4) . implode('', array_slice($characters[0], -4)));
        return array_merge(array('karyawan_id' => (int) $employee['karyawanid'], 'nama' => (string) $employee['nama'],
            'nik_masked' => $masked,
            'nik_status' => $nik_status, 'pegawai_id_simrs' => $employee['PEGAWAI_ID_SIMRS'],
            'candidate_pegawai_id' => $assessment['candidate_id'], 'candidate_nama' => $assessment['candidate_name'],
            'name_mismatch' => self::names_mismatch(isset($employee['nama']) ? $employee['nama'] : '', $assessment['candidate_name']),
            'simrs_accounts_count' => $assessment['accounts_count'], 'status' => $assessment['status'],
            'status_label' => $labels[$assessment['status']], 'message' => $assessment['message'], 'can_verify' => $assessment['status'] === 'ready'),
            $this->policy_item($employee));
    }

    private function policy_item(array $employee)
    {
        $schema = $this->local_schema();
        $exists = $schema['policy_exists'] && array_key_exists('ST_AKSES_SIMRS', $employee);
        $raw = $exists ? $employee['ST_AKSES_SIMRS'] : null;
        // Strict whitelist: zero, empty strings and unknown values need IT.
        $available = $exists && ($raw === null || $raw === 1 || $raw === '1');
        $required = $available ? $raw === null : null;
        $eligible = (string) $employee['st_aktif'] === '1' && (string) $employee['tipe_pegawai_id'] === '1';
        return array('qr_required' => $required, 'policy_version' => $available ? ($required ? 'required' : 'bypass') : null,
            'policy_available' => $available, 'can_update_policy' => $available && $eligible,
            'st_akses_simrs' => $available && !$required ? 1 : null);
    }

    /**
     * Flags clear identity name mismatches between ARSITA employee and matched SIMRS doctor.
     */
    public static function names_mismatch($arsitaName, $simrsName)
    {
        if (!is_string($arsitaName) || !is_string($simrsName)) {
            return false;
        }
        $normalize = function ($value) {
            $clean = strtolower(trim($value));
            $clean = preg_replace('/[^a-z0-9\s]/', ' ', $clean);
            $clean = preg_replace('/\b(drg?|prof|h|hj|sp\s*[a-z]{1,4}|subsp|m\s*kes|m\s*si|mars|phd|s\s*ked)\b/i', ' ', $clean);
            return trim(preg_replace('/\s+/', ' ', $clean));
        };
        $a = $normalize($arsitaName);
        $b = $normalize($simrsName);
        if ($a === '' || $b === '') {
            return false;
        }
        return $a !== $b;
    }

    private static function positive_id($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)
            && (float) $value <= 2147483647 ? (int) $value : null;
    }

    private function rows($database, $sql, array $bindings = array())
    {
        $query = $database->query($sql, $bindings);
        if (!$query) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $rows = $query->result_array();
        if (!is_array($rows)) throw new RuntimeException('SERVICE_UNAVAILABLE');
        return $rows;
    }
}
