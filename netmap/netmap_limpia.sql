-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 04-11-2026 a las 18:03:18
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `netmap`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `enlaces`
--

CREATE TABLE `enlaces` (
  `id_enlace` int(11) NOT NULL,
  `id_puerto_origen` int(11) NOT NULL,
  `id_puerto_destino` int(11) NOT NULL,
  `estilo_linea` enum('DISCONTINUA','CONTINUA','PERSONALIZADO') NOT NULL DEFAULT 'DISCONTINUA',
  `color_linea` varchar(20) NOT NULL DEFAULT '#FF0000',
  `caracteristicas` text DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `enlaces`
--


-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `equipos`
--

CREATE TABLE `equipos` (
  `id_equipo` int(11) NOT NULL,
  `id_piso` int(11) NOT NULL,
  `id_tipo_equipo` int(11) NOT NULL,
  `icono` text DEFAULT NULL,
  `nombre_equipo` varchar(255) DEFAULT NULL,
  `marca` varchar(100) DEFAULT NULL,
  `modelo` varchar(100) DEFAULT NULL,
  `serial` varchar(100) DEFAULT NULL,
  `direccion_ip` varchar(45) DEFAULT NULL,
  `tipo_red` enum('LAN','WAN') NOT NULL DEFAULT 'LAN',
  `numero_puertos` int(11) NOT NULL DEFAULT 0,
  `posicion_x` decimal(10,2) DEFAULT 0.00,
  `posicion_y` decimal(10,2) DEFAULT 0.00,
  `observaciones` text DEFAULT NULL,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `equipos`
--


--
-- Disparadores `equipos`
--
DELIMITER $$
CREATE TRIGGER `trg_equipos_nombre_autogenerado` BEFORE INSERT ON `equipos` FOR EACH ROW BEGIN
    DECLARE v_tipo VARCHAR(100);
    DECLARE v_sede VARCHAR(100);
    DECLARE v_piso VARCHAR(50);
    DECLARE v_correlativo INT;

    IF NEW.nombre_equipo IS NULL OR TRIM(NEW.nombre_equipo) = '' THEN
        SELECT nombre_tipo INTO v_tipo 
        FROM tipos_equipo 
        WHERE id_tipo_equipo = NEW.id_tipo_equipo;

        SELECT s.nombre_sede, p.numero_piso INTO v_sede, v_piso
        FROM pisos p
        INNER JOIN sedes s ON p.id_sede = s.id_sede
        WHERE p.id_piso = NEW.id_piso;

        SELECT COUNT(*) + 1 INTO v_correlativo
        FROM equipos
        WHERE id_piso = NEW.id_piso AND id_tipo_equipo = NEW.id_tipo_equipo;

        SET NEW.nombre_equipo = CONCAT(v_tipo, ' ', v_correlativo, ' ', v_sede, ' ', v_piso);
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `metricas_tiempo_real`
--

CREATE TABLE `metricas_tiempo_real` (
  `id_metrica` int(11) NOT NULL,
  `id_equipo` int(11) NOT NULL,
  `id_puerto` int(11) DEFAULT NULL,
  `estado_conexion` enum('ONLINE','OFFLINE','DEGRADADO') NOT NULL DEFAULT 'ONLINE',
  `latencia_ms` float DEFAULT NULL,
  `ancho_banda_uso` float DEFAULT NULL,
  `ultima_actualizacion` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pisos`
--

CREATE TABLE `pisos` (
  `id_piso` int(11) NOT NULL,
  `id_sede` int(11) NOT NULL,
  `numero_piso` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `pisos`
--

INSERT INTO `pisos` (`id_piso`, `id_sede`, `numero_piso`) VALUES
(1, 1, '1'),
(2, 1, 'Piso 2'),
(3, 1, 'Piso 3'),
(4, 2, 'Piso 1'),
(5, 2, 'Piso 2'),
(6, 3, 'Piso 1'),
(7, 4, 'Piso 1'),
(8, 4, 'Piso 7');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `puertos`
--

CREATE TABLE `puertos` (
  `id_puerto` int(11) NOT NULL,
  `id_equipo` int(11) NOT NULL,
  `numero_puerto` int(11) NOT NULL,
  `etiqueta_puerto` varchar(50) NOT NULL DEFAULT '',
  `tipo_puerto` enum('RED','FIBRA') NOT NULL,
  `alcance` enum('LAN','WAN') NOT NULL DEFAULT 'LAN',
  `medio` enum('UTP','FIBRA') NOT NULL DEFAULT 'UTP',
  `grupo_puerto` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `secciones_fisicas` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `estado` enum('DISPONIBLE','NO_DISPONIBLE','RESERVADO','DANADO') NOT NULL DEFAULT 'DISPONIBLE',
  `observaciones` text DEFAULT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `puertos`
--


-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `registro_auditoria`
--

CREATE TABLE `registro_auditoria` (
  `id_log` int(11) NOT NULL,
  `tipo_accion` enum('INSERCION','MODIFICACION','ELIMINACION') NOT NULL,
  `entidad_afectada` enum('EQUIPO','PUERTO','ENLACE','SEDE','PISO') NOT NULL,
  `id_registro_afectado` int(11) NOT NULL,
  `descripcion_cambio` text NOT NULL,
  `fecha_hora` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `sedes`
--

CREATE TABLE `sedes` (
  `id_sede` int(11) NOT NULL,
  `nombre_sede` varchar(100) NOT NULL,
  `descripcion` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `sedes`
--

INSERT INTO `sedes` (`id_sede`, `nombre_sede`, `descripcion`) VALUES
(1, 'Sede Central', 'Edificio principal de administración'),
(2, 'Sede 2', 'Edificio de operaciones'),
(3, 'Sede 3', 'Sucursal norte'),
(4, 'Sede 4', 'Anexo de tecnología e ingeniería');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `tipos_equipo`
--

CREATE TABLE `tipos_equipo` (
  `id_tipo_equipo` int(11) NOT NULL,
  `nombre_tipo` varchar(100) NOT NULL,
  `ruta_icono` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `tipos_equipo`
--

INSERT INTO `tipos_equipo` (`id_tipo_equipo`, `nombre_tipo`, `ruta_icono`) VALUES
(1, 'Swiche', 'assets/icons/switch.png'),
(2, 'Computadora', 'assets/icons/pc.png'),
(3, 'Router', 'assets/icons/router.png'),
(4, 'Servidor', 'assets/icons/server.png'),
(5, 'Equipo de Transporte', 'assets/icons/transport.png'),
(6, 'Teléfono IP', 'assets/icons/phone.png');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `enlaces`
--
ALTER TABLE `enlaces`
  ADD PRIMARY KEY (`id_enlace`),
  ADD KEY `fk_enlaces_puerto_origen` (`id_puerto_origen`),
  ADD KEY `fk_enlaces_puerto_destino` (`id_puerto_destino`);

--
-- Indices de la tabla `equipos`
--
ALTER TABLE `equipos`
  ADD PRIMARY KEY (`id_equipo`),
  ADD UNIQUE KEY `direccion_ip` (`direccion_ip`),
  ADD KEY `fk_equipos_pisos` (`id_piso`),
  ADD KEY `fk_equipos_tipos` (`id_tipo_equipo`);

--
-- Indices de la tabla `metricas_tiempo_real`
--
ALTER TABLE `metricas_tiempo_real`
  ADD PRIMARY KEY (`id_metrica`),
  ADD KEY `fk_metricas_equipos` (`id_equipo`),
  ADD KEY `fk_metricas_puertos` (`id_puerto`);

--
-- Indices de la tabla `pisos`
--
ALTER TABLE `pisos`
  ADD PRIMARY KEY (`id_piso`),
  ADD KEY `fk_pisos_sedes` (`id_sede`);

--
-- Indices de la tabla `puertos`
--
ALTER TABLE `puertos`
  ADD PRIMARY KEY (`id_puerto`),
  ADD KEY `fk_puertos_equipos` (`id_equipo`);

--
-- Indices de la tabla `registro_auditoria`
--
ALTER TABLE `registro_auditoria`
  ADD PRIMARY KEY (`id_log`);

--
-- Indices de la tabla `sedes`
--
ALTER TABLE `sedes`
  ADD PRIMARY KEY (`id_sede`);

--
-- Indices de la tabla `tipos_equipo`
--
ALTER TABLE `tipos_equipo`
  ADD PRIMARY KEY (`id_tipo_equipo`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `enlaces`
--
ALTER TABLE `enlaces`
  MODIFY `id_enlace` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT de la tabla `equipos`
--
ALTER TABLE `equipos`
  MODIFY `id_equipo` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT de la tabla `metricas_tiempo_real`
--
ALTER TABLE `metricas_tiempo_real`
  MODIFY `id_metrica` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `pisos`
--
ALTER TABLE `pisos`
  MODIFY `id_piso` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT de la tabla `puertos`
--
ALTER TABLE `puertos`
  MODIFY `id_puerto` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- AUTO_INCREMENT de la tabla `registro_auditoria`
--
ALTER TABLE `registro_auditoria`
  MODIFY `id_log` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `sedes`
--
ALTER TABLE `sedes`
  MODIFY `id_sede` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `tipos_equipo`
--
ALTER TABLE `tipos_equipo`
  MODIFY `id_tipo_equipo` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `enlaces`
--
ALTER TABLE `enlaces`
  ADD CONSTRAINT `fk_enlaces_puerto_destino` FOREIGN KEY (`id_puerto_destino`) REFERENCES `puertos` (`id_puerto`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_enlaces_puerto_origen` FOREIGN KEY (`id_puerto_origen`) REFERENCES `puertos` (`id_puerto`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `equipos`
--
ALTER TABLE `equipos`
  ADD CONSTRAINT `fk_equipos_pisos` FOREIGN KEY (`id_piso`) REFERENCES `pisos` (`id_piso`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_equipos_tipos` FOREIGN KEY (`id_tipo_equipo`) REFERENCES `tipos_equipo` (`id_tipo_equipo`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `metricas_tiempo_real`
--
ALTER TABLE `metricas_tiempo_real`
  ADD CONSTRAINT `fk_metricas_equipos` FOREIGN KEY (`id_equipo`) REFERENCES `equipos` (`id_equipo`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_metricas_puertos` FOREIGN KEY (`id_puerto`) REFERENCES `puertos` (`id_puerto`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `pisos`
--
ALTER TABLE `pisos`
  ADD CONSTRAINT `fk_pisos_sedes` FOREIGN KEY (`id_sede`) REFERENCES `sedes` (`id_sede`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `puertos`
--
ALTER TABLE `puertos`
  ADD CONSTRAINT `fk_puertos_equipos` FOREIGN KEY (`id_equipo`) REFERENCES `equipos` (`id_equipo`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
