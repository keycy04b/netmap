# Migraciones de NetMap

Antes de ejecutar cualquier migración, realiza una copia de seguridad de la base de datos.

Ejecuta los archivos en este orden sobre una base existente:

1. `001_sugerencias_puertos.sql` — crea la tabla de presets de grupos de puertos si todavía no existe.
2. `002_sugerencias_imagenes.sql` — crea la tabla de imágenes sugeridas si todavía no existe.
3. `003_velocidad_enlaces.sql` — añade `velocidad_mbps` a `enlaces`. Los enlaces antiguos quedan con velocidad `NULL` hasta que se actualicen.
4. `004_observaciones_pisos.sql` — añade las observaciones adicionales de los pisos.
5. `005_usuarios_roles_auditoria.sql` — prepara usuarios, roles, permisos y atribución de usuario en la auditoría.

## Importante

- Los archivos 001 y 002 crean las tablas solo si no existen; no borran registros que ya estén guardados en una base local.
- Las migraciones 003, 004 y 005 se ejecutan una sola vez sobre bases que aún no tienen esos cambios.
- Si se importa una futura base limpia que ya incluya estas columnas y tablas, no se deben volver a ejecutar las migraciones correspondientes.
- Las contraseñas se almacenarán en `usuarios.password_hash`; nunca deben guardarse en texto plano.
- La auditoría conserva el nombre del actor como referencia histórica. Hasta que se habilite el inicio de sesión, los cambios se registran con el actor `Sistema`.
