<?php
// A fresh Docker database runs only .agents/docker/db/, not the migrations. Everything a before_switch
// migration adds must therefore be in there too, or the feature answers 503 (or fails) on a new setup.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('BASEPATH', true);
$root = dirname(__DIR__, 2);
require $root . '/application/libraries/Sql_migrator.php';

$pass = 0;
$fail = 0;
function check($cond, $msg)
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        fwrite(STDERR, "FAIL: {$msg}\n");
    }
}

// Per table, the text of every Docker statement that creates or alters it.
$docker = [];
$files = glob($root . '/.agents/docker/db/*.sql');
sort($files, SORT_STRING);
foreach ($files as $path) {
    foreach (Sql_migrator::split(file_get_contents($path)) as $s) {
        if (preg_match('/^(CREATE TABLE|ALTER TABLE)\s+(?:IF NOT EXISTS\s+)?`?(\w+)`?/i', $s, $m)) {
            $table = strtolower($m[2]);
            $docker[$table] = (isset($docker[$table]) ? $docker[$table] : '') . "\n" . $s;
        }
    }
}
check(count($docker) > 10, 'the Docker schema was read');

$seen = 0;
foreach (glob($root . '/application/migrations/auto/before_switch/*/*.sql') as $path) {
    $file = basename($path);
    foreach (Sql_migrator::split(file_get_contents($path)) as $s) {
        if (preg_match('/^CREATE TABLE IF NOT EXISTS\s+`?(\w+)`?/i', $s, $m)) {
            $seen++;
            check(isset($docker[strtolower($m[1])]), "{$file}: Docker schema lacks table {$m[1]}");
        } elseif (preg_match('/^ALTER TABLE\s+`?(\w+)`?/i', $s, $m)) {
            $table = strtolower($m[1]);
            preg_match_all('/ADD (?:COLUMN|UNIQUE KEY|UNIQUE INDEX|INDEX|KEY) IF NOT EXISTS\s+`?(\w+)`?/i', $s, $added);
            foreach ($added[1] as $name) {
                $seen++;
                check(isset($docker[$table]) && preg_match('/\b' . $name . '\b/i', $docker[$table]) === 1,
                    "{$file}: Docker schema lacks {$m[1]}.{$name}");
            }
        }
    }
}
check($seen > 15, 'the migrations were read');

echo $fail === 0 ? "OK: {$pass} assertions passed\n" : "FAILED: {$fail} of " . ($pass + $fail) . "\n";
exit($fail === 0 ? 0 : 1);
