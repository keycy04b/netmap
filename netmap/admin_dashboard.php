<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$admin = auth_require_login($conexion);
$isSuperadmin = $admin['rol'] === 'SUPERADMIN';
if (!$isSuperadmin && $admin['rol'] !== 'ADMIN') {
    http_response_code(403);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Acceso restringido</title>' .
        '<body><h1>Acceso restringido</h1><p>Esta sección es exclusiva de administradores.</p>' .
        '<a href="modulos.php">Volver a mis módulos</a></body></html>';
    exit;
}
if (!$isSuperadmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(403);
    exit('Solo el superadministrador puede modificar cuentas y permisos.');
}
$schemaReady = auth_schema_ready($conexion);
$error = '';
$modules = [];
$users = [];
$permissions = [];

if ($schemaReady) {
    $auditPageSize = 100;
    $auditPage = max(1, (int)($_GET['auditoria_pagina'] ?? 1));
    $auditTotal = 0;
    $auditRecords = [];
    $auditPages = 1;
    $auditCount = $conexion->query('SELECT COUNT(*) AS total FROM registro_auditoria');
    $auditTotal = (int)$auditCount->fetch_assoc()['total'];
    $auditPages = max(1, (int)ceil($auditTotal / $auditPageSize));
    $auditPage = min($auditPage, $auditPages);
    $offset = ($auditPage - 1) * $auditPageSize;
    $auditQuery = $conexion->prepare(
        'SELECT fecha_hora, nombre_usuario, tipo_accion, entidad_afectada,
                id_registro_afectado, descripcion_cambio
         FROM registro_auditoria
         ORDER BY fecha_hora DESC, id_log DESC
         LIMIT ? OFFSET ?'
    );
    $auditQuery->bind_param('ii', $auditPageSize, $offset);
    $auditQuery->execute();
    $auditRecords = $auditQuery->get_result()->fetch_all(MYSQLI_ASSOC);
}

