-- Normaliza enlaces existentes según el medio del puerto de origen.
-- Puede ejecutarse más de una vez.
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
