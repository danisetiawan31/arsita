<?php
// Docker only: always use simrs_access.php.example with SIMRS_ACCESS_SECRET from
// compose.yaml so a local config/simrs_access.php never leaves $config empty or leaks keys.
defined('BASEPATH') OR exit('No direct script access allowed');

require APPPATH . 'config/simrs_access.php.example';
