<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Applies the .sql files under application/migrations/auto/, each one once.
 *
 *   auto/<phase>/<database group>/NNN_name.sql
 *
 * <phase> is "before_switch" or "after_switch"; <database group> is a key of
 * config/database.php (default, siap). Only statements that add something, or
 * update rows matched by a WHERE, are accepted. Every pending file is checked
 * before the first statement runs.
 */
class Sql_migrator
{
    const TABLE = 'schema_migrations';

    private $dir;
    private $dbs;

    /** @param array $config ['dir' => string, 'dbs' => [group => CI database object]] */
    public function __construct(array $config = array())
    {
        $this->dir = isset($config['dir']) ? $config['dir'] : APPPATH . 'migrations/auto';
        $this->dbs = isset($config['dbs']) ? $config['dbs'] : array();
    }

    /** Statements of one file, without comments. */
    public static function split($sql)
    {
        $sql = preg_replace('~/\*.*?\*/~s', '', $sql);
        $sql = preg_replace('~^\s*(--|#).*$~m', '', $sql);
        return array_values(array_filter(array_map('trim', explode(';', $sql)), 'strlen'));
    }

    /** Null when the statement is harmless, otherwise why it is refused. */
    public static function refusal($statement)
    {
        $s = trim(preg_replace('/\s+/', ' ', $statement));
        if (preg_match('/^CREATE TABLE IF NOT EXISTS [`\w]+ ?\(/i', $s)) {
            return preg_match('/\)\s*(AS\s+)?SELECT\b/i', $s) ? 'CREATE TABLE ... SELECT is not allowed' : null;
        }
        if (preg_match('/^ALTER TABLE [`\w]+ (.+)$/i', $s, $m)) {
            // split on commas that are not inside parentheses or quotes
            $clauses = preg_split("/,(?![^(]*\))(?=(?:[^']*'[^']*')*[^']*$)/", $m[1]);
            foreach ($clauses as $clause) {
                if (!preg_match('/^\s*(ADD (COLUMN|INDEX|KEY|UNIQUE KEY|UNIQUE INDEX) IF NOT EXISTS |ALTER COLUMN [`\w]+ SET DEFAULT )/i', $clause)) {
                    return 'ALTER TABLE may only use ADD ... IF NOT EXISTS or SET DEFAULT';
                }
            }
            return null;
        }
        if (preg_match('/^UPDATE [`\w]+ SET .+ WHERE .+$/i', $s)) {
            return null;
        }
        return 'only CREATE TABLE IF NOT EXISTS, ALTER TABLE ... ADD and UPDATE ... WHERE are allowed';
    }

    /** All files of one phase, in name order across databases. */
    public function files($phase)
    {
        $found = array();
        foreach ((array) glob($this->dir . '/' . $phase . '/*/*.sql') as $path) {
            $group = basename(dirname($path));
            $found[basename($path) . '|' . $group] = array(
                'name'     => $phase . '/' . $group . '/' . basename($path),
                'group'    => $group,
                'checksum' => hash('sha256', str_replace("\r\n", "\n", file_get_contents($path))),
                'sql'      => self::split(file_get_contents($path)),
            );
        }
        ksort($found);
        return array_values($found);
    }

    /** Adds 'state': pending, applied, or changed (applied, then edited). */
    public function status($phase)
    {
        $done = $this->applied();
        $files = $this->files($phase);
        foreach ($files as &$file) {
            if (!isset($done[$file['name']])) {
                $file['state'] = 'pending';
            } else {
                $file['state'] = $done[$file['name']] === $file['checksum'] ? 'applied' : 'changed';
            }
        }
        return $files;
    }

    /**
     * @param callable $say receives one line of progress
     * @return bool false when nothing or only part could be applied
     */
    public function run($phase, $say)
    {
        $files = $this->status($phase);
        $problems = array();
        foreach ($files as $file) {
            if ($file['state'] !== 'pending') {
                continue;
            }
            if (!isset($this->dbs[$file['group']])) {
                $problems[] = $file['name'] . ': no database group "' . $file['group'] . '"';
                continue;
            }
            foreach ($file['sql'] as $statement) {
                $why = self::refusal($statement);
                if ($why !== null) {
                    $problems[] = $file['name'] . ': ' . $why;
                }
            }
        }
        if ($problems) {
            foreach ($problems as $problem) {
                $say('REFUSED ' . $problem);
            }
            $say('Nothing was changed.');
            return false;
        }

        $home = $this->dbs['default'];
        $lock = $home->query("SELECT GET_LOCK('arsita_migrate', 5) AS ok");
        if (!$lock || (int) $lock->row()->ok !== 1) {
            $say('Another migration is running. Nothing was changed.');
            return false;
        }

        $ok = $home->query('CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (name VARCHAR(190) NOT NULL PRIMARY KEY,'
            . ' checksum CHAR(64) NOT NULL, applied_at DATETIME NOT NULL) ENGINE=InnoDB') !== false;
        $count = 0;
        foreach ($files as $file) {
            if (!$ok || $file['state'] !== 'pending') {
                continue;
            }
            $db = $this->dbs[$file['group']];
            // Other applications may use the same tables. Give up after 5 s instead of queueing behind
            // a long query, which would also hold up every other query on that table.
            $db->query('SET SESSION lock_wait_timeout = 5');
            foreach ($file['sql'] as $statement) {
                if ($db->query($statement) === false) {
                    $error = $db->error();
                    $say('FAILED ' . $file['name'] . ': ' . $error['message']);
                    $say('Stopped here. Fix the cause and run again; finished statements are safe to repeat.');
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $home->query('INSERT INTO ' . self::TABLE . ' (name, checksum, applied_at) VALUES (?, ?, ?)',
                    array($file['name'], $file['checksum'], date('Y-m-d H:i:s')));
                $say('applied ' . $file['name']);
                $count++;
            }
        }
        $home->query("SELECT RELEASE_LOCK('arsita_migrate')");
        if ($ok) {
            $say($count ? $count . ' file(s) applied.' : 'Nothing to apply.');
        }
        return $ok;
    }

    private function applied()
    {
        $home = $this->dbs['default'];
        if (!$home->table_exists(self::TABLE)) {
            return array();
        }
        $done = array();
        foreach ($home->query('SELECT name, checksum FROM ' . self::TABLE)->result() as $row) {
            $done[$row->name] = $row->checksum;
        }
        return $done;
    }
}
