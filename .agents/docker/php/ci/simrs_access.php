<?php
// A git clone has no config/simrs_access.php (it holds a secret), so use the template
// then. It reads SIMRS_ACCESS_SECRET from compose.yaml.
defined('BASEPATH') OR exit('No direct script access allowed');

if (!is_file(APPPATH . 'config/simrs_access.php')) {
	require APPPATH . 'config/simrs_access.php.example';
}
