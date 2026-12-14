<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Synthetic fixtures only; no application bootstrap, credentials, or database.
define('BASEPATH', __DIR__);
date_default_timezone_set('Asia/Jakarta');
require __DIR__ . '/../../application/libraries/Simrs_manual_tolerance.php';

$tolerance_assertions = 0;
function tolerance_check($condition, $label) {
    global $tolerance_assertions; $tolerance_assertions++;
    if (!$condition) throw new Exception('FAIL: ' . $label);
}
class ToleranceResult {
    private $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function row_array() { return $this->rows ? $this->rows[0] : null; }
    public function result_array() { return $this->rows; }
}
class ToleranceDB {
    public $clock = '2026-10-25 09:00:00'; public $events = array(); public $calls = array();
    public $schema = true; public $fail = false; public $invalid_row = false;
    public function table_exists($name) { return $this->schema && $name === 'simrs_active_sessions'; }
    public function list_fields($name) { return array('pegawai_id_simrs', 'login_method', 'logged_in_at'); }
    public function query($sql, $bindings = array()) {
        tolerance_check(strpos($sql, 'SELECT ') === 0, 'tolerance never mutates persisted data');
        $this->calls[] = array($sql, $bindings);
        if (strpos($sql, 'UTC_TIMESTAMP()') !== false) return new ToleranceResult(array(array('server_time' => $this->clock)));
        tolerance_check(strpos($sql, "login_method IN ('manual', 'qr')") !== false, 'successful QR and manual sessions determine daily assistance status');
        tolerance_check(strpos($sql, "MAX(CASE WHEN login_method = 'qr'") !== false, 'any QR from any module overrides manual assistance on its date');
        tolerance_check(strpos($sql, 'GROUP BY pegawai_id_simrs, DATE(logged_in_at)') !== false, 'SQL groups by doctor and calendar date');
        tolerance_check(strpos($sql, 'logged_in_at >= ? AND logged_in_at < ?') !== false, 'month uses half-open bounds');
        tolerance_check(strpos($sql, 'modul_id') === false && strpos($sql, 'simrs_user_id') === false, 'account and module cannot split allowance');
        if ($this->fail) return false;
        if ($this->invalid_row) return new ToleranceResult(array(array('pegawai_id_simrs' => '999', 'tolerance_date' => '2026-10-01')));
        $rows = array();
        foreach ($this->events as $event) {
            if (!in_array($event['method'], array('manual', 'qr'), true) || $event['at'] < $bindings[0] || $event['at'] >= $bindings[1] ||
                !in_array((string) $event['id'], array_map('strval', array_slice($bindings, 2)), true)) continue;
            $date = substr($event['at'], 0, 10);
            $key = $event['id'] . ':' . $date;
            if (!isset($rows[$key])) $rows[$key] = array('pegawai_id_simrs' => $event['id'], 'tolerance_date' => $date, 'has_qr' => 0, 'has_manual' => 0);
            $rows[$key][$event['method'] === 'qr' ? 'has_qr' : 'has_manual'] = 1;
        }
        return new ToleranceResult(array_values($rows));
    }
    public function add($id, $date, $method = 'manual', $times = 1) {
        for ($n = 0; $n < $times; $n++) $this->events[] = array('id' => $id, 'at' => $date . ' 08:' . str_pad($n, 2, '0', STR_PAD_LEFT) . ':00', 'method' => $method);
    }
}

