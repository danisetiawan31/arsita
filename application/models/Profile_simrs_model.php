<?php defined('BASEPATH') or exit('No direct script access allowed');

/** SIMRS owns a doctor's SIP number; ARSITA keeps a best-effort local mirror. */
class Profile_simrs_model extends CI_Model
{
    private $db_siap;
    private $db_simrs;

    public function __construct($db_siap = null, $db_simrs = null)
    {
        parent::__construct();
        $this->db_siap = $db_siap ?: $this->connect('siap');
        $this->db_siap->db_debug = false;
        // Do not open SIMRS for a non-doctor's ordinary profile.
        $this->db_simrs = $db_simrs;
        if ($this->db_simrs) $this->db_simrs->db_debug = false;
    }

    public static function message($code)
    {
        $messages = array(
            'INVALID_INPUT' => 'Nomor SIP tidak valid. Gunakan paling banyak 60 karakter tanpa karakter kontrol.',
            'NOT_FOUND' => 'Data pegawai tidak ditemukan. Muat ulang profil atau hubungi Admin SDM.',
            'NOT_ELIGIBLE' => 'Pengaturan SIP SIMRS hanya tersedia untuk dokter ARSITA yang aktif.',
            'MAPPING_REQUIRED' => 'Akun SIMRS Anda belum terverifikasi. Harap hubungi Admin SDM untuk verifikasi akun SIMRS.',
            'MAPPING_CONFLICT' => 'Mapping akun SIMRS perlu diperiksa. Harap hubungi Admin SDM untuk verifikasi akun SIMRS.',
            'SIMRS_NOT_ELIGIBLE' => 'Data dokter SIMRS belum aktif atau belum sesuai. Harap hubungi Admin SDM.',
            'DATA_CHANGED' => 'Nomor SIP berubah sejak profil dibuka. Muat ulang profil sebelum menyimpan kembali.',
            'SERVICE_UNAVAILABLE' => 'Nomor SIP SIMRS belum dapat diakses. Muat ulang profil atau hubungi IT.',
            'SAVE_UNCERTAIN' => 'Hasil penyimpanan SIP di SIMRS belum dapat dipastikan. Muat ulang profil sebelum mencoba kembali.',
            'MIRROR_PENDING' => 'Nomor SIP sudah tersimpan di SIMRS, tetapi salinan ARSITA belum tersinkron. Simpan kembali setelah layanan tersedia.'
        );
        return isset($messages[$code]) ? $messages[$code] : $messages['SERVICE_UNAVAILABLE'];
    }

    public function doctor_sip($karyawan_id)
    {
        $result = array('doctor' => false, 'available' => false, 'number' => null, 'expected' => null,
            'message' => '', 'mirror_synced' => false);
        try {
            $id = self::positive_id($karyawan_id);
            if ($id === null) throw new RuntimeException('INVALID_INPUT');
            $employee = $this->employee($id, false);
            if (!$employee) throw new RuntimeException('NOT_FOUND');
            $result['doctor'] = (string) $employee['tipe_pegawai_id'] === '1';
            if (!$result['doctor']) return $result;
            $mapped = $this->mapping($employee, false);
            $source = $this->source($mapped, false);
            $number = self::sip_value($source['SIP'], 'SERVICE_UNAVAILABLE');
            $result['available'] = true;
            $result['number'] = $number; $result['expected'] = $number;
            $result['mirror_synced'] = $employee['nomor_sip'] === $number;
            if (!$result['mirror_synced']) $result['message'] = 'Nomor SIP diambil dari SIMRS. Salinan ARSITA belum tersinkron; simpan nomor SIP untuk menyelaraskannya.';
        } catch (Exception $exception) {
            // A failed SIP source must leave the rest of the profile usable.
            $result['message'] = self::message($exception->getMessage());
        }
        return $result;
    }

