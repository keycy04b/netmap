-- Separates equipment types between the Red and Fiber modules.
-- Requires 006_usuarios_modulos.sql and 007_notificaciones_usuario.sql.

ALTER TABLE tipos_equipo
    ADD COLUMN id_modulo SMALLINT UNSIGNED NULL AFTER id_tipo_equipo;

UPDATE tipos_equipo
INNER JOIN modulos ON modulos.clave = 'red'
SET tipos_equipo.id_modulo = modulos.id_modulo;

ALTER TABLE tipos_equipo
    MODIFY id_modulo SMALLINT UNSIGNED NOT NULL,
    ADD KEY idx_tipos_equipo_modulo (id_modulo),
    ADD CONSTRAINT fk_tipos_equipo_modulo
        FOREIGN KEY (id_modulo) REFERENCES modulos (id_modulo)
        ON DELETE RESTRICT ON UPDATE CASCADE;
