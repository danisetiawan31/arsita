<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Ends the Android app's logins of one employee.
 *
 * The Android API (a separate service) keeps its own sessions in the table
 * `android_sessions` of the attendance database. A PIN change, a deactivation or a device
 * reset made here must end them too, or an old session keeps working until it expires.
 *
 * Safe where the table does not exist (a database not yet migrated, see 008_android_api.sql): it does nothing.
 * It never throws, because the admin or employee action that called it must not fail
 * because of it; a failure is written to the log.
 */
class Android_sessions
{
    private $db;

    public function __construct($params = array())
    {
        $this->db = isset($params['db']) ? $params['db'] : null;
    }

    private function connection()
    {
        if ($this->db) {
            return $this->db;
        }
        $ci = &get_instance();
        return $ci->db;
    }

    /**
     * @param int|string $karyawanId
     * @return int number of sessions ended
     */
    public function revoke($karyawanId)
    {
        $id = (int) $karyawanId;
        if ($id <= 0) {
            return 0;
        }
        try {
            $db = $this->connection();
            if (!$db->table_exists('android_sessions')) {
                return 0;
            }
            $db->query(
                'UPDATE android_sessions SET revoked_at = NOW() WHERE karyawan_id = ? AND revoked_at IS NULL',
                array($id)
            );
            return (int) $db->affected_rows();
        } catch (Throwable $e) {
            log_message('error', 'Android sessions were not revoked for karyawan ' . $id . ': ' . get_class($e));
            return 0;
        }
    }
}
