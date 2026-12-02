-- NetMap: observaciones adicionales para pisos.
-- Ejecutar una sola vez en bases existentes que todavía no tengan esta columna.
ALTER TABLE pisos
    ADD COLUMN observaciones TEXT NULL AFTER numero_piso;
