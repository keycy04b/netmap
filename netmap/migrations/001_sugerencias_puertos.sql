-- Presets reutilizables de grupos de puertos por tipo de equipo.
CREATE TABLE IF NOT EXISTS sugerencias_puertos (
    id_sugerencia INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_tipo_equipo INT NOT NULL,
    alcance ENUM('LAN','WAN') NOT NULL DEFAULT 'LAN',
    medio ENUM('UTP','FIBRA') NOT NULL DEFAULT 'UTP',
    cantidad INT NOT NULL,
    secciones INT NOT NULL DEFAULT 1,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_sugerencia_puertos (id_tipo_equipo, alcance, medio, cantidad),
    KEY idx_sugerencias_puertos_tipo (id_tipo_equipo),
    CONSTRAINT fk_sugerencias_puertos_tipo FOREIGN KEY (id_tipo_equipo)
        REFERENCES tipos_equipo(id_tipo_equipo) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
