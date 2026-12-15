<?php defined('BASEPATH') or exit('No direct script access allowed');

class Attendance_model extends CI_Model
{
    protected $db_siap;

    public function __construct()
    {
        parent::__construct();
        $this->db_siap = $this->load->database('siap', TRUE);
        date_default_timezone_set('Asia/Jakarta');
    }

    public function nonce_used($nonce)
    {
        if (!$nonce) return true;
        return $this->db->where('nonce', $nonce)
            ->where('used_at IS NOT NULL', null, false)
            ->count_all_results('q_nonces') > 0;
    }

    public function insert_nonce($nonce, $created_at, $expired_at)
    {
        return $this->db->insert('q_nonces', ['nonce' => $nonce, 'created_at' => $created_at, 'expired_at' => $expired_at]);
    }

    /**
     * One scan at a time per employee. Without it two QR codes scanned together by the same
     * person are both judged against the same last record and both become "masuk".
     * A named lock (not a table lock) so it needs no transaction and is dropped
     * automatically when the request's database connection closes.
     * The Android API must take the same lock name: 'arsita_att_<karyawan_id>'.
     */
    public function lock_employee($user_id, $timeout = 5)
    {
        $row = $this->db->query('SELECT GET_LOCK(?, ?) AS got', ['arsita_att_' . (int) $user_id, (int) $timeout])->row();
        return $row && (int) $row->got === 1;
    }

    public function mark_nonce_used($nonce)
    {
        // atomic update: only mark if not used yet
        $this->db->where('nonce', $nonce)->where('used_at IS NULL', null, false);
        $this->db->update('q_nonces', ['used_at' => date('Y-m-d H:i:s')]);
        return $this->db->affected_rows() > 0;
    }


    public function history($user_id)
    {
        return $this->db->get_where('attendance', ['karyawan_id' => $user_id])->result_array();
    }

    public function insert_attendance($user_id, $event_id, $status, $meta = [], $type = 'auto', $reason = null, $scanned_at = null)
    {
        $data = [
            'karyawan_id' => $user_id,
            'event_id' => $event_id,
            'scanned_at' => $scanned_at ?? date('Y-m-d H:i:s'),
            'meta' => json_encode($meta),
            'status' => $status,
            'type' => $type,
            'reason' => $reason
        ];
        $this->db->insert('attendance', $data);
    }

    public function insert_qr_attendance($user_id, $event_id, $status, array $meta, $scanned_at)
    {
        // Validasi ulang sesi tepat sebelum simpan, memakai waktu yang sama dengan catatan QR.
        $current = $this->determine_status($user_id);
        if ($current['status'] !== $status) {
            return ['status' => false, 'message' => 'Status presensi berubah. Silakan scan ulang.'];
        }

        $scan_time = $this->attendance_time($scanned_at);
        if (!$scan_time) {
            return ['status' => false, 'message' => 'Waktu presensi tidak valid. Silakan scan ulang.'];
        }
        if ($status === 'pulang') {
            $masuk_time = $this->attendance_time($current['last_masuk']->scanned_at ?? null);
            if (!$masuk_time) {
                return ['status' => false, 'message' => 'Waktu masuk tidak valid. Hubungi admin.'];
            }
            $sisa = 10800 - ($scan_time->getTimestamp() - $masuk_time->getTimestamp());
            if ($sisa > 0) {
                $menit_sisa = (int) ceil($sisa / 60);
                return [
                    'status' => false,
                    'message' => "Belum memenuhi minimal 3 jam kerja (sisa ±{$menit_sisa} menit)"
                ];
            }
        }

        $this->insert_attendance($user_id, $event_id, $status, $meta, 'auto', null, $scanned_at);
        if ($this->db->affected_rows() !== 1) {
            return ['status' => false, 'message' => 'Gagal menyimpan presensi. Silakan scan ulang.'];
        }
        return ['status' => true];
    }

