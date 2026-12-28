<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once dirname(__DIR__) . '/includes/require_red_module.php';

function responder(int $codigo, array $datos): never
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, ['estado' => 'error', 'mensaje' => 'Método no permitido.']);
}

$datos = json_decode(file_get_contents('php://input'), true);
$idPuerto = filter_var($datos['id_puerto'] ?? null, FILTER_VALIDATE_INT);
if (!$idPuerto) {
    responder(400, ['estado' => 'error', 'mensaje' => 'Puerto inválido.']);
}

$conexion->begin_transaction();
try {
    $buscar = $conexion->prepare(
        'SELECT en.id_enlace, en.id_puerto_origen, en.id_puerto_destino
         FROM enlaces en
         INNER JOIN puertos p ON p.id_puerto=?
         INNER JOIN equipos equipo ON equipo.id_equipo=p.id_equipo
         INNER JOIN tipos_equipo tipo ON tipo.id_tipo_equipo=equipo.id_tipo_equipo
         WHERE
           (en.id_puerto_origen = ? OR en.id_puerto_destino = ?)
           AND tipo.id_modulo=?
           AND EXISTS (
               SELECT 1
               FROM puertos otro_puerto
               INNER JOIN equipos otro_equipo ON otro_equipo.id_equipo=otro_puerto.id_equipo
               INNER JOIN tipos_equipo otro_tipo ON otro_tipo.id_tipo_equipo=otro_equipo.id_tipo_equipo
               WHERE otro_puerto.id_puerto = CASE
                   WHEN en.id_puerto_origen = p.id_puerto THEN en.id_puerto_destino
                   ELSE en.id_puerto_origen
               END
               AND otro_tipo.id_modulo=?
           )
         FOR UPDATE'
    );
    $buscar->bind_param('iiiii', $idPuerto, $idPuerto, $idPuerto, $netmapModuleId, $netmapModuleId);
    $buscar->execute();
    $enlace = $buscar->get_result()->fetch_assoc();

    if (!$enlace) {
        throw new RuntimeException('Este puerto no tiene un enlace guardado.');
    }

    $idEnlace = (int)$enlace['id_enlace'];
    $eliminar = $conexion->prepare('DELETE FROM enlaces WHERE id_enlace = ?');
    $eliminar->bind_param('i', $idEnlace);
    $eliminar->execute();

    $liberar = $conexion->prepare(
        "UPDATE puertos SET estado = 'DISPONIBLE'
         WHERE id_puerto = ?
           AND NOT EXISTS (SELECT 1 FROM enlaces WHERE id_puerto_origen = ? OR id_puerto_destino = ?)"
    );
    foreach ([(int)$enlace['id_puerto_origen'], (int)$enlace['id_puerto_destino']] as $id) {
        $liberar->bind_param('iii', $id, $id, $id);
        $liberar->execute();
    }

    netmapAudit($conexion, 'ELIMINACION', 'ENLACE', $idEnlace, 'Enlace eliminado desde uno de sus puertos.');
    $conexion->commit();
    responder(200, ['estado' => 'ok', 'mensaje' => 'Enlace eliminado y ambos puertos liberados.']);
} catch (Throwable $error) {
    $conexion->rollback();
    responder(400, ['estado' => 'error', 'mensaje' => $error->getMessage()]);
}
