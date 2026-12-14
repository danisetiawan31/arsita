<?php
// Run separately: php -n tests/simrs_access/simrs_login.test.php [SIMRS source root]
// Uses only source files, synthetic account fixtures, an in-memory session handler
// and fake database collaborators. It never includes the application DB config.
if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit;
}
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
session_set_save_handler(
    function () { return true; },
    function () { return true; },
    function ($id) { return ''; },
    function ($id, $data) { return true; },
    function ($id) { return true; },
    function ($max) { return 0; }
);
session_id('simrs-login-memory-fixture');
session_start();
define('ARSITA_QR_ENTRY', true);
$simrs_source_root = isset($argv[1]) ? $argv[1] : getenv('SIMRS_SOURCE_ROOT');
if (!$simrs_source_root) {
    $simrs_source_root = '//192.168.1.2/htdocs/nsimrs_dev';
}
require $simrs_source_root . '/shared/arsita_qr.php';
if (!class_exists('PDO')) {
    class PDO { const FETCH_ASSOC = 2; }
}

class SimrsLoginTestStatement
{
    public $database;
    public $sql;
    public $rows;
    public $index = 0;
    public function __construct($database, $sql, $rows)
    {
        $this->database = $database;
        $this->sql = $sql;
        $this->rows = $rows;
    }
    public function execute($parameters)
    {
        $this->database->executed[] = array($this->sql, $parameters);
        return true;
    }
    public function fetchAll($mode) { return $this->rows; }
    public function fetch($mode)
    {
        return isset($this->rows[$this->index]) ? $this->rows[$this->index++] : false;
    }
}

class SimrsLoginTestDatabase
{
    public $user;
    public $executed = array();
    public function prepare($sql)
    {
        $rows = strpos($sql, 'FROM m_app_user') !== false && strpos($sql, 'NAMA_MENU') === false ?
            array($this->user) : array();
        return new SimrsLoginTestStatement($this, $sql, $rows);
    }
}

class SimrsLoginCancelStatement
{
    public $connection;
    public function __construct($connection) { $this->connection = $connection; }
    public function execute($parameters)
    {
        $this->connection->parameters = $parameters;
        if ($this->connection->fail) {
            throw new Exception('synthetic transaction failure');
        }
        return true;
    }
}

class SimrsLoginCancelConnection
{
    public $sql = '';
    public $parameters = array();
    public $begun = 0;
    public $committed = 0;
    public $rolled_back = 0;
    public $fail = false;
    public function beginTransaction() { $this->begun++; }
    public function inTransaction() { return $this->begun > $this->committed + $this->rolled_back; }
    public function prepare($sql)
    {
        $this->sql = $sql;
        return new SimrsLoginCancelStatement($this);
    }
    public function commit() { $this->committed++; }
    public function rollBack() { $this->rolled_back++; }
}

$pdo = new SimrsLoginTestDatabase();
$simrs_fixture = array(
    'USER_ID' => '101', 'NAMA_USER' => 'fixture', 'PEGAWAI_ID' => '202',
    'NAMA_PEGAWAI' => 'Fixture', 'KUNCI' => md5('fixture-only'), 'MODUL_ID' => '3',
    'UNIT_ID' => '0', 'RUANG_ID' => '77', 'NAMA_MODUL' => 'Fixture Module',
    'NAMA_UNIT' => null, 'NAMA_RUANG' => null, 'KELAS_RAWAT' => null, 'BANGSAL' => null,
    'ADMIN' => null, 'EKSEKUTIF' => null, 'TIPE_PEGAWAI_ID' => '6', 'AKTIF' => '0'
);
$pdo->user = $simrs_fixture;
$simrs_checks = array();
$simrs_checks['optional zero preserved'] = arsita_qr_id('0', true, true) === 0;
$simrs_checks['optional null preserved'] = arsita_qr_id(null, true, true) === null;
$simrs_checks['zero access flag follows location-required policy'] =
    arsita_qr_flag('0') === null && arsita_qr_flag(0) === null;
