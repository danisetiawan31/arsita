<?php defined('BASEPATH') or exit('No direct script access allowed');

	class Rekap extends CI_Controller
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
			$this->db_siap  = $this->load->database('siap', TRUE);
			$this->db_absen = $this->load->database('default', TRUE);
			date_default_timezone_set('Asia/Jakarta');
		}

		public function index()
		{
			$dari     = $this->input->get('dari', true) ?? date('Y-m-d');
			$sampai   = $this->input->get('sampai', true) ?? date('Y-m-d');
			$user_id  = $this->input->get('user_id', true);
			$telat    = $this->input->get('telat', true);
			$status_pegawai = $this->input->get('status_pegawai', true);
			$divisi_id = $this->input->get('divisi_id', true);
			$tipe_pegawai_id = $this->input->get('tipe_pegawai_id', true);

			$per_page = 10;
			$page     = (int)$this->input->get('page') ?: 0;
			$offset   = $page;

			$result = $this->buildRekap($dari, $sampai, $user_id, $telat, $status_pegawai, $divisi_id, $tipe_pegawai_id);

			$rekap         = $result['rekap'];
			$karyawan      = $result['karyawan'];
			$karyawan_map  = $result['karyawan_map'];
			$status_list   = $result['status_list'];
			$totalHadir    = $result['totalHadir'];
			$totalTelat    = $result['totalTelat'];
			$totalLembur   = $result['totalLembur'];

			usort($rekap, fn($a, $b) => strcmp($b['tanggal'], $a['tanggal']));

			// Semua data setelah filter, sebelum dipotong pagination.
			// Dipakai view untuk ringkasan dan rincian telat semua periode.
			$rekap_all = array_values($rekap);

			// Pagination
			$total_rows = count($rekap_all);
			$data['rows_all'] = $rekap_all;
			$data['rows'] = array_slice($rekap_all, $offset, $per_page);

			$config['base_url'] = base_url('index.php/admin/rekap') . '?dari=' . urlencode($dari)
				. '&sampai=' . urlencode($sampai)
				. '&user_id=' . urlencode($user_id)
				. '&telat=' . urlencode($telat)
				. '&status_pegawai=' . urlencode($status_pegawai)
				. '&divisi_id=' . urlencode($divisi_id)
				. '&tipe_pegawai_id=' . urlencode($tipe_pegawai_id);
			$config['total_rows'] = $total_rows;
			$config['per_page']   = $per_page;
			$config['page_query_string'] = true;
			$config['query_string_segment'] = 'page';

			$this->pagination->initialize($config);
			$data['pagination'] = $this->pagination->create_links();

			$data['users']   = $karyawan;
			$data['dari']    = $dari;
			$data['sampai']  = $sampai;
			$data['user_id'] = $user_id;
			$data['telat']   = $telat;
			$data['offset']  = $offset;
			$data['totalHadir'] = $totalHadir;
			$data['totalTelat'] = $totalTelat;
			$data['totalLembur'] = $totalLembur;
			$data['status_pegawai'] = $status_pegawai;
			$data['divisi_id'] = $divisi_id;
			$data['tipe_pegawai_id'] = $tipe_pegawai_id;
			$data['divisi_list'] = $this->getDivisiList();
			$data['status_list']    = $status_list;
			$data['karyawan_map'] = $karyawan_map;

			$this->load->view('admin/rekap', $data);
		}

		private function buildRekap($dari, $sampai, $user_id, $telat, $status_pegawai, $divisi_id = null, $tipe_pegawai_id = null)
		{
			$this->db_siap
				->select('k.karyawanid, k.nama, k.nama_asli, k.divisiid, k.status_pegawai, k.tipe_pegawai_id, d.namadiv, d.shift1, d.shift2, d.shift3')
				->from('karyawan k')
				->join('divisi d', 'd.divisiid = k.divisiid', 'left')
				->where('k.st_aktif', 1);

			if ($divisi_id) {
				$this->db_siap->where('k.divisiid', $divisi_id);
			}

			if ($tipe_pegawai_id !== '' && $tipe_pegawai_id !== null) {
				$this->db_siap->where('k.tipe_pegawai_id', $tipe_pegawai_id);
			}

			$karyawan = $this->db_siap
				->order_by('k.nama_asli', 'ASC')
				->get()
				->result();

			$karyawan_map = [];
			$status_list = [];
			foreach ($karyawan as $k) {
				$karyawan_map[$k->karyawanid] = $k;
				if (!empty($k->status_pegawai)) $status_list[$k->status_pegawai] = $k->status_pegawai;
			}
			$status_list = array_values($status_list);
			$pegawaiIds = array_keys($karyawan_map);

			if (empty($pegawaiIds)) {
				return [
					'rekap' => [],
					'karyawan' => $karyawan,
					'karyawan_map' => $karyawan_map,
					'status_list' => $status_list,
					'totalHadir' => 0,
					'totalTelat' => '0:00',
					'totalLembur' => '0:00'
				];
			}

			$this->db_absen
				->select('karyawan_id, scanned_at, status, meta')
				->from('attendance')
				->where('DATE(scanned_at) >=', $dari)
				->where('DATE(scanned_at) <=', $sampai)
				->where_in('karyawan_id', $pegawaiIds);

			if ($user_id) $this->db_absen->where('karyawan_id', $user_id);
			$attendance = $this->db_absen->get()->result();

			$rekap = [];
			foreach ($attendance as $a) {
				if (!isset($karyawan_map[$a->karyawan_id])) continue;

				$tanggal = date('Y-m-d', strtotime($a->scanned_at));
				$jam_scan = date('H:i:s', strtotime($a->scanned_at));
				$meta = json_decode($a->meta ?? '{}', true);

				if ($a->status === 'pulang' && !empty($meta['expired'])) continue;

				$kemarin = date('Y-m-d', strtotime("$tanggal -1 day"));
				if ($a->status === 'pulang' && $jam_scan < '12:00:00' && isset($rekap[$a->karyawan_id . '_' . $kemarin])) {
					$tanggal = $kemarin;
				}

				$key = $a->karyawan_id . '_' . $tanggal;
				if ($a->status !== 'masuk' && !isset($rekap[$key])) continue;

				if (!isset($rekap[$key])) {
					$rekap[$key] = [
						'karyawan_id' => $a->karyawan_id,
						'nama' => !empty($karyawan_map[$a->karyawan_id]->nama_asli) ? $karyawan_map[$a->karyawan_id]->nama_asli : (!empty($karyawan_map[$a->karyawan_id]->nama) ? $karyawan_map[$a->karyawan_id]->nama : '-'),
						'tanggal' => $tanggal,
						'jam_masuk' => null,
						'jam_pulang' => null,
						'jadwal_masuk' => null,
						'jadwal_pulang' => null,
						'shift' => '-',
						'telat' => false,
						'total_telat' => '00:00',
						'lembur' => false,
						'total_lembur' => '00:00'
					];
				}

				if ($a->status === 'masuk' && empty($rekap[$key]['jam_masuk'])) $rekap[$key]['jam_masuk'] = $a->scanned_at;
				if ($a->status === 'pulang') {
					if (empty($rekap[$key]['jam_pulang']) || strtotime($a->scanned_at) > strtotime($rekap[$key]['jam_pulang'])) {
						$rekap[$key]['jam_pulang'] = $a->scanned_at;
					}
				}
			}

			// Ambil data cuti untuk periode
			$cutiRows = $this->db_absen->select('karyawan_id, tipe_cuti, tgl_mulai, tgl_selesai')
				->from('cuti')
				->where('status', 'Disetujui')
				->where_in('karyawan_id', $pegawaiIds)
				->group_start()
				->where('tgl_mulai <=', $sampai)
				->where('tgl_selesai >=', $dari)
				->group_end()
				->get()->result();

			$cuti = [];
			foreach ($cutiRows as $c) {
				$start = max(strtotime($c->tgl_mulai), strtotime($dari));
				$end   = min(strtotime($c->tgl_selesai), strtotime($sampai));
				for ($d = $start; $d <= $end; $d += 86400) {
					$tgl = date('Y-m-d', $d);
					$kode = '';
					switch (strtolower($c->tipe_cuti)) {
						case 'tahunan':
							$kode = 'CT';
							break;
						case 'melahirkan':
							$kode = 'CM';
							break;
						case 'sakit':
							$kode = 'CS';
							break;
						case 'ijin':
							$kode = 'CI';
							break;
					}
					$cuti[$c->karyawan_id][$tgl] = $kode;
				}
			}

			// Hitung shift, telat, lembur
			$totalHadir = 0;
			$totalTelatDetik = 0;
			$totalLemburDetik = 0;
			$isLibur = false; // default false, atau cek kalender/libur
			foreach ($rekap as &$r) {
				if (!$r['jam_masuk']) continue;
				$pegawai = $karyawan_map[$r['karyawan_id']] ?? null;
				if (!$pegawai) continue;

				[$shift, $jadwal_masuk, $jadwal_pulang, $is_shift_malam] =
					$this->resolveShiftAndJadwal(
						$pegawai->shift1,
						$pegawai->shift2,
						$pegawai->shift3,
						$r['jam_masuk'],
						$r['tanggal']
					);

				$r['shift'] = $shift;
				$r['jadwal_masuk'] = $jadwal_masuk;
				$r['jadwal_pulang'] = $jadwal_pulang;


				$cutiHariIni = isset($cuti[$r['karyawan_id']][$r['tanggal']]);
				// TELAT
				$telatDetik = $this->hitungTelat($r['jam_masuk'], $r['jadwal_masuk'], $cutiHariIni, $isLibur);
				if ($telatDetik > 0) {
					$r['telat'] = true;
					$r['total_telat'] = $this->secondsToHM($telatDetik);
					$totalTelatDetik += $telatDetik;
				}

				// LEMBUR
				if ($r['jam_masuk'] && $r['jam_pulang']) {
					$jamMasukAbsen  = strtotime($r['jam_masuk']);
					$jamPulangAbsen = strtotime($r['jam_pulang']);
					$durasi = $jamPulangAbsen - $jamMasukAbsen;
					if ($durasi <= 0 || $durasi > 18 * 3600) continue;

					if ($cutiHariIni || $isLibur) {
						$lembur = $durasi;
					} elseif ($jadwal_pulang) {
						$jamShiftPulang = strtotime($jadwal_pulang);
						$toleransi = 15 * 60; // 15 menit
						if ($jamPulangAbsen > $jamShiftPulang + $toleransi) {
							$lembur = $jamPulangAbsen - $jamShiftPulang;
						} else {
							$lembur = 0;
						}
						$lembur = min($lembur, 12 * 3600);
					} else {
						$lembur = $durasi;
					}

					// Bulatkan ke menit penuh
					$lembur = floor($lembur / 60) * 60;

					if ($lembur > 0) {
						$totalLemburDetik += $lembur;
						$r['lembur'] = true;
						$r['total_lembur'] = $this->secondsToHM($lembur);
					}
				}

				$totalHadir++;
			}
			unset($r);

			$totalTelat = sprintf('%d:%02d', floor($totalTelatDetik / 3600), floor(($totalTelatDetik % 3600) / 60));
			$totalLembur = sprintf('%d:%02d', floor($totalLemburDetik / 3600), floor(($totalLemburDetik % 3600) / 60));

			// Filter telat
			if ($telat !== '' && $telat !== null) {
				$rekap = array_filter($rekap, fn($r) => $telat == '1' ? $r['telat'] : !$r['telat']);
			}

			if ($status_pegawai) {
				$rekap = array_filter($rekap, fn($r) => ($karyawan_map[$r['karyawan_id']]->status_pegawai ?? '') === $status_pegawai);
			}

			return [
				'rekap' => $rekap,
				'karyawan' => $karyawan,
				'karyawan_map' => $karyawan_map,
				'status_list' => $status_list,
				'totalHadir' => $totalHadir,
				'totalTelat' => $totalTelat,
				'totalLembur' => $totalLembur
			];
		}

		private function hitungTelat($jamMasuk, $jadwalMasuk, $cutiHariIni = false, $isLibur = false)
		{
			if (!$jamMasuk || !$jadwalMasuk || $cutiHariIni || $isLibur) return 0;

			$selisihDetik = strtotime($jamMasuk) - strtotime($jadwalMasuk);

			if ($selisihDetik >= 60 && $selisihDetik <= 4 * 3600) {
				return floor($selisihDetik / 60) * 60;
			}
			return 0;
		}


		private function resolveShiftAndJadwal($shift1, $shift2, $shift3, $jam_masuk, $tanggal)
		{
			$jamMasukTs = strtotime($jam_masuk);
			$earlyTolerance = 3600;
			$candidates = [];

			// SHIFT 1
			if ($shift1) {
				[$s, $e] = explode('-', $shift1);
				$start = strtotime("$tanggal $s:00");
				$end = strtotime("$tanggal $e:00");
				if ($jamMasukTs >= ($start - $earlyTolerance) && $jamMasukTs <= $end) $candidates[] = ['Shift 1', $start, $end, false];
			}
			// SHIFT 2
			if ($shift2) {
				[$s, $e] = explode('-', $shift2);
				$start = strtotime("$tanggal $s:00");
				$end = strtotime("$tanggal $e:00");
				if ($jamMasukTs >= ($start - $earlyTolerance) && $jamMasukTs <= $end) $candidates[] = ['Shift 2', $start, $end, false];
			}
			// SHIFT 3 MALAM
			if ($shift3) {
				[$s, $e] = explode('-', $shift3);
				$start = strtotime("$tanggal $s:00");
				$end = strtotime("$tanggal $e:00 +1 day");
				$endMorning = strtotime("$tanggal $e:00");
				if ($jamMasukTs >= ($start - $earlyTolerance) || ($jamMasukTs <= $endMorning && date('Y-m-d', $jamMasukTs) != $tanggal)) $candidates[] = ['Shift 3 (Malam)', $start, $end, true];
			}

			if (!$candidates) return ['-', null, null, false];
			usort($candidates, fn($a, $b) => abs($jamMasukTs - $a[1]) <=> abs($jamMasukTs - $b[1]));
			[$name, $start, $end, $malam] = $candidates[0];
			return [$name, date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end), $malam];
		}

		private function secondsToHM($seconds)
		{
			$minutes = intdiv($seconds, 60);
			$hours = intdiv($minutes, 60);
			$minutes = $minutes % 60;
			return sprintf('%02d:%02d', $hours, $minutes);
		}


		private function getDivisiList()
		{
			return $this->db_siap
				->select('d.divisiid, d.namadiv')
				->from('karyawan k')
				->join('divisi d', 'd.divisiid = k.divisiid', 'inner')
				->where('k.st_aktif', 1)
				->where('d.namadiv IS NOT NULL', null, false)
				->where("TRIM(d.namadiv) <> ''", null, false)
				->group_by(['d.divisiid', 'd.namadiv'])
				->order_by('d.namadiv', 'ASC')
				->get()
				->result();
		}

		public function export_excel()
		{
			// Jangan tampilkan warning/notices ke output file Excel.
			ini_set('display_errors', '0');
			error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

			// ================== SECURITY ==================
			if (!$this->session->userdata('admin_login')) {
				redirect('admin/login');
			}

			// ================== FILTER ==================
			$dari              = $this->input->get('dari');
			$sampai            = $this->input->get('sampai');
			$user_id           = $this->input->get('user_id');
			$telat             = $this->input->get('telat');
			$status_pegawai    = $this->input->get('status_pegawai');
			$divisi_id         = $this->input->get('divisi_id');
			$tipe_pegawai_id   = $this->input->get('tipe_pegawai_id');

			if (!$dari || !$sampai) {
				$dari = $sampai = date('Y-m-d');
			}

			// ================== AMBIL DATA REKAP ==================
			$data = $this->buildRekap(
				$dari,
				$sampai,
				$user_id,
				$telat,
				$status_pegawai,
				$divisi_id,
				$tipe_pegawai_id
			);

			$rekap        = $data['rekap'];
			$totalTelat   = $data['totalTelat'];
			$totalLembur  = $data['totalLembur'];

			// Urutan sama seperti tampilan rekap: tanggal terbaru di atas.
			usort($rekap, function ($a, $b) {
				return strcmp($b['tanggal'], $a['tanggal']);
			});

			// ================== LABEL FILTER ==================
			$namaPegawaiFilter = 'Semua Pegawai';

			if (
				$user_id &&
				isset($data['karyawan_map'][$user_id])
			) {
				$pegawaiFilter = $data['karyawan_map'][$user_id];

				$namaPegawaiFilter = !empty($pegawaiFilter->nama_asli)
					? $pegawaiFilter->nama_asli
					: (
						!empty($pegawaiFilter->nama)
							? $pegawaiFilter->nama
							: 'Pegawai ID ' . $user_id
					);
			}

			$namaDivisiFilter = 'Semua Divisi';

			if ($divisi_id) {
				foreach ($this->getDivisiList() as $divisiItem) {
					if (
						(string) $divisiItem->divisiid ===
						(string) $divisi_id
					) {
						$namaDivisiFilter = $divisiItem->namadiv;
						break;
					}
				}
			}

			$tipePegawaiMap = array(
				'1' => 'Dokter',
				'2' => 'Perawat',
				'3' => 'Security',
				'4' => 'Cleaning Service',
				'5' => 'Staf'
			);

			$namaTipePegawai = 'Semua Tipe';

			if (
				$tipe_pegawai_id !== '' &&
				$tipe_pegawai_id !== null
			) {
				$tipeKey = (string) $tipe_pegawai_id;

				$namaTipePegawai = isset($tipePegawaiMap[$tipeKey])
					? $tipePegawaiMap[$tipeKey]
					: 'Tipe ID ' . $tipeKey;
			}

			$namaStatusPegawai = !empty($status_pegawai)
				? $status_pegawai
				: 'Semua Status';

			if ((string) $telat === '1') {
				$namaStatusPresensi = 'Telat';
			} elseif ((string) $telat === '0') {
				$namaStatusPresensi = 'Tidak Telat';
			} else {
				$namaStatusPresensi = 'Semua';
			}

			$bulanIndonesia = array(
				1  => 'Januari',
				2  => 'Februari',
				3  => 'Maret',
				4  => 'April',
				5  => 'Mei',
				6  => 'Juni',
				7  => 'Juli',
				8  => 'Agustus',
				9  => 'September',
				10 => 'Oktober',
				11 => 'November',
				12 => 'Desember'
			);

			$formatTanggalIndonesia = function ($tanggal) use (
				$bulanIndonesia
			) {
				$timestamp = strtotime($tanggal);

				if (!$timestamp) {
					return $tanggal;
				}

				return date('d', $timestamp)
					. ' '
					. $bulanIndonesia[(int) date('n', $timestamp)]
					. ' '
					. date('Y', $timestamp);
			};

			$periodeText = $formatTanggalIndonesia($dari)
				. ' s/d '
				. $formatTanggalIndonesia($sampai);

			$adminName = $this->session->userdata('admin_name');

			if (empty($adminName)) {
				$adminName = 'Administrator';
			}

			// ================== LOAD PhpSpreadsheet ==================
			$this->load->library('excel');
			require_once APPPATH . 'libraries/Spreadsheet_safe.php';

			$objPHPExcel = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

			// ================== PROPERTIES ==================
			$objPHPExcel->getProperties()
				->setCreator('Sistem Presensi')
				->setLastModifiedBy($adminName)
				->setTitle('Rekap Presensi Pegawai')
				->setSubject('Rekap Presensi Pegawai')
				->setDescription(
					'Rekap presensi berdasarkan filter pada halaman admin.'
				);

			// ================== SHEET ==================
			$sheet = $objPHPExcel->setActiveSheetIndex(0);
			$sheet->setTitle('Rekap Presensi');
			$sheet->setShowGridlines(false);

			// ================== JUDUL ==================
			Spreadsheet_safe::text(
				$sheet,
				'A1',
				'REKAP PRESENSI PEGAWAI'
			);
			$sheet->mergeCells('A1:L1');

			Spreadsheet_safe::text(
				$sheet,
				'A2',
				'Periode: ' . $periodeText
			);
			$sheet->mergeCells('A2:L2');

			Spreadsheet_safe::text(
				$sheet,
				'A3',
				'FILTER YANG DIGUNAKAN'
			);
			$sheet->mergeCells('A3:L3');

			// Baris filter pertama.
			Spreadsheet_safe::text($sheet, 'A4', 'Divisi');
			Spreadsheet_safe::text($sheet, 'B4', $namaDivisiFilter);
			$sheet->mergeCells('B4:C4');

			Spreadsheet_safe::text($sheet, 'D4', 'Pegawai');
			Spreadsheet_safe::text($sheet, 'E4', $namaPegawaiFilter);
			$sheet->mergeCells('E4:G4');

			Spreadsheet_safe::text($sheet, 'H4', 'Status Pegawai');
			Spreadsheet_safe::text($sheet, 'I4', $namaStatusPegawai);
			$sheet->mergeCells('I4:J4');

			Spreadsheet_safe::text($sheet, 'K4', 'Tipe Pegawai');
			Spreadsheet_safe::text($sheet, 'L4', $namaTipePegawai);

			// Baris filter kedua.
			Spreadsheet_safe::text($sheet, 'A5', 'Status Presensi');
			Spreadsheet_safe::text($sheet, 'B5', $namaStatusPresensi);
			$sheet->mergeCells('B5:C5');

			Spreadsheet_safe::text($sheet, 'D5', 'Dibuat Oleh');
			Spreadsheet_safe::text($sheet, 'E5', $adminName);
			$sheet->mergeCells('E5:G5');

			Spreadsheet_safe::text($sheet, 'H5', 'Waktu Cetak');
			Spreadsheet_safe::text(
				$sheet,
				'I5',
				date('d-m-Y H:i:s')
			);
			$sheet->mergeCells('I5:L5');

			// ================== HEADER TABEL ==================
			$headerRow = 7;

			$headers = array(
				'No',
				'Nama',
				'Divisi',
				'Status Pegawai',
				'Tanggal',
				'Shift',
				'Jadwal Masuk',
				'Jam Masuk',
				'Jam Pulang',
				'Total Telat',
				'Total Lembur',
				'Keterangan'
			);

			$col = 'A';

			foreach ($headers as $header) {
				Spreadsheet_safe::text(
					$sheet,
					$col . $headerRow,
					$header
				);
				$col++;
			}

			// ================== ISI DATA ==================
			$row = $headerRow + 1;
			$no  = 1;

			foreach ($rekap as $r) {
				$keterangan = array();

				if ($r['telat']) {
					$keterangan[] = 'Telat';
				}

				if ($r['lembur']) {
					$keterangan[] = 'Lembur';
				}

				if (empty($keterangan)) {
					$keterangan[] = 'Tepat';
				}

				$pegawai = isset(
					$data['karyawan_map'][$r['karyawan_id']]
				)
					? $data['karyawan_map'][$r['karyawan_id']]
					: null;

				$divisiNama = $pegawai && !empty($pegawai->namadiv)
					? $pegawai->namadiv
					: '-';

				$statusPegawai = $pegawai &&
					!empty($pegawai->status_pegawai)
						? $pegawai->status_pegawai
						: '-';

				Spreadsheet_safe::number($sheet, 'A' . $row, $no++);
				Spreadsheet_safe::text($sheet, 'B' . $row, $r['nama']);
				Spreadsheet_safe::text($sheet, 'C' . $row, $divisiNama);
				Spreadsheet_safe::text($sheet, 'D' . $row, $statusPegawai);
				Spreadsheet_safe::text(
					$sheet,
					'E' . $row,
					date(
						'd-m-Y',
						strtotime($r['tanggal'])
					)
				);
				Spreadsheet_safe::text($sheet, 'F' . $row, $r['shift']);
				Spreadsheet_safe::text($sheet, 'G' . $row, $r['jadwal_masuk']);
				Spreadsheet_safe::text($sheet, 'H' . $row, $r['jam_masuk']);
				Spreadsheet_safe::text($sheet, 'I' . $row, $r['jam_pulang']);
				Spreadsheet_safe::text($sheet, 'J' . $row, $r['total_telat']);
				Spreadsheet_safe::text($sheet, 'K' . $row, $r['total_lembur']);
				Spreadsheet_safe::text(
					$sheet,
					'L' . $row,
					implode(', ', $keterangan)
				);

				// Warna selang-seling supaya mudah dibaca.
				if (($row % 2) === 0) {
					$sheet->getStyle(
						'A' . $row . ':L' . $row
					)
						->getFill()
						->setFillType(
							\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID
						)
						->getStartColor()
						->setRGB('FFF9F4');
				}

				$row++;
			}

			$lastDataRow = $row - 1;

			if (empty($rekap)) {
				Spreadsheet_safe::text(
					$sheet,
					'A' . $row,
					'Data tidak ditemukan berdasarkan filter yang dipilih.'
				);
				$sheet->mergeCells(
					'A' . $row . ':L' . $row
				);
				$lastDataRow = $row;
				$row++;
			}

			// ================== TOTAL ==================
			$totalRow = $row + 1;

			Spreadsheet_safe::text(
				$sheet,
				'A' . $totalRow,
				'TOTAL'
			);
			$sheet->mergeCells(
				'A' . $totalRow . ':I' . $totalRow
			);

			Spreadsheet_safe::text(
				$sheet,
				'J' . $totalRow,
				$totalTelat
			);
			Spreadsheet_safe::text(
				$sheet,
				'K' . $totalRow,
				$totalLembur
			);
			Spreadsheet_safe::text(
				$sheet,
				'L' . $totalRow,
				count($rekap) . ' baris'
			);

			// ================== STYLE JUDUL ==================
			$sheet->getStyle('A1:L1')
				->getFont()
				->setBold(true)
				->setSize(16)
				->getColor()
				->setRGB('FFFFFF');

			$sheet->getStyle('A1:L1')
				->getFill()
				->setFillType(
					\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID
				)
				->getStartColor()
				->setRGB('783515');

			$sheet->getStyle('A1:L1')
				->getAlignment()
				->setHorizontal(
					\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
				)
				->setVertical(
					\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
				);

			$sheet->getRowDimension(1)->setRowHeight(30);

			$sheet->getStyle('A2:L2')
				->getFont()
				->setBold(true)
				->setSize(11)
				->getColor()
				->setRGB('5A2D12');

			$sheet->getStyle('A2:L2')
				->getAlignment()
				->setHorizontal(
					\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
				);

			$sheet->getStyle('A3:L3')
				->getFont()
				->setBold(true)
				->getColor()
				->setRGB('6F2F10');

			$sheet->getStyle('A3:L3')
				->getFill()
				->setFillType(
					\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID
				)
				->getStartColor()
				->setRGB('F1DFCE');

			$sheet->getStyle('A3:L3')
				->getAlignment()
				->setHorizontal(
					\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
				);

			// ================== STYLE FILTER ==================
			foreach (
				array('A4', 'D4', 'H4', 'K4', 'A5', 'D5', 'H5')
				as $filterLabelCell
			) {
				$sheet->getStyle($filterLabelCell)
					->getFont()
					->setBold(true)
					->getColor()
					->setRGB('6F2F10');

				$sheet->getStyle($filterLabelCell)
					->getFill()
					->setFillType(
						\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID
					)
					->getStartColor()
					->setRGB('F8EBDD');
			}

			$sheet->getStyle('A4:L5')
				->getAlignment()
				->setVertical(
					\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
				)
				->setWrapText(true);

			$sheet->getStyle('A4:L5')
				->getBorders()
				->getAllBorders()
				->setBorderStyle(
					\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN
				)
				->getColor()
				->setRGB('E1C7B1');

			$sheet->getRowDimension(4)->setRowHeight(24);
			$sheet->getRowDimension(5)->setRowHeight(24);
			$sheet->getRowDimension(6)->setRowHeight(8);

			// ================== STYLE HEADER TABEL ==================
			$sheet->getStyle(
				'A' . $headerRow . ':L' . $headerRow
			)
				->getFont()
				->setBold(true)
				->getColor()
				->setRGB('FFFFFF');

			$sheet->getStyle(
				'A' . $headerRow . ':L' . $headerRow
			)
				->getFill()
				->setFillType(
					\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID
				)
				->getStartColor()
				->setRGB('8A3F1B');

			$sheet->getStyle(
				'A' . $headerRow . ':L' . $headerRow
			)
				->getAlignment()
				->setHorizontal(
					\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
				)
				->setVertical(
					\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
				)
				->setWrapText(true);

			$sheet->getRowDimension($headerRow)->setRowHeight(30);

			// ================== STYLE DATA ==================
			$sheet->getStyle(
				'A' . $headerRow . ':L' . $totalRow
			)
				->getBorders()
				->getAllBorders()
				->setBorderStyle(
					\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN
				)
				->getColor()
				->setRGB('E5D4C5');

			if ($lastDataRow >= ($headerRow + 1)) {
				$sheet->getStyle(
					'A' . ($headerRow + 1) . ':L' . $lastDataRow
				)
					->getAlignment()
					->setVertical(
						\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
					)
					->setWrapText(true);

				$sheet->getStyle(
					'A' . ($headerRow + 1) . ':A' . $lastDataRow
				)
					->getAlignment()
					->setHorizontal(
						\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
					);

				$sheet->getStyle(
					'D' . ($headerRow + 1) . ':K' . $lastDataRow
				)
					->getAlignment()
					->setHorizontal(
						\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
					);
			}

			// ================== STYLE TOTAL ==================
			$sheet->getStyle(
				'A' . $totalRow . ':L' . $totalRow
			)
				->getFont()
				->setBold(true)
				->getColor()
				->setRGB('5A2D12');

			$sheet->getStyle(
				'A' . $totalRow . ':L' . $totalRow
			)
				->getFill()
				->setFillType(
					\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID
				)
				->getStartColor()
				->setRGB('F1DFCE');

			$sheet->getStyle(
				'A' . $totalRow . ':L' . $totalRow
			)
				->getAlignment()
				->setVertical(
					\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
				);

			$sheet->getStyle('A' . $totalRow)
				->getAlignment()
				->setHorizontal(
					\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT
				);

			$sheet->getRowDimension($totalRow)->setRowHeight(25);

			// ================== FORMAT JAM ==================
			if ($lastDataRow >= ($headerRow + 1)) {
				$sheet->getStyle(
					'J' . ($headerRow + 1)
					. ':K'
					. $lastDataRow
				)
					->getNumberFormat()
					->setFormatCode('[h]:mm');
			}

			// ================== LEBAR KOLOM ==================
			$columnWidths = array(
				'A' => 7,
				'B' => 30,
				'C' => 32,
				'D' => 18,
				'E' => 15,
				'F' => 17,
				'G' => 22,
				'H' => 22,
				'I' => 22,
				'J' => 15,
				'K' => 15,
				'L' => 18
			);

			foreach ($columnWidths as $column => $width) {
				$sheet->getColumnDimension($column)
					->setWidth($width);
			}

			// ================== FREEZE / FILTER / CETAK ==================
			$sheet->freezePane(
				'A' . ($headerRow + 1)
			);

			if ($lastDataRow >= $headerRow) {
				$sheet->setAutoFilter(
					'A' . $headerRow . ':L' . $lastDataRow
				);
			}

			$sheet->getPageSetup()
				->setOrientation(
					\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
				)
				->setPaperSize(
					\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4
				)
				->setFitToWidth(1)
				->setFitToHeight(0);

			$sheet->getPageMargins()
				->setTop(0.5)
				->setRight(0.35)
				->setLeft(0.35)
				->setBottom(0.5);

			$sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(
				$headerRow,
				$headerRow
			);

			// ================== OUTPUT ==================
			$filename = 'Rekap_Presensi_'
				. $dari
				. '_sd_'
				. $sampai
				. '.xlsx';

			// Bersihkan seluruh output sebelumnya. Satu karakter spasi/tab saja
			// dapat membuat file XLSX tidak bisa dibuka oleh Microsoft Excel.
			while (ob_get_level() > 0) {
				ob_end_clean();
			}

			header(
				'Content-Type: '
				. 'application/vnd.openxmlformats-officedocument.'
				. 'spreadsheetml.sheet'
			);
			header(
				'Content-Disposition: attachment; filename="'
				. $filename
				. '"'
			);
			header('Content-Transfer-Encoding: binary');
			header('Cache-Control: max-age=0, must-revalidate');
			header('Pragma: public');
			header('Expires: 0');

			$writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter(
				$objPHPExcel,
				'Xlsx'
			);
			$writer->save('php://output');
			exit;
		}

	}
