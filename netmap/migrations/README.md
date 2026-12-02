# Migraciones de NetMap

Ejecuta únicamente las migraciones que correspondan a las funciones que vas a habilitar y después de respaldar la base de datos.

1. `003_velocidad_enlaces.sql` — añade `velocidad_mbps` a `enlaces`. Los enlaces existentes conservan el valor `NULL` hasta que se editen.
2. `004_observaciones_pisos.sql` — añade observaciones adicionales a `pisos`.
3. `005_usuarios_roles_auditoria.sql` — prepara usuarios, roles, permisos y atribución de usuario en la auditoría.

Las rutas de imágenes predeterminadas ya están definidas en `tipos_equipo.ruta_icono`; NetMap debe consultarlas directamente. No se requieren tablas adicionales de sugerencias de imágenes ni de presets de puertos.

Antes de ejecutar una migración, comprueba que la columna o estructura que crea todavía no exista en tu base de datos. No ejecutes dos veces una migración que use `ALTER TABLE ... ADD COLUMN`.