    public function save_doctor_sip($karyawan_id, $number, $expected)
    {
        $id = self::positive_id($karyawan_id);
        if ($id === null) throw new RuntimeException('INVALID_INPUT');
        $number = self::sip_value($number, 'INVALID_INPUT');
        $expected = self::sip_value($expected, 'INVALID_INPUT');
        $local_transaction = false; $remote_transaction = false;
        $source_committed = false; $commit_attempted = false; $remote = null;
        try {
            if (!$this->db_siap->trans_begin()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            $local_transaction = true;
            $employee = $this->employee($id, true);
            if (!$employee) throw new RuntimeException('NOT_FOUND');
            $mapped = $this->mapping($employee, true);
            $remote = $this->simrs();
            if (!$remote->trans_begin()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            $remote_transaction = true;
            $source = $this->source($mapped, true);
            $current = self::sip_value($source['SIP'], 'SERVICE_UNAVAILABLE');
            if ($current !== $expected) throw new RuntimeException('DATA_CHANGED');
            if ($current !== $number) {
                $condition = $expected === null ? 'SIP IS NULL' : 'BINARY SIP = BINARY ?';
                $bindings = array($number, $mapped);
                if ($expected !== null) $bindings[] = $expected;
                $saved = $remote->query('UPDATE m_pegawai SET SIP = ? WHERE PEGAWAI_ID = ?
                    AND AKTIF = 1 AND TIPE_PEGAWAI_ID IN (1,2,3,18,19) AND ' . $condition, $bindings);
                if (!$saved) throw new RuntimeException('SERVICE_UNAVAILABLE');
                if ($remote->affected_rows() !== 1) throw new RuntimeException('DATA_CHANGED');
            }
            if (!$remote->trans_status()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            // There is no distributed transaction. Never retry an uncertain
            // source commit and never write the mirror before it succeeds.
            $commit_attempted = true;
            if (!$remote->trans_commit()) throw new RuntimeException('SAVE_UNCERTAIN');
            $remote_transaction = false; $source_committed = true;

            // Re-read the local identity and guard it again in the mirror SQL.
            // It remains locked while the source transaction is committed.
            $mirror = $this->employee($id, true);
            if (!$mirror || $this->mapping($mirror, true) !== $mapped) throw new RuntimeException('DATA_CHANGED');
            if ($mirror['nomor_sip'] !== $number) {
                $saved = $this->db_siap->query('UPDATE karyawan SET nomor_sip = ? WHERE karyawanid = ?
                    AND st_aktif = 1 AND tipe_pegawai_id = 1 AND PEGAWAI_ID_SIMRS = ?', array($number, $id, $mapped));
                if (!$saved || $this->db_siap->affected_rows() !== 1) throw new RuntimeException('SERVICE_UNAVAILABLE');
            }
            if (!$this->db_siap->trans_status() || !$this->db_siap->trans_commit()) throw new RuntimeException('SERVICE_UNAVAILABLE');
            $local_transaction = false;
            return array('number' => $number, 'expected' => $number, 'mirror_synced' => true, 'warning' => null);
        } catch (Exception $exception) {
            if ($remote_transaction) $this->rollback($remote);
            if ($local_transaction) $this->rollback($this->db_siap);
            if ($source_committed) {
                return array('number' => $number, 'expected' => $number, 'mirror_synced' => false, 'warning' => self::message('MIRROR_PENDING'));
            }
            if ($commit_attempted) throw new RuntimeException('SAVE_UNCERTAIN');
            $code = $exception->getMessage();
            $known = array('INVALID_INPUT', 'NOT_FOUND', 'NOT_ELIGIBLE', 'MAPPING_REQUIRED', 'MAPPING_CONFLICT',
                'SIMRS_NOT_ELIGIBLE', 'DATA_CHANGED', 'SERVICE_UNAVAILABLE');
            throw new RuntimeException(in_array($code, $known, true) ? $code : 'SERVICE_UNAVAILABLE');
        }
    }

    private function employee($id, $lock)
    {
        $rows = $this->rows($this->db_siap, 'SELECT karyawanid, tipe_pegawai_id, st_aktif, PEGAWAI_ID_SIMRS, nomor_sip
            FROM karyawan WHERE karyawanid = ?' . ($lock ? ' FOR UPDATE' : ''), array($id));
        return count($rows) === 1 ? $rows[0] : null;
    }

    private function mapping(array $employee, $lock)
    {
        if ((string) $employee['st_aktif'] !== '1' || (string) $employee['tipe_pegawai_id'] !== '1') throw new RuntimeException('NOT_ELIGIBLE');
        if ($employee['PEGAWAI_ID_SIMRS'] === null) throw new RuntimeException('MAPPING_REQUIRED');
        $mapped = self::positive_id($employee['PEGAWAI_ID_SIMRS']);
        if ($mapped === null) throw new RuntimeException('MAPPING_CONFLICT');
        $owners = $this->rows($this->db_siap, 'SELECT karyawanid FROM karyawan WHERE PEGAWAI_ID_SIMRS = ?
            ORDER BY karyawanid ASC' . ($lock ? ' LOCK IN SHARE MODE' : ''), array($mapped));
        if (count($owners) !== 1 || (string) $owners[0]['karyawanid'] !== (string) $employee['karyawanid']) throw new RuntimeException('MAPPING_CONFLICT');
        return $mapped;
    }

    private function source($id, $lock)
    {
        $rows = $this->rows($this->simrs(), 'SELECT PEGAWAI_ID, AKTIF, TIPE_PEGAWAI_ID, SIP FROM m_pegawai
            WHERE PEGAWAI_ID = ?' . ($lock ? ' FOR UPDATE' : ''), array($id));
        if (count($rows) !== 1 || (string) $rows[0]['AKTIF'] !== '1'
            || !in_array((string) $rows[0]['TIPE_PEGAWAI_ID'], array('1', '2', '3', '18', '19'), true)) throw new RuntimeException('SIMRS_NOT_ELIGIBLE');
        return $rows[0];
    }

    private function simrs()
    {
        if (!$this->db_simrs) $this->db_simrs = $this->connect('simrs');
        $this->db_simrs->db_debug = false;
        return $this->db_simrs;
    }

    private function connect($group)
    {
        // Pass a private copy of the group to CI so connection failure cannot
        // render a fatal DB error page before db_debug is disabled.
        $groups = $this->database_groups();
        if (!isset($groups[$group]) || !is_array($groups[$group]) || empty($groups[$group]['dbdriver'])) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $parameters = $groups[$group]; $parameters['db_debug'] = false;
        if (isset($parameters['failover']) && is_array($parameters['failover'])) {
            foreach ($parameters['failover'] as &$failover) if (is_array($failover)) $failover['db_debug'] = false;
            unset($failover);
        }
        return $this->load->database($parameters, true);
    }

    protected function database_groups()
    {
        if (!defined('APPPATH')) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $file = defined('ENVIRONMENT') ? APPPATH . 'config/' . ENVIRONMENT . '/database.php' : '';
        if ($file === '' || !is_file($file)) $file = APPPATH . 'config/database.php';
        if (!is_file($file)) throw new RuntimeException('SERVICE_UNAVAILABLE');
        // Keep all connection settings inside this function; never place them
        // in the profile DTO, exception messages, logs or shared CI config.
        $db = array(); include $file;
        return is_array($db) ? $db : array();
    }

    private static function positive_id($value)
    {
        return (is_string($value) || is_int($value)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)
            && (float) $value <= 2147483647 ? (int) $value : null;
    }

    private static function sip_value($value, $error)
    {
        if ($value === null) return null;
        if (!is_string($value) || preg_match('//u', $value) !== 1 || preg_match('/[\p{Cc}\p{Cf}]/u', $value)
            || preg_match_all('/./us', $value, $unused) > 60) throw new RuntimeException($error);
        return $value;
    }

    private function rows($database, $sql, array $bindings)
    {
        $query = $database->query($sql, $bindings);
        if (!$query) throw new RuntimeException('SERVICE_UNAVAILABLE');
        $rows = $query->result_array();
        if (!is_array($rows)) throw new RuntimeException('SERVICE_UNAVAILABLE');
        return $rows;
    }

    private function rollback($database)
    {
        try { $database->trans_rollback(); } catch (Exception $ignored) { /* Preserve the primary save outcome. */ }
    }
}
