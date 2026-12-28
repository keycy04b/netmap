<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
$user = auth_require_login($conexion);
$schemaReady = auth_schema_ready($conexion);
$announcements = [];
if ($schemaReady) {
    $result = $conexion->query(
        'SELECT tipo_accion, entidad_afectada, fecha_hora
         FROM registro_auditoria ORDER BY fecha_hora DESC LIMIT 30'
    );
    while ($row = $result->fetch_assoc()) {
        $entityNames = [
            'EQUIPO' => 'inventario de equipos',
            'PUERTO' => 'inventario de puertos',
            'ENLACE' => 'conexiones',
            'USUARIO' => 'cuentas de usuario',
            'SEDE' => 'ubicaciones',
            'PISO' => 'ubicaciones',
            'TOPOLOGIA' => 'topología',
            'TIPO_EQUIPO' => 'catálogo de equipos',
            'PRESET' => 'configuración',
            'IMAGEN' => 'imágenes de equipos'
        ];
        $actionNames = [
            'INSERCION' => 'Se agregó información al',
            'MODIFICACION' => 'Se actualizó información del',
            'ELIMINACION' => 'Se eliminó información del'
        ];
        $entity = (string)$row['entidad_afectada'];
        $action = (string)$row['tipo_accion'];
        $announcements[] = [
            'headline' => ($actionNames[$action] ?? 'Hubo actividad en') . ' ' . ($entityNames[$entity] ?? 'sistema'),
            'date' => $row['fecha_hora']
        ];
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Actividad general · vista previa · NetMap</title>
    <link rel="stylesheet" href="assets/css/netmap_global.css">
    <link rel="stylesheet" href="assets/css/auth_admin.css">
    <script src="assets/js/auth_admin.js" defer></script>
</head>
<body class="auth-page">
<nav class="auth-nav" aria-label="Actividad general">
    <a class="brand" href="modulos.php">◈ NetMap</a>
    <a href="modulos.php">Mis módulos</a>
    <a href="auditoria_usuario.php">Mis notificaciones</a>
    <a href="cuenta.php">Mi cuenta</a>
    <button type="button" id="authThemeToggle">☾ Modo oscuro</button>
    <form class="auth-inline" method="post" action="logout.php">
        <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
        <button type="submit">Salir</button>
    </form>
</nav>
<main class="auth-wrap narrow">
    <h1 class="auth-heading">Actividad general</h1>
    <p class="auth-subtitle">Vista previa de anuncios generales. No incluye nombres de usuarios, registros afectados ni detalles del cambio.</p>
    <div class="auth-notice">Esta pestaña es una propuesta inicial; se puede ajustar cuando definas qué información mostrar.</div>
    <?php if (!$schemaReady): ?>
        <div class="auth-notice error">Aplica las migraciones 006 y 007 para preparar el acceso por módulos.</div>
    <?php elseif (!$announcements): ?>
        <div class="auth-card"><p class="auth-muted">Aún no hay anuncios de actividad.</p></div>
    <?php else: ?>
        <?php foreach ($announcements as $announcement): ?>
            <article class="auth-card auth-topline">
                <strong><?= auth_escape($announcement['headline']) ?></strong>
                <time class="auth-muted"><?= auth_escape($announcement['date']) ?></time>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
</body>
</html>
