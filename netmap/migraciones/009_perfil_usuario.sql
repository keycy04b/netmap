-- NetMap · Migración 009
-- Agrega datos de identificación y nombre visible al perfil de cada usuario.
-- Ejecutar una sola vez sobre la base de datos activa.

ALTER TABLE usuarios
    ADD COLUMN nombre_completo VARCHAR(150) NULL AFTER nombre_usuario,
    ADD COLUMN identificacion VARCHAR(50) NULL AFTER nombre_completo;
