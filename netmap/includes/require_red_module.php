<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
$redGuardIsApi = strpos(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')), '/api/') !== false;
$netmapModuleKey = isset($netmapModuleKey)
    ? (string)$netmapModuleKey
    : (string)($_GET['modulo'] ?? 'red');
if (!in_array($netmapModuleKey, ['red', 'fibra'], true)) {
    http_response_code(400);
    if ($redGuardIsApi) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['estado' => 'error', 'mensaje' => 'Módulo inválido.'], JSON_UNESCAPED_UNICODE);
    } else {
        echo 'Módulo inválido.';
    }
    exit;
}

auth_require_module($conexion, $netmapModuleKey, $redGuardIsApi);
$moduleStatement = $conexion->prepare('SELECT id_modulo FROM modulos WHERE clave=? AND activo=1 LIMIT 1');
if (!$moduleStatement) {
    throw new RuntimeException('No se pudo consultar el módulo actual: ' . $conexion->error);
}
$moduleStatement->bind_param('s', $netmapModuleKey);
$moduleStatement->execute();
$module = $moduleStatement->get_result()->fetch_assoc();
$moduleStatement->close();
if (!$module) {
    http_response_code(403);
    exit('El módulo solicitado no está disponible.');
}
$netmapModuleId = (int)$module['id_modulo'];

try {
    $moduleScopeReady = $conexion->query('SELECT id_modulo FROM tipos_equipo LIMIT 0');
    if (!$moduleScopeReady) {
        throw new RuntimeException('Falta la columna id_modulo en tipos_equipo.');
    }
} catch (mysqli_sql_exception $error) {
    http_response_code(503);
    $message = 'Aplica migraciones/008_tipos_equipo_modulos.sql para separar los inventarios de Red y Fibra.';
    if ($redGuardIsApi) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['estado' => 'error', 'mensaje' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Preparación pendiente</title><body><h1>Preparación pendiente</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></body></html>';
    }
    exit;
}
