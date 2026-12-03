-- Reconocimiento explícito de pagos históricos, independiente de ingresos y caja.
CREATE TABLE IF NOT EXISTS cargos_pagos_historicos (
 cargo_id INT UNSIGNED NOT NULL PRIMARY KEY,
 importe DECIMAL(10,2) NOT NULL,
 usuario_id INT UNSIGNED NULL,
 motivo VARCHAR(255) NOT NULL,
 confirmado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_pago_historico_cargo FOREIGN KEY(cargo_id) REFERENCES cargos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
