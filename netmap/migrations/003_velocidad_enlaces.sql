-- NetMap: registra la velocidad de cada enlace en Mbps.
-- Ejecutar una sola vez sobre bases existentes que todavía no tengan esta columna.
ALTER TABLE enlaces
    ADD COLUMN velocidad_mbps SMALLINT UNSIGNED NULL AFTER id_puerto_destino;
