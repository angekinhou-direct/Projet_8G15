<?php
declare(strict_types=1);

// POST /auth/logout.php
require __DIR__ . '/../config/bootstrap.php';
require_method('POST');
verify_csrf();

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

json_out(['success' => true]);
