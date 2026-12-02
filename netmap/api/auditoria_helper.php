<?php
declare(strict_types=1);

/**
 * Registra cambios de NetMap. Si todavía no hay una sesión autenticada,
 * conserva el actor como "Sistema" y deja id_usuario en NULL.
 */
function netmapAuditar(
    mysqli $conexion,
    string $accion,
    string $entidad,
    int $idRegistro,
    string $descripcion
): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $idUsuario = isset($_SESSION['netmap_user_id'])
        ? (int)$_SESSION['netmap_user_id']
        : null;
    $nombreUsuario = trim((string)($_SESSION['netmap_user_name'] ?? 'Sistema'));
    if ($nombreUsuario === '') {
        $nombreUsuario = 'Sistema';
    }

    $stmt = $conexion->prepare(
        'INSERT INTO registro_auditoria
            (id_usuario, usuario_nombre, tipo_accion, entidad_afectada, id_registro_afectado, descripcion_cambio)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    if (!$stmt) {
        error_log('NetMap auditoría: no se pudo preparar el registro: ' . $conexion->error);
        return;
    }

    $stmt->bind_param(
        'isssis',
        $idUsuario,
        $nombreUsuario,
        $accion,
        $entidad,
        $idRegistro,
        $descripcion
    );

    if (!$stmt->execute()) {
        error_log('NetMap auditoría: no se pudo guardar el registro: ' . $stmt->error);
    }

    $stmt->close();
}