$db = new ToleranceDB();
$usage = Simrs_manual_tolerance::usage($db, 11);
tolerance_check($usage['available'] && $usage['used_days'] === 0 && $usage['remaining_days'] === 7, 'empty successful history is zero of seven');
tolerance_check($usage['period'] === '2026-10' && $usage['manual_allowed'] && !$usage['today_used'], 'period comes from database WIB clock');
$db->add(11, '2026-10-03', 'manual', 5);
$db->add(11, '2026-10-04', 'qr', 5);
$db->add(11, '2026-10-05', 'password', 5);
$db->add(11, '2026-09-30'); $db->add(11, '2026-11-01'); $db->add(22, '2026-10-04');
$usage = Simrs_manual_tolerance::usage($db, '11');
tolerance_check($usage['used_days'] === 1 && $usage['dates'] === array('2026-10-03'), 'five manual logins count once, QR/password/other doctors and months excluded');
tolerance_check($usage['usage_percent'] === 14 && $usage['remaining_days'] === 6, 'usage percentage is rounded and remaining is seven minus distinct days');
foreach (array('06', '07', '08', '09') as $day) $db->add(11, '2026-10-' . $day);
$usage = Simrs_manual_tolerance::usage($db, 11);
tolerance_check($usage['used_days'] === 5 && $usage['usage_percent'] === 71, 'five days means 71 percent');
$db->add(11, '2026-10-10');
$usage = Simrs_manual_tolerance::usage($db, 11);
tolerance_check($usage['used_days'] === 6 && $usage['manual_allowed'], 'seventh unused day is still allowed');
$db->add(11, '2026-10-25', 'manual', 10);
$usage = Simrs_manual_tolerance::usage($db, 11);
tolerance_check($usage['used_days'] === 7 && $usage['usage_percent'] === 100 && $usage['remaining_days'] === 0, 'seven days reach the reporting threshold');
tolerance_check($usage['date_ordinals']['2026-10-25'] === 7 && $usage['date_statuses']['2026-10-25'] === 'within_tolerance', 'seventh distinct assistance date is still within tolerance');
tolerance_check($usage['today_used'] && $usage['manual_allowed'], 'unlimited further approvals on the same seventh day remain permitted');
$db->clock = '2026-10-26 00:00:00';
$usage = Simrs_manual_tolerance::usage($db, 11);
tolerance_check($usage['manual_allowed'] && !$usage['today_used'] && $usage['prospective_day_ordinal'] === 8, 'new eighth calendar date remains allowed and will be a violation');
$db->clock = '2026-11-01 00:00:00';
$usage = Simrs_manual_tolerance::usage($db, 11);
tolerance_check($usage['used_days'] === 1 && $usage['today_used'] && $usage['manual_allowed'], 'new month starts with only its own preexisting successful day');
$db->clock = '2026-12-01 00:00:00';
$usage = Simrs_manual_tolerance::usage($db, 11);
tolerance_check($usage['used_days'] === 0 && $usage['remaining_days'] === 7, 'new empty month resets naturally without deleting history');
$usage = Simrs_manual_tolerance::batch($db, array(11, '22', 11), '2026-10');
tolerance_check(count($usage) === 2 && $usage[11]['used_days'] === 7 && $usage[22]['used_days'] === 1, 'batch deduplicates identities and retains historical usage');
tolerance_check(count($db->events) > 20, 'history is retained after monthly reset');
$before = count($db->calls);
$usage = Simrs_manual_tolerance::batch($db, array(11, 22, 33), '2026-10', $db->clock);
tolerance_check(count($db->calls) === $before + 1, 'batch uses one grouped SELECT when clock snapshot already supplied');
tolerance_check($usage[33]['available'] && $usage[33]['used_days'] === 0, 'mapped doctor without successful manual access gets real zero');
for ($n = 11; $n <= 20; $n++) $db->add(11, '2026-10-' . $n);
$usage = Simrs_manual_tolerance::batch($db, array(11), '2026-10', $db->clock);
tolerance_check($usage[11]['used_days'] > 7 && $usage[11]['usage_percent'] === 100 && $usage[11]['remaining_days'] === 0, 'legacy history above allowance remains visible, progress capped at 100 percent');
tolerance_check($usage[11]['manual_allowed'] && $usage[11]['violation_days'] === $usage[11]['used_days'] - 7
    && $usage[11]['over_limit_days'] === $usage[11]['violation_days'], 'above-threshold history is counted without locking assistance');
tolerance_check($usage[11]['date_statuses']['2026-10-11'] === 'within_tolerance' && $usage[11]['date_statuses']['2026-10-12'] === 'over_tolerance', 'ordinal order follows sorted dates even when dates are not consecutive');
$db->add(11, '2026-10-03', 'qr');
$usage = Simrs_manual_tolerance::batch($db, array(11), '2026-10', '2026-10-03 23:00:00');
tolerance_check(!in_array('2026-10-03', $usage[11]['dates'], true) && in_array('2026-10-03', $usage[11]['qr_dates'], true)
    && $usage[11]['date_statuses']['2026-10-03'] === 'qr', 'QR on a manual date removes that date from assistance usage');
tolerance_check($usage[11]['today_qr'] && !$usage[11]['today_used'] && $usage[11]['prospective_day_ordinal'] === null, 'same-day QR never projects a manual violation or notification');
tolerance_check($usage[11]['date_ordinals']['2026-10-12'] === 7 && $usage[11]['date_statuses']['2026-10-12'] === 'within_tolerance', 'later QR recalculates subsequent manual-only ordinal and status');
$db->add(11, '2026-10-26', 'manual', 5);
$usage = Simrs_manual_tolerance::batch($db, array(11), '2026-10', '2026-10-26 23:00:00');
$days = $usage[11]['used_days'];
$db->add(11, '2026-10-26', 'manual', 5);
$repeated = Simrs_manual_tolerance::batch($db, array(11), '2026-10', '2026-10-26 23:59:59');
tolerance_check($repeated[11]['used_days'] === $days && $repeated[11]['violation_days'] === $days - 7
    && $repeated[11]['date_statuses']['2026-10-26'] === 'over_tolerance' && $repeated[11]['manual_allowed'], 'repeated assistance on an over-threshold date counts one violation date and stays allowed');
$db->fail = true;
$usage = Simrs_manual_tolerance::usage($db, 11);
tolerance_check(!$usage['available'] && $usage['used_days'] === null && !$usage['manual_allowed'], 'database failure fails closed without pretending usage is zero');
$db->fail = false; $db->schema = false;
tolerance_check(!Simrs_manual_tolerance::usage($db, 11)['available'], 'missing registry is unavailable');
$db->schema = true; $db->invalid_row = true;
tolerance_check(!Simrs_manual_tolerance::usage($db, 11)['available'], 'unexpected doctor in database result cannot leak or count as another identity');
$db->invalid_row = false;
tolerance_check(!Simrs_manual_tolerance::usage($db, '11 OR 1=1')['available'], 'invalid identity never reaches SQL');
tolerance_check(Simrs_manual_tolerance::batch($db, array()) === array(), 'empty paginated doctor list makes no query');
tolerance_check(!Simrs_manual_tolerance::usage($db, 11, '2026-02-30 12:00:00')['available'], 'invalid clock never silently becomes today');
echo 'PASS tolerance_model ' . $tolerance_assertions . " assertions\n";
