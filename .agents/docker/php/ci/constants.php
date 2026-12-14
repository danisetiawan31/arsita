<?php
// A git clone has no config/constants.php (it holds a key), so use the template then.
defined('BASEPATH') OR exit('No direct script access allowed');

if (!is_file(APPPATH . 'config/constants.php')) {
	require_once APPPATH . 'config/constants.php.example';
}
