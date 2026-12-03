-- Registro de contratos y ocupaciones. No altera ni asigna cargos anteriores.
CREATE TABLE IF NOT EXISTS contratos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 inquilino_id INT UNSIGNED NOT NULL,
 unidad_id INT UNSIGNED NOT NULL,
 referencia VARCHAR(100) NULL,
 fecha_inicio DATE NOT NULL,
 fecha_fin_prevista DATE NULL,
 fecha_salida DATE NULL,
 renta_mensual DECIMAL(10,2) NOT NULL,
 dia_vencimiento TINYINT UNSIGNED NOT NULL DEFAULT 1,
 fianza_acordada DECIMAL(10,2) NOT NULL DEFAULT 0,
 notas TEXT NULL,
 creado_por INT UNSIGNED NOT NULL,
 actualizado_por INT UNSIGNED NOT NULL,
 creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_contrato_inquilino FOREIGN KEY (inquilino_id) REFERENCES inquilinos(id) ON DELETE RESTRICT,
 CONSTRAINT fk_contrato_unidad FOREIGN KEY (unidad_id) REFERENCES unidades(id) ON DELETE RESTRICT,
 INDEX idx_contrato_inquilino (inquilino_id,fecha_inicio,fecha_salida),
 INDEX idx_contrato_unidad (unidad_id,fecha_inicio,fecha_salida)
) ENGINE=InnoDB;
