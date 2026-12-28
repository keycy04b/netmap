<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
auth_require_module($conexion, 'fibra');
auth_redirect('index.php?modulo=fibra');
?>