if ($schemaReady && $isSuperadmin) {
    $moduleResult = $conexion->query('SELECT id_modulo, clave, nombre FROM modulos WHERE activo = 1 ORDER BY id_modulo');
    while ($module = $moduleResult->fetch_assoc()) {
        $modules[] = $module;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            auth_verify_csrf();
            $action = (string)($_POST['action'] ?? '');
            $selectedModules = is_array($_POST['modulos'] ?? null) ? $_POST['modulos'] : [];

            if ($action === 'create_user') {
                $username = strtolower(trim((string)($_POST['nombre_usuario'] ?? '')));
                $email = trim((string)($_POST['correo'] ?? ''));
                $password = (string)($_POST['password'] ?? '');
                $role = (string)($_POST['rol'] ?? 'USUARIO');
                if (!preg_match('/^[a-z0-9._-]{3,40}$/', $username)) {
                    throw new InvalidArgumentException('El usuario debe tener de 3 a 40 caracteres válidos.');
                }
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException('El correo no tiene un formato válido.');
                }
                if (strlen($password) < 8) {
                    throw new InvalidArgumentException('La contraseña inicial debe tener al menos 8 caracteres.');
                }
                if (!in_array($role, ['ADMIN', 'USUARIO'], true)) {
                    throw new InvalidArgumentException('El rol solicitado no está permitido.');
                }

                $conexion->begin_transaction();
                try {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    $emailValue = $email === '' ? null : $email;
                    $active = isset($_POST['activo']) ? 1 : 0;
                    $statement = $conexion->prepare(
                        'INSERT INTO usuarios (nombre_usuario, correo, password_hash, rol, activo)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    if (!$statement) {
                        throw new RuntimeException('No se pudo preparar la creación de la cuenta: ' . $conexion->error);
                    }
                    $statement->bind_param('ssssi', $username, $emailValue, $passwordHash, $role, $active);
                    $statement->execute();
                    $userId = (int)$conexion->insert_id;
                    $statement->close();
                    auth_save_module_permissions($conexion, $userId, $selectedModules, $modules);
                    auth_record_targeted_user_change(
                        $conexion,
                        'INSERCION',
                        $userId,
                        $active ? 'Cuenta creada y activada' : 'Cuenta creada inactiva',
                        $active ? 'Cuenta activada' : 'Cuenta creada',
                        $active
                            ? 'El superadministrador creó y activó tu cuenta.'
                            : 'El superadministrador creó tu cuenta. Está pendiente de activación.'
                    );
                    $conexion->commit();
                } catch (mysqli_sql_exception | RuntimeException $exception) {
                    $conexion->rollback();
                    throw $exception;
                }
                auth_set_flash('success', 'La cuenta se creó correctamente.');
                auth_redirect('admin_dashboard.php');
            } elseif ($action === 'save_user') {
                $userId = (int)($_POST['id_usuario'] ?? 0);
                $role = (string)($_POST['rol'] ?? '');
                $active = isset($_POST['activo']) ? 1 : 0;
                $newPassword = (string)($_POST['password_nueva'] ?? '');
                if ($userId < 1 || !in_array($role, ['ADMIN', 'USUARIO'], true)) {
                    throw new InvalidArgumentException('Los datos de la cuenta no son válidos.');
                }
                if ($newPassword !== '' && strlen($newPassword) < 8) {
                    throw new InvalidArgumentException('La nueva contraseña debe tener al menos 8 caracteres.');
                }

                $conexion->begin_transaction();
                try {
                    $lookup = $conexion->prepare('SELECT rol, activo FROM usuarios WHERE id_usuario = ? FOR UPDATE');
                    if (!$lookup) {
                        throw new RuntimeException('No se pudo consultar la cuenta: ' . $conexion->error);
                    }
                    $lookup->bind_param('i', $userId);
                    $lookup->execute();
                    $existing = $lookup->get_result()->fetch_assoc();
                    $lookup->close();
                    if (!$existing) {
                        throw new InvalidArgumentException('No se encontró esa cuenta.');
                    }
                    if ($existing['rol'] === 'SUPERADMIN') {
                        throw new InvalidArgumentException('Las cuentas superadministradoras no se modifican desde este listado.');
                    }
                    $wasActive = (int)$existing['activo'] === 1;

                    if ($newPassword !== '') {
                        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                        $statement = $conexion->prepare(
                            'UPDATE usuarios SET rol = ?, activo = ?, password_hash = ? WHERE id_usuario = ?'
                        );
                        if (!$statement) {
                            throw new RuntimeException('No se pudo preparar la actualización: ' . $conexion->error);
                        }
                        $statement->bind_param('sisi', $role, $active, $passwordHash, $userId);
                    } else {
                        $statement = $conexion->prepare(
                            'UPDATE usuarios SET rol = ?, activo = ? WHERE id_usuario = ?'
                        );
                        if (!$statement) {
                            throw new RuntimeException('No se pudo preparar la actualización: ' . $conexion->error);
                        }
                        $statement->bind_param('sii', $role, $active, $userId);
                    }
                    $statement->execute();
                    $statement->close();
                    auth_save_module_permissions($conexion, $userId, $selectedModules, $modules);
                    if ($wasActive !== ($active === 1)) {
                        $message = $active === 1
                            ? 'El superadministrador activó tu cuenta. Ya puedes iniciar sesión.'
                            : 'El superadministrador desactivó tu cuenta.';
                        auth_record_targeted_user_change(
                            $conexion,
                            'MODIFICACION',
                            $userId,
                            $active === 1 ? 'Cuenta activada' : 'Cuenta desactivada',
                            $active === 1 ? 'Cuenta activada' : 'Cuenta desactivada',
                            $message
                        );
                    }
                    if ($existing['rol'] !== $role || $newPassword !== '') {
                        $details = [];
                        if ($existing['rol'] !== $role) $details[] = 'Tu rol cambió a ' . $role . '.';
                        if ($newPassword !== '') $details[] = 'El superadministrador actualizó tu contraseña.';
                        auth_record_targeted_user_change(
                            $conexion,
                            'MODIFICACION',
                            $userId,
                            'Actualización de rol o contraseña',
                            'Cambios en tu cuenta',
                            implode(' ', $details)
                        );
                    }
                    $conexion->commit();
                } catch (mysqli_sql_exception | InvalidArgumentException | RuntimeException $exception) {
                    $conexion->rollback();
                    throw $exception;
                }
                auth_set_flash('success', 'Los cambios de la cuenta se guardaron.');
                auth_redirect('admin_dashboard.php');
            } else {
                throw new InvalidArgumentException('La acción solicitada no es válida.');
            }
        } catch (mysqli_sql_exception $exception) {
            $error = $exception->getCode() === 1062
                ? 'Ese usuario o correo ya está registrado.'
                : 'No se pudieron guardar los cambios. Revisa los datos y vuelve a intentarlo.';
        } catch (InvalidArgumentException | RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }

    $userResult = $conexion->query(
        'SELECT id_usuario, nombre_usuario, correo, rol, activo, fecha_creacion
         FROM usuarios ORDER BY rol = \'SUPERADMIN\' DESC, fecha_creacion DESC'
    );
    while ($row = $userResult->fetch_assoc()) {
        $users[] = $row;
    }
    if ($users) {
        $permissionResult = $conexion->query('SELECT id_usuario, id_modulo FROM usuarios_modulos WHERE puede_ver = 1');
        while ($row = $permissionResult->fetch_assoc()) {
            $permissions[(int)$row['id_usuario']][] = (int)$row['id_modulo'];
        }
    }
}

