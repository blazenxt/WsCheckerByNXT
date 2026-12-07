<?php
declare(strict_types=1);

ob_start();
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($rawPath, '/');
if ($path === '') {
    $path = '/';
}

// Public share link: /share/{id}
if (preg_match('#^/share/([a-zA-Z0-9_-]+)$#', $path, $matches)) {
    check_maintenance_gate();
    $shareId = $matches[1];
    require __DIR__ . '/pages/share.php';
    exit;
}

$routes = [
    '/'           => __DIR__ . '/pages/home.php',
    '/login'      => __DIR__ . '/pages/login.php',
    '/signup'     => __DIR__ . '/pages/signup.php',
    '/register'   => __DIR__ . '/pages/signup.php',
    '/logout'     => __DIR__ . '/pages/logout.php',
    '/dashboard'  => __DIR__ . '/pages/dashboard.php',
    '/checker'    => __DIR__ . '/pages/checker.php',
    '/sessions'   => __DIR__ . '/pages/sessions.php',
    '/history'    => __DIR__ . '/pages/history.php',
    '/jobs'       => __DIR__ . '/pages/jobs.php',
    '/lists'      => __DIR__ . '/pages/lists.php',
    '/templates'  => __DIR__ . '/pages/templates.php',
    '/files'      => __DIR__ . '/pages/files.php',
    '/profile'    => __DIR__ . '/pages/profile.php',
    '/api'        => __DIR__ . '/pages/profile.php',
    '/webhooks'   => __DIR__ . '/pages/webhooks.php',
    '/docs'       => __DIR__ . '/pages/docs.php',
    '/settings'   => __DIR__ . '/pages/settings.php',
    '/plans'      => __DIR__ . '/pages/plans.php',
    '/help'       => __DIR__ . '/pages/help.php',
    '/status'     => __DIR__ . '/pages/status.php',
    '/system'     => __DIR__ . '/pages/system.php',
    '/changelog'  => __DIR__ . '/pages/changelog.php',
    '/admin'      => __DIR__ . '/pages/admin.php',
    '/support'    => __DIR__ . '/pages/support.php',
    '/vouchers'   => __DIR__ . '/pages/vouchers.php',
    '/proxies'    => __DIR__ . '/pages/proxies.php',
    '/audit'      => __DIR__ . '/pages/audit.php',
    '/branding'   => __DIR__ . '/pages/branding.php',
    '/security'   => __DIR__ . '/pages/security.php',
];

if (!isset($routes[$path])) {
    render_http_error(404, 'Page Not Found', 'The requested route does not exist.');
}

$activeRoute = $path === '/register' ? '/signup' : $path;
require $routes[$path];
