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
