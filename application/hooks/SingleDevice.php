<?php defined('BASEPATH') OR exit('No direct script access allowed');

class SingleDevice {

    public function validate() {

        $CI =& get_instance();
        $isApprover = $CI->session->userdata('role') === 'approver_simrs';

        // Phone attendance/SIMRS APIs authenticate separately with PIN/JWT or
        // signed requests. A backend role cookie must not block personal use.
        if ($isApprover && strtolower(trim($CI->router->fetch_directory(), '/')) === 'api') {
            $controller = strtolower($CI->router->fetch_class());
            $method = strtolower($CI->router->fetch_method());
            if (in_array($controller, array('auth', 'auth_karyawan', 'attendance',
                'simrs_access', 'simrs_doctor_login', 'platform_gate'), true)
                || ($controller === 'tracking' && in_array($method, array('save', 'save_batch'), true))
                || ($controller === 'payroll' && $method === 'slip_ticket')) return;
        }

        $isAdmin = $CI->session->userdata('admin_login');
        if (!$isAdmin && !$isApprover && !$CI->session->userdata('login')) {
            return;
        }

        $userId = $CI->session->userdata('admin_id');
        $sessionToken = $CI->session->userdata('session_token');

        if ((!$userId || !$sessionToken) && ($isAdmin || $isApprover)) {
            $CI->session->sess_destroy();
            redirect('admin/login');
            return;
        }

        $user = $CI->db->where('id', $userId)->get('users')->row();

        // Preserve the existing general-user flow, unless its current database
        // role has become restricted since this browser authenticated.
        if (!$isAdmin && !$isApprover && (!$user || $user->role !== 'approver_simrs')) return;

        // Jika token berbeda → logout otomatis
        if (!$user || $user->token !== $sessionToken) {
            $CI->session->sess_destroy();
            redirect('admin/login?msg=logged_elsewhere');
            return;
        }

        // Re-check restricted roles against the database, including sessions that
        // were opened as admin before the account's role was changed.
        if ($isApprover || $user->role === 'approver_simrs') {
            $valid = $isApprover && $user->role === 'approver_simrs'
                && in_array($CI->session->userdata('login'), array(true, 1, '1'), true)
                && $CI->session->userdata('admin_login') === false
                && (string) $CI->session->userdata('user_id') === (string) $userId
                && (string) $user->id === (string) $userId
                && (string) $user->mfa_enabled === '1' && !empty($user->mfa_secret);
            if (!$valid) {
                $CI->session->sess_destroy();
                redirect('admin/login');
                return;
            }

            if (!self::approver_route_allowed($CI->router->fetch_directory(),
                $CI->router->fetch_class(), $CI->router->fetch_method())) {
                $CI->session->sess_destroy();
                redirect('admin/login');
                return;
            }
        }
    }

    public static function approver_route_allowed($directory, $controller, $method) {
        if (strtolower(trim($directory, '/')) !== 'admin') return false;
        $allowed = array(
            'dashboard' => array('index'),
            'simrs_access' => array('index', 'data', 'decide'),
            'login' => array('index', 'logout')
        );
        $controller = strtolower($controller);
        return isset($allowed[$controller]) && in_array(strtolower($method), $allowed[$controller], true);
    }
}
