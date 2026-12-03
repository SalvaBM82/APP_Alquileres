-- APP Alquileres: conciliación explícita. No modifica registros históricos.
CREATE TABLE IF NOT EXISTS cargos_clasificacion (
 cargo_id INT UNSIGNED PRIMARY KEY,
 naturaleza ENUM('COBRAR','GASTO') NOT NULL,
 usuario_id INT UNSIGNED NOT NULL,
 actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_cc_cargo FOREIGN KEY (cargo_id) REFERENCES cargos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ingresos_aplicaciones (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 ingreso_id INT UNSIGNED NOT NULL,
 cargo_id INT UNSIGNED NOT NULL,
 importe DECIMAL(10,2) NOT NULL,
 usuario_id INT UNSIGNED NOT NULL,
 creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_aplicacion (ingreso_id,cargo_id),
 INDEX idx_aplicacion_cargo (cargo_id),
 CONSTRAINT fk_ap_ingreso FOREIGN KEY (ingreso_id) REFERENCES ingresos(id) ON DELETE RESTRICT,
 CONSTRAINT fk_ap_cargo FOREIGN KEY (cargo_id) REFERENCES cargos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Clasificación automática opcional para nuevos cargos de una plantilla.
CREATE TABLE IF NOT EXISTS recurrentes_clasificacion (
 recurrente_id INT UNSIGNED PRIMARY KEY,
 naturaleza ENUM('COBRAR','GASTO') NOT NULL,
 usuario_id INT UNSIGNED NOT NULL,
 CONSTRAINT fk_rc_plantilla FOREIGN KEY (recurrente_id) REFERENCES cargos_recurrentes(id) ON DELETE CASCADE
) ENGINE=InnoDB;
