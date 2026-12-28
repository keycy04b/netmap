# Migraciones de NetMap

## 001_sugerencias_puertos.sql

Esta migración crea la tabla `sugerencias_puertos` y carga presets iniciales de puertos para los tipos de equipo cuyo nombre corresponde a switch, swiche o conmutador.

### Cómo aplicarla

1. Haz una copia de seguridad de la base de datos `netmap`.
2. Abre phpMyAdmin y selecciona la base de datos `netmap`.
3. Entra en la pestaña **SQL**.
4. Abre el archivo `001_sugerencias_puertos.sql`, copia todo su contenido y ejecútalo.
5. Comprueba que aparece la tabla `sugerencias_puertos`.
6. Abre NetMap → **Presets** para administrar tipos y sugerencias.

La migración no elimina ni modifica los equipos, puertos o enlaces existentes. Ejecuta el script una sola vez; usa `CREATE TABLE IF NOT EXISTS` e `INSERT IGNORE` para evitar duplicar la tabla y los presets iniciales.

## 002_sugerencias_imagenes.sql

Esta migración crea la tabla para guardar imágenes personalizadas asociadas a cada tipo de equipo. La página `ajustes_presets.html` y el cuadro flotante de sugerencias requieren esta tabla.

Aplica el archivo en phpMyAdmin de la misma forma que la migración 001. No elimina ni modifica equipos, puertos o presets existentes.

## 003_velocidad_usuarios_auditoria.sql

Añade la velocidad del enlace, normaliza el estilo y color de los enlaces existentes y prepara las tablas/campos de usuarios y auditoría. Los enlaces históricos quedan con velocidad `NULL` porque no se conoce su velocidad real.

Haz una copia de seguridad antes de aplicarla. Ejecútala una sola vez en phpMyAdmin sobre `netmap`. La creación y administración de cuentas todavía requiere integrar el inicio de sesión; mientras no exista, la auditoría guardará las acciones con el actor «Sin autenticar».

## 004_iconos_predeterminados_svg.sql

Corrige las rutas predeterminadas heredadas que apuntaban a archivos PNG inexistentes y las cambia a los SVG existentes en `assets/icons/`. Solo actualiza esas rutas antiguas; conserva los valores personalizados configurados en tipos de equipo.

Ejecuta el script en phpMyAdmin sobre `netmap` después de hacer una copia de seguridad. Es idempotente: si ya se corrigieron las rutas, no las cambia.

## 005_colores_enlaces.sql

Normaliza el color y estilo guardados de los enlaces existentes según el medio de sus puertos: Ethernet/UTP queda azul continuo y fibra roja discontinua. También actualiza los valores predeterminados de la tabla `enlaces`.

Aplica el script en phpMyAdmin sobre `netmap` después de hacer una copia de seguridad, especialmente si ya ejecutaste la migración 003. Puede volver a ejecutarse sin cambiar el resultado.

## 006_usuarios_modulos.sql

Amplía los roles existentes para incluir `SUPERADMIN` y crea el catálogo inicial de módulos **Red** y **Fibra**, junto con la tabla de permisos de visualización por usuario. No crea cuentas ni cambia accesos del inventario actual.

Ejecuta esta migración una sola vez en phpMyAdmin, después de la 003. Después aplica la migración 007. Luego abre `setup_superadmin.php` para crear la primera cuenta con tus propias credenciales. El registro público crea cuentas pendientes de activación; el superadministrador las gestiona desde `admin_dashboard.php`.

## 007_notificaciones_usuario.sql

Agrega notificaciones privadas asociadas a cambios de cuenta, módulos y actividad propia. Requiere la migración 006. Ejecuta una sola vez en phpMyAdmin sobre `netmap`.

Después de aplicar 006 y 007, el inicio de sesión exige acceso asignado a cada módulo. El superadministrador puede conceder o retirar esos permisos desde `admin_dashboard.php`.

## 008_tipos_equipo_modulos.sql

Separa los tipos de equipo y los inventarios de Red y Fibra. Los tipos que ya existían quedan asignados a Red; Fibra comienza vacío. Requiere que estén aplicadas las migraciones 006 y 007.
