<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Admin page for the keys of the QR display screens (table liveqr_kiosks), by location
 * (table attendance_locations): add a location, create / disable / enable a key, and
 * turn the current browser into a screen. A key works for its own location only.
 * Only a keyed hash of each key is stored; the key itself is shown once, on creation.
 */
class Kiosk_keys extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        if (!$this->session->userdata('login') || !$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }

        $this->load->library('Liveqr_kiosk_auth');
        $this->load->config('qr_config');
        // while screen keys are off there is nothing to manage; stored keys stay for later
        if (!Liveqr_kiosk_auth::keys_required($this->config->item('liveqr_require_key'))) {
            redirect('admin/dashboard');
        }
        $this->load->database();
        date_default_timezone_set('Asia/Jakarta');
    }

    public function index()
    {
        $ready = $this->db->field_exists('location_id', 'liveqr_kiosks');
        $locations = $ready ? $this->db->order_by('is_active', 'desc')->order_by('name', 'asc')->get('attendance_locations')->result() : array();
        $byLocation = array();
        $orphans = array();
        foreach ($ready ? $this->db->order_by('id', 'asc')->get('liveqr_kiosks')->result() : array() as $kiosk) {
            if (empty($kiosk->location_id)) {
                $orphans[] = $kiosk;
            } else {
                $byLocation[(int) $kiosk->location_id][] = $kiosk;
            }
        }
        $known = array();
        foreach ($locations as $l) {
            $known[(int) $l->id] = true;
        }
        foreach ($byLocation as $locationId => $rows) {
            if (!isset($known[$locationId])) {   // the location was removed
                $orphans = array_merge($orphans, $rows);
            }
        }

        $this->load->view('admin/kiosk_keys_view', array(
            'ready'       => $ready,
            'locations'   => $locations,
            'by_location' => $byLocation,
            'orphans'     => $orphans,
            'new_key'     => $this->session->flashdata('kiosk_new_key'),
            'message'     => $this->session->flashdata('kiosk_message'),
        ));
    }

    public function add_location()
    {
        $this->post_only();

        $name = trim((string) $this->input->post('name', false));
        $lat = $this->input->post('lat');
        $lng = $this->input->post('lng');
        $radius = $this->input->post('radius');
        if ($name === '' || strlen($name) > 150) {
            return $this->back('Nama lokasi wajib diisi (maksimal 150 karakter).');
        }
        if (!is_numeric($lat) || !is_numeric($lng) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return $this->back('Latitude (-90 sampai 90) dan longitude (-180 sampai 180) harus berupa angka.');
        }
        if (!ctype_digit((string) $radius) || (int) $radius < 1 || (int) $radius > 5000) {
            return $this->back('Radius harus bilangan bulat 1 sampai 5000 meter.');
        }

        $this->db->insert('attendance_locations', array(
            'name' => $name, 'lat' => (float) $lat, 'lng' => (float) $lng, 'radius' => (int) $radius, 'is_active' => 1,
        ));
        log_message('info', 'Admin ' . (int) $this->session->userdata('admin_id') . ' added location ' . (int) $this->db->insert_id());
        $this->back('Lokasi "' . $name . '" ditambahkan. Buat kunci untuk layarnya di bawah.');
    }

    /** A key for one location. */
    public function create()
    {
        $this->post_only();

        $name = trim((string) $this->input->post('name', false));
        $location = $this->db->get_where('attendance_locations', array(
            'id' => (int) $this->input->post('location_id'), 'is_active' => 1))->row();
        if (!$location) {
            return $this->back('Lokasi tidak ditemukan atau tidak aktif.');
        }
        if ($name === '' || strlen($name) > 100) {
            return $this->back('Nama layar wajib diisi (maksimal 100 karakter).');
        }

        $key = Liveqr_kiosk_auth::generate_key();
        $hash = Liveqr_kiosk_auth::hash_kiosk_key($key, (string) $this->config->item('qr_secret'));
        if ($hash === null) {
            return $this->back('qr_secret belum diatur di konfigurasi.');
        }

        $this->db->insert('liveqr_kiosks', array(
            'name'        => $name,
            'location_id' => (int) $location->id,
            'key_hash'    => $hash,
            'is_active'   => 1,
        ));
        $this->note('created', (int) $this->db->insert_id());
        $this->session->set_flashdata('kiosk_new_key', array(
            'name' => $name, 'location' => $location->name, 'key' => Liveqr_kiosk_auth::format_key($key)));
        redirect('admin/kiosk_keys');
    }

    /** Disable (active=0) or enable (active=1). A disabled key stops its screens. */
    public function set_active($id = 0)
    {
        $this->post_only();

        $active = $this->input->post('active') === '1' ? 1 : 0;
        $this->db->where('id', (int) $id)->update('liveqr_kiosks', array('is_active' => $active));
        $this->note($active ? 'enabled' : 'disabled', (int) $id);
        $this->back($active ? 'Kunci diaktifkan kembali.' : 'Kunci dinonaktifkan.');
    }

    /** Puts the screen cookie for this key on this browser and ends the admin session. */
    public function activate_here($id = 0)
    {
        $this->post_only();

        $kiosk = $this->db->get_where('liveqr_kiosks', array('id' => (int) $id, 'is_active' => 1))->row();
        $location = !$kiosk || empty($kiosk->location_id) ? null
            : $this->db->get_where('attendance_locations', array('id' => (int) $kiosk->location_id, 'is_active' => 1))->row();
        if (!$kiosk || !$location) {
            return $this->back('Kunci tidak ditemukan, tidak aktif, atau lokasinya tidak aktif.');
        }

        $expires = time() + Liveqr_kiosk_auth::DEFAULT_TTL_SECONDS;
        $cookie = Liveqr_kiosk_auth::issue_cookie_value($kiosk->id, $kiosk->key_hash,
            (string) $this->config->item('qr_secret'), $expires);
        if ($cookie === null) {
            return $this->back('qr_secret belum diatur di konfigurasi.');
        }

        $this->db->where('id', $kiosk->id)->update('liveqr_kiosks', array('last_used_at' => date('Y-m-d H:i:s')));
        $this->note('activated a screen with', (int) $kiosk->id);
        $this->send_cookie($cookie, $expires);
        // a screen must not stay signed in as an administrator
        $this->session->sess_destroy();
        redirect('admin/liveqr');
    }

    protected function send_cookie($value, $expires)
    {
        Liveqr_kiosk_auth::send_cookie($value, $expires);
    }

    private function post_only()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            redirect('admin/kiosk_keys');
        }
    }

    private function back($message)
    {
        $this->session->set_flashdata('kiosk_message', $message);
        redirect('admin/kiosk_keys');
    }

    private function note($what, $id)
    {
        log_message('info', 'Admin ' . (int) $this->session->userdata('admin_id') . ' ' . $what . ' kiosk key ' . $id);
    }
}