$simrs_checks['only exact one bypasses location'] = arsita_qr_flag('1') === 1 && arsita_qr_flag(null) === null;
try {
    arsita_qr_id(array());
    $simrs_checks['non-scalar ID rejected'] = false;
} catch (ArsitaQrException $e) {
    $simrs_checks['non-scalar ID rejected'] = true;
}
try {
    arsita_qr_flag(true);
    $simrs_checks['malformed access flag rejected'] = false;
} catch (ArsitaQrException $e) {
    $simrs_checks['malformed access flag rejected'] = true;
}
$simrs_injection_fixture = "fixture' OR '1'='1";
arsita_qr_authenticate($simrs_injection_fixture, md5('fixture-only'));
$simrs_last_query = $pdo->executed[count($pdo->executed) - 1];
$simrs_checks['credentials passed as prepared parameters'] =
    strpos($simrs_last_query[0], $simrs_injection_fixture) === false &&
    $simrs_last_query[1][':username'] === $simrs_injection_fixture;
$simrs_checks['source room ID selected before optional join'] =
    strpos($simrs_last_query[0], 'u.RUANG_ID AS RUANG_ID') !== false;

$_SESSION['ARSITA_QR_REQUIRED'] = true;
arsita_qr_finish_login($simrs_fixture);
$simrs_checks['ordinary staff retains original successful login'] =
    isset($_SESSION['SES_SIMRS_REG'], $_SESSION['SES_SIMRS_MENU']) && !isset($_SESSION['ARSITA_QR_PENDING']);
$simrs_checks['ordinary staff clears doctor gate'] = !isset($_SESSION['ARSITA_QR_REQUIRED']);
$simrs_checks['session preserves source zero and unresolved room'] =
    $_SESSION['SES_SIMRS_RUANG_ID'] === '77' && $_SESSION['SES_SIMRS_UNIT_ID'] === '0';
$simrs_checks['session retains selected account ID'] = $_SESSION['SES_SIMRS_USER_ID'] === '101';
$simrs_executed_before_repeat = count($pdo->executed);
try {
    arsita_qr_finish_login($simrs_fixture);
} catch (ArsitaQrException $e) {
}
$simrs_checks['completed login does not repeat audit insert'] = count($pdo->executed) === $simrs_executed_before_repeat;

$_SESSION = array('SES_SIMRS_REG' => $simrs_fixture['KUNCI'], 'SES_SIMRS_NAMA_USER' => 'fixture',
    'SES_SIMRS_TIPE_PEGAWAI' => '1', 'SES_SIMRS_MENU' => '[]');
$simrs_fixture['TIPE_PEGAWAI_ID'] = '1';
$simrs_fixture['AKTIF'] = '1';
$pdo->user = $simrs_fixture;
$_REQUEST = array();
$_GET = array('skip_login' => '1');
$_SERVER['REQUEST_METHOD'] = 'GET';
// Deliberately omit bridge settings: denial occurs before any PDO connection.
foreach (array('hostname_14', 'database_14', 'username_14', 'password_14') as $simrs_key) {
    unset($GLOBALS[$simrs_key]);
}
arsita_qr_guard();
$simrs_checks['old doctor without mapping cannot retain application session'] =
    !isset($_SESSION['SES_SIMRS_REG']) && !isset($_SESSION['SES_SIMRS_MENU']);
$simrs_index_source = file_get_contents($simrs_source_root . '/index.php');
$simrs_guard_position = strpos($simrs_index_source, 'arsita_qr_guard();');
$simrs_skip_position = strpos($simrs_index_source, '$skip_login = false;');
$simrs_checks['recognized doctor cannot bypass gate with skip_login'] =
    !empty($_SESSION['ARSITA_QR_REQUIRED']) &&
    $simrs_guard_position !== false && $simrs_skip_position !== false &&
    $simrs_guard_position < $simrs_skip_position &&
    strpos($simrs_index_source, 'empty($_SESSION[\'ARSITA_QR_REQUIRED\'])') !== false;
$simrs_checks['unmapped doctor receives IT notification'] =
    isset($_SESSION['ARSITA_QR_MESSAGE']) && strpos($_SESSION['ARSITA_QR_MESSAGE'], 'IT') !== false;

$_SESSION = array('SES_SIMRS_USER_ID' => '101', 'SES_SIMRS_NAMA_USER' => 'fixture',
    'SES_SIMRS_PEGAWAI_ID' => '202', 'SES_SIMRS_MODUL_ID' => '3',
    'SES_SIMRS_UNIT_ID' => '0', 'SES_SIMRS_RUANG_ID' => '77');
