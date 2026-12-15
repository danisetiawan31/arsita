<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Standalone offline tests for Phase 6 production hardening defaults, logging,
// error suppression, security headers, CORS restrictions, and DB least privilege.

define('BASEPATH', __DIR__);
define('FCPATH', dirname(__DIR__, 2) . '/');
define('APPPATH', FCPATH . 'application/');

$p6_assertions = 0;
function p6_check($condition, $message)
{
    global $p6_assertions;
    $p6_assertions++;
    if (!$condition) {
        throw new Exception('FAIL: ' . $message);
    }
}

// 1. Default ENVIRONMENT = 'production'
$indexSrc = file_get_contents(FCPATH . 'index.php');
p6_check(strpos($indexSrc, "isset(\$_SERVER['CI_ENV']) ? \$_SERVER['CI_ENV'] : 'production'") !== false,
    'index.php defaults ENVIRONMENT to production');
p6_check(strpos(file_get_contents(FCPATH . '.agents/docker/compose.yaml'), 'CI_ENV: development') !== false,
    'Docker compose sets CI_ENV: development so local development overrides keep loading');

foreach ([
    'client_web/api/download-slip/index.php',
    'client_web/api/download-slip-pns/index.php',
    'client_web/api/download-slip-thl/index.php',
] as $script) {
    $src = file_get_contents(FCPATH . $script);
    p6_check(strpos($src, "define('ENVIRONMENT', 'development')") === false
        && strpos($src, "getenv('CI_ENV') ?: 'production'") !== false,
        "{$script} does not force ENVIRONMENT to development");
    p6_check(strpos($src, '[ARSITA slip] download') !== false && strpos($src, '$sig') !== false,
        "{$script} logs slip downloads without exposing signature in log format");
}

// 2. display_errors / exception message leaks removed
$attSrc = file_get_contents(APPPATH . 'controllers/api/Attendance.php');
p6_check(strpos($attSrc, "ini_set('display_errors'") === false, 'Attendance.php does not enable display_errors');

foreach (['Upload_slipgaji.php', 'Upload_slipgaji_pns.php', 'Upload_slipgaji_thl.php'] as $uc) {
    $src = file_get_contents(APPPATH . 'controllers/admin/' . $uc);
    p6_check(strpos($src, 'echo $e->getMessage()') === false && strpos($src, 'die($this->upload->display_errors') === false,
        "{$uc} does not print raw upload errors or exceptions to client");
}

// 3. Hardened config.php defaults & CORS restrictions
$config = [];
include APPPATH . 'config/config.php';
p6_check(($config['cookie_httponly'] ?? false) === true, 'config.php enables cookie_httponly');
p6_check(($config['sess_regenerate_destroy'] ?? false) === true, 'config.php enables sess_regenerate_destroy');
p6_check(($config['log_threshold'] ?? 0) >= 1, 'config.php sets log_threshold >= 1');
p6_check(is_array($config['cors_allowed_origins'] ?? null) && count($config['cors_allowed_origins']) > 0,
    'config.php defines cors_allowed_origins allowlist');

$authSrc = file_get_contents(APPPATH . 'controllers/api/Auth.php');
p6_check(strpos($authSrc, 'Access-Control-Allow-Origin:*') === false
    && strpos($authSrc, 'cors_allowed_origins') !== false,
    'Auth.php restricts Access-Control-Allow-Origin instead of wildcard *');

// 4. Security headers (.htaccess + Docker nginx)
$htSrc = file_get_contents(FCPATH . '.htaccess');
p6_check(!preg_match('/^\s*Header\s[^\n]*Strict-Transport-Security/mi', $htSrc),
    '.htaccess does not send HSTS (it would apply to every other site on the same host name)');
p6_check(strpos($htSrc, 'Content-Security-Policy-Report-Only') !== false,
    '.htaccess sends Content-Security-Policy-Report-Only header');

$ngDefault = file_get_contents(FCPATH . '.agents/docker/nginx/default.conf');
p6_check(strpos($ngDefault, 'Content-Security-Policy-Report-Only') !== false,
    'Docker nginx default.conf includes Content-Security-Policy-Report-Only header');

$ngLan = file_get_contents(FCPATH . '.agents/docker/lan/nginx.conf');
p6_check(strpos($ngLan, 'Strict-Transport-Security') !== false,
    'Docker LAN TLS nginx.conf includes HSTS header');

// 5. Least-privilege DB SQL
$sqlSrc = file_get_contents(FCPATH . 'database/phase6_db_least_privilege.sql');
p6_check(strpos($sqlSrc, 'GRANT SELECT ON `db_simrs`.*') !== false
    && strpos($sqlSrc, 'GRANT UPDATE (`SIP`) ON `db_simrs`.`m_pegawai`') !== false
    && strpos($sqlSrc, 'GRANT UPDATE ON `db_simrs`.*') === false
    && strpos($sqlSrc, 'REVOKE ALL PRIVILEGES ON `db_simrs`.*') === false,
    'Least-privilege SQL grants read access on db_simrs plus column-scoped UPDATE(SIP) on m_pegawai without failing pre-create REVOKE');

echo "OK: {$p6_assertions} Phase 6 assertions passed.\n";
