<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = auth_require_login($conexion);
$schemaReady = auth_schema_ready($conexion);
$modules = [];
$unreadCount = 0;
$userId = (int)$user['id_usuario'];
if ($schemaReady) {
    if ($user['rol'] === 'SUPERADMIN') {
        $result = $conexion->query('SELECT clave, nombre, descripcion FROM modulos WHERE activo = 1 ORDER BY id_modulo');
        while ($module = $result->fetch_assoc()) $modules[] = $module;
    } else {
        $statement = $conexion->prepare(
            'SELECT m.clave, m.nombre, m.descripcion
             FROM usuarios_modulos um
             INNER JOIN modulos m ON m.id_modulo = um.id_modulo
             WHERE um.id_usuario = ? AND um.puede_ver = 1 AND m.activo = 1
             ORDER BY m.id_modulo'
        );
        $statement->bind_param('i', $userId);
        $statement->execute();
        $result = $statement->get_result();
        while ($module = $result->fetch_assoc()) $modules[] = $module;
        $statement->close();
    }
    $noticeQuery = $conexion->prepare('SELECT COUNT(*) AS total FROM notificaciones_usuario WHERE id_usuario = ? AND leida = 0');
    $noticeQuery->bind_param('i', $userId);
    $noticeQuery->execute();
    $unreadCount = (int)$noticeQuery->get_result()->fetch_assoc()['total'];
    $noticeQuery->close();
}
$flash = auth_take_flash();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mis módulos · NetMap</title>
    <link rel="stylesheet" href="assets/css/netmap_global.css">
    <link rel="stylesheet" href="assets/css/auth_admin.css">
    <script src="assets/js/auth_admin.js" defer></script>
</head>
<body class="auth-page">
<nav class="auth-nav" aria-label="Módulos">
    <a class="brand" href="modulos.php">◈ NetMap</a>
    <?php if ($user['rol'] === 'SUPERADMIN'): ?>
        <a href="admin_dashboard.php">Superadministración</a>
    <?php elseif ($user['rol'] === 'ADMIN'): ?>
        <a href="admin_dashboard.php">Auditoría total</a>
    <?php endif; ?>
    <a href="auditoria_usuario.php">Mis notificaciones<?= $unreadCount ? ' · ' . $unreadCount : '' ?></a>
    <a href="actividad_general.php">Actividad general · vista previa</a>
    <a href="cuenta.php">Mi cuenta</a>
    <button type="button" id="authThemeToggle">☾ Modo oscuro</button>
    <form class="auth-inline" method="post" action="logout.php">
        <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
        <button type="submit">Salir</button>
    </form>
</nav>
<main class="auth-wrap">
    <h1 class="auth-heading">Mis módulos</h1>
    <p class="auth-subtitle">Hola, <?= auth_escape($user['nombre_usuario']) ?>. Elige un módulo disponible para tu cuenta.</p>
    <?php if ($flash): ?><div class="auth-notice <?= auth_escape($flash['type']) ?>"><?= auth_escape($flash['message']) ?></div><?php endif; ?>
    <?php if (!$schemaReady): ?>
        <div class="auth-notice error">Aplica las migraciones 006 y 007 para activar la selección de módulos y las notificaciones.</div>
    <?php elseif (!$modules): ?>
        <div class="auth-notice">No tienes módulos asignados todavía. Contacta al superadministrador.</div>
    <?php else: ?>
        <div class="auth-stat-grid">
            <?php foreach ($modules as $module): ?>
                <?php
                $isFiber = $module['clave'] === 'fibra';
                $url = $isFiber ? 'index.php?modulo=fibra' : ($module['clave'] === 'red' ? 'index.php' : 'modulos.php');
                ?>
                <section class="auth-card">
                    <span class="auth-badge"><?= auth_escape($module['nombre']) ?></span>
                    <h2><?= auth_escape($module['nombre']) ?></h2>
                    <p class="auth-muted"><?= auth_escape($module['descripcion'] ?: 'Módulo disponible en NetMap.') ?></p>
                    <a class="auth-button" href="<?= auth_escape($url) ?>">Abrir módulo</a>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
