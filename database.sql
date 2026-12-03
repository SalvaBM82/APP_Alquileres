CREATE DATABASE IF NOT EXISTS app_alquileres CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE app_alquileres;

-- Esquema inicial completo. No elimina tablas ni datos existentes.
CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('ADMIN','GESTOR','LECTURA') NOT NULL DEFAULT 'GESTOR',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inquilinos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(160) NOT NULL,
  dni_nie VARCHAR(30) NULL,
  telefono VARCHAR(40) NULL,
  email VARCHAR(190) NULL,
  unidad VARCHAR(120) NULL,
  fecha_entrada DATE NULL,
  fecha_salida DATE NULL,
  alquiler_mensual DECIMAL(10,2) NOT NULL DEFAULT 0,
  estado ENUM('ACTIVO','INACTIVO') NOT NULL DEFAULT 'ACTIVO',
  notas TEXT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_inquilinos_estado (estado), INDEX idx_inquilinos_nombre (nombre)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cargos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fecha DATE NOT NULL,
  tipo VARCHAR(80) NOT NULL DEFAULT 'Alquiler',
  concepto VARCHAR(255) NOT NULL,
  inquilino_id INT UNSIGNED NOT NULL,
  importe DECIMAL(10,2) NOT NULL,
  mes CHAR(7) NULL,
  pagado_por ENUM('Propietario','Inquilino','Otro') NOT NULL DEFAULT 'Propietario',
  estado_pago ENUM('PENDIENTE','PAGADO') NOT NULL DEFAULT 'PENDIENTE',
  fecha_pago DATE NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cargos_inquilino FOREIGN KEY (inquilino_id) REFERENCES inquilinos(id) ON DELETE RESTRICT,
  INDEX idx_cargos_fecha (fecha), INDEX idx_cargos_mes (mes), INDEX idx_cargos_tipo (tipo)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ingresos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fecha DATE NOT NULL,
  importe DECIMAL(10,2) NOT NULL,
  concepto VARCHAR(255) NOT NULL,
  inquilino_id INT UNSIGNED NOT NULL,
  metodo ENUM('Transferencia','Bizum','Efectivo','Otro') NOT NULL DEFAULT 'Transferencia',
  origen ENUM('NORMAL','COMPENSACION_DEUDA','RETENCION_DANOS') NOT NULL DEFAULT 'NORMAL',
  periodo_alquiler CHAR(7) NULL COMMENT 'Mes de alquiler al que se atribuye el ingreso, formato AAAA-MM',
  fianza_id INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ingresos_inquilino FOREIGN KEY (inquilino_id) REFERENCES inquilinos(id) ON DELETE RESTRICT,
  INDEX idx_ingresos_fecha (fecha)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fianzas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  inquilino_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  pagada DECIMAL(10,2) NOT NULL DEFAULT 0,
  a_devolver DECIMAL(10,2) NOT NULL DEFAULT 0,
  resto DECIMAL(10,2) NOT NULL DEFAULT 0,
  estado ENUM('RETENIDA','DEVUELTA','PARCIAL','LIQUIDADA') NOT NULL DEFAULT 'RETENIDA',
  motivo_retencion ENUM('Deuda','Daños','Limpieza','Mixto','Ninguno') NOT NULL DEFAULT 'Ninguno',
  importe_danos DECIMAL(10,2) NOT NULL DEFAULT 0,
  detalle_retencion TEXT NULL,
  liquidada TINYINT(1) NOT NULL DEFAULT 0,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_fianzas_inquilino FOREIGN KEY (inquilino_id) REFERENCES inquilinos(id) ON DELETE RESTRICT,
  INDEX idx_fianzas_estado (estado)
) ENGINE=InnoDB;

