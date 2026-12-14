<?php defined('BASEPATH') or exit('No direct script access allowed');

/** Rejected backend sessions return to sign-in; API callers receive its URL. */
class Simrs_admin_session
{
    public static function handle($session, $code, $page = false)
    {
        if (!in_array($code, array('AUTH_REQUIRED', 'AUTH_CHANGED', 'FORBIDDEN'), true)) return null;
        $session->sess_destroy();
        if ($page) {
            redirect('admin/login');
            return null;
        }
        return array('login_url' => site_url('admin/login'));
    }
}
