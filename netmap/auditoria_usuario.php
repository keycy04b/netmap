<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = auth_require_login($conexion);
$schemaReady = auth_schema_ready($conexion);
$error = '';
$userId = (int)$user['id_usuario'];

if ($schemaReady && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        auth_verify_csrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'read_one') {
            $notificationId = filter_var($_POST['id_notificacion'] ?? null, FILTER_VALIDATE_INT);
            if (!$notificationId) throw new InvalidArgumentException('La notificación seleccionada no es válida.');
            $statement = $conexion->prepare(
                'UPDATE notificaciones_usuario SET leida = 1, fecha_lectura = CURRENT_TIMESTAMP
                 WHERE id_notificacion = ? AND id_usuario = ?'
            );
            $statement->bind_param('ii', $notificationId, $userId);
            $statement->execute();
            $statement->close();
        } elseif ($action === 'read_all') {
            $statement = $conexion->prepare(
                'UPDATE notificaciones_usuario SET leida = 1, fecha_lectura = CURRENT_TIMESTAMP
                 WHERE id_usuario = ? AND leida = 0'
            );
            $statement->bind_param('i', $userId);
            $statement->execute();
            $statement->close();
        } else {
            throw new InvalidArgumentException('La acción de notificación no es válida.');
        }
        auth_redirect('auditoria_usuario.php');
    } catch (mysqli_sql_exception $exception) {
        $error = 'No se pudo actualizar el estado de la notificación.';
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
}

$notifications = [];
$activity = [];
$unreadCount = 0;
if ($schemaReady) {
    $statement = $conexion->prepare(
        'SELECT id_notificacion, titulo, mensaje, leida, fecha_creacion
         FROM notificaciones_usuario WHERE id_usuario = ?
         ORDER BY fecha_creacion DESC LIMIT 100'
    );
    $statement->bind_param('i', $userId);
    $statement->execute();
    $result = $statement->get_result();
    while ($row = $result->fetch_assoc()) $notifications[] = $row;
    $statement->close();
    $unreadCount = count(array_filter($notifications, static fn($notice) => (int)$notice['leida'] === 0));

    $statement = $conexion->prepare(
        'SELECT tipo_accion, entidad_afectada, descripcion_cambio, fecha_hora, nombre_usuario
         FROM registro_auditoria
         WHERE id_usuario = ?
            OR (entidad_afectada = \'USUARIO\' AND id_registro_afectado = ?)
         ORDER BY fecha_hora DESC LIMIT 100'
    );
    $statement->bind_param('ii', $userId, $userId);
    $statement->execute();
    $result = $statement->get_result();
    while ($row = $result->fetch_assoc()) $activity[] = $row;
    $statement->close();
}
$flash = auth_take_flash();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mis notificaciones · NetMap</title>
    <link rel="stylesheet" href="assets/css/netmap_global.css">
    <link rel="stylesheet" href="assets/css/auth_admin.css">
    <script src="assets/js/auth_admin.js" defer></script>
</head>
<body class="auth-page">
<nav class="auth-nav" aria-label="Notificaciones">
    <a class="brand" href="modulos.php">◈ NetMap</a>
    <a href="modulos.php">Mis módulos</a>
    <a href="actividad_general.php">Actividad general · vista previa</a>
    <a href="cuenta.php">Mi cuenta</a>
    <button type="button" id="authThemeToggle">☾ Modo oscuro</button>
    <form class="auth-inline" method="post" action="logout.php">
        <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
        <button type="submit">Salir</button>
    </form>
</nav>
<main class="auth-wrap">
    <div class="auth-topline">
        <div><h1 class="auth-heading">Mis notificaciones</h1><p class="auth-subtitle">Avisos sobre tu cuenta, permisos y actividad propia.</p></div>
        <?php if ($schemaReady && $unreadCount): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
                <input type="hidden" name="action" value="read_all">
                <button class="auth-button secondary" type="submit">Marcar todas como leídas</button>
            </form>
        <?php endif; ?>
    </div>
    <?php if ($flash): ?><div class="auth-notice <?= auth_escape($flash['type']) ?>"><?= auth_escape($flash['message']) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="auth-notice error"><?= auth_escape($error) ?></div><?php endif; ?>
    <?php if (!$schemaReady): ?>
        <div class="auth-notice error">Aplica las migraciones 006 y 007 para habilitar las notificaciones de cuenta.</div>
    <?php else: ?>
        <section class="auth-card">
            <h2>Avisos de cuenta <span class="auth-badge"><?= $unreadCount ?> sin leer</span></h2>
            <?php if (!$notifications): ?><p class="auth-muted">Todavía no tienes notificaciones.</p><?php endif; ?>
            <?php foreach ($notifications as $notice): ?>
                <article class="auth-notice <?= (int)$notice['leida'] === 0 ? 'success' : '' ?>">
                    <div class="auth-topline">
                        <strong><?= auth_escape($notice['titulo']) ?></strong>
                        <time class="auth-muted"><?= auth_escape($notice['fecha_creacion']) ?></time>
                    </div>
                    <p><?= auth_escape($notice['mensaje']) ?></p>
                    <?php if ((int)$notice['leida'] === 0): ?>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
                            <input type="hidden" name="action" value="read_one">
                            <input type="hidden" name="id_notificacion" value="<?= (int)$notice['id_notificacion'] ?>">
                            <button class="auth-button secondary" type="submit">Marcar como leída</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
        <section class="auth-card">
            <h2>Actividad relacionada contigo</h2>
            <div class="auth-table-wrap">
                <table class="auth-table">
                    <thead><tr><th>Fecha</th><th>Acción</th><th>Detalle</th></tr></thead>
                    <tbody>
                    <?php foreach ($activity as $item): ?>
                        <tr>
                            <td><?= auth_escape($item['fecha_hora']) ?></td>
                            <td><?= auth_escape($item['tipo_accion']) ?> · <?= auth_escape($item['entidad_afectada']) ?></td>
                            <td><?= auth_escape($item['descripcion_cambio']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$activity): ?><tr><td colspan="3">Todavía no hay actividad registrada para tu cuenta.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
