<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Master_Karyawan extends CI_Controller
{
    protected $db_siap;
    protected $db_absen;

    public function __construct()
    {
        parent::__construct();

        if (!$this->session->userdata('admin_login')) {
            redirect('admin/login');
        }

        $this->load->library('pagination');
        $this->load->model('master/Master_karyawan_model', 'Karyawan_model');
        $this->load->model('Karyawan_model', 'Auth_karyawan_model');

        $this->db_siap  = $this->load->database('siap', true);
        $this->db_absen = $this->load->database('default', true);
    }

    public function index()
    {
        $nama             = $this->input->get('nama');
        $divisi           = $this->input->get('divisi');
        $status           = $this->input->get('status_pegawai');
        $tipe_pegawai_id  = $this->input->get('tipe_pegawai_id');
        $st_aktif         = $this->input->get('st_aktif');

        $data['nama']               = $nama;
        $data['divisiid_filter']    = $divisi;
        $data['status_pegawai']     = $status;
        $data['tipe_pegawai_id']    = $tipe_pegawai_id;
        $data['st_aktif']           = $st_aktif;
        $data['old']                = $this->session->flashdata('old');
        $data['divisi']             = $this->Karyawan_model->get_divisi();
        $data['status_list']        = $this->Karyawan_model->get_status_list();
        $data['tipe_pegawai_list']  = $this->Karyawan_model->get_tipe_pegawai();
        $data['list_nama']          = $this->Karyawan_model->get_all_nama();
        $data['admin_name']         = $this->session->userdata('admin_name');

        // =========================
        // PAGINATION CONFIG
        // =========================
        $config['base_url'] = site_url('admin/master_karyawan');
        $config['total_rows'] = $this->Karyawan_model->count_karyawan(
            $nama,
            $divisi,
            $status,
            $st_aktif,
            $tipe_pegawai_id
        );
        $config['per_page'] = 10;

        $config['page_query_string'] = true;
        $config['query_string_segment'] = 'page';
        $config['reuse_query_string'] = true;

        // Tampilan pagination.
        $config['full_tag_open']  = '<div class="pagination">';
        $config['full_tag_close'] = '</div>';

        $config['num_tag_open']  = '<span class="page-num">';
        $config['num_tag_close'] = '</span>';

        $config['cur_tag_open']  = '<span class="page-active">';
        $config['cur_tag_close'] = '</span>';

        $config['next_link'] = 'Next →';
        $config['prev_link'] = '← Prev';

        $this->pagination->initialize($config);

        $page  = $this->input->get('page');
        $start = $page ? (int) $page : 0;

        $data['start'] = $start;
        $data['karyawan'] = $this->Karyawan_model->get_karyawan(
            $nama,
            $divisi,
            $status,
            $st_aktif,
            $tipe_pegawai_id,
            $config['per_page'],
            $start
        );

        // Nama tipe pegawai berada di database absensi, sedangkan data
        // karyawan berada di database SIAP. Mapping dilakukan di sini
        // supaya tidak mengubah struktur koneksi database yang sudah ada.
        $tipeMap = array();

        foreach ($data['tipe_pegawai_list'] as $tipePegawai) {
            $tipeMap[(string) $tipePegawai->tipe_pegawai_id] =
                $tipePegawai->ket_tipe_pegawai;
        }

        foreach ($data['karyawan'] as $pegawai) {
            $tipeId = isset($pegawai->tipe_pegawai_id)
                ? (string) $pegawai->tipe_pegawai_id
                : '';

            $pegawai->ket_tipe_pegawai = isset($tipeMap[$tipeId])
                ? $tipeMap[$tipeId]
                : null;
        }

        $data['pagination'] = $this->pagination->create_links();

        $this->load->library('Pin_policy', null, 'pin_rule');
        $data['pin_min_length'] = $this->pin_rule->min();
        $data['pin_max_length'] = $this->pin_rule->max();

        $this->load->view('admin/master/karyawan/index', $data);
    }

    private function whitelist_karyawan_post(array $raw)
    {
        $allowedFields = [
            'nama', 'nama_asli', 'tgllahir', 'jeniskelamin', 'email', 'telpon',
            'jabatan', 'nip', 'divisiid', 'status_pegawai', 'tipe_pegawai_id',
            'mpin', 'st_aktif', 'keterangan_nonaktif', 'tgl_nonaktif',
        ];
        $filtered = [];
        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $raw)) {
                $filtered[$field] = $raw[$field];
            }
        }
        return $filtered;
    }

    public function tambah()
    {
        if (!$this->input->post()) {
            return;
        }

        $data = $this->whitelist_karyawan_post((array) $this->input->post());

        // =========================
        // VALIDASI MPIN
        // =========================
        $this->load->library('Pin_policy', null, 'pin_rule');
        $pinError = $this->pin_rule->validate(isset($data['mpin']) ? (string) $data['mpin'] : '');
        if ($pinError !== null) {
            $this->session->set_flashdata('error', 'MPIN tidak valid. ' . $pinError . '.');
            $this->session->set_flashdata('old', $data);
            redirect('admin/master_karyawan?open=add');
            return;
        }

        if ($this->Karyawan_model->cek_mpin($data['mpin']) > 0) {
            $this->session->set_flashdata('error', 'MPIN sudah digunakan!');
            $this->session->set_flashdata('old', $data);
            redirect('admin/master_karyawan?open=add');
            return;
        }

        // =========================
        // VALIDASI STATUS PEGAWAI
        // =========================
        $allowed = array(
            'PNS',
            'CPNS',
            'PPPK',
            'BLU',
            'THL',
            'MOU',
            'OUTSOURCING',
            'MAGANG'
        );

        if (!isset($data['status_pegawai']) || !in_array($data['status_pegawai'], $allowed, true)) {
            $data['status_pegawai'] = null;
        }

        // =========================
        // VALIDASI TIPE PEGAWAI
        // =========================
        $data['tipe_pegawai_id'] = $this->normalisasi_tipe_pegawai(
            isset($data['tipe_pegawai_id']) ? $data['tipe_pegawai_id'] : null
        );

        // =========================
        // STATUS AKTIF
        // =========================
        $data['st_aktif'] = isset($data['st_aktif']) ? (int) $data['st_aktif'] : 1;

        if ((int) $data['st_aktif'] === 0) {
            if (empty($data['keterangan_nonaktif'])) {
                $this->session->set_flashdata('error', 'Keterangan wajib diisi!');
                $this->session->set_flashdata('old', $data);
                redirect('admin/master_karyawan?open=add');
                return;
            }

            if (empty($data['tgl_nonaktif'])) {
                $this->session->set_flashdata('error', 'Tanggal tidak aktif wajib diisi!');
                $this->session->set_flashdata('old', $data);
                redirect('admin/master_karyawan?open=add');
                return;
            }
        } else {
            $data['keterangan_nonaktif'] = null;
            $data['tgl_nonaktif'] = null;
        }

        // =========================
        // PIN (Decision D8: keep mpin; write bcrypt + peppered HMAC)
        // =========================
        $data['pin'] = password_hash($data['mpin'], PASSWORD_DEFAULT);
        $pinHmac = $this->Auth_karyawan_model->pin_hmac($data['mpin']);
        if ($pinHmac !== null && $this->Auth_karyawan_model->has_pin_hmac_column()) {
            $data['pin_hmac'] = $pinHmac;
            $data['pin_sha256'] = null;
        } else {
            $data['pin_sha256'] = hash('sha256', $data['mpin']);
        }

        if ($this->db_siap->field_exists('slip_verified', 'karyawan')) {
            $data['slip_verified'] = 1;
            $data['slip_verified_at'] = date('Y-m-d H:i:s');
            $data['slip_verified_by'] = (int) ($this->session->userdata('admin_id') ?: 0);
        }

        $insert = $this->Karyawan_model->insert($data);

        if (!$insert) {
            $error = $this->db_siap->error();

            if ((int) $error['code'] === 1062) {
                $this->session->set_flashdata('error', 'MPIN sudah digunakan!');
                $this->session->set_flashdata('old', $data);
                redirect('admin/master_karyawan?open=add');
                return;
            }

            $this->session->set_flashdata('error', 'Gagal menyimpan data pegawai!');
            $this->session->set_flashdata('old', $data);
            redirect('admin/master_karyawan?open=add');
            return;
        }

        $this->session->set_flashdata(
            'success',
            'Data pegawai berhasil disimpan.'
        );

        redirect('admin/master_karyawan');
    }

    public function edit($id)
    {
        if (!$this->input->post()) {
            return;
        }

        $data = $this->whitelist_karyawan_post((array) $this->input->post());

        // =========================
        // VALIDASI STATUS PEGAWAI
        // =========================
        $allowed = array(
            'PNS',
            'CPNS',
            'PPPK',
            'BLU',
            'THL',
            'MOU',
            'OUTSOURCING'
        );

        if (!isset($data['status_pegawai']) || !in_array($data['status_pegawai'], $allowed, true)) {
            $data['status_pegawai'] = null;
        }

        // =========================
        // VALIDASI TIPE PEGAWAI
        // =========================
        $data['tipe_pegawai_id'] = $this->normalisasi_tipe_pegawai(
            isset($data['tipe_pegawai_id']) ? $data['tipe_pegawai_id'] : null
        );

        // =========================
        // JIKA MPIN DIISI
        // =========================
        if (!empty($data['mpin'])) {
            $this->load->library('Pin_policy', null, 'pin_rule');
            $pinError = $this->pin_rule->validate((string) $data['mpin']);
            if ($pinError !== null) {
                $this->session->set_flashdata('error', 'MPIN tidak valid. ' . $pinError . '.');
                $this->session->set_flashdata('old', $data);
                redirect('admin/master_karyawan?open=edit&id=' . $id);
                return;
            }

            if ($this->Karyawan_model->cek_mpin($data['mpin'], $id) > 0) {
                $this->session->set_flashdata('error', 'MPIN sudah digunakan!');
                $this->session->set_flashdata('old', $data);
                redirect('admin/master_karyawan?open=edit&id=' . $id);
                return;
            }

            $data['pin'] = password_hash($data['mpin'], PASSWORD_DEFAULT);
            $pinHmac = $this->Auth_karyawan_model->pin_hmac($data['mpin']);
            if ($pinHmac !== null && $this->Auth_karyawan_model->has_pin_hmac_column()) {
                $data['pin_hmac'] = $pinHmac;
                $data['pin_sha256'] = null;
            } else {
                $data['pin_sha256'] = hash('sha256', $data['mpin']);
            }
        } else {
            // MPIN lama tidak diubah jika kolom MPIN dikosongkan.
            unset($data['mpin']);
            unset($data['pin']);
            unset($data['pin_sha256']);
        }

        // =========================
        // STATUS AKTIF
        // =========================
        $data['st_aktif'] = isset($data['st_aktif']) ? (int) $data['st_aktif'] : 1;

        if ((int) $data['st_aktif'] === 0) {
            if (empty($data['keterangan_nonaktif'])) {
                $this->session->set_flashdata('error', 'Keterangan wajib diisi!');
                $this->session->set_flashdata('old', $data);
                redirect('admin/master_karyawan?open=edit&id=' . $id);
                return;
            }

            if (empty($data['tgl_nonaktif'])) {
                $this->session->set_flashdata('error', 'Tanggal tidak aktif wajib diisi!');
                $this->session->set_flashdata('old', $data);
                redirect('admin/master_karyawan?open=edit&id=' . $id);
                return;
            }
        } else {
            $data['keterangan_nonaktif'] = null;
            $data['tgl_nonaktif'] = null;
        }

        $existing = $this->Karyawan_model->get_by_id($id);
        $identityChanged = false;
        if ($existing) {
            $oldNip = (string) (is_object($existing) ? ($existing->nip ?? '') : ($existing['nip'] ?? ''));
            $oldStatus = (string) (is_object($existing) ? ($existing->status_pegawai ?? '') : ($existing['status_pegawai'] ?? ''));
            $newNip = array_key_exists('nip', $data) ? (string) ($data['nip'] ?? '') : $oldNip;
            $newStatus = array_key_exists('status_pegawai', $data) ? (string) ($data['status_pegawai'] ?? '') : $oldStatus;
            $identityChanged = ($newNip !== $oldNip) || ($newStatus !== $oldStatus);
        }

        // =========================
        // UPDATE
        // =========================
        // Only approve salary-slip identity when an admin explicitly changes NIP/status in this save;
        // otherwise keep existing slip_verified untouched so unrelated edits never bypass verify_slip().
        if ($identityChanged && $this->db_siap->field_exists('slip_verified', 'karyawan')) {
            $data['slip_verified'] = 1;
            $data['slip_verified_at'] = date('Y-m-d H:i:s');
            $data['slip_verified_by'] = (int) ($this->session->userdata('admin_id') ?: 0);
        }

        $update = $this->Karyawan_model->update($id, $data);

        if (!$update) {
            $error = $this->db_siap->error();

            if ((int) $error['code'] === 1062) {
                $this->session->set_flashdata('error', 'MPIN sudah digunakan!');
                $this->session->set_flashdata('old', $data);
                redirect('admin/master_karyawan?open=edit&id=' . $id);
                return;
            }

            $this->session->set_flashdata('error', 'Gagal update data!');
            $this->session->set_flashdata('old', $data);
            redirect('admin/master_karyawan?open=edit&id=' . $id);
            return;
        }

        $this->session->set_flashdata(
            'success',
            'Data pegawai berhasil diperbarui.'
        );

        redirect('admin/master_karyawan');
    }

    private function normalisasi_tipe_pegawai($value)
    {
        if ($value === null || $value === '') {
            return null;
        }

        $tipePegawaiId = (int) $value;

        if (
            $tipePegawaiId <= 0 ||
            !$this->Karyawan_model->tipe_pegawai_exists($tipePegawaiId)
        ) {
            return null;
        }

        return $tipePegawaiId;
    }

    public function verify_slip($id)
    {
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Method Not Allowed', 405);
            return;
        }

        $karyawanId = (int) $id;
        if ($karyawanId <= 0) {
            $this->session->set_flashdata('error', 'Pegawai tidak valid.');
            redirect('admin/master_karyawan');
            return;
        }

        if (!$this->db_siap->field_exists('slip_verified', 'karyawan')) {
            $this->session->set_flashdata('error', 'Kolom slip_verified belum tersedia.');
            redirect('admin/master_karyawan');
            return;
        }

        $ok = $this->Karyawan_model->update($karyawanId, [
            'slip_verified'    => 1,
            'slip_verified_at' => date('Y-m-d H:i:s'),
            'slip_verified_by' => (int) ($this->session->userdata('admin_id') ?: 0),
        ]);
        $this->session->set_flashdata($ok ? 'success' : 'error', $ok ? 'Identitas slip gaji pegawai berhasil diverifikasi.' : 'Gagal memverifikasi pegawai.');
        redirect('admin/master_karyawan');
    }

    public function hapus($id)
    {
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Method Not Allowed', 405);
            return;
        }

        // Soft delete: data tetap tersimpan, hanya dinonaktifkan.
        $pegawai = $this->Karyawan_model->get_by_id($id);

        if (!$pegawai) {
            $this->session->set_flashdata(
                'error',
                'Data pegawai tidak ditemukan.'
            );

            redirect('admin/master_karyawan');
            return;
        }

        $nonaktif = $this->Karyawan_model->soft_delete($id);

        if (!$nonaktif) {
            $this->session->set_flashdata(
                'error',
                'Pegawai gagal dinonaktifkan.'
            );

            redirect('admin/master_karyawan');
            return;
        }

        $this->session->set_flashdata(
            'success',
            'Pegawai berhasil dinonaktifkan.'
        );

        redirect('admin/master_karyawan');
    }

    public function delete_permanent($id)
    {
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Method Not Allowed', 405);
            return;
        }

        $pegawai = $this->Karyawan_model->get_by_id($id);

        if (!$pegawai) {
            $this->session->set_flashdata(
                'error',
                'Data pegawai tidak ditemukan.'
            );

            redirect('admin/master_karyawan');
            return;
        }

        $this->db_siap->where('karyawanid', $id);
        $hapus = $this->db_siap->delete('karyawan');

        if (!$hapus) {
            $this->session->set_flashdata(
                'error',
                'Data pegawai gagal dihapus permanen.'
            );

            redirect('admin/master_karyawan');
            return;
        }

        $this->session->set_flashdata(
            'success',
            'Data pegawai berhasil dihapus permanen.'
        );

        redirect('admin/master_karyawan');
    }
}
