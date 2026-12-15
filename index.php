<?php
declare(strict_types=1);

require __DIR__ . '/core.php';
require __DIR__ . '/campus_data.php';
require __DIR__ . '/maint_lib.php';
require __DIR__ . '/extras_lib.php';
require __DIR__ . '/layout.php';

$page = preg_replace('/[^a-z_]/', '', (string)($_GET['page'] ?? 'dashboard'));

// page => allowed roles (null = any signed-in user, 'public' = no sign-in needed)
$routes = [
    'login'         => 'public',
    'setup'         => 'public',
    'forgot'        => 'public',
    'reset'         => 'public',
    'logout'        => 'public',
    'dashboard'     => null,
    'report_new'    => ['student', 'security'],
    'cases'         => ['student', 'security', 'guidance', 'dean'],
    'case'          => ['student', 'security', 'guidance', 'dean'],
    'file'          => ['student', 'security', 'guidance', 'dean'],
    'notifications' => ['student', 'security', 'guidance', 'dean', 'admin', 'maintenance'],
    'users'         => ['admin'],
    'user_form'     => ['admin'],
    'settings'      => ['admin'],
    'reports'       => ['guidance', 'dean', 'admin'],
    'students'      => ['guidance', 'dean'],
    'student_record' => ['guidance', 'dean'],
    'audit'         => ['admin'],
    'campus_map'    => ['security', 'guidance', 'admin'],
    'qr_codes'      => ['security', 'guidance', 'admin'],
    'map_data'      => ['security', 'guidance', 'admin'],
    // Campus facility maintenance (separate from violation reporting)
    'maint_new'       => ['student'],
    'maint_requests'  => ['student', 'admin', 'maintenance'],
    'maint_history'   => ['maintenance'],
    'maint_view'      => ['student', 'admin', 'maintenance'],
    'maint_file'      => ['student', 'admin', 'maintenance'],
    'maint_dashboard' => ['admin'],
    'maint_staff'     => ['maintenance'],
    'maint_reports'   => ['admin'],
    'student_lookup' => ['security', 'guidance'],
    'profile'       => null,
];

$user = current_user();
$hasUsers = count(db_read('users')) > 0;

if (!$hasUsers && $page !== 'setup') {
    redirect('setup');
}
if ($hasUsers && $page === 'setup') {
    redirect($user ? 'dashboard' : 'login');
}
if (!array_key_exists($page, $routes)) {
    if (!$user) {
        redirect('login');
    }
    abort_page(404, 'Page not found', 'The page you are looking for does not exist.');
}

$access = $routes[$page];
if ($access !== 'public') {
    if (!$user) {
        if (!is_post() && in_array($page, ['report_new', 'maint_new'], true)) {
            // A QR code scanned while signed out: come back to the form after signing in.
            $_SESSION['after_login'] = ['page' => $page, 'params' => array_filter(['loc' => g('loc'), 'sub' => g('sub')], fn($x) => $x !== '' && mb_strlen($x) < 120)];
        }
        redirect('login');
    }
    if (is_array($access) && !in_array($user['role'], $access, true)) {
        abort_page(403, 'No access', 'Your role does not have access to this page.');
    }
}

// Accounts flagged by the administrator must set a new password before doing anything else.
if ($user && !empty($user['must_change']) && !in_array($page, ['profile', 'logout'], true)) {
    flash('info', 'Please set a new password to continue.');
    redirect('profile');
}

require __DIR__ . '/' . $page . '.php';
