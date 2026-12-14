<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'third_party/PhpSpreadsheet/autoload.php';

class Excel extends \PhpOffice\PhpSpreadsheet\Spreadsheet
{
    public function __construct()
    {
        parent::__construct();
    }
}
