<?php
/**
 * CLI-only helper to backfill karyawan.pin (bcrypt) and karyawan.pin_sha256
 * from legacy karyawan.mpin values.
 *
 * Usage: php .agents/tools/backfill_employee_pins.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

define('BASEPATH', true);
define('ENVIRONMENT', getenv('CI_ENV') ?: 'production');

$root = dirname(__DIR__, 2);
require_once $root . '/application/config/database.php';

$cfg = $db['siap'];
$conn = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password'], $cfg['database']);
if ($conn->connect_error) {
    fwrite(STDERR, "DB connection failed.\n");
    exit(1);
}
$conn->set_charset('utf8mb4');

$res = $conn->query("SELECT karyawanid, mpin FROM karyawan WHERE mpin IS NOT NULL AND mpin <> '' AND (pin IS NULL OR pin = '')");
if (!$res) {
    fwrite(STDERR, "Query failed.\n");
    exit(1);
}

$stmt = $conn->prepare("UPDATE karyawan SET pin = ?, pin_sha256 = ? WHERE karyawanid = ?");
if (!$stmt) {
    fwrite(STDERR, "Prepare failed.\n");
    exit(1);
}

$updated = 0;
while ($row = $res->fetch_assoc()) {
    $mpin = (string) $row['mpin'];
    $id = (int) $row['karyawanid'];
    if ($mpin === '') {
        continue;
    }
    $bcrypt = password_hash($mpin, PASSWORD_DEFAULT);
    $shaPin = hash('sha256', $mpin);
    $stmt->bind_param('ssi', $bcrypt, $shaPin, $id);
    if ($stmt->execute()) {
        $updated++;
    }
}

$stmt->close();
$conn->close();

echo "Backfilled {$updated} employee PIN rows.\n";