    /**
     * Atomically claims the QR nonce before saving attendance in a single transaction.
     */
    public function insert_qr_attendance_with_nonce($user_id, $event_id, $status, array $meta, $scanned_at, $nonce)
    {
        if (!$this->db->trans_begin()) {
            return ['status' => false, 'message' => 'Gagal memulai transaksi presensi.'];
        }

        if (!$this->mark_nonce_used($nonce)) {
            $this->db->trans_rollback();
            return ['status' => false, 'message' => 'QR sudah digunakan'];
        }

        $saved = $this->insert_qr_attendance($user_id, $event_id, $status, $meta, $scanned_at);
        if (empty($saved['status']) || $this->db->trans_status() === false) {
            $this->db->trans_rollback();
            return !empty($saved['message']) ? $saved : ['status' => false, 'message' => 'Gagal menyimpan presensi. Silakan scan ulang.'];
        }

        if (!$this->db->trans_commit()) {
            $this->db->trans_rollback();
            return ['status' => false, 'message' => 'Gagal menyimpan presensi. Silakan scan ulang.'];
        }

        return ['status' => true];
    }

    private function attendance_time($value)
    {
        if (!is_string($value)) return null;
        $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('Asia/Jakarta'));
        return $time && $time->format('Y-m-d H:i:s') === $value ? $time : null;
    }

    private function checkout_pair_query($masuk)
    {
        // Catatan QR lama/terlalu dini tidak boleh menutup sesi masuk yang lebih baru.
        // Pengajuan manual tetap mengikuti aturan pemasangan sebelumnya.
        $this->db->group_start()
            ->where('type !=', 'auto')
            ->or_where('type IS NULL', null, false)
            ->or_where('event_id IS NULL', null, false)
            ->or_not_like('event_id', 'loc_', 'after')
            ->or_group_start();
        $masuk_time = $this->attendance_time($masuk->scanned_at ?? null);
        if ($masuk_time) {
            $this->db->where('id >', (int) $masuk->id)
                ->where('scanned_at >=', $masuk_time->modify('+3 hours')->format('Y-m-d H:i:s'));
        } else {
            $this->db->where('1 = 0', null, false);
        }
        return $this->db->group_end()->group_end();
    }

    public function get_summary_by_date($user_id, $date)
    {
        $masuk = $this->db->select('scanned_at')
            ->from('attendance')
            ->where('karyawan_id', $user_id)
            ->where('status', 'masuk')
            ->where('DATE(scanned_at)', $date)
            ->order_by('scanned_at', 'ASC')
            ->limit(1)
            ->get()
            ->row();

        $pulang = $this->db->select('scanned_at')
            ->from('attendance')
            ->where('karyawan_id', $user_id)
            ->where('status', 'pulang')
            ->where('DATE(scanned_at)', $date)
            ->order_by('scanned_at', 'DESC')
            ->limit(1)
            ->get()
            ->row();

        return [
            'masuk' => $masuk->scanned_at ?? null,
            'pulang' => $pulang->scanned_at ?? null
        ];
    }

    public function last_attendance($user_id)
    {
        return $this->db
            ->where('karyawan_id', $user_id)
            ->order_by('scanned_at', 'DESC')
            ->limit(1)
            ->get('attendance')
            ->row();
    }

    public function last_open_masuk($user_id)
    {
        $last_masuk = $this->db
            ->where('karyawan_id', $user_id)
            ->where('status', 'masuk')
            ->order_by('scanned_at', 'DESC')
            ->get('attendance')
            ->row();

        if (!$last_masuk) {
            return null;
        }

        $pulang = $this->checkout_pair_query($last_masuk)
            ->where('karyawan_id', $user_id)
            ->where('status', 'pulang')
            ->where('scanned_at >', (string) $last_masuk->scanned_at)
            ->order_by('scanned_at', 'ASC')
            ->get('attendance')
            ->row();

        if ($pulang) {
            return null;
        }

        return $last_masuk;
    }

    public function get_today_summary($user_id)
    {
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));

        // 1️⃣ Cek masuk hari ini
        $last_masuk = $this->db
            ->where('karyawan_id', $user_id)
            ->where('status', 'masuk')
            ->where('DATE(scanned_at)', $today)
            ->order_by('scanned_at', 'DESC')
            ->get('attendance')
            ->row();

        // 2️⃣ Kalau tidak ada, cek kemarin (khusus shift malam saja)
        if (!$last_masuk) {

            $last_masuk_yesterday = $this->db
                ->where('karyawan_id', $user_id)
                ->where('status', 'masuk')
                ->where('DATE(scanned_at)', $yesterday)
                ->order_by('scanned_at', 'DESC')
                ->get('attendance')
                ->row();

            // if ($last_masuk_yesterday) {
            //     $jam_masuk = date('H:i:s', strtotime($last_masuk_yesterday->scanned_at));

            //     // hanya anggap shift malam jika masuk >= 18:00
            //     if ($jam_masuk >= '18:00:00') {
            //         $last_masuk = $last_masuk_yesterday;
            //     }
            // }

            if ($last_masuk_yesterday) {

                $jam_masuk = date('H:i:s', strtotime($last_masuk_yesterday->scanned_at));

                if ($jam_masuk >= '18:00:00') {

                    // CEK apakah sudah ada pulang
                    $pulang = $this->checkout_pair_query($last_masuk_yesterday)
                        ->where('karyawan_id', $user_id)
                        ->where('status', 'pulang')
                        ->where('scanned_at >', (string) $last_masuk_yesterday->scanned_at)
                        ->order_by('scanned_at', 'ASC')
                        ->get('attendance')
                        ->row();

                    // ⬇️ TAMBAHAN PENTING
                    if (!$pulang) {
                        $last_masuk = $last_masuk_yesterday;
                    }
                }
            }
        }

        // 3️⃣ Kalau tetap tidak ada
        if (!$last_masuk) {
            return [
                'masuk' => null,
                'pulang' => null,
                'shift' => null,
                'tanggal_presensi' => $today
            ];
        }

        // 4️⃣ Cek pulang
        $last_pulang = $this->checkout_pair_query($last_masuk)
            ->where('karyawan_id', $user_id)
            ->where('status', 'pulang')
            ->where('scanned_at >', (string) $last_masuk->scanned_at)
            ->order_by('scanned_at', 'ASC')
            ->get('attendance')
            ->row();

        return [
            'masuk' => $last_masuk->scanned_at,
            'pulang' => $last_pulang ? $last_pulang->scanned_at : null,
            'shift' => null,
            'tanggal_presensi' => $today
        ];
    }


    public function get_attendance_by_user($user_id)
    {
        return $this->db
            ->where('karyawan_id', $user_id)
            ->order_by('scanned_at', 'DESC') // urut dari terbaru
            ->get('attendance')
            ->result(); // array of objects
    }

    // public function auto_close_shift3()
    // {
    //     $yesterday = date('Y-m-d', strtotime('-1 day'));
    //     $open_attendances = $this->db
    //         ->where('status', 'masuk')
    //         ->where('DATE(scanned_at) <=', $yesterday)
    //         ->get('attendance')
    //         ->result();

    //     foreach ($open_attendances as $att) {
    //         // Cek apakah sudah ada pulang
    //         $pulang = $this->db
    //             ->where('karyawan_id', $att->karyawan_id)
    //             ->where('status', 'pulang')
    //             ->where('scanned_at >', $att->scanned_at)
    //             ->get('attendance')
    //             ->row();

    //         if ($pulang) continue;

    //         // Ambil jadwal divisi dari db_siap
    //         $karyawan = $this->db_siap->get_where('karyawan', ['karyawanid' => $att->karyawan_id])->row();
    //         if (!$karyawan) continue;
    //         $divisi = $this->db_siap->get_where('divisi', ['divisiid' => $karyawan->divisiid])->row();
    //         if (!$divisi) continue;

    //         // Tentukan batas waktu shift
    //         $shift_end = strtotime($att->scanned_at . ' 17:00'); // contoh default shift selesai jam 17
    //         if (time() > $shift_end + 2 * 3600) { // toleransi 2 jam
    //             $this->insert_attendance(
    //                 $att->karyawan_id,
    //                 $att->event_id ?? 'system',
    //                 'pulang',
    //                 ['expired' => true, 'auto_closed_at' => date('Y-m-d H:i:s')],
    //                 'auto',
    //                 'Auto pulang shift lama'
    //             );
    //         }
    //     }
    // }

    /**
     * Closes a forgotten shift. $nonce is the QR the employee just scanned: when given, closing
     * the shift uses up that QR, in the same transaction, like any other scan.
     *
     * @return true|false|null|string true: closed; false/null: nothing to close;
     *                               'used': the QR was taken by someone else; 'failed': could not save
     */
    public function auto_close_shifts($user_id, $nonce = null)
    {
        // ambil absensi masuk terakhir yang belum ada pulang
        $att = $this->db
            ->where('karyawan_id', $user_id)
            ->where('status', 'masuk')
            ->order_by('scanned_at', 'DESC')
            ->get('attendance')
            ->row();

        if (!$att) return;

        // cek apakah sudah ada pulang
        $pulang = $this->checkout_pair_query($att)
            ->where('karyawan_id', $user_id)
            ->where('status', 'pulang')
            ->where('scanned_at >', (string) $att->scanned_at)
            ->get('attendance')
            ->row();

        if ($pulang) return;

        // ambil data karyawan
        $karyawan = $this->db_siap
            ->get_where('karyawan', ['karyawanid' => $user_id])
            ->row();

        if (!$karyawan) return;

        $divisi = $this->db_siap
            ->get_where('divisi', ['divisiid' => $karyawan->divisiid])
            ->row();

        if (!$divisi) return;

        $tanggal_masuk = date('Y-m-d', strtotime($att->scanned_at));
        $day_of_week = date('N', strtotime($att->scanned_at));

        // tentukan shift
        $shifts = [];

        if ($day_of_week == 5 && $divisi->jumat) {
            $shifts[] = $divisi->jumat;
        } else {
            foreach (['shift1', 'shift2', 'shift3'] as $s) {
                if (!empty($divisi->$s)) $shifts[] = $divisi->$s;
            }
        }

        $shift_end_ts = null;

        foreach ($shifts as $range) {

            if (strpos($range, '-') === false) continue;

            list($start, $end) = explode('-', $range);

            $start_ts = strtotime("$tanggal_masuk $start");
            $end_ts   = strtotime("$tanggal_masuk $end");

            if ($end_ts <= $start_ts) {
                $end_ts = strtotime("+1 day", $end_ts);
            }

            $masuk_ts = strtotime($att->scanned_at);

            if ($masuk_ts >= $start_ts && $masuk_ts <= $end_ts) {
                $shift_end_ts = $end_ts;
                break;
            }
        }

        if (!$shift_end_ts) return;

        // toleransi 13 jam
        if (time() > $shift_end_ts + 13 * 3600) {

            if ($nonce !== null) {
                if (!$this->db->trans_begin()) {
                    return 'failed';
                }
                if (!$this->mark_nonce_used($nonce)) {
                    $this->db->trans_rollback();
                    return 'used';
                }
            }

            $this->insert_attendance(
                $user_id,
                $att->event_id ?? 'system',
                'pulang',
                [
                    'expired' => true,
                    'auto_closed_at' => date('Y-m-d H:i:s', $shift_end_ts)
                ],
                'auto',
                'Auto pulang shift lupa absen'
            );

            if ($nonce !== null) {
                if ($this->db->affected_rows() !== 1 || $this->db->trans_status() === false || !$this->db->trans_commit()) {
                    $this->db->trans_rollback();
                    return 'failed';
                }
            }

            return true; // penting
        }

        return false;
    }

    public function determine_status($user_id)
    {
        // ambil masuk terakhir
        $last_masuk = $this->db
            ->where('karyawan_id', $user_id)
            ->where('status', 'masuk')
            ->order_by('scanned_at', 'DESC')
            ->limit(1)
            ->get('attendance')
            ->row();

        if (!$last_masuk) {
            return [
                'status' => 'masuk',
                'last_masuk' => null
            ];
        }

        // cek apakah sudah ada pulang setelah masuk itu
        $pulang = $this->checkout_pair_query($last_masuk)
            ->where('karyawan_id', $user_id)
            ->where('status', 'pulang')
            ->where('scanned_at >', (string) $last_masuk->scanned_at)
            ->limit(1)
            ->get('attendance')
            ->row();

        if ($pulang) {
            return [
                'status' => 'masuk',
                'last_masuk' => null
            ];
        }

        return [
            'status' => 'pulang',
            'last_masuk' => $last_masuk
        ];
    }
}
