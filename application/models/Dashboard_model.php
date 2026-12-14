<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Dashboard_model extends CI_Model
{
    protected $table = 'cuti'; // tabel di database default

    public function count_cuti_menunggu()
    {
        $this->db->from($this->table);
        $this->db->where('status', 'Menunggu');
        return $this->db->count_all_results();
    }
    
}
