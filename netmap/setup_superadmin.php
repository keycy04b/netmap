<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$error = '';
$configured = false;
$localRequest = in_array((string)($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true);
$schemaReady = auth_schema_ready($conexion);

if ($schemaReady) {
    $result = $conexion->query("SELECT COUNT(*) AS total FROM usuarios WHERE rol = 'SUPERADMIN'");
    $configured = (int)$result->fetch_assoc()['total'] > 0;
}

$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        auth_verify_csrf();
        if (!$localRequest) {
            throw new InvalidArgumentException('La configuración inicial solo se permite desde esta computadora.');
        }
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

        $lockResult = $conexion->query("SELECT GET_LOCK('netmap_superadmin_bootstrap', 10) AS acquired");
        $lock = $lockResult ? $lockResult->fetch_assoc() : null;
        if (!$lock || (int)$lock['acquired'] !== 1) {
            throw new RuntimeException('No se pudo reservar el proceso de configuración. Inténtalo de nuevo.');
        }

        $transactionStarted = false;
        try {
            $conexion->begin_transaction();
            $transactionStarted = true;
            $existing = $conexion->query("SELECT COUNT(*) AS total FROM usuarios WHERE rol = 'SUPERADMIN'");
            if ((int)$existing->fetch_assoc()['total'] > 0) {
                throw new InvalidArgumentException('La cuenta inicial ya fue creada. Inicia sesión.');
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $emailValue = $email === '' ? null : $email;
            $statement = $conexion->prepare(
                "INSERT INTO usuarios (nombre_usuario, correo, password_hash, rol, activo)
                 VALUES (?, ?, ?, 'SUPERADMIN', 1)"
            );
            if (!$statement) {
                throw new RuntimeException('No se pudo preparar la cuenta: ' . $conexion->error);
            }
            $statement->bind_param('sss', $username, $emailValue, $passwordHash);
            $statement->execute();
            $userId = (int)$conexion->insert_id;
            $statement->close();

            $_SESSION['id_usuario'] = $userId;
            $_SESSION['nombre_usuario'] = $username;
            $_SESSION['rol'] = 'SUPERADMIN';
            auth_record_user_change($conexion, 'INSERCION', $userId, 'Creación inicial de la cuenta superadministradora');
            $conexion->commit();
            $transactionStarted = false;
        } catch (mysqli_sql_exception | InvalidArgumentException | RuntimeException $exception) {
            if ($transactionStarted) {
                $conexion->rollback();
            }
            unset($_SESSION['id_usuario'], $_SESSION['nombre_usuario'], $_SESSION['rol']);
            throw $exception;
        } finally {
            $conexion->query("SELECT RELEASE_LOCK('netmap_superadmin_bootstrap')");
        }

        session_regenerate_id(true);
        $_SESSION['id_usuario'] = $userId;
        $_SESSION['nombre_usuario'] = $username;
        $_SESSION['rol'] = 'SUPERADMIN';
        auth_redirect('admin_dashboard.php');
    } catch (mysqli_sql_exception $exception) {
        $error = $exception->getCode() === 1062
            ? 'Ese usuario o correo ya está registrado.'
            : 'No se pudo crear la cuenta. Comprueba que la migración 006 esté aplicada y vuelve a intentarlo.';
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
    <title>Configurar superadministrador · NetMap</title>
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
    <h1 class="auth-heading">Configurar superadministrador</h1>
    <p class="auth-subtitle">Esta pantalla solo funciona una vez y desde esta computadora. Tú eliges las credenciales; no hay una contraseña predefinida.</p>
    <?php if ($flash): ?>
        <div class="auth-notice <?= auth_escape($flash['type']) ?>"><?= auth_escape($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="auth-notice error"><?= auth_escape($error) ?></div>
    <?php endif; ?>
    <?php if (!$localRequest): ?>
        <div class="auth-notice error">Abre esta página desde la misma computadora donde corre NetMap, usando localhost.</div>
    <?php elseif (!$schemaReady): ?>
        <section class="auth-card">
            <h2>Falta preparar la base de datos</h2>
            <p>Ejecuta primero <code>migraciones/006_usuarios_modulos.sql</code> sobre la base <code>netmap</code>.</p>
            <p class="auth-muted">La migración requiere que ya exista la tabla de usuarios creada por la migración 003.</p>
        </section>
    <?php elseif ($configured): ?>
        <section class="auth-card">
            <h2>La cuenta inicial ya existe</h2>
            <p>Por seguridad, esta pantalla quedó cerrada. Inicia sesión con la cuenta superadministradora.</p>
            <a class="auth-button" href="login.php">Ir a iniciar sesión</a>
        </section>
    <?php else: ?>
        <form class="auth-card auth-form" method="post" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
            <div class="auth-field">
                <label for="nombre_usuario">Usuario para iniciar sesión</label>
                <input id="nombre_usuario" name="nombre_usuario" minlength="3" maxlength="40" pattern="[A-Za-z0-9._-]+" autocomplete="username" required value="<?= auth_escape($username) ?>">
                <small class="auth-muted">3–40 caracteres: letras, números, punto, guion o guion bajo.</small>
            </div>
            <div class="auth-field">
                <label for="correo">Correo (opcional)</label>
                <input id="correo" name="correo" type="email" maxlength="190" autocomplete="email" value="<?= auth_escape($email) ?>">
            </div>
            <div class="auth-field">
                <label for="password">Contraseña nueva</label>
                <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required>
                <small class="auth-muted">Mínimo 8 caracteres. Se aceptan letras, números, espacios y símbolos.</small>
            </div>
            <div class="auth-field">
                <label for="confirmar_password">Repetir contraseña</label>
                <input id="confirmar_password" name="confirmar_password" type="password" minlength="8" autocomplete="new-password" required>
            </div>
            <div class="auth-actions">
                <button class="auth-button" type="submit">Crear mi cuenta y entrar</button>
            </div>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
