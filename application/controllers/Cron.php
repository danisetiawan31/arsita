<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Cron extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!is_cli()) {
            show_error('Forbidden', 403);
            exit;
        }
        $this->load->model('Attendance_model');
        date_default_timezone_set('Asia/Jakarta');
    }

    public function auto_close_shift($userid)
    {
        $this->Attendance_model->auto_close_shifts($userid);
        echo "Auto close executed";
    }
}
