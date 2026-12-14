<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * CLI bootstrap helper for one-time admin MFA activation codes (F6).
 *
 * Replaces the old "nobody enrolled yet" web bypass with an explicit local CLI
 * token issuer that expires in 24 hours and is stored hashed (SHA-256) in `users`.
 */
class ArsitaMfaBootstrap
{
    public static function loadDbConfig($repoDir)
    {
        if (!defined('BASEPATH')) {
            define('BASEPATH', $repoDir . '/system/');
        }
        if (!defined('ENVIRONMENT')) {
            define('ENVIRONMENT', getenv('CI_ENV') ?: 'production');
        }
        $envFile = $repoDir . '/application/config/' . ENVIRONMENT . '/database.php';
        $defFile = $repoDir . '/application/config/database.php';
        $db = [];
        if (is_file($envFile)) {
            include $envFile;
        } elseif (is_file($defFile)) {
            include $defFile;
        }
        if (empty($db['default'])) {
            throw new RuntimeException('Database configuration not found.');
        }
        return $db['default'];
    }

    public static function issueForUsername(mysqli $conn, $username, $resetMfa = false, $ttlSeconds = 86400)
    {
        $colCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'mfa_enroll_token_hash'");
        if (!$colCheck || $colCheck->num_rows === 0) {
            throw new RuntimeException('Missing mfa_enroll_token_hash column on users table. Apply database/phase3_auth_security_absen.sql first.');
        }

        $stmt = $conn->prepare('SELECT id, username, role, mfa_enabled FROM users WHERE username = ? LIMIT 1');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $res = $stmt->get_result();
        $user = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$user) {
            throw new RuntimeException('User not found: ' . $username);
        }

        $rawToken = strtoupper(bin2hex(random_bytes(8)));
        $hash = hash('sha256', $rawToken);
        $expiresAt = date('Y-m-d H:i:s', time() + (int) $ttlSeconds);
        $userId = (int) $user['id'];

        if ($resetMfa) {
            $upd = $conn->prepare('UPDATE users SET mfa_enabled = 0, mfa_secret = NULL, last_otp_step = NULL, mfa_enroll_token_hash = ?, mfa_enroll_expires_at = ? WHERE id = ?');
            $upd->bind_param('ssi', $hash, $expiresAt, $userId);
        } else {
            $upd = $conn->prepare('UPDATE users SET mfa_enroll_token_hash = ?, mfa_enroll_expires_at = ? WHERE id = ?');
            $upd->bind_param('ssi', $hash, $expiresAt, $userId);
        }

        if (!$upd || !$upd->execute()) {
            throw new RuntimeException('Failed updating MFA activation token.');
        }
        $upd->close();

        return [
            'user_id'    => $userId,
            'username'   => $user['username'],
            'role'       => $user['role'],
            'token'      => $rawToken,
            'expires_at' => $expiresAt,
        ];
    }
}

if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $opts = getopt('', ['username:', 'reset', 'ttl:']);
    $username = trim((string) ($opts['username'] ?? ''));
    $resetMfa = array_key_exists('reset', $opts);
    $ttl = isset($opts['ttl']) ? max(300, (int) $opts['ttl']) : 86400;

    if ($username === '') {
        fwrite(STDERR, "Usage: php mfa_bootstrap.php --username <admin_username> [--reset] [--ttl 86400]\n");
        exit(2);
    }

    try {
        $cfg = ArsitaMfaBootstrap::loadDbConfig(dirname(__DIR__, 2));
        $conn = @new mysqli(
            $cfg['hostname'] ?? '127.0.0.1',
            $cfg['username'] ?? '',
            $cfg['password'] ?? '',
            $cfg['database'] ?? '',
            isset($cfg['port']) ? (int) $cfg['port'] : 3306
        );
        if ($conn->connect_errno) {
            throw new RuntimeException('Database connection failed: ' . $conn->connect_error);
        }
        $issued = ArsitaMfaBootstrap::issueForUsername($conn, $username, $resetMfa, $ttl);
        $conn->close();

        echo "MFA activation code issued (valid until {$issued['expires_at']}):\n";
        echo "  Username : {$issued['username']} (role: {$issued['role']})\n";
        echo "  Code     : {$issued['token']}\n";
        echo "Keep this one-time code confidential and deliver it directly to the account holder.\n";
    } catch (Throwable $e) {
        fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
