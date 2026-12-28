<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once dirname(__DIR__) . '/includes/require_red_module.php';
require_once __DIR__ . '/text_utils.php';

function respuestaEdicion(int $codigo, array $datos): never
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respuestaEdicion(405, ['estado' => 'error', 'mensaje' => 'Método no permitido.']);
}

$datos = json_decode(file_get_contents('php://input'), true);
$idEquipo = filter_var($datos['id_equipo'] ?? null, FILTER_VALIDATE_INT);
$nombre = trim((string)($datos['nombre_equipo'] ?? ''));
$marca = trim((string)($datos['marca'] ?? ''));
$modelo = trim((string)($datos['modelo'] ?? ''));
$serial = strtoupper(trim((string)($datos['serial'] ?? '')));
$ip = trim((string)($datos['direccion_ip'] ?? ''));
$observaciones = netmapCapitalizeFirst((string)($datos['observaciones'] ?? ''));
$icono = trim((string)($datos['icono'] ?? ''));
$tipo = filter_var($datos['id_tipo_equipo'] ?? null, FILTER_VALIDATE_INT);
$piso = filter_var($datos['id_piso'] ?? null, FILTER_VALIDATE_INT);
$grupos = $datos['grupos_puertos'] ?? null;

if (!is_array($datos) || !$idEquipo || $nombre === '' || $marca === '' || $modelo === '' ||
    $serial === '' || $ip === '' || !$tipo || !$piso || !is_array($grupos) || !$grupos) {
    respuestaEdicion(400, ['estado' => 'error', 'mensaje' => 'Completa los datos obligatorios y configura al menos un grupo de puertos.']);
}

$gruposValidados = [];
$idsGrupo = [];
$totalPuertos = 0;
foreach ($grupos as $indice => $grupo) {
    if (!is_array($grupo)) {
        respuestaEdicion(400, ['estado' => 'error', 'mensaje' => 'La configuración de grupos no es válida.']);
    }
    $idGrupo = filter_var($grupo['id'] ?? null, FILTER_VALIDATE_INT);
    $cantidad = filter_var($grupo['cantidad'] ?? null, FILTER_VALIDATE_INT);
    $secciones = filter_var($grupo['secciones'] ?? null, FILTER_VALIDATE_INT);
    $alcance = strtoupper(trim((string)($grupo['alcance'] ?? '')));
    $medio = strtoupper(trim((string)($grupo['medio'] ?? '')));
    if (!$idGrupo || isset($idsGrupo[$idGrupo]) || !$cantidad || $cantidad > 512 ||
        !$secciones || $secciones > $cantidad ||
        !in_array($alcance, ['LAN', 'WAN'], true) ||
        !in_array($medio, ['UTP', 'FIBRA'], true)) {
        respuestaEdicion(400, ['estado' => 'error', 'mensaje' => 'Revisa la cantidad, secciones, alcance y medio físico de cada grupo.']);
    }
    if ($netmapModuleKey === 'fibra' && ($medio !== 'FIBRA' || $cantidad % 12 !== 0 || $secciones !== intdiv($cantidad, 12))) {
        respuestaEdicion(400, ['estado' => 'error', 'mensaje' => 'En Fibra cada sección física debe contener exactamente 12 puertos.']);
    }
    $idsGrupo[$idGrupo] = true;
    $totalPuertos += $cantidad;
    $gruposValidados[] = [
        'id' => $idGrupo,
        'cantidad' => $cantidad,
        'secciones' => $secciones,
        'alcance' => $alcance,
        'medio' => $medio
    ];
}
if ($totalPuertos > 512) {
    respuestaEdicion(400, ['estado' => 'error', 'mensaje' => 'El máximo permitido es de 512 puertos por equipo.']);
}

$confirmados = [];
if (isset($datos['enlaces_confirmados']) && !is_array($datos['enlaces_confirmados'])) {
    respuestaEdicion(400, ['estado' => 'error', 'mensaje' => 'La confirmación de enlaces no es válida.']);
}
foreach (($datos['enlaces_confirmados'] ?? []) as $idEnlace) {
    $idEnlace = filter_var($idEnlace, FILTER_VALIDATE_INT);
    if ($idEnlace) $confirmados[$idEnlace] = true;
}