-- Multiubicación: una ubicación puede ser una vivienda independiente o agrupar varias unidades.
CREATE TABLE IF NOT EXISTS ubicaciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(160) NOT NULL,
  tipo ENUM('VIVIENDA_INDEPENDIENTE','LOCAL_INDEPENDIENTE','HABITACION_INDEPENDIENTE','GARAJE_INDEPENDIENTE','TRASTERO_INDEPENDIENTE','OFICINA_INDEPENDIENTE','OTRO_INDEPENDIENTE','MULTIUNIDAD') NOT NULL DEFAULT 'VIVIENDA_INDEPENDIENTE',
  direccion VARCHAR(255) NULL,
  descripcion TEXT NULL,
  estado ENUM('ACTIVA','INACTIVA') NOT NULL DEFAULT 'ACTIVA',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_ubicaciones_estado (estado),
  INDEX idx_ubicaciones_nombre (nombre)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS unidades (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ubicacion_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  tipo ENUM('VIVIENDA','HABITACION','LOCAL','OTRA') NOT NULL DEFAULT 'VIVIENDA',
  descripcion TEXT NULL,
  estado ENUM('ACTIVA','INACTIVA') NOT NULL DEFAULT 'ACTIVA',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_unidades_ubicacion FOREIGN KEY (ubicacion_id) REFERENCES ubicaciones(id) ON DELETE RESTRICT,
  UNIQUE KEY uq_unidad_nombre (ubicacion_id,nombre),
  INDEX idx_unidades_ubicacion (ubicacion_id),
  INDEX idx_unidades_estado (estado)
) ENGINE=InnoDB;

-- Amplía el tipo de ubicación en instalaciones existentes sin borrar datos.
ALTER TABLE ubicaciones MODIFY COLUMN tipo ENUM('INDEPENDIENTE','MULTIUNIDAD','VIVIENDA_INDEPENDIENTE','LOCAL_INDEPENDIENTE','HABITACION_INDEPENDIENTE','GARAJE_INDEPENDIENTE','TRASTERO_INDEPENDIENTE','OFICINA_INDEPENDIENTE','OTRO_INDEPENDIENTE') NOT NULL DEFAULT 'VIVIENDA_INDEPENDIENTE';
UPDATE ubicaciones SET tipo='VIVIENDA_INDEPENDIENTE' WHERE tipo='INDEPENDIENTE';

-- Añade la relación a la unidad sin borrar ni reemplazar la columna unidad anterior.
-- IF NOT EXISTS permite volver a importar este archivo en MariaDB sin duplicar la columna.
ALTER TABLE inquilinos ADD COLUMN IF NOT EXISTS unidad_id INT UNSIGNED NULL;

-- Migración conservadora: los inquilinos existentes se asignan a una ubicación y
-- se crea una unidad por cada valor histórico del campo "unidad".
INSERT INTO ubicaciones (nombre,tipo,direccion,descripcion,estado)
SELECT 'Ubicación inicial','MULTIUNIDAD',NULL,'Ubicación creada automáticamente para conservar los registros anteriores','ACTIVA'
WHERE EXISTS (SELECT 1 FROM inquilinos WHERE unidad_id IS NULL)
  AND NOT EXISTS (SELECT 1 FROM ubicaciones WHERE nombre='Ubicación inicial');

SET @ubicacion_legacy := (SELECT id FROM ubicaciones WHERE nombre='Ubicación inicial' ORDER BY id LIMIT 1);

INSERT IGNORE INTO unidades (ubicacion_id,nombre,tipo,estado)
SELECT @ubicacion_legacy,
       COALESCE(NULLIF(TRIM(i.unidad),''),'Unidad sin especificar'),
       'OTRA','ACTIVA'
FROM inquilinos i
WHERE i.unidad_id IS NULL AND @ubicacion_legacy IS NOT NULL
GROUP BY COALESCE(NULLIF(TRIM(i.unidad),''),'Unidad sin especificar');

UPDATE inquilinos i
JOIN unidades u ON u.ubicacion_id=@ubicacion_legacy
 AND u.nombre=COALESCE(NULLIF(TRIM(i.unidad),''),'Unidad sin especificar')
SET i.unidad_id=u.id
WHERE i.unidad_id IS NULL AND @ubicacion_legacy IS NOT NULL;

