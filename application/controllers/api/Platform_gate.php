<?php defined('BASEPATH') or exit('No direct script access allowed');

/**
 * The script every employee web page loads first. With `force_android_app` on in
 * config/qr_config.php it sends client_web/js/platform-gate.js (iPhone and iPad
 * only, Android users are told to use the app). Otherwise it sends an empty script.
 */
class Platform_gate extends CI_Controller
{
    public function index()
    {
        $this->config->load('qr_config', false, true);
        $script = '/* Android app not required: no device check. */';
        if (filter_var($this->config->item('force_android_app'), FILTER_VALIDATE_BOOLEAN)) {
            $script = file_get_contents(FCPATH . 'client_web/js/platform-gate.js');
        }
        $this->output
            ->set_content_type('application/javascript', 'utf-8')
            ->set_header('Cache-Control: no-store')
            ->set_output($script);
    }
}
