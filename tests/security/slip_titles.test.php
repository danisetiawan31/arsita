<?php
/**
 * The payslip title follows the slip type; the wording is in application/config/slip_titles.php.
 * Offline: the title block of each template is run from a temporary copy of the folder layout,
 * so its own relative path to the config file is exercised. No framework, database or network.
 *
 * php tests/security/slip_titles.test.php
 */

$root = dirname(__DIR__, 2);

// template => its fixed slip type
$templates = array(
    'client_web/api/download-slip/index.php'                  => 'blu',
    'client_web/api/download-slip-thl/index.php'              => 'thl',
    'application/views/admin/upload_slipgaji/pdf.php'         => 'blu',
    'application/views/admin/upload_slipgaji_thl/pdf_thl.php' => 'thl',
);

define('BASEPATH', $root . '/system/');

$tmp = sys_get_temp_dir() . '/slip_titles_' . bin2hex(random_bytes(6));
$configFile = $tmp . '/application/config/slip_titles.php';
$made = array();

function st_check($ok, $msg)
{
    if (!$ok) {
        throw new Exception('FAIL: ' . $msg);
    }
    echo "ok - {$msg}\n";
}

function st_write($path, $content)
{
    global $made;
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0700, true);
    }
    file_put_contents($path, $content);
    $made[$path] = true;
}

/** The title text the template prints with the config as it is now. */
function st_title($probe)
{
    ob_start();
    include $probe;
    $html = ob_get_clean();
    if (!preg_match('~<div class="title">(.*?)</div>~s', $html, $m)) {
        throw new Exception('FAIL: no title in ' . $probe);
    }
    return trim($m[1]);
}

function st_config(array $titles)
{
    global $configFile;
    st_write($configFile, "<?php\ndefined('BASEPATH') or exit('No direct script access allowed');\n"
        . '$config[\'slip_titles\'] = ' . var_export($titles, true) . ";\n");
}

register_shutdown_function(function () use ($tmp, &$made) {
    foreach (array_keys($made) as $file) {
        @unlink($file);
    }
    if (!is_dir($tmp)) {
        return;
    }
    $dirs = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($dirs as $dir) {
        @rmdir($dir->getPathname());
    }
    @rmdir($tmp);
});

$probes = array();
foreach ($templates as $rel => $type) {
    $src = file_get_contents($root . '/' . $rel);
    st_check(!preg_match('/PEGAWAI\s+(BLU|THL)\b/', $src), "{$rel} has no title word typed in");
    st_check(
        preg_match('~<\?php\s+// Title word by slip type.*?<div class="title">.*?</div>~s', $src, $m) === 1,
        "{$rel} has the title block"
    );
    $probes[$rel] = $tmp . '/' . $rel;
    st_write($probes[$rel], $m[0]);
}

$prefix = 'PERINCIAN PENGHASILAN PEGAWAI ';

// The tracked file: each template shows its own type's word.
st_check(is_file($root . '/application/config/slip_titles.php'), 'application/config/slip_titles.php exists');
st_write($configFile, file_get_contents($root . '/application/config/slip_titles.php'));
foreach ($templates as $rel => $type) {
    st_check(st_title($probes[$rel]) === $prefix . strtoupper($type), "{$rel} reads " . strtoupper($type) . ' from the tracked config');
}

// Changed wording: followed by each template, for its own type only. Rendered twice, as a second view load would.
st_config(array('blu' => 'Word A', 'thl' => 'Word B'));
$words = array('blu' => 'Word A', 'thl' => 'Word B');
foreach ($templates as $rel => $type) {
    st_check(st_title($probes[$rel]) === $prefix . $words[$type], "{$rel} takes the word for '{$type}'");
    st_check(st_title($probes[$rel]) === $prefix . $words[$type], "{$rel} takes it again on a second render");
}

st_config(array('blu' => '<b>"x" & y', 'thl' => '<b>"x" & y'));
foreach ($templates as $rel => $type) {
    st_check(st_title($probes[$rel]) === $prefix . '&lt;b&gt;&quot;x&quot; &amp; y', "{$rel} escapes the word");
}

// Missing key: only the other type is listed.
foreach ($templates as $rel => $type) {
    st_config(array($type === 'blu' ? 'thl' : 'blu' => 'Other'));
    st_check(st_title($probes[$rel]) === $prefix . strtoupper($type), "{$rel} shows the type when its key is missing");
}

unlink($configFile);
foreach ($templates as $rel => $type) {
    st_check(st_title($probes[$rel]) === $prefix . strtoupper($type), "{$rel} shows the type when the file is missing");
}

echo "All slip title tests passed.\n";
