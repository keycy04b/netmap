-- Ejecutar una sola vez sobre una base existente y hacer copia de seguridad antes.
ALTER TABLE enlaces
    ADD COLUMN velocidad_mbps SMALLINT UNSIGNED NULL DEFAULT NULL AFTER color_linea;

ALTER TABLE enlaces
    MODIFY estilo_linea ENUM('DISCONTINUA', 'CONTINUA', 'PERSONALIZADO') NOT NULL DEFAULT 'CONTINUA',
    MODIFY color_linea VARCHAR(20) NOT NULL DEFAULT '#2563EB';

UPDATE enlaces en
INNER JOIN puertos po ON po.id_puerto = en.id_puerto_origen
SET en.estilo_linea = CASE
        WHEN UPPER(COALESCE(NULLIF(po.medio, ''), IF(po.tipo_puerto = 'FIBRA', 'FIBRA', 'UTP'))) = 'FIBRA'
            THEN 'DISCONTINUA'
        ELSE 'CONTINUA'
    END,
    en.color_linea = CASE
        WHEN UPPER(COALESCE(NULLIF(po.medio, ''), IF(po.tipo_puerto = 'FIBRA', 'FIBRA', 'UTP'))) = 'FIBRA'
            THEN '#EF4444'
        ELSE '#2563EB'
    END;

CREATE TABLE usuarios (
    id_usuario INT NOT NULL AUTO_INCREMENT,
    nombre_usuario VARCHAR(100) NOT NULL,
    correo VARCHAR(190) NULL,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('ADMIN', 'USUARIO') NOT NULL DEFAULT 'USUARIO',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario),
    UNIQUE KEY uq_usuarios_nombre (nombre_usuario),
    UNIQUE KEY uq_usuarios_correo (correo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE registro_auditoria
    MODIFY entidad_afectada ENUM(
        'EQUIPO', 'PUERTO', 'ENLACE', 'SEDE', 'PISO',
        'TIPO_EQUIPO', 'PRESET', 'IMAGEN', 'TOPOLOGIA', 'USUARIO'
    ) NOT NULL,
    ADD COLUMN id_usuario INT NULL AFTER id_registro_afectado,
    ADD COLUMN nombre_usuario VARCHAR(100) NOT NULL DEFAULT 'Sin autenticar' AFTER id_usuario,
    ADD COLUMN direccion_ip VARCHAR(45) NULL AFTER descripcion_cambio,
    ADD COLUMN agente_usuario VARCHAR(512) NULL AFTER direccion_ip,
    ADD KEY fk_auditoria_usuario (id_usuario),
    ADD CONSTRAINT fk_auditoria_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON DELETE SET NULL ON UPDATE CASCADE;
