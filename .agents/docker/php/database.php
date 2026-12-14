<?php
// Docker only: linked as application/config/database.php inside the container.
// The client_web/api/download-slip* scripts require that file directly, so an
// environment override folder would not reach them.
defined('BASEPATH') OR exit('No direct script access allowed');

$active_group = 'default';
$query_builder = TRUE;

foreach (array('default' => 'db_absen_qr', 'siap' => 'db_karyawan_qr', 'simrs' => 'db_simrs') as $group => $name) {
	$db[$group] = array(
		'dsn'      => '',
		'hostname' => getenv('DB_HOST') ?: 'db',
		'username' => getenv('DB_USER') ?: 'absen',
		'password' => getenv('DB_PASSWORD') ?: 'absen_local',
		'database' => $name,
		'dbdriver' => 'mysqli',
		'dbprefix' => '',
		'pconnect' => FALSE,
		'db_debug' => (defined('ENVIRONMENT') && ENVIRONMENT !== 'production'),
		'cache_on' => FALSE,
		'cachedir' => '',
		'char_set' => 'utf8mb4',
		'dbcollat' => 'utf8mb4_unicode_ci',
		'swap_pre' => '',
		'encrypt'  => FALSE,
		'compress' => FALSE,
		'stricton' => FALSE,
		'failover' => array(),
		'save_queries' => TRUE,
	);
}
