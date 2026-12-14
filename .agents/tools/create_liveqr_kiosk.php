<?php
/**
 * CLI-only helper to provision a LiveQR kiosk screen key in db_absen_qr.liveqr_kiosks.
 *
 * Usage: php .agents/tools/create_liveqr_kiosk.php "Lobby Utama"
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$name = isset($argv[1]) ? trim((string) $argv[1]) : '';
if ($name === '') {
    fwrite(STDERR, "Usage: php .agents/tools/create_liveqr_kiosk.php \"Nama Kiosk\"\n");
    exit(1);
}

define('BASEPATH', true);
define('ENVIRONMENT', getenv('CI_ENV') ?: 'production');

$root = dirname(__DIR__, 2);
require_once $root . '/application/config/database.php';
require_once $root . '/application/libraries/Liveqr_kiosk_auth.php';

$rawKey = bin2hex(random_bytes(24));
$keyHash = Liveqr_kiosk_auth::hash_kiosk_key($rawKey);

$cfg = $db['default'];
$conn = new mysqli($cfg['hostname'], $cfg['username'], $cfg['password'], $cfg['database']);
if ($conn->connect_error) {
    fwrite(STDERR, "DB connection failed.\n");
    exit(1);
}
$conn->set_charset('utf8mb4');

$stmt = $conn->prepare("INSERT INTO liveqr_kiosks (name, key_hash, is_active) VALUES (?, ?, 1)");
if (!$stmt) {
    fwrite(STDERR, "Prepare failed.\n");
    exit(1);
}
$stmt->bind_param('ss', $name, $keyHash);
if (!$stmt->execute()) {
    fwrite(STDERR, "Insert failed.\n");
    exit(1);
}

$kioskId = $stmt->insert_id;
$stmt->close();
$conn->close();

echo "Kiosk created: id={$kioskId}, name={$name}\n";
echo "Kiosk key (save now, shown once): {$rawKey}\n";
