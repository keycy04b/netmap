<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = auth_require_login($conexion);
$error = '';
$message = '';
$username = (string)$user['nombre_usuario'];
$email = (string)($user['correo'] ?? '');
$fullName = (string)($user['nombre_completo'] ?? '');
$identification = (string)($user['identificacion'] ?? '');
$schemaReady = auth_schema_ready($conexion);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        auth_verify_csrf();
        $username = strtolower(trim((string)($_POST['nombre_usuario'] ?? '')));
        $email = trim((string)($_POST['correo'] ?? ''));
        $fullName = trim((string)($_POST['nombre_completo'] ?? ''));
        $identification = trim((string)($_POST['identificacion'] ?? ''));
        $currentPassword = (string)($_POST['password_actual'] ?? '');
        $newPassword = (string)($_POST['password_nueva'] ?? '');
        $confirmation = (string)($_POST['confirmar_password'] ?? '');

        if (!preg_match('/^[a-z0-9._-]{3,40}$/', $username)) {
            throw new InvalidArgumentException('El usuario debe tener entre 3 y 40 caracteres: letras, números, punto, guion o guion bajo.');
        }
        if (mb_strlen($fullName, 'UTF-8') > 150) {
            throw new InvalidArgumentException('El nombre completo no puede superar 150 caracteres.');
        }
        if (mb_strlen($identification, 'UTF-8') > 50) {
            throw new InvalidArgumentException('La identificación no puede superar 50 caracteres.');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('El correo no tiene un formato válido.');
        }
        if ($currentPassword === '') {
            throw new InvalidArgumentException('Escribe tu contraseña actual para confirmar los cambios.');
        }
        if ($newPassword !== '' && strlen($newPassword) < 8) {
            throw new InvalidArgumentException('La contraseña nueva debe tener al menos 8 caracteres.');
        }
        if ($newPassword !== '' && !hash_equals($newPassword, $confirmation)) {
            throw new InvalidArgumentException('Las contraseñas nuevas no coinciden.');
        }

        $conexion->begin_transaction();
        try {
            $lookup = $conexion->prepare('SELECT password_hash FROM usuarios WHERE id_usuario = ? LIMIT 1');
            if (!$lookup) {
                throw new RuntimeException('No se pudo verificar la contraseña actual: ' . $conexion->error);
            }
            $userId = (int)$user['id_usuario'];
            $lookup->bind_param('i', $userId);
            $lookup->execute();
            $stored = $lookup->get_result()->fetch_assoc();
            $lookup->close();
            if (!$stored || !password_verify($currentPassword, (string)$stored['password_hash'])) {
                throw new InvalidArgumentException('La contraseña actual no es correcta.');
            }

            $passwordHash = $newPassword === ''
                ? (string)$stored['password_hash']
                : password_hash($newPassword, PASSWORD_DEFAULT);
            $emailValue = $email === '' ? null : $email;
            $update = $conexion->prepare(
                'UPDATE usuarios SET nombre_usuario = ?, nombre_completo = ?, identificacion = ?, correo = ?, password_hash = ? WHERE id_usuario = ?'
            );
            if (!$update) {
                throw new RuntimeException('No se pudo preparar la actualización de la cuenta: ' . $conexion->error);
            }
            $update->bind_param('sssssi', $username, $fullName, $identification, $emailValue, $passwordHash, $userId);
            $update->execute();
            $update->close();
            auth_record_user_change($conexion, 'MODIFICACION', $userId, 'Actualización de perfil y credenciales propias');
            $conexion->commit();
            $_SESSION['nombre_usuario'] = $username;
            $message = 'Tu cuenta se actualizó correctamente.';
        } catch (mysqli_sql_exception | InvalidArgumentException | RuntimeException $exception) {
            $conexion->rollback();
            throw $exception;
        }
    } catch (mysqli_sql_exception $exception) {
        $error = $exception->getCode() === 1062
            ? 'Ese usuario o correo ya está en uso.'
            : 'No se pudieron guardar los cambios de la cuenta.';
    } catch (InvalidArgumentException | RuntimeException $exception) {
        $error = $exception->getMessage();
    }

    $user = auth_current_user($conexion) ?? $user;
}

$moduleAccess = [];
if ($schemaReady) {
    $userId = (int)$user['id_usuario'];
    $statement = $conexion->prepare(
        'SELECT m.nombre, m.clave, COALESCE(um.puede_ver, 0) AS puede_ver
         FROM modulos m
         LEFT JOIN usuarios_modulos um
            ON um.id_modulo = m.id_modulo AND um.id_usuario = ?
         WHERE m.activo = 1 ORDER BY m.id_modulo'
    );
    $statement->bind_param('i', $userId);
    $statement->execute();
    $result = $statement->get_result();
    while ($row = $result->fetch_assoc()) {
        $moduleAccess[] = $row;
    }
    $statement->close();
}
$flash = auth_take_flash();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mi cuenta · NetMap</title>
    <link rel="stylesheet" href="assets/css/netmap_global.css">
    <link rel="stylesheet" href="assets/css/auth_admin.css">
    <script src="assets/js/auth_admin.js" defer></script>
