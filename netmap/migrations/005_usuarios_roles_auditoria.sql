-- NetMap: usuarios, roles, permisos y atribución de auditoría.
-- Ejecutar una sola vez sobre una base existente que todavía no tenga estas estructuras.

CREATE TABLE IF NOT EXISTS roles (
    id_rol INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre_rol VARCHAR(60) NOT NULL UNIQUE,
    descripcion VARCHAR(255) NULL,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS permisos (
    id_permiso INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(100) NOT NULL UNIQUE,
    descripcion VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS roles_permisos (
    id_rol INT NOT NULL,
    id_permiso INT NOT NULL,
    PRIMARY KEY (id_rol, id_permiso),
    KEY idx_roles_permisos_permiso (id_permiso),
    CONSTRAINT fk_roles_permisos_rol FOREIGN KEY (id_rol) REFERENCES roles(id_rol) ON DELETE CASCADE,
    CONSTRAINT fk_roles_permisos_permiso FOREIGN KEY (id_permiso) REFERENCES permisos(id_permiso) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS usuarios (
    id_usuario INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_rol INT NOT NULL,
    nombre_usuario VARCHAR(80) NOT NULL UNIQUE,
    nombre_completo VARCHAR(150) NOT NULL,
    correo VARCHAR(160) NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_usuarios_rol (id_rol),
    CONSTRAINT fk_usuarios_rol FOREIGN KEY (id_rol) REFERENCES roles(id_rol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO roles (id_rol,nombre_rol,descripcion) VALUES
(1,'administrador','Acceso completo a la administración de NetMap'),
(2,'operador','Registro y mantenimiento de equipos, puertos y enlaces'),
(3,'consulta','Acceso de solo lectura al inventario y la topología');

INSERT IGNORE INTO permisos (id_permiso,clave,descripcion) VALUES
(1,'equipos.ver','Consultar equipos e inventario'),
(2,'equipos.crear','Registrar equipos'),
(3,'equipos.editar','Modificar equipos y grupos de puertos'),
(4,'equipos.eliminar','Eliminar equipos'),
(5,'puertos.estado','Cambiar estados de puertos'),
(6,'enlaces.gestionar','Crear y eliminar enlaces'),
(7,'ubicaciones.gestionar','Administrar sedes y pisos'),
(8,'usuarios.gestionar','Administrar usuarios, roles y permisos'),
(9,'auditoria.ver','Consultar el historial de auditoría'),
(10,'topologia.ver','Consultar y organizar la topología');

INSERT IGNORE INTO roles_permisos (id_rol,id_permiso)
SELECT 1,id_permiso FROM permisos;
INSERT IGNORE INTO roles_permisos (id_rol,id_permiso)
SELECT 2,id_permiso FROM permisos WHERE clave IN ('equipos.ver','equipos.crear','equipos.editar','puertos.estado','enlaces.gestionar','topologia.ver');
INSERT IGNORE INTO roles_permisos (id_rol,id_permiso)
SELECT 3,id_permiso FROM permisos WHERE clave IN ('equipos.ver','topologia.ver');

ALTER TABLE registro_auditoria
    ADD COLUMN id_usuario INT NULL AFTER id_log,
    ADD COLUMN usuario_nombre VARCHAR(120) NULL AFTER id_usuario,
    MODIFY COLUMN entidad_afectada ENUM('EQUIPO','PUERTO','ENLACE','SEDE','PISO','USUARIO','ROL') NOT NULL,
    ADD KEY idx_registro_auditoria_usuario (id_usuario),
    ADD CONSTRAINT fk_registro_auditoria_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios(id_usuario) ON DELETE SET NULL;
