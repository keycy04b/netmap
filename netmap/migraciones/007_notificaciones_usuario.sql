-- Notificaciones privadas para usuarios. Requiere 006_usuarios_modulos.sql.

CREATE TABLE IF NOT EXISTS notificaciones_usuario (
    id_notificacion BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usuario INT(11) NOT NULL,
    id_log INT(11) DEFAULT NULL,
    titulo VARCHAR(140) NOT NULL,
    mensaje VARCHAR(500) NOT NULL,
    leida TINYINT(1) NOT NULL DEFAULT 0,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_lectura TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id_notificacion),
    KEY idx_notificaciones_usuario_fecha (id_usuario, fecha_creacion),
    KEY idx_notificaciones_usuario_leida (id_usuario, leida),
    KEY idx_notificaciones_log (id_log),
    CONSTRAINT fk_notificaciones_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notificaciones_log
        FOREIGN KEY (id_log) REFERENCES registro_auditoria (id_log)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
