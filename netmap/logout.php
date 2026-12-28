<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    auth_redirect('login.php');
}

try {
    auth_verify_csrf();
} catch (InvalidArgumentException $exception) {
    auth_set_flash('error', $exception->getMessage());
    auth_redirect('login.php');
}

$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $params['path'],
    'domain' => $params['domain'],
    'secure' => $params['secure'],
    'httponly' => $params['httponly'],
    'samesite' => $params['samesite'] ?? 'Lax'
]);
session_destroy();
auth_redirect('login.php');
