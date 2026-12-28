<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/auth.php';

$error = '';
$username = '';
$existingUser = auth_current_user($conexion);
if ($existingUser) {
    auth_redirect($existingUser['rol'] === 'SUPERADMIN' ? 'admin_dashboard.php' : 'modulos.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        auth_verify_csrf();
        $username = strtolower(trim((string)($_POST['nombre_usuario'] ?? '')));
        $password = (string)($_POST['password'] ?? '');

        $statement = $conexion->prepare(
            'SELECT id_usuario, nombre_usuario, password_hash, rol, activo
             FROM usuarios WHERE nombre_usuario = ? LIMIT 1'
        );
        if (!$statement) {
            throw new RuntimeException('No se pudo preparar el inicio de sesión.');
        }
        $statement->bind_param('s', $username);
        $statement->execute();
        $user = $statement->get_result()->fetch_assoc() ?: null;
        $statement->close();

        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            $error = 'Usuario o contraseña incorrectos, o cuenta pendiente de activación.';
        } elseif ((int)$user['activo'] !== 1) {
            $error = 'La cuenta todavía no está activa. Contacta al superadministrador.';
        } else {
            session_regenerate_id(true);
            $_SESSION['id_usuario'] = (int)$user['id_usuario'];
            $_SESSION['nombre_usuario'] = (string)$user['nombre_usuario'];
            $_SESSION['rol'] = (string)$user['rol'];
            auth_redirect($user['rol'] === 'SUPERADMIN' ? 'admin_dashboard.php' : 'modulos.php');
        }
    } catch (mysqli_sql_exception $exception) {
        $error = 'No se pudo completar el inicio de sesión. Comprueba que las migraciones de usuarios estén aplicadas.';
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
    <title>Iniciar sesión · NetMap</title>
    <link rel="stylesheet" href="assets/css/netmap_global.css">
    <link rel="stylesheet" href="assets/css/auth_admin.css">
    <script src="assets/js/auth_admin.js" defer></script>
</head>
<body class="auth-page">
<nav class="auth-nav" aria-label="Navegación de cuenta">
    <a class="brand" href="index.php">◈ NetMap</a>
    <a href="registro.php">Crear cuenta</a>
    <a href="setup_superadmin.php">Configuración inicial</a>
    <button type="button" id="authThemeToggle">☾ Modo oscuro</button>
</nav>
<main class="auth-wrap narrow">
    <h1 class="auth-heading">Iniciar sesión</h1>
    <p class="auth-subtitle">Accede a tu cuenta de NetMap.</p>
    <?php if ($flash): ?>
        <div class="auth-notice <?= auth_escape($flash['type']) ?>"><?= auth_escape($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="auth-notice error"><?= auth_escape($error) ?></div>
    <?php endif; ?>
    <form class="auth-card auth-form" method="post" autocomplete="on">
        <input type="hidden" name="csrf_token" value="<?= auth_escape(auth_csrf_token()) ?>">
        <div class="auth-field">
            <label for="nombre_usuario">Usuario</label>
            <input id="nombre_usuario" name="nombre_usuario" maxlength="40" autocomplete="username" required value="<?= auth_escape($username) ?>">
        </div>
        <div class="auth-field">
            <label for="password">Contraseña</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <button class="auth-button" type="submit">Entrar</button>
    </form>
    <p class="auth-footnote">La primera cuenta se crea desde <a href="setup_superadmin.php">Configuración inicial</a> después de aplicar el SQL de usuarios y módulos.</p>
</main>
</body>
</html>