-- Preferencias configurables de la aplicación
CREATE TABLE IF NOT EXISTS configuracion_app (
  clave VARCHAR(80) PRIMARY KEY,
  valor TEXT NOT NULL,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT IGNORE INTO configuracion_app(clave,valor) VALUES
 ('nombre_app','APP Alquileres'),
 ('titulo_web','APP Alquileres · Gestión de propiedades'),
 ('subtitulo_app','Gestión de propiedades'),
 ('color_principal','#2859a6'),
 ('logo_url','assets/logo.svg');


-- Estado de pago de cargos existentes y nuevos (los antiguos se inicializan como pendientes).
SET @col_estado_pago := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cargos' AND COLUMN_NAME='estado_pago');
SET @sql_estado_pago := IF(@col_estado_pago=0,'ALTER TABLE cargos ADD COLUMN estado_pago ENUM(''PENDIENTE'',''PAGADO'') NOT NULL DEFAULT ''PENDIENTE''','SELECT 1');
PREPARE stmt_estado_pago FROM @sql_estado_pago; EXECUTE stmt_estado_pago; DEALLOCATE PREPARE stmt_estado_pago;
SET @col_fecha_pago := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cargos' AND COLUMN_NAME='fecha_pago');
SET @sql_fecha_pago := IF(@col_fecha_pago=0,'ALTER TABLE cargos ADD COLUMN fecha_pago DATE NULL','SELECT 1');
PREPARE stmt_fecha_pago FROM @sql_fecha_pago; EXECUTE stmt_fecha_pago; DEALLOCATE PREPARE stmt_fecha_pago;

-- Plantillas para cargos recurrentes, aplicables a una unidad o a un inquilino.
CREATE TABLE IF NOT EXISTS cargos_recurrentes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  unidad_id INT UNSIGNED NULL,
  inquilino_id INT UNSIGNED NULL,
  tipo VARCHAR(80) NOT NULL DEFAULT 'Otros',
  concepto VARCHAR(255) NOT NULL,
  importe DECIMAL(10,2) NOT NULL,
  periodicidad ENUM('MENSUAL','TRIMESTRAL','ANUAL') NOT NULL DEFAULT 'MENSUAL',
  fecha_inicio DATE NOT NULL,
  fecha_fin DATE NULL,
  pagado_por ENUM('Propietario','Inquilino','Otro') NOT NULL DEFAULT 'Inquilino',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_recurrentes_unidad FOREIGN KEY (unidad_id) REFERENCES unidades(id) ON DELETE RESTRICT,
  CONSTRAINT fk_recurrentes_inquilino FOREIGN KEY (inquilino_id) REFERENCES inquilinos(id) ON DELETE RESTRICT,
  INDEX idx_recurrentes_unidad (unidad_id,activo),
  INDEX idx_recurrentes_inquilino (inquilino_id,activo),
  INDEX idx_recurrentes_periodo (periodicidad,fecha_inicio,fecha_fin)
) ENGINE=InnoDB;

-- Historial de precios para aplicar subidas desde un mes concreto sin perder importes anteriores.
CREATE TABLE IF NOT EXISTS cargos_recurrentes_precios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recurrente_id INT UNSIGNED NOT NULL,
  fecha_efecto DATE NOT NULL,
  importe DECIMAL(10,2) NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_recurrente_precio_plantilla FOREIGN KEY (recurrente_id) REFERENCES cargos_recurrentes(id) ON DELETE CASCADE,
  UNIQUE KEY uq_recurrente_precio_fecha (recurrente_id,fecha_efecto),
  INDEX idx_recurrente_precio_fecha (recurrente_id,fecha_efecto)
) ENGINE=InnoDB;

