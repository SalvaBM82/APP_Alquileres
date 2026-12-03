-- Existing dates are kept; NULL end and UTC fields mean an all-day single-day event.
ALTER TABLE recordatorios ADD COLUMN fecha_fin DATE NULL, ADD COLUMN inicio_utc DATETIME NULL, ADD COLUMN fin_utc DATETIME NULL, ADD COLUMN ubicacion_evento VARCHAR(500) NULL;