$activeCount = count(array_filter($users, static fn($user) => (int)$user['activo'] === 1));
$adminCount = count(array_filter($users, static fn($user) => $user['rol'] === 'ADMIN'));
$pendingCount = count(array_filter($users, static fn($user) => (int)$user['activo'] !== 1));
$flash = auth_take_flash();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administración · NetMap</title>
    <link rel="stylesheet" href="assets/css/netmap_global.css">
    <link rel="stylesheet" href="assets/css/auth_admin.css">
    <script src="assets/js/auth_admin.js" defer></script>
</head>
<body class="auth-page">
<nav class="auth-nav" aria-label="Administración">
    <a class="brand" href="index.php">◈ NetMap</a>
    <?php if ($isSuperadmin): ?><a href="admin_dashboard.php">Usuarios y módulos</a><?php endif; ?>
    <a href="#auditoria">Auditoría total</a>
    <a href="cuenta.php">Mi cuenta</a>
    <a href="index.php">Módulo Red</a>
    <button type="button" id="authThemeToggle">☾ Modo oscuro</button>
    <form class="auth-inline" method="post" action="logout.php">
        <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
        <button type="submit">Salir</button>
    </form>
</nav>
<main class="auth-wrap">
    <div class="auth-topline">
        <div>
            <h1 class="auth-heading">Panel de administración</h1>
            <p class="auth-subtitle">Sesión de <?= auth_escape($admin['nombre_usuario']) ?>. Consulta el registro completo de actividad.</p>
        </div>
        <span class="auth-badge"><?= $isSuperadmin ? 'SUPERADMIN' : 'ADMIN' ?></span>
    </div>
    <?php if ($flash): ?>
        <div class="auth-notice <?= auth_escape($flash['type']) ?>"><?= auth_escape($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?><div class="auth-notice error"><?= auth_escape($error) ?></div><?php endif; ?>
    <?php if (!$schemaReady): ?>
        <section class="auth-card">
            <h2>Falta instalar el esquema de usuarios y módulos</h2>
            <p>Ejecuta <code>migraciones/006_usuarios_modulos.sql</code> y <code>migraciones/007_notificaciones_usuario.sql</code> en la base <code>netmap</code> y vuelve a cargar esta página.</p>
        </section>
    <?php else: ?>
        <?php if ($isSuperadmin): ?>
        <div class="auth-stat-grid">
            <div class="auth-stat"><strong><?= count($users) ?></strong><span>Cuentas registradas</span></div>
            <div class="auth-stat"><strong><?= $activeCount ?></strong><span>Cuentas activas</span></div>
            <div class="auth-stat"><strong><?= $adminCount ?></strong><span>Administradores</span></div>
            <div class="auth-stat"><strong><?= $pendingCount ?></strong><span>Pendientes / inactivas</span></div>
        </div>

        <section class="auth-card">
            <h2>Crear usuario o administrador</h2>
            <form class="auth-form" method="post" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
                <input type="hidden" name="action" value="create_user">
                <div class="auth-grid">
                    <div class="auth-field">
                        <label for="new_username">Usuario</label>
                        <input id="new_username" name="nombre_usuario" minlength="3" maxlength="40" pattern="[A-Za-z0-9._-]+" required>
                    </div>
                    <div class="auth-field">
                        <label for="new_email">Correo (opcional)</label>
                        <input id="new_email" name="correo" type="email" maxlength="190">
                    </div>
                    <div class="auth-field">
                        <label for="new_password">Contraseña inicial</label>
                        <input id="new_password" name="password" type="password" minlength="8" autocomplete="new-password" required>
                    </div>
                    <div class="auth-field">
                        <label for="new_role">Rol</label>
                        <select id="new_role" name="rol">
                            <option value="USUARIO">Usuario</option>
                            <option value="ADMIN">Administrador</option>
                        </select>
                    </div>
                </div>
                <label class="auth-checks"><input type="checkbox" name="activo" value="1" checked> Activar la cuenta al crearla</label>
                <fieldset class="auth-card">
                    <legend>Permisos de visualización</legend>
                    <div class="auth-checks">
                        <?php foreach ($modules as $module): ?>
                            <label><input type="checkbox" name="modulos[]" value="<?= (int)$module['id_modulo'] ?>"> <?= auth_escape($module['nombre']) ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
                <button class="auth-button" type="submit">Crear cuenta</button>
            </form>
        </section>

        <section class="auth-card">
            <h2>Cuentas y accesos por módulo</h2>
            <p class="auth-muted">Las cuentas registradas públicamente aparecen inactivas hasta que las apruebes. Los superadministradores están protegidos frente a cambios desde este listado.</p>
            <div class="auth-table-wrap">
                <table class="auth-table">
                    <thead>
                    <tr><th>Cuenta</th><th>Rol y estado</th><th>Módulos</th><th>Restablecer contraseña</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $account): ?>
                        <?php $userId = (int)$account['id_usuario']; ?>
                        <tr>
                            <?php if ($account['rol'] === 'SUPERADMIN'): ?>
                                <td>
                                    <strong><?= auth_escape($account['nombre_usuario']) ?></strong>
                                    <div class="auth-muted"><?= auth_escape($account['correo'] ?? '') ?></div>
                                </td>
                                <td><span class="auth-badge">SUPERADMIN · protegido</span></td>
                                <td><span class="auth-badge">Todos los módulos</span></td>
                                <td><a href="cuenta.php">Gestionar desde Mi cuenta</a></td>
                                <td></td>
                            <?php else: ?>
                                <?php $formId = 'user-form-' . $userId; ?>
                                <td>
                                    <form id="<?= auth_escape($formId) ?>" method="post">
                                        <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
                                        <input type="hidden" name="action" value="save_user">
                                        <input type="hidden" name="id_usuario" value="<?= $userId ?>">
                                    </form>
                                    <strong><?= auth_escape($account['nombre_usuario']) ?></strong>
                                    <div class="auth-muted"><?= auth_escape($account['correo'] ?? '') ?></div>
                                </td>
                                <td>
                                    <div class="auth-field">
                                        <select name="rol" form="<?= auth_escape($formId) ?>">
                                            <option value="USUARIO" <?= $account['rol'] === 'USUARIO' ? 'selected' : '' ?>>Usuario</option>
                                            <option value="ADMIN" <?= $account['rol'] === 'ADMIN' ? 'selected' : '' ?>>Administrador</option>
                                        </select>
                                    </div>
                                    <label class="auth-checks">
                                        <input type="checkbox" name="activo" value="1" form="<?= auth_escape($formId) ?>" <?= (int)$account['activo'] === 1 ? 'checked' : '' ?>>
                                        Activa
                                    </label>
                                </td>
                                <td>
                                    <div class="auth-checks">
                                        <?php foreach ($modules as $module): ?>
                                            <?php $moduleId = (int)$module['id_modulo']; ?>
                                            <label>
                                                <input type="checkbox" name="modulos[]" value="<?= $moduleId ?>" form="<?= auth_escape($formId) ?>"
                                                    <?= in_array($moduleId, $permissions[$userId] ?? [], true) ? 'checked' : '' ?>>
                                                <?= auth_escape($module['nombre']) ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td>
                                    <input type="password" name="password_nueva" form="<?= auth_escape($formId) ?>" minlength="8" autocomplete="new-password" placeholder="Opcional · 8+">
                                </td>
                                <td><button class="auth-button" type="submit" form="<?= auth_escape($formId) ?>">Guardar</button></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$users): ?><tr><td colspan="5">Todavía no hay cuentas registradas.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="auth-notice">
            Los permisos de módulos controlan el acceso a Red y Fibra. Los administradores pueden consultar la auditoría total; solo el superadministrador puede gestionar cuentas y permisos.
        </div>
        <?php endif; ?>
        <section class="auth-card" id="auditoria">
            <div class="auth-topline">
                <div>
                    <h2>Auditoría total</h2>
                    <p class="auth-muted"><?= number_format($auditTotal) ?> acciones registradas · página <?= $auditPage ?> de <?= $auditPages ?></p>
                </div>
            </div>
            <div class="auth-table-wrap">
                <table class="auth-table">
                    <thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Acción</th><th>Elemento</th><th>Detalle</th></tr></thead>
                    <tbody>
                    <?php foreach ($auditRecords as $record): ?>
                        <tr>
                            <td><?= auth_escape($record['fecha_hora']) ?></td>
                            <td><?= auth_escape($record['nombre_usuario']) ?></td>
                            <td><?= auth_escape($record['tipo_accion']) ?></td>
                            <td><?= auth_escape($record['entidad_afectada']) ?> #<?= (int)$record['id_registro_afectado'] ?></td>
                            <td><?= auth_escape($record['descripcion_cambio']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$auditRecords): ?><tr><td colspan="5">Todavía no hay acciones registradas.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($auditPages > 1): ?>
                <div class="auth-actions" aria-label="Paginación de auditoría">
                    <?php if ($auditPage > 1): ?><a class="auth-button secondary" href="?auditoria_pagina=<?= $auditPage - 1 ?>#auditoria">Anterior</a><?php endif; ?>
                    <?php if ($auditPage < $auditPages): ?><a class="auth-button secondary" href="?auditoria_pagina=<?= $auditPage + 1 ?>#auditoria">Siguiente</a><?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
