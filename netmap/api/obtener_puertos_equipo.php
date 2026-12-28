<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once dirname(__DIR__) . '/includes/require_red_module.php';

$idEquipo = filter_input(INPUT_GET, 'id_equipo', FILTER_VALIDATE_INT);
if (!$idEquipo || $idEquipo < 1) {
    http_response_code(400);
    echo json_encode(['estado' => 'error', 'mensaje' => 'ID de equipo inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

/* id_enlace pertenece a enlaces, no a puertos. Se obtiene mediante LEFT JOIN. */
$sql = "
    SELECT
        pt.id_puerto,
        pt.id_equipo,
        pt.numero_puerto,
        pt.etiqueta_puerto,
        pt.tipo_puerto,
        pt.alcance,
        pt.medio,
        pt.grupo_puerto,
        pt.secciones_fisicas,
        pt.estado,
        pt.fecha_creacion,
        pt.fecha_actualizacion,
        en.id_enlace,
        CASE
            WHEN en.id_puerto_origen = pt.id_puerto THEN pt_dest.id_puerto
            WHEN en.id_puerto_destino = pt.id_puerto THEN pt_orig.id_puerto
            ELSE NULL
        END AS id_puerto_conectado,
        CASE
            WHEN en.id_puerto_origen = pt.id_puerto THEN pt_dest.id_equipo
            WHEN en.id_puerto_destino = pt.id_puerto THEN pt_orig.id_equipo
            ELSE NULL
        END AS id_equipo_conectado,
        en.estilo_linea,
        en.color_linea,
        en.velocidad_mbps,
        CASE
            WHEN en.id_puerto_origen = pt.id_puerto THEN eq_dest.nombre_equipo
            WHEN en.id_puerto_destino = pt.id_puerto THEN eq_orig.nombre_equipo
            ELSE NULL
        END AS equipo_destino,
        CASE
            WHEN en.id_puerto_origen = pt.id_puerto THEN pt_dest.numero_puerto
            WHEN en.id_puerto_destino = pt.id_puerto THEN pt_orig.numero_puerto
            ELSE NULL
        END AS puerto_destino,
        CASE WHEN en.id_enlace IS NULL THEN 0 ELSE 1 END AS esta_enlazado
    FROM puertos AS pt
    INNER JOIN equipos AS equipo ON equipo.id_equipo = pt.id_equipo
    INNER JOIN tipos_equipo AS tipo ON tipo.id_tipo_equipo = equipo.id_tipo_equipo
    LEFT JOIN enlaces AS en
        ON en.id_puerto_origen = pt.id_puerto
        OR en.id_puerto_destino = pt.id_puerto
    LEFT JOIN puertos AS pt_dest ON pt_dest.id_puerto = en.id_puerto_destino
    LEFT JOIN equipos AS eq_dest ON eq_dest.id_equipo = pt_dest.id_equipo
    LEFT JOIN puertos AS pt_orig ON pt_orig.id_puerto = en.id_puerto_origen
    LEFT JOIN equipos AS eq_orig ON eq_orig.id_equipo = pt_orig.id_equipo
    WHERE pt.id_equipo = ? AND tipo.id_modulo = ?
    ORDER BY pt.grupo_puerto, pt.numero_puerto
";

try {
    $stmt = $conexion->prepare($sql);
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['estado' => 'error', 'mensaje' => 'No se pudo preparar la consulta de puertos.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $stmt->bind_param('ii', $idEquipo, $netmapModuleId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $puertos = $resultado->fetch_all(MYSQLI_ASSOC);
    echo json_encode($puertos, JSON_UNESCAPED_UNICODE);
    $stmt->close();
    $conexion->close();
} catch (mysqli_sql_exception $error) {
    http_response_code(500);
    echo json_encode(['estado' => 'error', 'mensaje' => 'No se pudieron consultar los puertos. Verifica que la base de datos tenga aplicada la migración 007.'], JSON_UNESCAPED_UNICODE);
}
?>
