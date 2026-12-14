<?php defined('BASEPATH') or exit('No direct script access allowed');

class User_model extends CI_Model {

    public function find_by_pin($pin)
    {
        $users = $this->db->get("users")->result();
        foreach($users as $u){
            if(password_verify($pin,$u->pin)){ return $u; }
        }
        return null;
    }

    public function save_token($id,$token){
        return $this->db->update("users",["token"=>$token],["id"=>$id]);
    }
}
