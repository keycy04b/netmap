<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';
require_once dirname(__DIR__) . '/includes/require_red_module.php';

function responderImagenes(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET') {
    $typeId = filter_input(INPUT_GET, 'tipo', FILTER_VALIDATE_INT);
    $sql = 'SELECT si.id_imagen, si.id_tipo_equipo, si.nombre_imagen, si.ruta_imagen, te.nombre_tipo
            FROM sugerencias_imagenes_equipo si
            INNER JOIN tipos_equipo te ON te.id_tipo_equipo=si.id_tipo_equipo
            WHERE te.id_modulo=?';
    try {
        if ($typeId) {
            $stmt = $conexion->prepare($sql . ' AND si.id_tipo_equipo=? ORDER BY si.nombre_imagen');
            if (!$stmt) responderImagenes(500, ['estado'=>'error','mensaje'=>'No se pudieron preparar las imágenes sugeridas.']);
            $stmt->bind_param('ii', $netmapModuleId, $typeId);
            if (!$stmt->execute()) responderImagenes(500, ['estado'=>'error','mensaje'=>'No se pudieron consultar las imágenes sugeridas.']);
            responderImagenes(200, ['estado'=>'ok','imagenes'=>$stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
        }
        $stmt = $conexion->prepare($sql . ' ORDER BY te.nombre_tipo, si.nombre_imagen');
        if (!$stmt) responderImagenes(500, ['estado'=>'error','mensaje'=>'No se pudieron preparar las imágenes sugeridas.']);
        $stmt->bind_param('i', $netmapModuleId);
        $stmt->execute();
        $result = $stmt->get_result();
        if (!$result) responderImagenes(500, ['estado'=>'error','mensaje'=>'No se pudieron consultar las imágenes. Ejecuta la migración 002_sugerencias_imagenes.sql.']);
        responderImagenes(200, ['estado'=>'ok','imagenes'=>$result->fetch_all(MYSQLI_ASSOC)]);
    } catch (mysqli_sql_exception $error) {
        responderImagenes(500, ['estado'=>'error','mensaje'=>'No se pudieron consultar las imágenes. Ejecuta la migración 002_sugerencias_imagenes.sql.']);
    }
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) responderImagenes(400, ['estado'=>'error','mensaje'=>'JSON inválido.']);

if ($method === 'POST') {
    $typeId = filter_var($data['id_tipo_equipo'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($data['nombre_imagen'] ?? ''));
    $path = trim((string)($data['ruta_imagen'] ?? ''));
    $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
    $customPath = preg_match('~^assets/icons/custom/[A-Za-z0-9._-]+$~', $path) === 1;
    $urlParts = parse_url($path);
    $remoteUrl = filter_var($path, FILTER_VALIDATE_URL) !== false &&
        in_array(strtolower((string)($urlParts['scheme'] ?? '')), ['http', 'https'], true) &&
        empty($urlParts['user']) && empty($urlParts['pass']);
    if (!$typeId || $name === '' || $nameLength > 100 || strlen($path) > 255 ||
        (!$customPath && !$remoteUrl)) {
        responderImagenes(400, ['estado'=>'error','mensaje'=>'Tipo, nombre o ruta de imagen inválidos.']);
    }
    $typeCheck = $conexion->prepare('SELECT id_tipo_equipo FROM tipos_equipo WHERE id_tipo_equipo=? AND id_modulo=?');
    $typeCheck->bind_param('ii', $typeId, $netmapModuleId);
    $typeCheck->execute();
    if (!$typeCheck->get_result()->fetch_assoc()) {
        responderImagenes(404, ['estado'=>'error','mensaje'=>'El tipo de equipo no pertenece a este módulo.']);
    }
    if ($customPath) {
        $absolutePath = realpath(dirname(__DIR__) . '/' . $path);
        $customDirectory = realpath(dirname(__DIR__) . '/assets/icons/custom');
        if (!$absolutePath || !$customDirectory || strpos($absolutePath, $customDirectory . DIRECTORY_SEPARATOR) !== 0 || !is_file($absolutePath)) {
            responderImagenes(400, ['estado'=>'error','mensaje'=>'La imagen no está guardada en la carpeta de imágenes personalizadas.']);
        }
    }
    try {
        $stmt = $conexion->prepare('INSERT INTO sugerencias_imagenes_equipo (id_tipo_equipo,nombre_imagen,ruta_imagen) VALUES (?,?,?)');
        if (!$stmt) responderImagenes(500, ['estado'=>'error','mensaje'=>'No se pudo preparar el guardado de la imagen.']);
        $stmt->bind_param('iss', $typeId, $name, $path);
        if (!$stmt->execute()) responderImagenes(400, ['estado'=>'error','mensaje'=>'No se pudo guardar la imagen sugerida.']);
        netmapAudit($conexion, 'INSERCION', 'IMAGEN', (int)$stmt->insert_id, 'Imagen sugerida guardada.', ['nombre' => $name]);
        responderImagenes(200, ['estado'=>'ok','mensaje'=>'Imagen sugerida guardada.']);
    } catch (mysqli_sql_exception $error) {
        responderImagenes(500, ['estado'=>'error','mensaje'=>'No se pudo guardar la imagen. Verifica que la migración 002 esté aplicada y el tipo exista.']);
    }
}

if ($method === 'DELETE') {
    $imageId = filter_var($data['id_imagen'] ?? null, FILTER_VALIDATE_INT);
    if (!$imageId) responderImagenes(400, ['estado'=>'error','mensaje'=>'Imagen inválida.']);
    try {
        $stmt = $conexion->prepare('DELETE si FROM sugerencias_imagenes_equipo si INNER JOIN tipos_equipo te ON te.id_tipo_equipo=si.id_tipo_equipo WHERE si.id_imagen=? AND te.id_modulo=?');
        if (!$stmt) responderImagenes(500, ['estado'=>'error','mensaje'=>'No se pudo preparar la eliminación.']);
        $stmt->bind_param('ii', $imageId, $netmapModuleId);
        if (!$stmt->execute()) responderImagenes(400, ['estado'=>'error','mensaje'=>'No se pudo eliminar la imagen sugerida.']);
        netmapAudit($conexion, 'ELIMINACION', 'IMAGEN', $imageId, 'Imagen sugerida eliminada.');
        responderImagenes(200, ['estado'=>'ok','mensaje'=>'Imagen sugerida eliminada.']);
    } catch (mysqli_sql_exception $error) {
        responderImagenes(500, ['estado'=>'error','mensaje'=>'No se pudo eliminar la imagen. Verifica que la migración 002 esté aplicada.']);
    }
}

responderImagenes(405, ['estado'=>'error','mensaje'=>'Método no permitido.']);
