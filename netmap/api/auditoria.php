<?php
declare(strict_types=1);

function netmapAudit(
    mysqli $conexion,
    string $accion,
    string $entidad,
    int $idRegistro,
    string $descripcion,
    array $detalles = []
): void {
    $accionesPermitidas = ['INSERCION', 'MODIFICACION', 'ELIMINACION'];
    $entidadesPermitidas = [
        'EQUIPO', 'PUERTO', 'ENLACE', 'SEDE', 'PISO',
        'TIPO_EQUIPO', 'PRESET', 'IMAGEN', 'TOPOLOGIA', 'USUARIO'
    ];
    if (!in_array($accion, $accionesPermitidas, true) ||
        !in_array($entidad, $entidadesPermitidas, true) || $idRegistro < 1) {
        throw new InvalidArgumentException('Datos de auditoría inválidos.');
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $idUsuario = isset($_SESSION['id_usuario']) ? (int)$_SESSION['id_usuario'] : null;
    $nombreUsuario = trim((string)($_SESSION['nombre_usuario'] ?? ''));
    if ($nombreUsuario === '') {
        $nombreUsuario = 'Sin autenticar';
    }
    $detalleJson = $detalles
        ? json_encode($detalles, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)
        : '';
    $texto = $detalleJson === '' ? $descripcion : $descripcion . ' | ' . $detalleJson;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $agente = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512);

    $stmt = $conexion->prepare(
        'INSERT INTO registro_auditoria
            (tipo_accion, entidad_afectada, id_registro_afectado, id_usuario, nombre_usuario,
             descripcion_cambio, direccion_ip, agente_usuario)
         VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, \'\'), NULLIF(?, \'\'))'
    );
    if (!$stmt) {
        throw new RuntimeException('No se pudo preparar el registro de auditoría: ' . $conexion->error);
    }
    $stmt->bind_param('ssiissss', $accion, $entidad, $idRegistro, $idUsuario, $nombreUsuario, $texto, $ip, $agente);
    if (!$stmt->execute()) {
        throw new RuntimeException('No se pudo registrar la auditoría: ' . $stmt->error);
    }
    $stmt->close();
}
