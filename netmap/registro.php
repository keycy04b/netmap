<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$error = '';
$message = '';
$username = '';
$email = '';
$schemaReady = auth_schema_ready($conexion);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        auth_verify_csrf();
        if (!$schemaReady) {
            throw new InvalidArgumentException('Primero importa migraciones/006_usuarios_modulos.sql en la base netmap.');
        }

        $username = strtolower(trim((string)($_POST['nombre_usuario'] ?? '')));
        $email = trim((string)($_POST['correo'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirmation = (string)($_POST['confirmar_password'] ?? '');

        if (!preg_match('/^[a-z0-9._-]{3,40}$/', $username)) {
            throw new InvalidArgumentException('El usuario debe tener entre 3 y 40 caracteres: letras, números, punto, guion o guion bajo.');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('El correo no tiene un formato válido.');
        }
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('La contraseña debe tener al menos 8 caracteres.');
        }
        if (!hash_equals($password, $confirmation)) {
            throw new InvalidArgumentException('Las contraseñas no coinciden.');
        }

        $conexion->begin_transaction();
        try {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $emailValue = $email === '' ? null : $email;
            $statement = $conexion->prepare(
                "INSERT INTO usuarios (nombre_usuario, correo, password_hash, rol, activo)
                 VALUES (?, ?, ?, 'USUARIO', 0)"
            );
            if (!$statement) {
                throw new RuntimeException('No se pudo preparar el registro: ' . $conexion->error);
            }
            $statement->bind_param('sss', $username, $emailValue, $passwordHash);
            $statement->execute();
            $userId = (int)$conexion->insert_id;
            $statement->close();
            auth_insert_audit_and_notify(
                $conexion,
                'INSERCION',
                $userId,
                'Solicitud de registro pendiente de activación',
                'Registro recibido',
                'Tu cuenta se registró y espera la activación del superadministrador.'
            );
            $conexion->commit();
            $message = 'La cuenta quedó registrada y espera la activación del superadministrador.';
            $username = '';
            $email = '';
        } catch (mysqli_sql_exception | RuntimeException $exception) {
            $conexion->rollback();
            throw $exception;
        }
    } catch (mysqli_sql_exception $exception) {
        $error = $exception->getCode() === 1062
            ? 'Ese usuario o correo ya está registrado.'
            : 'No se pudo completar el registro. Comprueba las tablas y vuelve a intentarlo.';
    } catch (InvalidArgumentException | RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$flash = auth_take_flash();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear cuenta · NetMap</title>
    <link rel="stylesheet" href="assets/css/netmap_global.css">
    <link rel="stylesheet" href="assets/css/auth_admin.css">
    <script src="assets/js/auth_admin.js" defer></script>
</head>
<body class="auth-page">
<nav class="auth-nav" aria-label="Navegación de cuenta">
    <a class="brand" href="index.php">◈ NetMap</a>
    <a href="login.php">Iniciar sesión</a>
    <button type="button" id="authThemeToggle">☾ Modo oscuro</button>
</nav>
<main class="auth-wrap narrow">
    <h1 class="auth-heading">Crear cuenta</h1>
    <p class="auth-subtitle">Las cuentas nuevas requieren aprobación antes de poder iniciar sesión.</p>
    <?php if ($flash): ?>
        <div class="auth-notice <?= auth_escape($flash['type']) ?>"><?= auth_escape($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="auth-notice error"><?= auth_escape($error) ?></div>
    <?php endif; ?>
    <?php if ($message !== ''): ?>
        <div class="auth-notice success"><?= auth_escape($message) ?></div>
    <?php endif; ?>
    <?php if (!$schemaReady): ?>
        <section class="auth-card">
            <h2>Falta instalar el esquema de usuarios</h2>
            <p>Importa <code>migraciones/006_usuarios_modulos.sql</code> en la base de datos <code>netmap</code>.</p>
        </section>
    <?php else: ?>
        <form class="auth-card auth-form" method="post" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
            <div class="auth-field">
                <label for="nombre_usuario">Usuario</label>
                <input id="nombre_usuario" name="nombre_usuario" minlength="3" maxlength="40" pattern="[A-Za-z0-9._-]+" autocomplete="username" required value="<?= auth_escape($username) ?>">
            </div>
            <div class="auth-field">
                <label for="correo">Correo (opcional)</label>
                <input id="correo" name="correo" type="email" maxlength="190" autocomplete="email" value="<?= auth_escape($email) ?>">
            </div>
            <div class="auth-field">
                <label for="password">Contraseña</label>
                <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required>
                <small class="auth-muted">Mínimo 8 caracteres. Se aceptan letras, números, espacios y símbolos.</small>
            </div>
            <div class="auth-field">
                <label for="confirmar_password">Repetir contraseña</label>
                <input id="confirmar_password" name="confirmar_password" type="password" minlength="8" autocomplete="new-password" required>
            </div>
            <button class="auth-button" type="submit">Solicitar cuenta</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
