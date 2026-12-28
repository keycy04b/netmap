<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once dirname(__DIR__) . '/includes/require_red_module.php';

function salida(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $tiposQuery = $conexion->prepare('SELECT id_tipo_equipo, nombre_tipo FROM tipos_equipo WHERE id_modulo=? ORDER BY nombre_tipo');
    $tiposQuery->bind_param('i', $netmapModuleId);
    $tiposQuery->execute();
    $tipos = $tiposQuery->get_result();
    $presetsQuery = $conexion->prepare(
        'SELECT sp.id_sugerencia, sp.id_tipo_equipo, te.nombre_tipo,
                sp.alcance, sp.medio, sp.cantidad, sp.secciones, sp.activo
         FROM sugerencias_puertos sp
         INNER JOIN tipos_equipo te ON te.id_tipo_equipo=sp.id_tipo_equipo
         WHERE te.id_modulo=?
         ORDER BY te.nombre_tipo, sp.alcance, sp.medio, sp.cantidad'
    );
    $presetsQuery->bind_param('i', $netmapModuleId);
    $presetsQuery->execute();
    $presets = $presetsQuery->get_result();
    if (!$tipos || !$presets) salida(500, ['estado'=>'error','mensaje'=>'No se pudieron leer los presets. Ejecuta la migración 001_sugerencias_puertos.sql.']);
    salida(200, ['tipos'=>$tipos->fetch_all(MYSQLI_ASSOC),'presets'=>$presets->fetch_all(MYSQLI_ASSOC)]);
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) salida(400, ['estado'=>'error','mensaje'=>'JSON inválido.']);

if ($method === 'POST') {
    $type = filter_var($data['id_tipo_equipo'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($data['cantidad'] ?? null, FILTER_VALIDATE_INT);
    $sections = filter_var($data['secciones'] ?? null, FILTER_VALIDATE_INT);
    $reach = strtoupper(trim((string)($data['alcance'] ?? 'LAN')));
    $medium = strtoupper(trim((string)($data['medio'] ?? 'UTP')));
    if (!$type || !$quantity || $quantity < 1 || $quantity > 512 || !$sections || $sections < 1 || $sections > $quantity ||
        !in_array($reach,['LAN','WAN'],true) || !in_array($medium,['UTP','FIBRA'],true)) {
        salida(400, ['estado'=>'error','mensaje'=>'Datos del preset inválidos.']);
    }
    $typeCheck = $conexion->prepare('SELECT id_tipo_equipo FROM tipos_equipo WHERE id_tipo_equipo=? AND id_modulo=?');
    $typeCheck->bind_param('ii', $type, $netmapModuleId);
    $typeCheck->execute();
    if (!$typeCheck->get_result()->fetch_assoc()) {
        salida(404, ['estado'=>'error','mensaje'=>'El tipo de equipo no pertenece a este módulo.']);
    }
    if ($netmapModuleKey === 'fibra' && ($medium !== 'FIBRA' || $quantity % 12 !== 0 || $sections !== intdiv($quantity, 12))) {
        salida(400, ['estado'=>'error','mensaje'=>'En Fibra cada sección física debe contener exactamente 12 puertos.']);
    }
    $stmt = $conexion->prepare(
        'INSERT INTO sugerencias_puertos (id_tipo_equipo,alcance,medio,cantidad,secciones,activo)
         VALUES (?,?,?,?,?,1)
         ON DUPLICATE KEY UPDATE secciones=VALUES(secciones), activo=1'
    );
    $stmt->bind_param('issii',$type,$reach,$medium,$quantity,$sections);
    if (!$stmt->execute()) salida(400,['estado'=>'error','mensaje'=>$stmt->error]);
    $presetId = (int)$stmt->insert_id;
    if (!$presetId) {
        $lookup = $conexion->prepare('SELECT id_sugerencia FROM sugerencias_puertos WHERE id_tipo_equipo=? AND alcance=? AND medio=? AND cantidad=?');
        $lookup->bind_param('issi', $type, $reach, $medium, $quantity);
        $lookup->execute();
        $existing = $lookup->get_result()->fetch_assoc();
        $presetId = (int)($existing['id_sugerencia'] ?? 0);
    }
    if (!$presetId) salida(500, ['estado'=>'error','mensaje'=>'No se pudo identificar el preset guardado para la auditoría.']);
    netmapAudit($conexion, 'MODIFICACION', 'PRESET', $presetId, 'Preset de puertos guardado.', ['cantidad' => $quantity, 'secciones' => $sections]);
    salida(200,['estado'=>'ok','mensaje'=>'Preset guardado.']);
}

if ($method === 'DELETE') {
    $id = filter_var($data['id_sugerencia'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) salida(400,['estado'=>'error','mensaje'=>'Preset inválido.']);
    $stmt=$conexion->prepare('DELETE sp FROM sugerencias_puertos sp INNER JOIN tipos_equipo te ON te.id_tipo_equipo=sp.id_tipo_equipo WHERE sp.id_sugerencia=? AND te.id_modulo=?');
    $stmt->bind_param('ii',$id,$netmapModuleId);
    if (!$stmt->execute()) salida(400,['estado'=>'error','mensaje'=>$stmt->error]);
    netmapAudit($conexion, 'ELIMINACION', 'PRESET', $id, 'Preset de puertos eliminado.');
    salida(200,['estado'=>'ok','mensaje'=>'Preset eliminado.']);
}

salida(405,['estado'=>'error','mensaje'=>'Método no permitido.']);
?>