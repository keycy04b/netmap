<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/api/conexion.php';
require_once dirname(__DIR__) . '/api/auditoria.php';

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
    session_name('NETMAP_AUTH');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

function auth_escape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function auth_csrf_token(): string
{
    if (empty($_SESSION['auth_csrf'])) {
        $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['auth_csrf'];
}

function auth_verify_csrf(): void
{
    $submitted = (string)($_POST['csrf_token'] ?? '');
    $expected = (string)($_SESSION['auth_csrf'] ?? '');
    if ($expected === '' || !hash_equals($expected, $submitted)) {
        throw new InvalidArgumentException('La sesión del formulario venció. Recarga la página e inténtalo de nuevo.');
    }
}

function auth_redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function auth_set_flash(string $type, string $message): void
{
    $_SESSION['auth_flash'] = ['type' => $type, 'message' => $message];
}

function auth_take_flash(): ?array
{
    $flash = $_SESSION['auth_flash'] ?? null;
    unset($_SESSION['auth_flash']);
    return is_array($flash) ? $flash : null;
}

function auth_schema_ready(mysqli $db): bool
{
    try {
        $roleResult = $db->query("SHOW COLUMNS FROM usuarios LIKE 'rol'");
        if (!$roleResult) {
            return false;
        }
        $role = $roleResult ? $roleResult->fetch_assoc() : null;
        if (!$role || strpos((string)$role['Type'], 'SUPERADMIN') === false) {
            return false;
        }
        if (!$db->query('SELECT id_modulo FROM modulos LIMIT 0') ||
            !$db->query('SELECT id_usuario FROM usuarios_modulos LIMIT 0') ||
            !$db->query('SELECT id_notificacion FROM notificaciones_usuario LIMIT 0') ||
            !$db->query('SELECT id_log FROM registro_auditoria LIMIT 0')) {
            return false;
        }
        return true;
    } catch (mysqli_sql_exception $error) {
        return false;
    }
}

function auth_current_user(mysqli $db): ?array
{
    $userId = (int)($_SESSION['id_usuario'] ?? 0);
    if ($userId < 1) {
        return null;
    }

    $statement = $db->prepare(
        'SELECT id_usuario, nombre_usuario, correo, rol, activo
         FROM usuarios WHERE id_usuario = ? LIMIT 1'
    );
    if (!$statement) {
        throw new RuntimeException('No se pudo consultar la sesión de usuario: ' . $db->error);
    }
    $statement->bind_param('i', $userId);
    $statement->execute();
    $result = $statement->get_result();
    $user = $result->fetch_assoc() ?: null;
    $statement->close();

    if (!$user || (int)$user['activo'] !== 1) {
        unset($_SESSION['id_usuario'], $_SESSION['nombre_usuario'], $_SESSION['rol']);
        return null;
    }
    return $user;
}

function auth_require_login(mysqli $db): array
{
    $user = auth_current_user($db);
    if (!$user) {
        auth_set_flash('error', 'Inicia sesión para continuar.');
        auth_redirect(auth_module_url('login.php'));
    }
    return $user;
}

function auth_require_superadmin(mysqli $db): array
{
    $user = auth_require_login($db);
    if ($user['rol'] !== 'SUPERADMIN') {
        http_response_code(403);
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Acceso restringido</title>' .
            '<body><h1>Acceso restringido</h1><p>Esta sección es exclusiva del superadministrador.</p>' .
            '<a href="cuenta.php">Volver a mi cuenta</a></body></html>';
        exit;
    }
    return $user;
}

function auth_module_url(string $page): string
{
    $scriptDirectory = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
    $baseDirectory = basename($scriptDirectory) === 'api' ? dirname($scriptDirectory) : $scriptDirectory;
    return rtrim($baseDirectory, '/') . '/' . ltrim($page, '/');
}

function auth_require_module(mysqli $db, string $moduleKey, bool $jsonResponse = false): array
{
    if (!auth_schema_ready($db)) {
        http_response_code(503);
        $message = 'El sistema requiere migraciones/006_usuarios_modulos.sql y migraciones/007_notificaciones_usuario.sql.';
        if ($jsonResponse) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['estado' => 'error', 'mensaje' => $message], JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Preparación pendiente</title>' .
                '<body><h1>Preparación pendiente</h1><p>' . auth_escape($message) . '</p></body></html>';
        }
        exit;
    }

    $user = auth_current_user($db);
    if (!$user) {
        if ($jsonResponse) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['estado' => 'error', 'mensaje' => 'Inicia sesión para continuar.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        auth_set_flash('error', 'Inicia sesión para acceder a los módulos.');
        auth_redirect(auth_module_url('login.php'));
    }

    if ($user['rol'] === 'SUPERADMIN') {
        return $user;
    }

    $statement = $db->prepare(
        'SELECT 1
         FROM usuarios_modulos um
         INNER JOIN modulos m ON m.id_modulo = um.id_modulo
         WHERE um.id_usuario = ? AND m.clave = ? AND m.activo = 1 AND um.puede_ver = 1
         LIMIT 1'
    );
    if (!$statement) {
        throw new RuntimeException('No se pudo consultar el permiso del módulo: ' . $db->error);
    }
    $userId = (int)$user['id_usuario'];
    $statement->bind_param('is', $userId, $moduleKey);
    $statement->execute();
    $allowed = (bool)$statement->get_result()->fetch_row();
    $statement->close();
    if (!$allowed) {
        $message = 'Tu cuenta no tiene acceso a este módulo.';
        if ($jsonResponse) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['estado' => 'error', 'mensaje' => $message], JSON_UNESCAPED_UNICODE);
        } else {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Sin acceso al módulo</title>' .
                '<body><h1>Sin acceso al módulo</h1><p>' . auth_escape($message) . '</p>' .
                '<a href="' . auth_escape(auth_module_url('modulos.php')) . '">Ver mis módulos</a></body></html>';
        }
        exit;
    }
    return $user;
}