-- Campos de trazabilidad para saber qué plantilla generó cada cargo.
-- Las comprobaciones con information_schema permiten importar database.sql más de una vez.
SET @col_recurrente := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cargos' AND COLUMN_NAME='recurrente_id');
SET @sql_recurrente := IF(@col_recurrente=0,'ALTER TABLE cargos ADD COLUMN recurrente_id INT UNSIGNED NULL','SELECT 1');
PREPARE stmt_recurrente FROM @sql_recurrente; EXECUTE stmt_recurrente; DEALLOCATE PREPARE stmt_recurrente;
SET @col_periodo := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cargos' AND COLUMN_NAME='periodo_recurrente');
SET @sql_periodo := IF(@col_periodo=0,'ALTER TABLE cargos ADD COLUMN periodo_recurrente CHAR(7) NULL','SELECT 1');
PREPARE stmt_periodo FROM @sql_periodo; EXECUTE stmt_periodo; DEALLOCATE PREPARE stmt_periodo;
SET @idx_recurrente := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cargos' AND INDEX_NAME='uq_cargo_recurrente_periodo');
SET @sql_idx_recurrente := IF(@idx_recurrente=0,'CREATE UNIQUE INDEX uq_cargo_recurrente_periodo ON cargos(inquilino_id,recurrente_id,periodo_recurrente)','SELECT 1');
PREPARE stmt_idx_recurrente FROM @sql_idx_recurrente; EXECUTE stmt_idx_recurrente; DEALLOCATE PREPARE stmt_idx_recurrente;


-- Excepciones para que un cargo recurrente borrado no vuelva a generarse automáticamente.
CREATE TABLE IF NOT EXISTS cargos_recurrentes_exclusiones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  inquilino_id INT UNSIGNED NOT NULL,
  recurrente_id INT UNSIGNED NOT NULL DEFAULT 0,
  periodo_recurrente CHAR(7) NOT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_recurrentes_exclusion_inquilino FOREIGN KEY (inquilino_id) REFERENCES inquilinos(id) ON DELETE RESTRICT,
  UNIQUE KEY uq_recurrente_exclusion (inquilino_id,recurrente_id,periodo_recurrente)
) ENGINE=InnoDB;


-- Periodo al que corresponde el ingreso, independiente de la fecha efectiva de cobro.
ALTER TABLE ingresos ADD COLUMN IF NOT EXISTS periodo_alquiler CHAR(7) NULL COMMENT 'Mes de alquiler al que se atribuye el ingreso, formato AAAA-MM';


