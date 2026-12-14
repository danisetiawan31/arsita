<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Payroll extends CI_Controller {

    public function download_slip() {
        // 1. Cek Autentikasi User
        $id_user = $this->session->userdata('user_id');
        if (!$id_user) {
            return $this->output
                ->set_status_header(401)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Sesi login telah berakhir. Silakan login kembali.'
                ]));
        }

        // 2. Ambil & Sanitasi Input Periode
        $periode = $this->input->get('periode', TRUE); // XSS Filtering

        if (empty($periode) || !preg_match('/^\d{4}-\d{2}$/', $periode)) {
            return $this->output
                ->set_status_header(400)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Format periode tidak valid (gunakan format YYYY-MM).'
                ]));
        }

        // 3. Sanitasi Nama File (Mencegah Path Traversal Vulnerability)
        $clean_user = preg_replace('/[^a-zA-Z0-9_]/', '', $id_user);
        $clean_periode = preg_replace('/[^0-9-]/', '', $periode);
        $fileName = "{$clean_user}_{$clean_periode}.pdf";

        // Lokasi absolut file
        $filePath = FCPATH . "uploads/slip_gaji/" . $fileName;

        // 4. Pengecekan & Stream File
        if (file_exists($filePath) && is_file($filePath)) {
            // Bersihkan output buffer jika ada isi HTML/Space sebelum file
            if (ob_get_level()) {
                ob_end_clean();
            }

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="Slip_Gaji_' . $clean_periode . '.pdf"');
            header('Content-Length: ' . filesize($filePath));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');

            readfile($filePath);
            exit;
        } else {
            // Jika file PDF tidak ditemukan
            return $this->output
                ->set_status_header(404)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => "Slip gaji periode {$clean_periode} belum diterbitkan."
                ]));
        }
    }
}