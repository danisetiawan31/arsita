<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// The server runs Windows (case-insensitive). Links say master_karyawan but the
// file is Master_Karyawan.php, which CodeIgniter cannot find on Linux.
$route['admin/master_karyawan'] = 'admin/Master_Karyawan';
$route['admin/master_karyawan/(.+)'] = 'admin/Master_Karyawan/$1';
