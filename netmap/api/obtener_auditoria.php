<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';

try {
    $sql = "
        SELECT
            a.id_log,
            a.tipo_accion,
            a.entidad_afectada,
            a.id_registro_afectado,
            a.descripcion_cambio,
            a.fecha_hora,
            COALESCE(NULLIF(a.usuario_nombre, ''), u.nombre_completo, u.nombre_usuario, 'Sistema') AS usuario
        FROM registro_auditoria a
        LEFT JOIN usuarios u ON u.id_usuario = a.id_usuario
        ORDER BY a.fecha_hora DESC, a.id_log DESC
        LIMIT 500
    ";
    $result = $conexion->query($sql);
    if (!$result) {
        http_response_code(500);
        echo json_encode(['estado' => 'error', 'mensaje' => 'No se pudo consultar la auditoría. Verifica que la migración 005 esté aplicada.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'estado' => 'ok',
        'registros' => $result->fetch_all(MYSQLI_ASSOC)
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    http_response_code(500);
    echo json_encode(['estado' => 'error', 'mensaje' => 'No se pudo cargar el historial de auditoría.'], JSON_UNESCAPED_UNICODE);
}
