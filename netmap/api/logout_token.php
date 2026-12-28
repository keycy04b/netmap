<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once dirname(__DIR__) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['estado' => 'error', 'mensaje' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!auth_current_user($conexion)) {
    http_response_code(401);
    echo json_encode(['estado' => 'error', 'mensaje' => 'Inicia sesión para continuar.'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['estado' => 'ok', 'csrf_token' => auth_csrf_token()], JSON_UNESCAPED_UNICODE);