</head>
<body class="auth-page">
<nav class="auth-nav" aria-label="Navegación de cuenta">
    <a class="brand" href="index.php">◈ NetMap</a>
    <?php if ($user['rol'] === 'SUPERADMIN'): ?><a href="admin_dashboard.php">Administración</a><?php endif; ?>
    <a href="index.php">NetMap</a>
    <button type="button" id="authThemeToggle">☾ Modo oscuro</button>
    <form class="auth-inline" method="post" action="logout.php">
        <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
        <button type="submit">Salir</button>
    </form>
</nav>
<main class="auth-wrap narrow">
    <h1 class="auth-heading">Mi cuenta</h1>
    <p class="auth-subtitle">Usuario: <strong><?= auth_escape($user['nombre_usuario']) ?></strong> · Rol: <strong><?= auth_escape($user['rol']) ?></strong></p>
    <?php if ($flash): ?>
        <div class="auth-notice <?= auth_escape($flash['type']) ?>"><?= auth_escape($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?><div class="auth-notice error"><?= auth_escape($error) ?></div><?php endif; ?>
    <?php if ($message !== ''): ?><div class="auth-notice success"><?= auth_escape($message) ?></div><?php endif; ?>
    <form class="auth-card auth-form" method="post" autocomplete="on">
        <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
        <div class="auth-field">
            <label for="nombre_usuario">Usuario</label>
            <input id="nombre_usuario" name="nombre_usuario" minlength="3" maxlength="40" pattern="[A-Za-z0-9._-]+" autocomplete="username" required value="<?= auth_escape($username) ?>">
        </div>
        <div class="auth-field">
            <label for="nombre_completo">Nombre completo</label>
            <input id="nombre_completo" name="nombre_completo" maxlength="150" autocomplete="name" value="<?= auth_escape($fullName) ?>">
        </div>
        <div class="auth-field">
            <label for="identificacion">Identificación</label>
            <input id="identificacion" name="identificacion" maxlength="50" autocomplete="off" value="<?= auth_escape($identification) ?>">
        </div>
        <div class="auth-field">
            <label for="correo">Correo (opcional)</label>
            <input id="correo" name="correo" type="email" maxlength="190" autocomplete="email" value="<?= auth_escape($email) ?>">
        </div>
        <div class="auth-field">
            <label for="password_actual">Contraseña actual</label>
            <input id="password_actual" name="password_actual" type="password" autocomplete="current-password" required>
        </div>
        <div class="auth-field">
            <label for="password_nueva">Nueva contraseña (opcional)</label>
            <input id="password_nueva" name="password_nueva" type="password" minlength="8" autocomplete="new-password">
            <small class="auth-muted">Déjala vacía si solo quieres cambiar tu usuario o correo. Si la cambias, usa 8 caracteres o más.</small>
        </div>
        <div class="auth-field">
            <label for="confirmar_password">Repetir contraseña nueva</label>
            <input id="confirmar_password" name="confirmar_password" type="password" minlength="8" autocomplete="new-password">
        </div>
        <button class="auth-button" type="submit">Guardar cambios</button>
    </form>
    <section class="auth-card">
        <h2>Acceso a módulos asignados</h2>
        <?php if (!$schemaReady): ?>
            <p>Importa la migración 006 para habilitar la administración de módulos.</p>
        <?php elseif ($user['rol'] === 'SUPERADMIN'): ?>
            <p>El superadministrador tiene acceso de gestión a todos los módulos.</p>
            <div class="auth-checks">
                <?php foreach ($moduleAccess as $module): ?><span class="auth-badge"><?= auth_escape($module['nombre']) ?></span><?php endforeach; ?>
            </div>
        <?php elseif (!$moduleAccess): ?>
            <p>No tienes módulos asignados. Contacta al superadministrador.</p>
        <?php else: ?>
            <div class="auth-checks">
                <?php foreach ($moduleAccess as $module): ?>
                    <span class="auth-badge <?= (int)$module['puede_ver'] ? '' : 'pending' ?>">
                        <?= auth_escape($module['nombre']) ?> · <?= (int)$module['puede_ver'] ? 'asignado' : 'sin acceso' ?>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <p class="auth-footnote">Los permisos quedan registrados para la integración posterior; todavía no restringen las páginas actuales de Red.</p>
    </section>
</main>
</body>
</html>
