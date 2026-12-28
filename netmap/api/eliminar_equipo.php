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
$rawIds = $datos['id_equipos'] ?? (isset($datos['id_equipo']) ? [$datos['id_equipo']] : null);
if (!is_array($datos) || !is_array($rawIds) || !$rawIds) {
    responder(400, ['estado' => 'error', 'mensaje' => 'Selecciona al menos un equipo válido.']);
}

$ids = [];
foreach ($rawIds as $rawId) {
    $id = filter_var($rawId, FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        responder(400, ['estado' => 'error', 'mensaje' => 'Uno de los equipos seleccionados no es válido.']);
    }
    $ids[$id] = $id;
}
$ids = array_values($ids);
sort($ids, SORT_NUMERIC);

$conexion->begin_transaction();

try {
    $buscar = $conexion->prepare('SELECT id_puerto FROM puertos WHERE id_equipo = ? FOR UPDATE');
    $existe = $conexion->prepare(
        'SELECT e.id_equipo FROM equipos e
         INNER JOIN tipos_equipo t ON t.id_tipo_equipo=e.id_tipo_equipo
         WHERE e.id_equipo = ? AND t.id_modulo=? FOR UPDATE'
    );
    $pares = $conexion->prepare(
        'SELECT DISTINCT IF(po.id_equipo = ?, pd.id_puerto, po.id_puerto) AS id_puerto
         FROM enlaces en
         INNER JOIN puertos po ON po.id_puerto = en.id_puerto_origen
         INNER JOIN puertos pd ON pd.id_puerto = en.id_puerto_destino
         WHERE po.id_equipo = ? OR pd.id_equipo = ?'
    );
    $liberarPuerto = $conexion->prepare("UPDATE puertos SET estado = 'DISPONIBLE' WHERE id_puerto = ?");
    $eliminarEnlaces = $conexion->prepare(
        'DELETE FROM enlaces
         WHERE id_puerto_origen IN (SELECT id_puerto FROM puertos WHERE id_equipo = ?)
            OR id_puerto_destino IN (SELECT id_puerto FROM puertos WHERE id_equipo = ?)'
    );
    $eliminarPuertos = $conexion->prepare('DELETE FROM puertos WHERE id_equipo = ?');
    $eliminarEquipo = $conexion->prepare('DELETE FROM equipos WHERE id_equipo = ?');

    foreach ($ids as $idEquipo) {
        $existe->bind_param('ii', $idEquipo, $netmapModuleId);
        $existe->execute();
        if (!$existe->get_result()->fetch_assoc()) {
            throw new RuntimeException("El equipo {$idEquipo} no existe.");
        }

        $buscar->bind_param('i', $idEquipo);
        $buscar->execute();
        $buscar->get_result()->free();

        $pares->bind_param('iii', $idEquipo, $idEquipo, $idEquipo);
        $pares->execute();
        $resultadoPares = $pares->get_result();
        while ($par = $resultadoPares->fetch_assoc()) {
            $idPuerto = (int)$par['id_puerto'];
            $liberarPuerto->bind_param('i', $idPuerto);
            $liberarPuerto->execute();
        }

        $eliminarEnlaces->bind_param('ii', $idEquipo, $idEquipo);
        $eliminarEnlaces->execute();

        $eliminarPuertos->bind_param('i', $idEquipo);
        $eliminarPuertos->execute();

        netmapAudit($conexion, 'ELIMINACION', 'EQUIPO', $idEquipo, 'Equipo, puertos y enlaces asociados eliminados.');
        $eliminarEquipo->bind_param('i', $idEquipo);
        $eliminarEquipo->execute();
        if ($eliminarEquipo->affected_rows !== 1) {
            throw new RuntimeException("No se pudo eliminar el equipo {$idEquipo}.");
        }
    }

    $conexion->commit();
    $cantidad = count($ids);
    responder(200, [
        'estado' => 'ok',
        'cantidad' => $cantidad,
        'ids_eliminados' => $ids,
        'mensaje' => $cantidad === 1
            ? 'Equipo, puertos y enlaces asociados eliminados correctamente.'
            : "{$cantidad} equipos, sus puertos y enlaces asociados se eliminaron correctamente."
    ]);
} catch (Throwable $error) {
    $conexion->rollback();
    responder(400, ['estado' => 'error', 'mensaje' => $error->getMessage()]);
}
