<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Allowed length of an employee PIN (digits only).
 *
 * The default is 6 for both. Raise pin_max_length only after the employee database column
 * karyawan.mpin is wide enough on every server (it is 8 wide on the develop database) and the
 * mobile app and the Rust API read the same numbers. Existing PINs keep working when the
 * limits change; only a new or changed PIN is checked.
 *
 * Library Pin_policy ignores impossible values (minimum below 6, maximum below the minimum
 * or above 20) and uses 6 and 6 instead. If this file is missing, 6 and 6 apply.
 */
$config['pin_min_length'] = 6;
$config['pin_max_length'] = 6;
