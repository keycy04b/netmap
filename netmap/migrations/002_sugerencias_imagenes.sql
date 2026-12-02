-- Imágenes sugeridas adicionales por tipo de equipo.
CREATE TABLE IF NOT EXISTS sugerencias_imagenes_equipo (
    id_imagen INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_tipo_equipo INT NOT NULL,
    nombre_imagen VARCHAR(100) NOT NULL,
    ruta_imagen VARCHAR(255) NOT NULL,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sugerencias_imagenes_tipo (id_tipo_equipo),
    CONSTRAINT fk_sugerencias_imagenes_tipo FOREIGN KEY (id_tipo_equipo)
        REFERENCES tipos_equipo(id_tipo_equipo) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
