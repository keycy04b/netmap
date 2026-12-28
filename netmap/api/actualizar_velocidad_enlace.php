<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once dirname(__DIR__) . '/includes/require_red_module.php';

function responderVelocidadEnlace(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderVelocidadEnlace(405, ['estado' => 'error', 'mensaje' => 'Método no permitido.']);
}

$data = json_decode(file_get_contents('php://input'), true);
$linkId = filter_var(is_array($data) ? ($data['id_enlace'] ?? null) : null, FILTER_VALIDATE_INT);
$speedMbps = filter_var(is_array($data) ? ($data['velocidad_mbps'] ?? null) : null, FILTER_VALIDATE_INT);
if (!$linkId || !in_array($speedMbps, [10, 100, 1000], true)) {
    responderVelocidadEnlace(400, ['estado' => 'error', 'mensaje' => 'Enlace o velocidad inválidos.']);
}

$conexion->begin_transaction();
try {
    $lookup = $conexion->prepare(
        'SELECT en.id_enlace
         FROM enlaces en
         INNER JOIN puertos p ON p.id_puerto=en.id_puerto_origen
         INNER JOIN equipos equipo ON equipo.id_equipo=p.id_equipo
         INNER JOIN tipos_equipo tipo ON tipo.id_tipo_equipo=equipo.id_tipo_equipo
         INNER JOIN puertos destino ON destino.id_puerto=en.id_puerto_destino
         INNER JOIN equipos equipo_destino ON equipo_destino.id_equipo=destino.id_equipo
         INNER JOIN tipos_equipo tipo_destino ON tipo_destino.id_tipo_equipo=equipo_destino.id_tipo_equipo
         WHERE en.id_enlace=? AND tipo.id_modulo=? AND tipo_destino.id_modulo=?
         FOR UPDATE'
    );
    $lookup->bind_param('iii', $linkId, $netmapModuleId, $netmapModuleId);
    $lookup->execute();
    if (!$lookup->get_result()->fetch_assoc()) {
        throw new RuntimeException('No se encontró el enlace que deseas editar.');
    }

    $update = $conexion->prepare('UPDATE enlaces SET velocidad_mbps=? WHERE id_enlace=?');
    $update->bind_param('ii', $speedMbps, $linkId);
    $update->execute();
    netmapAudit(
        $conexion,
        'MODIFICACION',
        'ENLACE',
        $linkId,
        'Velocidad del enlace actualizada desde el editor de puertos.',
        ['velocidad_mbps' => $speedMbps]
    );
    $conexion->commit();
    responderVelocidadEnlace(200, [
        'estado' => 'ok',
        'mensaje' => "Velocidad del enlace actualizada a {$speedMbps} Mbps.",
        'velocidad_mbps' => $speedMbps
    ]);
} catch (Throwable $error) {
    $conexion->rollback();
    responderVelocidadEnlace(400, ['estado' => 'error', 'mensaje' => $error->getMessage()]);
}