$_SESSION['ARSITA_QR_GRANT'] = array('context' => arsita_qr_context($simrs_fixture), 'expires_at' => time() + 30);
$simrs_checks['approved grant matches original account context'] = arsita_qr_grant_valid();
$_SESSION['SES_SIMRS_RUANG_ID'] = '78';
$simrs_checks['changing room invalidates grant'] = !arsita_qr_grant_valid();

$simrs_matrix = arsita_qr_matrix(str_repeat('fixture-qr-no-personal-data-', 40));
$simrs_checks['large QR matrix is square'] = count($simrs_matrix) === strlen($simrs_matrix[0]);
$simrs_checks['large QR matrix contains only binary cells'] = preg_match('/^[01]+$/D', implode('', $simrs_matrix)) === 1;
$simrs_checks['QR rendering disables disk caches and logs'] = QR_CACHEABLE === false && QR_LOG_DIR === false;

$simrs_legacy_nonces = array();
for ($simrs_i = 0; $simrs_i < 100; $simrs_i++) {
    $simrs_legacy_nonces[] = arsita_qr_keyed_random_hex(12, str_repeat('a', 64));
}
$simrs_checks['legacy keyed RNG produces 100 distinct nonces'] = count(array_unique($simrs_legacy_nonces)) === 100;
$simrs_checks['legacy nonce format is 24 lowercase hex digits'] =
    preg_match('/^(?:[a-f0-9]{24}){100}$/D', implode('', $simrs_legacy_nonces)) === 1;
$simrs_checks['legacy login reference format is 64 hex digits'] =
    strlen(arsita_qr_keyed_random_hex(32, str_repeat('b', 64))) === 64;
$simrs_checks['login token bootstrap remains available'] = strlen(arsita_qr_login_token()) >= 40;
try {
    arsita_qr_keyed_random_hex(12, '');
    $simrs_checks['legacy RNG fails closed without private key'] = false;
} catch (ArsitaQrException $e) {
    $simrs_checks['legacy RNG fails closed without private key'] = true;
}
try {
    arsita_qr_keyed_random_hex(33, str_repeat('a', 64));
    $simrs_checks['oversized keyed RNG request rejected'] = false;
} catch (ArsitaQrException $e) {
    $simrs_checks['oversized keyed RNG request rejected'] = true;
}

$simrs_cancel_success = new SimrsLoginCancelConnection();
$simrs_cancel_ids = array();
for ($simrs_cancel_i = 1; $simrs_cancel_i <= 50; $simrs_cancel_i++) { $simrs_cancel_ids[] = $simrs_cancel_i; }
arsita_qr_expire_nonces(array('nonce_ids' => $simrs_cancel_ids), $simrs_cancel_success);
$simrs_checks['cancel expiry transaction commits'] = $simrs_cancel_success->begun === 1 &&
    $simrs_cancel_success->committed === 1 && $simrs_cancel_success->rolled_back === 0;
$simrs_checks['cancel nonce IDs are bound and bounded'] = count($simrs_cancel_success->parameters) === 32 &&
    min($simrs_cancel_success->parameters) === 19 && max($simrs_cancel_success->parameters) === 50;
$simrs_checks['cancel expires unused QR without recording scan'] =
    strpos($simrs_cancel_success->sql, 'SET expired_at = NOW()') !== false &&
    strpos($simrs_cancel_success->sql, 'used_at IS NULL') !== false &&
    strpos($simrs_cancel_success->sql, 'SET used_at') === false;
$simrs_cancel_failure = new SimrsLoginCancelConnection();
$simrs_cancel_failure->fail = true;
try {
    arsita_qr_expire_nonces(array('nonce_ids' => array(1)), $simrs_cancel_failure);
} catch (Exception $e) {
}
$simrs_checks['cancel failure rolls back transaction'] = $simrs_cancel_failure->begun === 1 &&
    $simrs_cancel_failure->committed === 0 && $simrs_cancel_failure->rolled_back === 1;

session_write_close();
$simrs_failed = array();
foreach ($simrs_checks as $simrs_name => $simrs_passed) {
    if (!$simrs_passed) {
        $simrs_failed[] = $simrs_name;
    }
}
echo json_encode(array('passed' => count($simrs_checks) - count($simrs_failed),
    'total' => count($simrs_checks), 'failed' => $simrs_failed,
    'qr_matrix_size' => count($simrs_matrix))) . PHP_EOL;
exit($simrs_failed ? 1 : 0);
