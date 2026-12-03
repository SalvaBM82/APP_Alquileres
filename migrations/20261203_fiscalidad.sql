-- Estimaciones anuales independientes de los movimientos económicos.
CREATE TABLE IF NOT EXISTS fiscal_propietarios (
 propietario_id INT UNSIGNED NOT NULL,
 ejercicio SMALLINT UNSIGNED NOT NULL,
 tipo_marginal DECIMAL(5,2) NOT NULL,
 PRIMARY KEY(propietario_id,ejercicio),
 FOREIGN KEY(propietario_id) REFERENCES propietarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fiscal_alquileres (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 propietario_id INT UNSIGNED NOT NULL,
 ubicacion_id INT UNSIGNED NOT NULL,
 contrato_id INT UNSIGNED NULL,
 ejercicio SMALLINT UNSIGNED NOT NULL,
 alquiler_fiscal DECIMAL(10,2) NOT NULL,
 servicios_fiscales DECIMAL(10,2) NOT NULL,
 otros_fiscales DECIMAL(10,2) NOT NULL,
 gastos_propios DECIMAL(10,2) NOT NULL,
 gastos_servicios DECIMAL(10,2) NOT NULL,
 amortizacion DECIMAL(10,2) NOT NULL,
 reduccion DECIMAL(5,2) NOT NULL,
 tipo_marginal DECIMAL(5,2) NOT NULL,
 resultado_economico DECIMAL(12,2) NOT NULL,
 impuesto_definitivo DECIMAL(10,2) NULL,
 notas VARCHAR(1000) NULL,
 actualizado_por INT UNSIGNED NOT NULL,
 actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(propietario_id) REFERENCES propietarios(id) ON DELETE RESTRICT,
 FOREIGN KEY(ubicacion_id) REFERENCES ubicaciones(id) ON DELETE RESTRICT,
 FOREIGN KEY(contrato_id) REFERENCES contratos(id) ON DELETE RESTRICT,
 INDEX idx_fiscal_ambito(propietario_id,ejercicio,ubicacion_id,contrato_id)
) ENGINE=InnoDB;
