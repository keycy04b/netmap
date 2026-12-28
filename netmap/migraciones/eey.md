Preparé el área de usuarios y superadministración sin cambiar el acceso ni el funcionamiento de las páginas actuales de Red.

Panel de superadministración: crear usuarios y administradores, activar o desactivar cuentas, cambiar contraseñas y asignar acceso a Red y Fibra.
Inicio de sesión, registro y mi cuenta. Los registros nuevos quedan pendientes de aprobación.
Configuración inicial: permite crear una sola cuenta superadministradora desde localhost. No puse credenciales predeterminadas; eliges las tuyas y luego puedes cambiarlas en Mi cuenta.
Migración SQL 006: amplía los roles y crea los módulos Red/Fibra y sus permisos. Las instrucciones están en README de migraciones.
La migración no está ejecutada. Primero aplica la migración 003 si aún no lo hiciste y después la 006; entonces podrás crear tu cuenta desde setup_superadmin.php. Los permisos quedan preparados, pero —como pediste— todavía no restringen las páginas existentes. Verifiqué la sintaxis PHP y que el panel redirige al login sin sesión.


+1306
-0
12:09 a