<?php defined('BASEPATH') or exit('No direct script access allowed');

class Jadwal_override extends CI_Controller
{
    protected $db_siap;

    public function __construct()
    {
        parent::__construct();

        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }

        $this->load->model('Jadwal_override_model', 'jadwal');
        $this->db_siap = $this->load->database('siap', TRUE);
    }

    public function index()
    {
        $bulan     = $this->input->get('bulan') ?? date('m');
        $tahun     = $this->input->get('tahun') ?? date('Y');
        $divisi_id = $this->input->get('divisi_id');
        $keyword   = $this->input->get('keyword');

        $data['jadwal'] = $this->jadwal->get_all($bulan, $tahun, $divisi_id, $keyword);

        $data['divisi'] = $this->db_siap
            ->order_by('namadiv', 'asc')
            ->get('divisi')
            ->result();

        $data['pegawai'] = $this->db_siap
            ->select('karyawanid, nama_asli, divisiid')
            ->order_by('nama_asli', 'asc')
            ->get('karyawan')
            ->result();

        $data['bulan']     = $bulan;
        $data['tahun']     = $tahun;
        $data['divisi_id'] = $divisi_id;
        $data['keyword']   = $keyword;

        $this->load->view('admin/jadwal_override', $data);
    }

    public function store()
    {
        $karyawan_id = $this->input->post('karyawan_id');
        $tanggal     = $this->input->post('tanggal');

        $data = [
            'karyawan_id' => $karyawan_id,
            'tanggal'     => $tanggal,
            'jam_masuk'   => $this->input->post('jam_masuk') ?: null,
            'jam_pulang'  => $this->input->post('jam_pulang') ?: null,
            'is_libur'    => $this->input->post('is_libur') ? 1 : 0,
            'keterangan'  => $this->input->post('keterangan')
        ];

        // Validasi jam
        if (!$data['is_libur'] && (!$data['jam_masuk'] || !$data['jam_pulang'])) {
            $this->session->set_flashdata('error', 'Jam masuk dan pulang wajib diisi jika bukan libur');
            redirect('admin/jadwal_override');
        }

        // Jika libur, kosongkan jam
        if ($data['is_libur']) {
            $data['jam_masuk'] = null;
            $data['jam_pulang'] = null;
        }

        // CEK DUPLIKAT
        $existing = $this->jadwal->get_by_karyawan_tanggal($karyawan_id, $tanggal);
        if ($existing) {
            $this->session->set_flashdata('error', "Jadwal untuk pegawai ini pada tanggal $tanggal sudah ada.");
            redirect('admin/jadwal_override');
        }

        $this->jadwal->insert($data);
        $this->session->set_flashdata('success', 'Jadwal berhasil disimpan');
        redirect('admin/jadwal_override');
    }

    public function update($id)
    {
        $data = [
            'jam_masuk'  => $this->input->post('jam_masuk') ?: null,
            'jam_pulang' => $this->input->post('jam_pulang') ?: null,
            'is_libur'   => $this->input->post('is_libur') ? 1 : 0,
            'keterangan' => $this->input->post('keterangan')
        ];

        if ($data['is_libur']) {
            $data['jam_masuk'] = null;
            $data['jam_pulang'] = null;
        }

        $this->jadwal->update($id, $data);

        // Flashdata untuk Swal
        $this->session->set_flashdata('success', 'Jadwal berhasil diupdate');
        redirect('admin/jadwal_override');
    }

    public function delete($id)
    {
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Method Not Allowed', 405);
            return;
        }

        $this->jadwal->delete($id);
        $this->session->set_flashdata('success', 'Jadwal berhasil dihapus');
        redirect('admin/jadwal_override');
    }
}
