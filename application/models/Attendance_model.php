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

    const LIVE_QR_TTL = 15;
    const CLOSING_COOLDOWN = 10; // seconds before the next scan after one that closed a forgotten shift

    /**
     * True when the database has what the QR claim writes to: the columns of q_nonces, attendance.nonce_id
     * and the table kiosk_active_qr (migrations 006 and 007). Without them the scan and the making of a
     * code answer 503 instead of failing half way.
     */
    public function qr_schema_ready()
    {
        $row = $this->qr_row("SELECT
            (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'q_nonces'
                AND column_name IN ('location_id','used_by_karyawan_id','used_device_id','request_hash','parent_nonce_id')) AS q,
            (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'attendance'
                AND column_name = 'nonce_id') AS a,
            (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
                AND table_name = 'kiosk_active_qr') AS k");
        return $row && (int) $row->q === 5 && (int) $row->a === 1 && (int) $row->k === 1;
    }

    private function qr_query($sql, array $args = [], $db = null)
    {
        $db = $db ?: $this->db;
        $query = $db->query($sql, $args);
        if ($query === false) {
            $error = $db->error();
            throw new RuntimeException('Database QR', (int) $error['code']);
        }
        return $query;
    }

    private function qr_row($sql, array $args = [], $db = null)
    {
        return $this->qr_query($sql, $args, $db)->row();
    }

    /**
     * The claim reads other employees' claims of the same QR while they are being committed. MariaDB 11.6.2+
     * (innodb_snapshot_isolation) fails such a transaction under REPEATABLE READ, so the next transaction
     * runs under READ COMMITTED.
     */
    private function qr_read_committed()
    {
        // With a statement-based binary log, InnoDB refuses every write under READ COMMITTED (error 1665).
        // Such a server keeps the default level and can still lose simultaneous scans: use MIXED or ROW.
        $log = $this->qr_row('SELECT @@global.log_bin AS log_bin, @@session.binlog_format AS format');
        if ($log && (int) $log->log_bin === 1 && strtoupper((string) $log->format) === 'STATEMENT') {
            return;
        }
        $this->qr_query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }

    private function qr_transaction(callable $work, $readCommitted = false)
    {
        $debug = $this->db->db_debug;
        $staffDebug = $this->db_siap->db_debug;
        $this->db->db_debug = $this->db_siap->db_debug = false;
        try {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                if ($readCommitted) {
                    try {
                        $this->qr_read_committed();
                    } catch (Throwable $e) {
                        break;
                    }
                }
                if (!$this->db->trans_begin()) {
                    break;
                }
                try {
                    $result = $work();
                } catch (Throwable $e) {
                    $rolledBack = $this->db->trans_rollback();
                    // 1213: deadlock. 1020: a row changed under the transaction's snapshot.
                    if ($rolledBack && in_array((int) $e->getCode(), [1213, 1020], true) && $attempt < 2) {
                        continue;
                    }
                    break;
                }
                if (empty($result['commit'])) {
                    if (!$this->db->trans_rollback()) {
                        break;
                    }
                } elseif (!$this->db->trans_commit()) {
                    $this->db->trans_rollback();
                    break;
                }
                unset($result['commit']);
                return $result;
            }
        } finally {
            $this->db->db_debug = $debug;
            $this->db_siap->db_debug = $staffDebug;
        }
        return $this->qr_error(503, 'QR_UNAVAILABLE', 'Presensi QR sementara tidak tersedia');
    }

    private function qr_error($http, $code, $message, $retry = null)
    {
        $result = ['http' => $http, 'status' => false, 'code' => $code, 'message' => $message];
        if ($retry !== null) {
            $result['retry_after_seconds'] = $retry;
        }
        return $result;
    }

    // a location that may show and accept codes
    const QR_LOCATION_RULE = 'is_active=1 AND lat BETWEEN -90 AND 90 AND lng BETWEEN -180 AND 180 AND radius>0 AND name IS NOT NULL';

    private function qr_location($location)
    {
        return $this->qr_row('SELECT name,lat,lng,radius FROM attendance_locations WHERE id=? AND '
            . self::QR_LOCATION_RULE . ' LOCK IN SHARE MODE', [$location]);
    }

    private function qr_new($location)
    {
        $this->qr_query('INSERT INTO q_nonces(nonce,location_id,created_at,expired_at)
            VALUES(?,?,NOW(),NOW()+INTERVAL 15 SECOND)', [bin2hex(random_bytes(12)), $location]);
        return $this->db->insert_id();
    }

    // A QR stays valid for LIVE_QR_TTL seconds, so a phone that
    // already scanned it still gets through. After the first claim it is valid for at most LIVE_QR_CAP more
    // seconds (the countdown is never restarted). Every claim is an insert of its own row (parent_nonce_id),
    // so claims never wait for each other and nothing is rewritten when many people scan together.
    const LIVE_QR_CAP = 10;

    // when a QR stops being valid: 15 s after it was made, or 10 s after its first claim, whichever is sooner
    private function qr_live_until($a = 'q')
    {
        return "LEAST($a.expired_at,COALESCE((SELECT MIN(c.used_at) FROM q_nonces c WHERE c.parent_nonce_id=$a.id)+INTERVAL " . self::LIVE_QR_CAP . " SECOND,$a.expired_at))";
    }

    // The screen code of a location while its time window is open. The caller adds which row it means.
    private function qr_shown_sql()
    {
        return 'SELECT q.nonce,UNIX_TIMESTAMP(q.created_at) AS ts,
            TIMESTAMPDIFF(MICROSECOND,NOW(3),' . $this->qr_live_until('q') . ') DIV 1000 AS remaining_ms FROM q_nonces q
            WHERE q.location_id=? AND q.parent_nonce_id IS NULL AND q.created_at<=NOW()
            AND NOW()<' . $this->qr_live_until('q') . ' AND q.expired_at=q.created_at+INTERVAL ' . self::LIVE_QR_TTL . ' SECOND';
    }

    // Plain read, no transaction or lock. Null when there is no code to show, including a database that cannot answer.
    private function qr_shown_now($location)
    {
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        try {
            return $this->qr_row($this->qr_shown_sql() . ' AND q.id=(SELECT nonce_id FROM kiosk_active_qr WHERE kiosk_id=?)
                AND EXISTS (SELECT 1 FROM attendance_locations WHERE id=q.location_id AND ' . self::QR_LOCATION_RULE . ')',
                [$location, 'loc_' . $location]);
        } catch (Throwable $e) {
            return null;
        } finally {
            $this->db->db_debug = $debug;
        }
    }

    public function live_qr($location)
    {
        // A screen asks every few seconds and its code is usually still open, so look before locking.
        $shown = $this->qr_shown_now($location);
        if ($shown) {
            return ['http' => 200, 'status' => true, 'qr' => $shown];
        }
        // A new code writes to the schema of migrations 006 and 007.
        if (!$this->qr_schema_ready()) {
            return $this->qr_error(503, 'QR_UNAVAILABLE', 'Skema presensi QR belum diperbarui. Hubungi IT.');
        }
        return $this->qr_transaction(function () use ($location) {
            $key = 'loc_' . $location;
            $pointer = $this->qr_row('SELECT nonce_id FROM kiosk_active_qr WHERE kiosk_id=? FOR UPDATE', [$key]);
            if (!$this->qr_location($location)) {
                return $this->qr_error(404, 'LOCATION_INACTIVE', 'Lokasi tidak aktif');
            }
            $sql = $this->qr_shown_sql() . ' AND q.id=?';
            $active = $pointer ? $this->qr_row($sql, [$location, $pointer->nonce_id]) : null;
            if (!$active) {
                $next = $this->qr_new($location);
                if ($pointer) {
                    $this->qr_query('UPDATE kiosk_active_qr SET nonce_id=? WHERE kiosk_id=?', [$next, $key]);
                } else {
                    $this->qr_query('INSERT INTO kiosk_active_qr(nonce_id,kiosk_id) VALUES(?,?)', [$next, $key]);
                }
                $active = $this->qr_row($sql, [$location, $next]);
                if (!$active) {
                    throw new RuntimeException('QR tidak aktif');
                }
            }
            return ['commit' => true, 'http' => 200, 'status' => true, 'qr' => $active];
        });
    }

    public function live_qr_state($nonce)
    {
        $row = $this->qr_row('SELECT q.created_at,q.expired_at,NOW()>=' . $this->qr_live_until('q') . ' AS expired FROM q_nonces q WHERE q.nonce=? AND q.parent_nonce_id IS NULL', [$nonce]);
        return ['http' => 200, 'status' => true, 'used' => false, 'expired' => !$row || (bool) $row->expired,
            'created_at' => $row->created_at ?? null, 'expired_at' => $row->expired_at ?? null];
    }

    public function claim_live_qr(array $user, array $qr, array $input, callable $score)
    {
        $id = $user['karyawan_id'];
        $device = $user['device_id'];
        $location = $qr['location_id'];
        $hash = hash('sha256', json_encode($input, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS));
        $inactive = $this->qr_error(409, 'QR_INACTIVE', 'QR tidak aktif atau kedaluwarsa, pindai QR terbaru');
        $used = $this->qr_error(409, 'QR_USED', 'QR ini sudah Anda pakai, pindai QR berikutnya');
        return $this->qr_transaction(function () use ($id, $device, $location, $hash, $inactive, $used, $user, $qr, $input, $score) {
            // the only lock: this employee's own device row (two scans of one employee wait for each other)
            $bound = $this->qr_row('SELECT device_id FROM user_devices WHERE karyawan_id=? FOR UPDATE', [$id]);
            if (!$bound || $bound->device_id !== $device) {
                return $this->qr_error(401, 'DEVICE_INVALID', 'Perangkat tidak valid');
            }
            // the QR, the time and everyone who already claimed it, in one read (no locks)
            $root = $this->qr_row('SELECT q.id,q.nonce,UNIX_TIMESTAMP() AS now,
                (q.created_at<=NOW() AND NOW()<' . $this->qr_live_until('q') . ' AND q.expired_at=q.created_at+INTERVAL ' . self::LIVE_QR_TTL . ' SECOND) AS fresh
                FROM q_nonces q WHERE q.nonce=? AND q.location_id=? AND q.parent_nonce_id IS NULL', [$qr['nonce'], $location]);
            if (!$root || !$root->fresh) {
                return $inactive;
            }
            $mine = $this->qr_row('SELECT id,HEX(request_hash) AS h FROM q_nonces WHERE parent_nonce_id=? AND used_by_karyawan_id=?', [$root->id, $id]);
            if ($mine) {
                $old = $this->qr_row('SELECT a.status,a.meta,a.scanned_at FROM attendance a WHERE a.nonce_id=? AND a.karyawan_id=?', [$mine->id, $id]);
                if (!$old || strcasecmp($mine->h, $hash) !== 0) {
                    return $used;
                }
                return $this->qr_success($old->status, $this->closed_old_shift($id, $old));
            }
            $now = (int) $root->now;
            if ($now < $qr['ts'] || $now >= $qr['exp'] || $now - $qr['ts'] >= self::LIVE_QR_TTL) {
                return $inactive;
            }
            $session = $this->qr_row('SELECT token,st_aktif FROM karyawan WHERE karyawanid=?', [$id], $this->db_siap);
            if (!$session || (int) $session->st_aktif !== 1 || !hash_equals((string) $session->token, $user['_raw_token'])) {
                return $this->qr_error(401, 'AUTH_REVOKED', 'Sesi telah berakhir. Silakan login kembali.');
            }
            $loc = $this->qr_row('SELECT name,lat,lng,radius FROM attendance_locations WHERE id=? AND is_active=1
                AND lat BETWEEN -90 AND 90 AND lng BETWEEN -180 AND 180 AND radius>0 AND name IS NOT NULL', [$location]);
            if (!$loc) {
                return $this->qr_error(403, 'LOCATION_INACTIVE', 'Lokasi tidak aktif');
            }
            $gpsError = $this->qr_error(403, 'GPS_BLOCKED', 'Lokasi terindikasi tidak valid. Hubungi SDM');
            if ($this->qr_row('SELECT id FROM fake_gps_blacklist WHERE karyawan_id=? AND is_active=1', [$id])) {
                return $gpsError;
            }
            $distance = $this->qr_distance($input['lat'], $input['lng'], $loc->lat, $loc->lng);
            if ($distance > $loc->radius) {
                return $this->qr_error(403, 'OUTSIDE_RADIUS', 'Di luar area presensi');
            }
            $last = $this->qr_row('SELECT UNIX_TIMESTAMP(scanned_at) AS epoch,scanned_at,status,meta FROM attendance
                WHERE karyawan_id=? AND scanned_at IS NOT NULL ORDER BY scanned_at DESC,id DESC LIMIT 1', [$id]);
            $pos = $last ? json_decode($last->meta ?? '', true) : null;
            $speed = 0;
            if (isset($pos['lat'], $pos['lng']) && (is_int($pos['lat']) || is_float($pos['lat']))
                && (is_int($pos['lng']) || is_float($pos['lng']))) {
                $speed = $this->qr_distance($input['lat'], $input['lng'], $pos['lat'], $pos['lng']) / max(1, abs($now - $last->epoch));
            }
            $meta = array_intersect_key($input, array_flip(['lat', 'lng', 'accuracy', 'provider']));
            $points = $score($meta + compact('speed', 'distance'));
            $reject = $input['is_mock'] || $points >= 5;
            if ($reject || $points > 0) {
                $reason = $input['is_mock'] ? 'mock_location' : 'gps_score';
                $args = [$id, $device, $points, $reason, $input['lat'], $input['lng'], $input['accuracy'], $input['provider']];
                $this->qr_query('INSERT INTO fake_gps_logs(karyawan_id,device_id,score,reasons,lat,lng,accuracy,provider,created_at)
                    VALUES(?,?,?,?,?,?,?,?,NOW())', $args);
                if ($reject) {
                    $this->qr_query('INSERT INTO fake_gps_blacklist(karyawan_id,device_id,total_score,reason,lat,lng,accuracy,provider,is_active,created_at)
                        VALUES(?,?,?,?,?,?,?,?,1,NOW()) ON DUPLICATE KEY UPDATE is_active=1,total_score=VALUES(total_score),reason=VALUES(reason),updated_at=NOW()', $args);
                    return $gpsError + ['commit' => true];
                }
            }
            if ($last && $now - $last->epoch < 30) {
                // shorter after closing a forgotten shift: the employee still has to clock in
                $wait = $this->closed_old_shift($id, $last) ? self::CLOSING_COOLDOWN : 30;
                if ($now - $last->epoch < $wait) {
                    return $this->qr_error(409, 'SCAN_COOLDOWN', 'Terlalu cepat melakukan scan ulang', $wait - ($now - $last->epoch));
                }
            }
            $open = $this->qr_row("SELECT a.scanned_at,UNIX_TIMESTAMP(a.scanned_at) AS epoch FROM attendance a WHERE a.id=(
                SELECT id FROM attendance WHERE karyawan_id=? AND status='masuk' ORDER BY scanned_at DESC,id DESC LIMIT 1)
                AND NOT EXISTS (SELECT 1 FROM attendance p WHERE p.karyawan_id=a.karyawan_id AND p.status='pulang'
                AND p.scanned_at>a.scanned_at AND (p.type<>'auto' OR p.event_id IS NULL OR LEFT(p.event_id,4)<>'loc_'
                OR (p.id>a.id AND p.scanned_at>=a.scanned_at+INTERVAL 3 HOUR)))", [$id]);
            $status = $open ? 'pulang' : 'masuk';
            $end = $open ? $this->qr_shift_end($id, $open->scanned_at) : null;
            $closed = $end !== null && $now > $end + 13 * 3600;
            $reason = null;
            if ($closed) {
                $reason = 'Auto pulang shift lupa absen';
                $meta['expired'] = true;
                $meta['auto_closed_at'] = date('Y-m-d H:i:s', $end);
            } elseif ($open && $now - $open->epoch < 10800) {
                $remaining = 10800 - ($now - $open->epoch);
                $minutes = ceil($remaining / 60);
                return $this->qr_error(409, 'MIN_WORK', "Belum memenuhi minimal 3 jam kerja (sisa ±{$minutes} menit)", $remaining);
            }
            $meta += ['location' => $loc->name, 'distance' => round($distance)];
            // the claim: this employee's own row, refused once the QR's effective time is up (see qr_live_until)
            $args = [bin2hex(random_bytes(12)), $id, $device, $hash, $root->id];
            try {
                $this->qr_query("INSERT INTO q_nonces(nonce,location_id,created_at,expired_at,used_at,used_by_karyawan_id,used_device_id,request_hash,parent_nonce_id)
                    SELECT ?,q.location_id,q.created_at,q.expired_at,NOW(),?,?,UNHEX(?),q.id FROM q_nonces q
                    WHERE q.id=? AND q.created_at<=NOW() AND NOW()<" . $this->qr_live_until('q'), $args);
            } catch (Throwable $e) {
                if ($e->getCode() === 1062) {
                    return $used;
                }
                throw $e;
            }
            if ($this->db->affected_rows() !== 1) {
                return $inactive;
            }
            $claim = $this->db->insert_id();
            $this->qr_query("INSERT INTO attendance(karyawan_id,event_id,scanned_at,status,type,meta,reason,nonce_id)
                SELECT ?,?,used_at,?,'auto',?,?,id FROM q_nonces WHERE id=?",
                [$id, $qr['event_id'], $status, json_encode($meta), $reason, $claim]);
            $closing = $closed || ($open && $this->is_closing_record($open->scanned_at, date('Y-m-d H:i:s', $now)));
            return $this->qr_success($status, $closing) + ['commit' => true];
        }, true);
    }

    private function qr_success($status, $closed)
    {
        return ['http' => 200, 'status' => true, 'message' => $closed
            ? 'Shift sebelumnya otomatis ditutup. Pindai QR baru setelah ' . self::CLOSING_COOLDOWN . ' detik.'
            : ($status === 'masuk' ? 'Absen masuk berhasil' : 'Absen pulang berhasil')];
    }

    /** True when this attendance row closed a forgotten shift. */
    private function closed_old_shift($id, $row)
    {
        if (!empty(json_decode($row->meta ?? '', true)['expired'])) {
            return true;
        }
        if ($row->status !== 'pulang') {
            return false;
        }
        // a plain clock-out has no flag: found from the pair
        $masuk = $this->qr_row("SELECT scanned_at FROM attendance WHERE karyawan_id=? AND status='masuk' AND scanned_at<?
            ORDER BY scanned_at DESC,id DESC LIMIT 1", [$id, $row->scanned_at]);
        return $masuk && $this->is_closing_record($masuk->scanned_at, $row->scanned_at);
    }

    /**
     * A clock-out that only closes a forgotten clock-in: the clock-in is from an earlier day and
     * more than 13 h before it. It is not the clock-out of the day it was written on.
     */
    private function is_closing_record($masukAt, $pulangAt)
    {
        return substr($masukAt, 0, 10) < substr($pulangAt, 0, 10)
            && strtotime($pulangAt) - strtotime($masukAt) > 13 * 3600;
    }

    private function qr_distance($lat, $lng, $otherLat, $otherLng)
    {
        $a = sin(deg2rad($lat - $otherLat) / 2) ** 2
            + cos(deg2rad($lat)) * cos(deg2rad($otherLat)) * sin(deg2rad($lng - $otherLng) / 2) ** 2;
        return 12742000 * asin(sqrt(max(0, min(1, $a))));
    }

    private function qr_shift_end($id, $start)
    {
        $date = substr($start, 0, 10);
        $individual = $this->qr_row('SELECT shift,jam_masuk,jam_pulang FROM jadwal_kerja WHERE karyawan_id=? AND tanggal=?', [$id, $date]);
        if ($individual) {
            $ranges = [$individual->jam_masuk . '-' . $individual->jam_pulang];
        } else {
            $d = $this->qr_row('SELECT d.shift1,d.shift2,d.shift3,d.jumat FROM karyawan k
                JOIN divisi d ON d.divisiid=k.divisiid WHERE k.karyawanid=?', [$id], $this->db_siap);
            if (!$d) {
                throw new RuntimeException('Divisi tidak tersedia');
            }
            $ranges = date('N', strtotime($date)) === '5' && trim((string) $d->jumat) !== ''
                ? [$d->jumat] : [$d->shift1, $d->shift2, $d->shift3];
        }
        foreach ($ranges as $range) {
            if (!preg_match('/\A\s*((?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?)\s*-\s*((?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?)\s*\z/', (string) $range, $m)) {
                continue;
            }
            $from = strtotime($date . ' ' . $m[1]);
            $end = strtotime($date . ' ' . $m[2]);
            if ($end <= $from) {
                $end += 86400;
            }
            $at = strtotime($start);
            if ($individual || ($from <= $at && $at <= $end)) {
                return $end;
            }
        }
        return null;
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
        // Catatan penutup (lihat is_closing_record) tidak pernah jadi pulang hari ini: sesi masuk yang
        // dipakai di atas berasal dari hari ini, atau dari kemarin yang belum punya pulang.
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
