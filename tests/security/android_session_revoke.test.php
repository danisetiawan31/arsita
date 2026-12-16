<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASEPATH', dirname(__DIR__, 2) . '/system/');
define('APPPATH', dirname(__DIR__, 2) . '/application/');

$pass = 0;
$fail = 0;
function check($cond, $msg)
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$msg}\n");
    }
}

$logged = [];
function log_message($level, $message)
{
    global $logged;
    $logged[] = $level . ': ' . $message;
}

require APPPATH . 'libraries/Android_sessions.php';

class FakeDb
{
    public $tables;
    public $queries = [];
    public $affected = 2;
    public $explode = false;

    public function __construct(array $tables)
    {
        $this->tables = $tables;
    }
    public function table_exists($name)
    {
        return in_array($name, $this->tables, true);
    }
    public function query($sql, $binds = [])
    {
        if ($this->explode) {
            throw new RuntimeException('database is gone');
        }
        $this->queries[] = [$sql, $binds];
    }
    public function affected_rows()
    {
        return $this->affected;
    }
}

// 1. The table exists: one UPDATE, for this employee, only sessions that are still open.
$db = new FakeDb(['android_sessions']);
$n = (new Android_sessions(['db' => $db]))->revoke('136');
check($n === 2, 'returns the number of sessions ended');
check(count($db->queries) === 1, 'one statement');
check(strpos($db->queries[0][0], 'UPDATE android_sessions SET revoked_at = NOW()') === 0, 'sets revoked_at');
check(strpos($db->queries[0][0], 'revoked_at IS NULL') !== false, 'touches only open sessions');
check($db->queries[0][1] === [136], 'bound to the employee id as an integer');
check(strpos($db->queries[0][0], '136') === false, 'the id is a bind, not part of the SQL');

// 2. The table does not exist (database not yet migrated): nothing runs.
$db = new FakeDb(['user_devices']);
check((new Android_sessions(['db' => $db]))->revoke(5) === 0 && $db->queries === [], 'no table, no query');

// 3. A bad id is ignored.
$db = new FakeDb(['android_sessions']);
$lib = new Android_sessions(['db' => $db]);
check($lib->revoke(0) === 0 && $lib->revoke('abc') === 0 && $lib->revoke(-3) === 0 && $db->queries === [], 'ids <= 0 are ignored');

// 4. A database error never reaches the caller and is logged without the message text.
$db = new FakeDb(['android_sessions']);
$db->explode = true;
$logged = [];
$result = (new Android_sessions(['db' => $db]))->revoke(7);
check($result === 0, 'a failure returns 0 instead of throwing');
check(count($logged) === 1 && strpos($logged[0], 'karyawan 7') !== false && strpos($logged[0], 'database is gone') === false,
    'failure is logged with the employee id and without the driver message');

// 5. The four places that end a login call it, and only after the change succeeded.
$read = function ($path) {
    return file_get_contents(APPPATH . $path);
};
$karyawan = $read('models/Karyawan_model.php');
check(preg_match('/function reset_pin.*?if \(\$ok\) \{.*?Android_sessions.*?->revoke\(\$userId\)/s', $karyawan) === 1,
    'API PIN change revokes after a successful update');

$master = $read('models/master/Master_karyawan_model.php');
check(preg_match('/function update\(.*?if \(\$ok && \(!empty\(\$data\[\'pin\'\]\).*?st_aktif.*?=== 0\)\)\) \{.*?revoke_android_sessions/s', $master) === 1,
    'admin edit revokes on a new PIN or on deactivation');
check(preg_match('/function soft_delete\(.*?if \(\$ok\) \{.*?revoke_android_sessions/s', $master) === 1,
    'deactivate button revokes');

$device = $read('models/Device_model.php');
check(preg_match('/function delete_by_karyawan\(.*?if \(\$ok\) \{.*?Android_sessions.*?->revoke\(\$karyawanId\)/s', $device) === 1,
    'device reset revokes');

// 6. Names match exactly (the server is Windows but other systems are case-sensitive).
check(is_file(APPPATH . 'libraries/Android_sessions.php'), 'library file name matches the class name');

echo $fail === 0 ? "OK: {$pass} assertions passed\n" : "FAILED: {$fail} of " . ($pass + $fail) . "\n";
exit($fail === 0 ? 0 : 1);