-- Categorías configurables para cargos. Se conserva el texto en los movimientos para
-- mantener compatibilidad con el historial y las estadísticas existentes.
CREATE TABLE IF NOT EXISTS categorias_cargos (
  nombre VARCHAR(80) NOT NULL PRIMARY KEY,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  orden INT NOT NULL DEFAULT 0,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT IGNORE INTO categorias_cargos(nombre,activo,orden) VALUES
 ('Alquiler',1,10),('Basura',1,20),('Luz',1,30),('Agua',1,40),('Internet',1,50),
 ('Electricidad',1,60),('Reparacion',1,70),('Otros',1,80);
-- Conversión idempotente desde el ENUM antiguo a texto configurable.
ALTER TABLE cargos MODIFY COLUMN tipo VARCHAR(80) NOT NULL DEFAULT 'Alquiler';
ALTER TABLE cargos_recurrentes MODIFY COLUMN tipo VARCHAR(80) NOT NULL DEFAULT 'Otros';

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

-- Gestión ampliada. Importar después de las migraciones de contratos.
CREATE TABLE IF NOT EXISTS propietarios (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(160) NOT NULL, identificacion VARCHAR(40) NULL, direccion VARCHAR(255) NULL,
 email VARCHAR(190) NULL, telefono VARCHAR(40) NULL, iban VARCHAR(42) NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1, creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS propietarios_ubicaciones (
 ubicacion_id INT UNSIGNED PRIMARY KEY, propietario_id INT UNSIGNED NOT NULL,
 FOREIGN KEY (ubicacion_id) REFERENCES ubicaciones(id) ON DELETE RESTRICT,
 FOREIGN KEY (propietario_id) REFERENCES propietarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS propietarios_contratos (
 contrato_id INT UNSIGNED PRIMARY KEY, propietario_id INT UNSIGNED NOT NULL,
 FOREIGN KEY (contrato_id) REFERENCES contratos(id) ON DELETE RESTRICT,
 FOREIGN KEY (propietario_id) REFERENCES propietarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS incidencias (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, unidad_id INT UNSIGNED NOT NULL,
 contrato_id INT UNSIGNED NULL, titulo VARCHAR(160) NOT NULL, descripcion TEXT NULL,
 estado ENUM('PENDIENTE','EN_CURSO','RESUELTA') NOT NULL DEFAULT 'PENDIENTE',
 prioridad ENUM('NORMAL','URGENTE') NOT NULL DEFAULT 'NORMAL',
 fecha DATE NOT NULL, fecha_objetivo DATE NULL, responsable VARCHAR(160) NULL,
 presupuesto DECIMAL(10,2) NULL, coste DECIMAL(10,2) NULL,
 cargo_id INT UNSIGNED NULL UNIQUE, usuario_id INT UNSIGNED NOT NULL,
 creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(unidad_id) REFERENCES unidades(id) ON DELETE RESTRICT,
 FOREIGN KEY(contrato_id) REFERENCES contratos(id) ON DELETE RESTRICT,
 FOREIGN KEY(cargo_id) REFERENCES cargos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS documentos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 inquilino_id INT UNSIGNED NULL, contrato_id INT UNSIGNED NULL, unidad_id INT UNSIGNED NULL,
 incidencia_id INT UNSIGNED NULL, titulo VARCHAR(160) NOT NULL,
 categoria ENUM('CONTRATO','JUSTIFICANTE','INVENTARIO','FOTO','FACTURA','OTRO') NOT NULL,
 nombre_archivo VARCHAR(255) NOT NULL, mime VARCHAR(100) NOT NULL, bytes INT UNSIGNED NOT NULL,
 sha256 CHAR(64) NOT NULL, contenido MEDIUMBLOB NOT NULL,
 archivado TINYINT(1) NOT NULL DEFAULT 0, usuario_id INT UNSIGNED NOT NULL,
 creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(inquilino_id) REFERENCES inquilinos(id) ON DELETE RESTRICT,
 FOREIGN KEY(contrato_id) REFERENCES contratos(id) ON DELETE RESTRICT,
 FOREIGN KEY(unidad_id) REFERENCES unidades(id) ON DELETE RESTRICT,
 FOREIGN KEY(incidencia_id) REFERENCES incidencias(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS recibos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tipo ENUM('INGRESO','FIANZA','DEVOLUCION') NOT NULL,
 movimiento_id INT UNSIGNED NOT NULL, contrato_id INT UNSIGNED NOT NULL DEFAULT 0,
 propietario_id INT UNSIGNED NOT NULL, datos LONGTEXT NOT NULL,
 anulado TINYINT(1) NOT NULL DEFAULT 0, motivo_anulacion VARCHAR(255) NULL,
 usuario_id INT UNSIGNED NOT NULL, creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_recibo_mov(tipo,movimiento_id,contrato_id,anulado),
 FOREIGN KEY(propietario_id) REFERENCES propietarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS recordatorios (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, titulo VARCHAR(160) NOT NULL,
 fecha DATE NOT NULL, notas TEXT NULL, realizado TINYINT(1) NOT NULL DEFAULT 0,
 fecha_fin DATE NULL, inicio_utc DATETIME NULL, fin_utc DATETIME NULL, ubicacion_evento VARCHAR(500) NULL,
 usuario_id INT UNSIGNED NOT NULL, creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS auditoria (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NULL,
 entidad VARCHAR(80) NOT NULL, entidad_id VARCHAR(80) NOT NULL,
 accion VARCHAR(40) NOT NULL, antes LONGTEXT NULL, despues LONGTEXT NULL,
 creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_auditoria_fecha(creado_en)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fianzas_devoluciones_anuladas (
 devolucion_id INT UNSIGNED PRIMARY KEY, motivo VARCHAR(255) NOT NULL,
 usuario_id INT UNSIGNED NOT NULL, creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(devolucion_id) REFERENCES fianzas_devoluciones(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Gastos directos sin inquilino y control de importaciones bancarias.
CREATE TABLE IF NOT EXISTS gastos_inmueble (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, unidad_id INT UNSIGNED NOT NULL,
 incidencia_id INT UNSIGNED NULL UNIQUE, fecha DATE NOT NULL, concepto VARCHAR(255) NOT NULL,
 importe DECIMAL(10,2) NOT NULL, pagado TINYINT(1) NOT NULL DEFAULT 0,
 anulado TINYINT(1) NOT NULL DEFAULT 0, motivo_anulacion VARCHAR(255) NULL,
 usuario_id INT UNSIGNED NOT NULL, creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(unidad_id) REFERENCES unidades(id) ON DELETE RESTRICT,
 FOREIGN KEY(incidencia_id) REFERENCES incidencias(id) ON DELETE RESTRICT,
 INDEX idx_gi_fecha(fecha)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS importaciones_bancarias (
 huella CHAR(64) PRIMARY KEY, ingreso_id INT UNSIGNED NOT NULL UNIQUE,
 referencia VARCHAR(190) NULL, usuario_id INT UNSIGNED NOT NULL,
 creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(ingreso_id) REFERENCES ingresos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Perfil personal: añade un teléfono opcional sin modificar las cuentas existentes.
-- Compatible con MySQL y MariaDB. Puede ejecutarse de nuevo.
SET @profile_phone_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='telefono');
SET @profile_phone_sql = IF(@profile_phone_exists=0,'ALTER TABLE usuarios ADD COLUMN telefono VARCHAR(40) NULL AFTER email','SELECT 1');
PREPARE profile_phone_stmt FROM @profile_phone_sql;
EXECUTE profile_phone_stmt;
DEALLOCATE PREPARE profile_phone_stmt;

-- Fotografías privadas opcionales. Ejecutar después de las migraciones de gestión.
CREATE TABLE IF NOT EXISTS fotos_inquilinos (
  persona_id INT UNSIGNED NOT NULL PRIMARY KEY,
  imagen MEDIUMBLOB NOT NULL,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_foto_inquilinos FOREIGN KEY (persona_id) REFERENCES inquilinos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fotos_propietarios (
  persona_id INT UNSIGNED NOT NULL PRIMARY KEY,
  imagen MEDIUMBLOB NOT NULL,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_foto_propietarios FOREIGN KEY (persona_id) REFERENCES propietarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fotos_usuarios (
  persona_id INT UNSIGNED NOT NULL PRIMARY KEY,
  imagen MEDIUMBLOB NOT NULL,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_foto_usuarios FOREIGN KEY (persona_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Reconocimiento explícito de pagos históricos, independiente de ingresos y caja.
CREATE TABLE IF NOT EXISTS cargos_pagos_historicos (
 cargo_id INT UNSIGNED NOT NULL PRIMARY KEY,
 importe DECIMAL(10,2) NOT NULL,
 usuario_id INT UNSIGNED NULL,
 motivo VARCHAR(255) NOT NULL,
 confirmado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_pago_historico_cargo FOREIGN KEY(cargo_id) REFERENCES cargos(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Preferencia de apariencia personal, independiente del dispositivo.
CREATE TABLE IF NOT EXISTS usuarios_preferencias (
 usuario_id INT UNSIGNED NOT NULL PRIMARY KEY,
 tema ENUM('light','dark','auto') NOT NULL DEFAULT 'light',
 CONSTRAINT fk_preferencias_usuario FOREIGN KEY(usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;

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

CREATE TABLE IF NOT EXISTS google_calendar_connections (
 usuario_id INT UNSIGNED PRIMARY KEY,
 calendar_id VARCHAR(255) NOT NULL,
 refresh_secret TEXT NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 last_sync DATETIME NULL,
 last_error VARCHAR(255) NULL,
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS google_calendar_links (
 usuario_id INT UNSIGNED NOT NULL,
 reminder_id INT UNSIGNED NOT NULL,
 event_id VARCHAR(255) NOT NULL,
 local_hash CHAR(64) NOT NULL,
 remote_hash CHAR(64) NOT NULL,
 PRIMARY KEY(usuario_id,reminder_id),
 UNIQUE KEY google_event(usuario_id,event_id),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB;
