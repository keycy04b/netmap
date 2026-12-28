-- Actualiza solo las rutas predeterminadas antiguas que apuntaban a PNG inexistentes.
-- No sobrescribe rutas personalizadas que ya se hayan configurado.
UPDATE tipos_equipo
SET ruta_icono = CASE ruta_icono
    WHEN 'assets/icons/switch.png' THEN 'assets/icons/switch.svg'
    WHEN 'assets/icons/pc.png' THEN 'assets/icons/computer.svg'
    WHEN 'assets/icons/router.png' THEN 'assets/icons/router.svg'
    WHEN 'assets/icons/server.png' THEN 'assets/icons/server.svg'
    WHEN 'assets/icons/transport.png' THEN 'assets/icons/network.svg'
    WHEN 'assets/icons/phone.png' THEN 'assets/icons/phone.svg'
    ELSE ruta_icono
END
WHERE ruta_icono IN (
    'assets/icons/switch.png',
    'assets/icons/pc.png',
    'assets/icons/router.png',
    'assets/icons/server.png',
    'assets/icons/transport.png',
    'assets/icons/phone.png'
);
