<?php
// Docker only: linked as application/config/development/, merged over config.php.
defined('BASEPATH') OR exit('No direct script access allowed');

// Follow whatever localhost address and port the browser used.
$host = isset($_SERVER['HTTP_HOST']) && preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $_SERVER['HTTP_HOST'])
	? $_SERVER['HTTP_HOST'] : 'localhost';
// HTTPS arrives through the LAN listener (lan/nginx.conf).
$scheme = (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
$config['base_url'] = $scheme . '://' . $host . '/';
$config['cookie_secure'] = FALSE;
$config['log_threshold'] = 1;
