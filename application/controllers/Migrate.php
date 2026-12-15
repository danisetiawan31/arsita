<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Database changes, from the command line only. Run in the application folder:
 *
 *   php index.php migrate                 show what would run (changes nothing)
 *   php index.php migrate run             apply what is needed before switching versions
 *   php index.php migrate after_switch    apply what is needed once the new version is live
 *
 * Every command first prints the database each group is connected to. Add a word after the command
 * (php index.php migrate run develop) and it refuses to change anything unless both database names
 * contain that word.
 *
 * On XAMPP: C:\xampp\php\php.exe index.php migrate
 */
class Migrate extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!is_cli()) {
            show_404();
        }

        $dbs = array();
        foreach (array('default', 'siap') as $group) {
            $db = $this->load->database($group, true);
            $db->db_debug = false;  // errors are reported by the command, not as an HTML page
            $dbs[$group] = $db;
        }
        $this->load->library('sql_migrator', array('dbs' => $dbs));
        $this->announce($dbs);
    }

    /** Says which databases this folder's database.php really leads to; stops on a name mismatch. */
    private function announce(array $dbs)
    {
        $expect = (string) $this->uri->segment(3);
        $wrong = false;
        foreach ($dbs as $group => $db) {
            $row = $db->query('SELECT DATABASE() AS name, @@hostname AS host')->row();
            $name = $row ? (string) $row->name : '(cannot connect)';
            echo 'database group ' . str_pad($group, 8) . ' -> ' . $name . ' on ' . ($row ? $row->host : $db->hostname) . PHP_EOL;
            if ($expect !== '' && strpos($name, $expect) === false) {
                $wrong = true;
            }
        }
        if ($wrong) {
            echo 'STOPPED: a database name does not contain "' . $expect . '". Nothing was changed.' . PHP_EOL;
            exit(1);
        }
    }

    public function index()
    {
        foreach (array('before_switch' => 'migrate run', 'after_switch' => 'migrate after_switch') as $phase => $command) {
            echo PHP_EOL . $phase . '  (php index.php ' . $command . ')' . PHP_EOL;
            foreach ($this->sql_migrator->status($phase) as $file) {
                echo '  ' . str_pad($file['state'], 8) . ' ' . $file['name'] . PHP_EOL;
            }
        }
        echo PHP_EOL . 'Nothing was changed. Back up both databases before applying.' . PHP_EOL;
    }

    public function run($expect = '')
    {
        $this->apply('before_switch');
    }

    public function after_switch($expect = '')
    {
        $this->apply('after_switch');
    }

    private function apply($phase)
    {
        $ok = $this->sql_migrator->run($phase, function ($line) {
            echo $line . PHP_EOL;
        });
        if (!$ok) {
            exit(1);
        }
    }
}
