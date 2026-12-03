-- Integración económica de contratos y devoluciones reales. No modifica filas existentes.
CREATE TABLE IF NOT EXISTS contrato_cargos (
 cargo_id INT UNSIGNED PRIMARY KEY,
 contrato_id INT UNSIGNED NOT NULL,
 usuario_id INT UNSIGNED NOT NULL,
 creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_cc_contrato (contrato_id),
 CONSTRAINT fk_cc_mov_cargo FOREIGN KEY(cargo_id) REFERENCES cargos(id) ON DELETE RESTRICT,
 CONSTRAINT fk_cc_mov_contrato FOREIGN KEY(contrato_id) REFERENCES contratos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS contrato_fianzas (
 fianza_id INT UNSIGNED PRIMARY KEY,
 contrato_id INT UNSIGNED NOT NULL,
 usuario_id INT UNSIGNED NOT NULL,
 creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_cf_contrato (contrato_id),
 CONSTRAINT fk_cf_mov_fianza FOREIGN KEY(fianza_id) REFERENCES fianzas(id) ON DELETE RESTRICT,
 CONSTRAINT fk_cf_mov_contrato FOREIGN KEY(contrato_id) REFERENCES contratos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fianzas_devolucion_control (
 fianza_id INT UNSIGNED PRIMARY KEY,
 usuario_id INT UNSIGNED NOT NULL,
 confirmado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_fdc_fianza FOREIGN KEY(fianza_id) REFERENCES fianzas(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fianzas_devoluciones (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 fianza_id INT UNSIGNED NOT NULL,
 fecha DATE NOT NULL,
 importe DECIMAL(10,2) NOT NULL,
 metodo ENUM('Transferencia','Bizum','Efectivo','Otro') NOT NULL,
 referencia VARCHAR(190) NULL,
 usuario_id INT UNSIGNED NOT NULL,
 creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_fd_fianza (fianza_id),
 CONSTRAINT fk_fd_fianza FOREIGN KEY(fianza_id) REFERENCES fianzas(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Transición voluntaria a facturación contractual a partir de un mes completo.
CREATE TABLE IF NOT EXISTS contratos_facturacion (
 inquilino_id INT UNSIGNED PRIMARY KEY,
 desde_mes CHAR(7) NOT NULL,
 usuario_id INT UNSIGNED NOT NULL,
 creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_cfact_inquilino FOREIGN KEY(inquilino_id) REFERENCES inquilinos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