$conexion->begin_transaction();
try {
    $bloquearEquipo = $conexion->prepare(
        'SELECT e.id_equipo FROM equipos e
         INNER JOIN tipos_equipo t ON t.id_tipo_equipo=e.id_tipo_equipo
         WHERE e.id_equipo=? AND t.id_modulo=? FOR UPDATE'
    );
    $bloquearEquipo->bind_param('ii', $idEquipo, $netmapModuleId);
    $bloquearEquipo->execute();
    if (!$bloquearEquipo->get_result()->fetch_assoc()) {
        throw new RuntimeException('No se encontró el equipo que deseas editar.');
    }
    $validarTipo = $conexion->prepare('SELECT id_tipo_equipo FROM tipos_equipo WHERE id_tipo_equipo=? AND id_modulo=?');
    $validarTipo->bind_param('ii', $tipo, $netmapModuleId);
    $validarTipo->execute();
    if (!$validarTipo->get_result()->fetch_assoc()) {
        throw new RuntimeException('El tipo de equipo no pertenece a este módulo.');
    }

    $buscarPuertos = $conexion->prepare(
        'SELECT id_puerto, numero_puerto, grupo_puerto, medio, estado
         FROM puertos WHERE id_equipo=? ORDER BY grupo_puerto, numero_puerto FOR UPDATE'
    );
    $buscarPuertos->bind_param('i', $idEquipo);
    $buscarPuertos->execute();
    $puertosActuales = $buscarPuertos->get_result()->fetch_all(MYSQLI_ASSOC);
    $porGrupo = [];
    foreach ($puertosActuales as $puerto) {
        $grupoId = (int)$puerto['grupo_puerto'];
        $porGrupo[$grupoId][] = $puerto;
    }

    $configPorGrupo = [];
    foreach ($gruposValidados as $grupo) $configPorGrupo[$grupo['id']] = $grupo;
    $propuesta = [];
    $eliminarPuertos = [];
    foreach ($porGrupo as $grupoId => $puertosGrupo) {
        $config = $configPorGrupo[$grupoId] ?? null;
        foreach ($puertosGrupo as $indice => $puerto) {
            $idPuerto = (int)$puerto['id_puerto'];
            if (!$config || $indice >= $config['cantidad']) {
                $eliminarPuertos[$idPuerto] = true;
                continue;
            }
            $propuesta[$idPuerto] = [
                'medio' => $config['medio'],
                'grupo' => $grupoId,
                'secciones' => $config['secciones'],
                'alcance' => $config['alcance']
            ];
        }
    }

    $buscarEnlaces = $conexion->prepare(
        'SELECT en.id_enlace, en.id_puerto_origen, en.id_puerto_destino,
                po.id_equipo equipo_origen, po.numero_puerto numero_origen, po.medio medio_origen, eo.nombre_equipo nombre_origen,
                pd.id_equipo equipo_destino, pd.numero_puerto numero_destino, pd.medio medio_destino, ed.nombre_equipo nombre_destino
         FROM enlaces en
         JOIN puertos po ON po.id_puerto=en.id_puerto_origen
         JOIN equipos eo ON eo.id_equipo=po.id_equipo
         JOIN puertos pd ON pd.id_puerto=en.id_puerto_destino
         JOIN equipos ed ON ed.id_equipo=pd.id_equipo
         WHERE po.id_equipo=? OR pd.id_equipo=?
         FOR UPDATE'
    );
    $buscarEnlaces->bind_param('ii', $idEquipo, $idEquipo);
    $buscarEnlaces->execute();
    $enlaces = $buscarEnlaces->get_result()->fetch_all(MYSQLI_ASSOC);
    $enlacesAfectados = [];
    foreach ($enlaces as $enlace) {
        $idOrigen = (int)$enlace['id_puerto_origen'];
        $idDestino = (int)$enlace['id_puerto_destino'];
        $puertoEquipoId = (int)$enlace['equipo_origen'] === $idEquipo ? $idOrigen : $idDestino;
        if (isset($eliminarPuertos[$puertoEquipoId])) {
            $enlacesAfectados[(int)$enlace['id_enlace']] = [
                'id' => (int)$enlace['id_enlace'],
                'equipo' => (int)$enlace['equipo_origen'] === $idEquipo ? $enlace['nombre_destino'] : $enlace['nombre_origen'],
                'puerto' => (int)$enlace['equipo_origen'] === $idEquipo ? $enlace['numero_destino'] : $enlace['numero_origen'],
                'motivo' => 'el puerto será eliminado'
            ];
            continue;
        }
        if (isset($propuesta[$puertoEquipoId])) {
            $nuevoMedio = $propuesta[$puertoEquipoId]['medio'];
            $medioOtro = (int)$enlace['equipo_origen'] === $idEquipo ? $enlace['medio_destino'] : $enlace['medio_origen'];
            $esFibraNuevo = $nuevoMedio === 'FIBRA';
            $esFibraOtro = strtoupper((string)$medioOtro) === 'FIBRA';
            if ($esFibraNuevo !== $esFibraOtro) {
                $enlacesAfectados[(int)$enlace['id_enlace']] = [
                    'id' => (int)$enlace['id_enlace'],
                    'equipo' => (int)$enlace['equipo_origen'] === $idEquipo ? $enlace['nombre_destino'] : $enlace['nombre_origen'],
                    'puerto' => (int)$enlace['equipo_origen'] === $idEquipo ? $enlace['numero_destino'] : $enlace['numero_origen'],
                    'motivo' => 'el cambio de medio dejaría el enlace incompatible'
                ];
            }
        }
    }

    $idsAfectados = array_keys($enlacesAfectados);
    sort($idsAfectados);
    $idsConfirmados = array_keys($confirmados);
    sort($idsConfirmados);
    if ($idsAfectados && $idsAfectados !== $idsConfirmados) {
        $conexion->rollback();
        respuestaEdicion(409, [
            'estado' => 'confirmacion_requerida',
            'mensaje' => 'La modificación eliminará enlaces guardados. Confirma la lista actual antes de continuar.',
            'enlaces_afectados' => array_values($enlacesAfectados)
        ]);
    }

    if ($idsAfectados) {
        $eliminarEnlace = $conexion->prepare('DELETE FROM enlaces WHERE id_enlace=?');
        $liberarPuerto = $conexion->prepare(
            "UPDATE puertos SET estado='DISPONIBLE' WHERE id_puerto=?
             AND NOT EXISTS(SELECT 1 FROM enlaces WHERE id_puerto_origen=? OR id_puerto_destino=?)"
        );
        foreach ($enlaces as $enlace) {
            $idEnlace = (int)$enlace['id_enlace'];
            if (!isset($enlacesAfectados[$idEnlace])) continue;
            $eliminarEnlace->bind_param('i', $idEnlace);
            $eliminarEnlace->execute();
            foreach ([(int)$enlace['id_puerto_origen'], (int)$enlace['id_puerto_destino']] as $idPuerto) {
                $liberarPuerto->bind_param('iii', $idPuerto, $idPuerto, $idPuerto);
                $liberarPuerto->execute();
            }
        }
    }

    if ($eliminarPuertos) {
        $eliminarPuerto = $conexion->prepare('DELETE FROM puertos WHERE id_equipo=? AND id_puerto=?');
        foreach (array_keys($eliminarPuertos) as $idPuerto) {
            $eliminarPuerto->bind_param('ii', $idEquipo, $idPuerto);
            $eliminarPuerto->execute();
        }
    }

    $actualizarPuerto = $conexion->prepare(
        'UPDATE puertos SET numero_puerto=?, tipo_puerto=?, alcance=?, medio=?, grupo_puerto=?, secciones_fisicas=?
         WHERE id_equipo=? AND id_puerto=?'
    );
    $insertarPuerto = $conexion->prepare(
        "INSERT INTO puertos (id_equipo, numero_puerto, tipo_puerto, estado, alcance, medio, grupo_puerto, secciones_fisicas)
         VALUES (?, ?, ?, 'DISPONIBLE', ?, ?, ?, ?)"
    );
    $numeroPuerto = 1;
    foreach ($gruposValidados as $grupo) {
        $puertosGrupo = $porGrupo[$grupo['id']] ?? [];
        for ($indice = 0; $indice < $grupo['cantidad']; $indice++) {
            $tipoPuerto = $grupo['medio'] === 'FIBRA' ? 'FIBRA' : 'RED';
            if (isset($puertosGrupo[$indice])) {
                $idPuerto = (int)$puertosGrupo[$indice]['id_puerto'];
                $actualizarPuerto->bind_param(
                    'isssiiii',
                    $numeroPuerto, $tipoPuerto, $grupo['alcance'], $grupo['medio'],
                    $grupo['id'], $grupo['secciones'], $idEquipo, $idPuerto
                );
                $actualizarPuerto->execute();
            } else {
                $insertarPuerto->bind_param(
                    'iisssii',
                    $idEquipo, $numeroPuerto, $tipoPuerto, $grupo['alcance'], $grupo['medio'],
                    $grupo['id'], $grupo['secciones']
                );
                $insertarPuerto->execute();
            }
            $numeroPuerto++;
        }
    }

    $actualizarEquipo = $conexion->prepare(
        'UPDATE equipos SET nombre_equipo=?, marca=?, modelo=?, serial=?, direccion_ip=?, observaciones=?, icono=?,
         id_tipo_equipo=?, id_piso=?, numero_puertos=? WHERE id_equipo=?'
    );
    $actualizarEquipo->bind_param(
        'sssssssiiii',
        $nombre, $marca, $modelo, $serial, $ip, $observaciones, $icono,
        $tipo, $piso, $totalPuertos, $idEquipo
    );
    $actualizarEquipo->execute();
    netmapAudit(
        $conexion,
        'MODIFICACION',
        'EQUIPO',
        $idEquipo,
        'Datos del equipo y configuración de puertos actualizados.',
        ['puertos' => $totalPuertos, 'enlaces_eliminados' => count($idsAfectados)]
    );
    $conexion->commit();

    respuestaEdicion(200, [
        'estado' => 'ok',
        'mensaje' => 'Datos y configuración de puertos guardados correctamente.',
        'puertos' => $totalPuertos,
        'enlaces_eliminados' => count($idsAfectados)
    ]);
} catch (Throwable $error) {
    $conexion->rollback();
    respuestaEdicion(400, ['estado' => 'error', 'mensaje' => $error->getMessage()]);
} finally {
    $conexion->close();
}
