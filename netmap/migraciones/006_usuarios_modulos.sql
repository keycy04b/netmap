-- Requiere la migracion 003_velocidad_usuarios_auditoria.sql.
-- No crea cuentas ni modifica los datos existentes de usuarios.

ALTER TABLE usuarios
    MODIFY rol ENUM('SUPERADMIN', 'ADMIN', 'USUARIO') NOT NULL DEFAULT 'USUARIO';

CREATE TABLE IF NOT EXISTS modulos (
    id_modulo SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    clave VARCHAR(40) NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(255) DEFAULT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_modulo),
    UNIQUE KEY uq_modulos_clave (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS usuarios_modulos (
    id_usuario INT(11) NOT NULL,
    id_modulo SMALLINT UNSIGNED NOT NULL,
    puede_ver TINYINT(1) NOT NULL DEFAULT 0,
    fecha_actualizacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario, id_modulo),
    KEY idx_usuarios_modulos_modulo (id_modulo),
    CONSTRAINT fk_usuarios_modulos_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_usuarios_modulos_modulo
        FOREIGN KEY (id_modulo) REFERENCES modulos (id_modulo)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO modulos (clave, nombre, descripcion) VALUES
    ('red', 'Red', 'Inventario y topologia de equipos de red'),
    ('fibra', 'Fibra', 'Modulo de infraestructura de fibra optica');