function auth_notify_user(mysqli $db, int $userId, string $title, string $message, ?int $auditId = null): void
{
    $statement = $db->prepare(
        'INSERT INTO notificaciones_usuario (id_usuario, id_log, titulo, mensaje)
         VALUES (?, ?, ?, ?)'
    );
    if (!$statement) {
        throw new RuntimeException('No se pudo preparar la notificación: ' . $db->error);
    }
    $statement->bind_param('iiss', $userId, $auditId, $title, $message);
    if (!$statement->execute()) {
        throw new RuntimeException('No se pudo guardar la notificación: ' . $statement->error);
    }
    $statement->close();
}

function auth_insert_audit_and_notify(
    mysqli $db,
    string $action,
    int $userId,
    string $description,
    string $notificationTitle,
    string $notificationMessage
): void {
    netmapAudit($db, $action, 'USUARIO', $userId, $description);
    $auditId = (int)$db->insert_id;
    auth_notify_user($db, $userId, $notificationTitle, $notificationMessage, $auditId);
}

function auth_record_targeted_user_change(
    mysqli $db,
    string $action,
    int $userId,
    string $description,
    string $notificationTitle,
    string $notificationMessage
): void {
    netmapAudit($db, $action, 'USUARIO', $userId, $description);
    auth_notify_user($db, $userId, $notificationTitle, $notificationMessage, (int)$db->insert_id);
}

function auth_save_module_permissions(mysqli $db, int $userId, array $selectedModuleIds, array $modules): void
{
    $selected = array_map('strval', $selectedModuleIds);
    $currentStatement = $db->prepare(
        'SELECT m.id_modulo, m.nombre, COALESCE(um.puede_ver, 0) AS puede_ver
         FROM modulos m
         LEFT JOIN usuarios_modulos um
            ON um.id_modulo = m.id_modulo AND um.id_usuario = ?'
    );
    if (!$currentStatement) {
        throw new RuntimeException('No se pudieron consultar los permisos actuales: ' . $db->error);
    }
    $currentStatement->bind_param('i', $userId);
    $currentStatement->execute();
    $currentPermissions = $currentStatement->get_result()->fetch_all(MYSQLI_ASSOC);
    $currentStatement->close();

    $statement = $db->prepare(
        'INSERT INTO usuarios_modulos (id_usuario, id_modulo, puede_ver)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE puede_ver = VALUES(puede_ver)'
    );
    if (!$statement) {
        throw new RuntimeException('No se pudieron preparar los permisos de módulo: ' . $db->error);
    }

    foreach ($modules as $module) {
        $moduleId = (int)$module['id_modulo'];
        $canView = in_array((string)$moduleId, $selected, true) ? 1 : 0;
        $statement->bind_param('iii', $userId, $moduleId, $canView);
        $statement->execute();
    }
    $statement->close();

    $changes = [];
    foreach ($currentPermissions as $module) {
        $moduleId = (int)$module['id_modulo'];
        $wasAllowed = (int)$module['puede_ver'] === 1;
        $willAllow = in_array((string)$moduleId, $selected, true);
        if ($wasAllowed !== $willAllow) {
            $changes[] = ($willAllow ? 'Acceso concedido a ' : 'Acceso retirado a ') . $module['nombre'];
        }
    }
    if ($changes) {
        $summary = implode('; ', $changes);
        netmapAudit($db, 'MODIFICACION', 'USUARIO', $userId, $summary);
        auth_notify_user(
            $db,
            $userId,
            'Permisos de módulos actualizados',
            $summary,
            (int)$db->insert_id
        );
    }
}

function auth_record_user_change(
    mysqli $db,
    string $action,
    int $userId,
    string $description
): void {
    netmapAudit($db, $action, 'USUARIO', $userId, $description);
}

auth_start_session();
