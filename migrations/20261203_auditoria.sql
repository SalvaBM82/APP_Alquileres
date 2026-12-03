-- Auditoría de operaciones existentes. Ejecutar DESPUÉS de gestion_ampliada.
-- Requiere privilegio TRIGGER; no registra contraseñas ni contenido de documentos.
DROP TRIGGER IF EXISTS aa_aud_inquilinos_i;
CREATE TRIGGER aa_aud_inquilinos_i AFTER INSERT ON inquilinos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'inquilinos',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'nombre',NEW.`nombre`,'unidad_id',NEW.`unidad_id`,'fecha_entrada',NEW.`fecha_entrada`,'fecha_salida',NEW.`fecha_salida`,'alquiler_mensual',NEW.`alquiler_mensual`,'estado',NEW.`estado`));
DROP TRIGGER IF EXISTS aa_aud_inquilinos_u;
CREATE TRIGGER aa_aud_inquilinos_u AFTER UPDATE ON inquilinos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'inquilinos',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'nombre',OLD.`nombre`,'unidad_id',OLD.`unidad_id`,'fecha_entrada',OLD.`fecha_entrada`,'fecha_salida',OLD.`fecha_salida`,'alquiler_mensual',OLD.`alquiler_mensual`,'estado',OLD.`estado`),JSON_OBJECT('id',NEW.`id`,'nombre',NEW.`nombre`,'unidad_id',NEW.`unidad_id`,'fecha_entrada',NEW.`fecha_entrada`,'fecha_salida',NEW.`fecha_salida`,'alquiler_mensual',NEW.`alquiler_mensual`,'estado',NEW.`estado`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`nombre` <=> NEW.`nombre` AND OLD.`unidad_id` <=> NEW.`unidad_id` AND OLD.`fecha_entrada` <=> NEW.`fecha_entrada` AND OLD.`fecha_salida` <=> NEW.`fecha_salida` AND OLD.`alquiler_mensual` <=> NEW.`alquiler_mensual` AND OLD.`estado` <=> NEW.`estado`);
DROP TRIGGER IF EXISTS aa_aud_inquilinos_d;
CREATE TRIGGER aa_aud_inquilinos_d AFTER DELETE ON inquilinos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'inquilinos',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'nombre',OLD.`nombre`,'unidad_id',OLD.`unidad_id`,'fecha_entrada',OLD.`fecha_entrada`,'fecha_salida',OLD.`fecha_salida`,'alquiler_mensual',OLD.`alquiler_mensual`,'estado',OLD.`estado`),NULL);
DROP TRIGGER IF EXISTS aa_aud_cargos_i;
CREATE TRIGGER aa_aud_cargos_i AFTER INSERT ON cargos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'cargos',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'inquilino_id',NEW.`inquilino_id`,'fecha',NEW.`fecha`,'tipo',NEW.`tipo`,'concepto',NEW.`concepto`,'importe',NEW.`importe`,'mes',NEW.`mes`,'pagado_por',NEW.`pagado_por`,'estado_pago',NEW.`estado_pago`,'fecha_pago',NEW.`fecha_pago`,'recurrente_id',NEW.`recurrente_id`,'periodo_recurrente',NEW.`periodo_recurrente`));
DROP TRIGGER IF EXISTS aa_aud_cargos_u;
CREATE TRIGGER aa_aud_cargos_u AFTER UPDATE ON cargos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'cargos',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'inquilino_id',OLD.`inquilino_id`,'fecha',OLD.`fecha`,'tipo',OLD.`tipo`,'concepto',OLD.`concepto`,'importe',OLD.`importe`,'mes',OLD.`mes`,'pagado_por',OLD.`pagado_por`,'estado_pago',OLD.`estado_pago`,'fecha_pago',OLD.`fecha_pago`,'recurrente_id',OLD.`recurrente_id`,'periodo_recurrente',OLD.`periodo_recurrente`),JSON_OBJECT('id',NEW.`id`,'inquilino_id',NEW.`inquilino_id`,'fecha',NEW.`fecha`,'tipo',NEW.`tipo`,'concepto',NEW.`concepto`,'importe',NEW.`importe`,'mes',NEW.`mes`,'pagado_por',NEW.`pagado_por`,'estado_pago',NEW.`estado_pago`,'fecha_pago',NEW.`fecha_pago`,'recurrente_id',NEW.`recurrente_id`,'periodo_recurrente',NEW.`periodo_recurrente`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`inquilino_id` <=> NEW.`inquilino_id` AND OLD.`fecha` <=> NEW.`fecha` AND OLD.`tipo` <=> NEW.`tipo` AND OLD.`concepto` <=> NEW.`concepto` AND OLD.`importe` <=> NEW.`importe` AND OLD.`mes` <=> NEW.`mes` AND OLD.`pagado_por` <=> NEW.`pagado_por` AND OLD.`estado_pago` <=> NEW.`estado_pago` AND OLD.`fecha_pago` <=> NEW.`fecha_pago` AND OLD.`recurrente_id` <=> NEW.`recurrente_id` AND OLD.`periodo_recurrente` <=> NEW.`periodo_recurrente`);
DROP TRIGGER IF EXISTS aa_aud_cargos_d;
CREATE TRIGGER aa_aud_cargos_d AFTER DELETE ON cargos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'cargos',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'inquilino_id',OLD.`inquilino_id`,'fecha',OLD.`fecha`,'tipo',OLD.`tipo`,'concepto',OLD.`concepto`,'importe',OLD.`importe`,'mes',OLD.`mes`,'pagado_por',OLD.`pagado_por`,'estado_pago',OLD.`estado_pago`,'fecha_pago',OLD.`fecha_pago`,'recurrente_id',OLD.`recurrente_id`,'periodo_recurrente',OLD.`periodo_recurrente`),NULL);
DROP TRIGGER IF EXISTS aa_aud_ingresos_i;
CREATE TRIGGER aa_aud_ingresos_i AFTER INSERT ON ingresos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'ingresos',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'inquilino_id',NEW.`inquilino_id`,'fecha',NEW.`fecha`,'importe',NEW.`importe`,'concepto',NEW.`concepto`,'metodo',NEW.`metodo`,'origen',NEW.`origen`,'periodo_alquiler',NEW.`periodo_alquiler`,'fianza_id',NEW.`fianza_id`));
DROP TRIGGER IF EXISTS aa_aud_ingresos_u;
CREATE TRIGGER aa_aud_ingresos_u AFTER UPDATE ON ingresos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'ingresos',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'inquilino_id',OLD.`inquilino_id`,'fecha',OLD.`fecha`,'importe',OLD.`importe`,'concepto',OLD.`concepto`,'metodo',OLD.`metodo`,'origen',OLD.`origen`,'periodo_alquiler',OLD.`periodo_alquiler`,'fianza_id',OLD.`fianza_id`),JSON_OBJECT('id',NEW.`id`,'inquilino_id',NEW.`inquilino_id`,'fecha',NEW.`fecha`,'importe',NEW.`importe`,'concepto',NEW.`concepto`,'metodo',NEW.`metodo`,'origen',NEW.`origen`,'periodo_alquiler',NEW.`periodo_alquiler`,'fianza_id',NEW.`fianza_id`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`inquilino_id` <=> NEW.`inquilino_id` AND OLD.`fecha` <=> NEW.`fecha` AND OLD.`importe` <=> NEW.`importe` AND OLD.`concepto` <=> NEW.`concepto` AND OLD.`metodo` <=> NEW.`metodo` AND OLD.`origen` <=> NEW.`origen` AND OLD.`periodo_alquiler` <=> NEW.`periodo_alquiler` AND OLD.`fianza_id` <=> NEW.`fianza_id`);
DROP TRIGGER IF EXISTS aa_aud_ingresos_d;
CREATE TRIGGER aa_aud_ingresos_d AFTER DELETE ON ingresos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'ingresos',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'inquilino_id',OLD.`inquilino_id`,'fecha',OLD.`fecha`,'importe',OLD.`importe`,'concepto',OLD.`concepto`,'metodo',OLD.`metodo`,'origen',OLD.`origen`,'periodo_alquiler',OLD.`periodo_alquiler`,'fianza_id',OLD.`fianza_id`),NULL);
DROP TRIGGER IF EXISTS aa_aud_fianzas_i;
CREATE TRIGGER aa_aud_fianzas_i AFTER INSERT ON fianzas FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'fianzas',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'inquilino_id',NEW.`inquilino_id`,'fecha',NEW.`fecha`,'pagada',NEW.`pagada`,'a_devolver',NEW.`a_devolver`,'resto',NEW.`resto`,'estado',NEW.`estado`,'motivo_retencion',NEW.`motivo_retencion`,'importe_danos',NEW.`importe_danos`,'liquidada',NEW.`liquidada`));
DROP TRIGGER IF EXISTS aa_aud_fianzas_u;
CREATE TRIGGER aa_aud_fianzas_u AFTER UPDATE ON fianzas FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'fianzas',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'inquilino_id',OLD.`inquilino_id`,'fecha',OLD.`fecha`,'pagada',OLD.`pagada`,'a_devolver',OLD.`a_devolver`,'resto',OLD.`resto`,'estado',OLD.`estado`,'motivo_retencion',OLD.`motivo_retencion`,'importe_danos',OLD.`importe_danos`,'liquidada',OLD.`liquidada`),JSON_OBJECT('id',NEW.`id`,'inquilino_id',NEW.`inquilino_id`,'fecha',NEW.`fecha`,'pagada',NEW.`pagada`,'a_devolver',NEW.`a_devolver`,'resto',NEW.`resto`,'estado',NEW.`estado`,'motivo_retencion',NEW.`motivo_retencion`,'importe_danos',NEW.`importe_danos`,'liquidada',NEW.`liquidada`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`inquilino_id` <=> NEW.`inquilino_id` AND OLD.`fecha` <=> NEW.`fecha` AND OLD.`pagada` <=> NEW.`pagada` AND OLD.`a_devolver` <=> NEW.`a_devolver` AND OLD.`resto` <=> NEW.`resto` AND OLD.`estado` <=> NEW.`estado` AND OLD.`motivo_retencion` <=> NEW.`motivo_retencion` AND OLD.`importe_danos` <=> NEW.`importe_danos` AND OLD.`liquidada` <=> NEW.`liquidada`);
DROP TRIGGER IF EXISTS aa_aud_fianzas_d;
CREATE TRIGGER aa_aud_fianzas_d AFTER DELETE ON fianzas FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'fianzas',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'inquilino_id',OLD.`inquilino_id`,'fecha',OLD.`fecha`,'pagada',OLD.`pagada`,'a_devolver',OLD.`a_devolver`,'resto',OLD.`resto`,'estado',OLD.`estado`,'motivo_retencion',OLD.`motivo_retencion`,'importe_danos',OLD.`importe_danos`,'liquidada',OLD.`liquidada`),NULL);
DROP TRIGGER IF EXISTS aa_aud_contratos_i;
CREATE TRIGGER aa_aud_contratos_i AFTER INSERT ON contratos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'contratos',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'inquilino_id',NEW.`inquilino_id`,'unidad_id',NEW.`unidad_id`,'referencia',NEW.`referencia`,'fecha_inicio',NEW.`fecha_inicio`,'fecha_fin_prevista',NEW.`fecha_fin_prevista`,'fecha_salida',NEW.`fecha_salida`,'renta_mensual',NEW.`renta_mensual`,'dia_vencimiento',NEW.`dia_vencimiento`,'fianza_acordada',NEW.`fianza_acordada`));
DROP TRIGGER IF EXISTS aa_aud_contratos_u;
CREATE TRIGGER aa_aud_contratos_u AFTER UPDATE ON contratos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'contratos',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'inquilino_id',OLD.`inquilino_id`,'unidad_id',OLD.`unidad_id`,'referencia',OLD.`referencia`,'fecha_inicio',OLD.`fecha_inicio`,'fecha_fin_prevista',OLD.`fecha_fin_prevista`,'fecha_salida',OLD.`fecha_salida`,'renta_mensual',OLD.`renta_mensual`,'dia_vencimiento',OLD.`dia_vencimiento`,'fianza_acordada',OLD.`fianza_acordada`),JSON_OBJECT('id',NEW.`id`,'inquilino_id',NEW.`inquilino_id`,'unidad_id',NEW.`unidad_id`,'referencia',NEW.`referencia`,'fecha_inicio',NEW.`fecha_inicio`,'fecha_fin_prevista',NEW.`fecha_fin_prevista`,'fecha_salida',NEW.`fecha_salida`,'renta_mensual',NEW.`renta_mensual`,'dia_vencimiento',NEW.`dia_vencimiento`,'fianza_acordada',NEW.`fianza_acordada`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`inquilino_id` <=> NEW.`inquilino_id` AND OLD.`unidad_id` <=> NEW.`unidad_id` AND OLD.`referencia` <=> NEW.`referencia` AND OLD.`fecha_inicio` <=> NEW.`fecha_inicio` AND OLD.`fecha_fin_prevista` <=> NEW.`fecha_fin_prevista` AND OLD.`fecha_salida` <=> NEW.`fecha_salida` AND OLD.`renta_mensual` <=> NEW.`renta_mensual` AND OLD.`dia_vencimiento` <=> NEW.`dia_vencimiento` AND OLD.`fianza_acordada` <=> NEW.`fianza_acordada`);
DROP TRIGGER IF EXISTS aa_aud_contratos_d;
CREATE TRIGGER aa_aud_contratos_d AFTER DELETE ON contratos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'contratos',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'inquilino_id',OLD.`inquilino_id`,'unidad_id',OLD.`unidad_id`,'referencia',OLD.`referencia`,'fecha_inicio',OLD.`fecha_inicio`,'fecha_fin_prevista',OLD.`fecha_fin_prevista`,'fecha_salida',OLD.`fecha_salida`,'renta_mensual',OLD.`renta_mensual`,'dia_vencimiento',OLD.`dia_vencimiento`,'fianza_acordada',OLD.`fianza_acordada`),NULL);
DROP TRIGGER IF EXISTS aa_aud_cargos_clasificacion_i;
CREATE TRIGGER aa_aud_cargos_clasificacion_i AFTER INSERT ON cargos_clasificacion FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'cargos_clasificacion',CAST(NEW.`cargo_id` AS CHAR),'INSERT',NULL,JSON_OBJECT('cargo_id',NEW.`cargo_id`,'naturaleza',NEW.`naturaleza`,'usuario_id',NEW.`usuario_id`));
DROP TRIGGER IF EXISTS aa_aud_cargos_clasificacion_u;
CREATE TRIGGER aa_aud_cargos_clasificacion_u AFTER UPDATE ON cargos_clasificacion FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'cargos_clasificacion',CAST(NEW.`cargo_id` AS CHAR),'UPDATE',JSON_OBJECT('cargo_id',OLD.`cargo_id`,'naturaleza',OLD.`naturaleza`,'usuario_id',OLD.`usuario_id`),JSON_OBJECT('cargo_id',NEW.`cargo_id`,'naturaleza',NEW.`naturaleza`,'usuario_id',NEW.`usuario_id`) WHERE NOT (OLD.`cargo_id` <=> NEW.`cargo_id` AND OLD.`naturaleza` <=> NEW.`naturaleza` AND OLD.`usuario_id` <=> NEW.`usuario_id`);
DROP TRIGGER IF EXISTS aa_aud_cargos_clasificacion_d;
CREATE TRIGGER aa_aud_cargos_clasificacion_d AFTER DELETE ON cargos_clasificacion FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'cargos_clasificacion',CAST(OLD.`cargo_id` AS CHAR),'DELETE',JSON_OBJECT('cargo_id',OLD.`cargo_id`,'naturaleza',OLD.`naturaleza`,'usuario_id',OLD.`usuario_id`),NULL);
DROP TRIGGER IF EXISTS aa_aud_ingresos_aplicaciones_i;
CREATE TRIGGER aa_aud_ingresos_aplicaciones_i AFTER INSERT ON ingresos_aplicaciones FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'ingresos_aplicaciones',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'ingreso_id',NEW.`ingreso_id`,'cargo_id',NEW.`cargo_id`,'importe',NEW.`importe`,'usuario_id',NEW.`usuario_id`));
DROP TRIGGER IF EXISTS aa_aud_ingresos_aplicaciones_u;
CREATE TRIGGER aa_aud_ingresos_aplicaciones_u AFTER UPDATE ON ingresos_aplicaciones FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'ingresos_aplicaciones',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'ingreso_id',OLD.`ingreso_id`,'cargo_id',OLD.`cargo_id`,'importe',OLD.`importe`,'usuario_id',OLD.`usuario_id`),JSON_OBJECT('id',NEW.`id`,'ingreso_id',NEW.`ingreso_id`,'cargo_id',NEW.`cargo_id`,'importe',NEW.`importe`,'usuario_id',NEW.`usuario_id`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`ingreso_id` <=> NEW.`ingreso_id` AND OLD.`cargo_id` <=> NEW.`cargo_id` AND OLD.`importe` <=> NEW.`importe` AND OLD.`usuario_id` <=> NEW.`usuario_id`);
DROP TRIGGER IF EXISTS aa_aud_ingresos_aplicaciones_d;
CREATE TRIGGER aa_aud_ingresos_aplicaciones_d AFTER DELETE ON ingresos_aplicaciones FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'ingresos_aplicaciones',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'ingreso_id',OLD.`ingreso_id`,'cargo_id',OLD.`cargo_id`,'importe',OLD.`importe`,'usuario_id',OLD.`usuario_id`),NULL);
DROP TRIGGER IF EXISTS aa_aud_contrato_cargos_i;
CREATE TRIGGER aa_aud_contrato_cargos_i AFTER INSERT ON contrato_cargos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'contrato_cargos',CAST(NEW.`cargo_id` AS CHAR),'INSERT',NULL,JSON_OBJECT('cargo_id',NEW.`cargo_id`,'contrato_id',NEW.`contrato_id`,'usuario_id',NEW.`usuario_id`));
DROP TRIGGER IF EXISTS aa_aud_contrato_cargos_u;
CREATE TRIGGER aa_aud_contrato_cargos_u AFTER UPDATE ON contrato_cargos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'contrato_cargos',CAST(NEW.`cargo_id` AS CHAR),'UPDATE',JSON_OBJECT('cargo_id',OLD.`cargo_id`,'contrato_id',OLD.`contrato_id`,'usuario_id',OLD.`usuario_id`),JSON_OBJECT('cargo_id',NEW.`cargo_id`,'contrato_id',NEW.`contrato_id`,'usuario_id',NEW.`usuario_id`) WHERE NOT (OLD.`cargo_id` <=> NEW.`cargo_id` AND OLD.`contrato_id` <=> NEW.`contrato_id` AND OLD.`usuario_id` <=> NEW.`usuario_id`);
DROP TRIGGER IF EXISTS aa_aud_contrato_cargos_d;
CREATE TRIGGER aa_aud_contrato_cargos_d AFTER DELETE ON contrato_cargos FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'contrato_cargos',CAST(OLD.`cargo_id` AS CHAR),'DELETE',JSON_OBJECT('cargo_id',OLD.`cargo_id`,'contrato_id',OLD.`contrato_id`,'usuario_id',OLD.`usuario_id`),NULL);
DROP TRIGGER IF EXISTS aa_aud_contrato_fianzas_i;
CREATE TRIGGER aa_aud_contrato_fianzas_i AFTER INSERT ON contrato_fianzas FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'contrato_fianzas',CAST(NEW.`fianza_id` AS CHAR),'INSERT',NULL,JSON_OBJECT('fianza_id',NEW.`fianza_id`,'contrato_id',NEW.`contrato_id`,'usuario_id',NEW.`usuario_id`));
DROP TRIGGER IF EXISTS aa_aud_contrato_fianzas_u;
CREATE TRIGGER aa_aud_contrato_fianzas_u AFTER UPDATE ON contrato_fianzas FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'contrato_fianzas',CAST(NEW.`fianza_id` AS CHAR),'UPDATE',JSON_OBJECT('fianza_id',OLD.`fianza_id`,'contrato_id',OLD.`contrato_id`,'usuario_id',OLD.`usuario_id`),JSON_OBJECT('fianza_id',NEW.`fianza_id`,'contrato_id',NEW.`contrato_id`,'usuario_id',NEW.`usuario_id`) WHERE NOT (OLD.`fianza_id` <=> NEW.`fianza_id` AND OLD.`contrato_id` <=> NEW.`contrato_id` AND OLD.`usuario_id` <=> NEW.`usuario_id`);
DROP TRIGGER IF EXISTS aa_aud_contrato_fianzas_d;
CREATE TRIGGER aa_aud_contrato_fianzas_d AFTER DELETE ON contrato_fianzas FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'contrato_fianzas',CAST(OLD.`fianza_id` AS CHAR),'DELETE',JSON_OBJECT('fianza_id',OLD.`fianza_id`,'contrato_id',OLD.`contrato_id`,'usuario_id',OLD.`usuario_id`),NULL);
DROP TRIGGER IF EXISTS aa_aud_fianzas_devoluciones_i;
CREATE TRIGGER aa_aud_fianzas_devoluciones_i AFTER INSERT ON fianzas_devoluciones FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'fianzas_devoluciones',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'fianza_id',NEW.`fianza_id`,'fecha',NEW.`fecha`,'importe',NEW.`importe`,'metodo',NEW.`metodo`,'referencia',NEW.`referencia`,'usuario_id',NEW.`usuario_id`));
DROP TRIGGER IF EXISTS aa_aud_fianzas_devoluciones_u;
CREATE TRIGGER aa_aud_fianzas_devoluciones_u AFTER UPDATE ON fianzas_devoluciones FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'fianzas_devoluciones',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'fianza_id',OLD.`fianza_id`,'fecha',OLD.`fecha`,'importe',OLD.`importe`,'metodo',OLD.`metodo`,'referencia',OLD.`referencia`,'usuario_id',OLD.`usuario_id`),JSON_OBJECT('id',NEW.`id`,'fianza_id',NEW.`fianza_id`,'fecha',NEW.`fecha`,'importe',NEW.`importe`,'metodo',NEW.`metodo`,'referencia',NEW.`referencia`,'usuario_id',NEW.`usuario_id`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`fianza_id` <=> NEW.`fianza_id` AND OLD.`fecha` <=> NEW.`fecha` AND OLD.`importe` <=> NEW.`importe` AND OLD.`metodo` <=> NEW.`metodo` AND OLD.`referencia` <=> NEW.`referencia` AND OLD.`usuario_id` <=> NEW.`usuario_id`);
DROP TRIGGER IF EXISTS aa_aud_fianzas_devoluciones_d;
CREATE TRIGGER aa_aud_fianzas_devoluciones_d AFTER DELETE ON fianzas_devoluciones FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'fianzas_devoluciones',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'fianza_id',OLD.`fianza_id`,'fecha',OLD.`fecha`,'importe',OLD.`importe`,'metodo',OLD.`metodo`,'referencia',OLD.`referencia`,'usuario_id',OLD.`usuario_id`),NULL);
DROP TRIGGER IF EXISTS aa_aud_fianzas_devolucion_control_i;
CREATE TRIGGER aa_aud_fianzas_devolucion_control_i AFTER INSERT ON fianzas_devolucion_control FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'fianzas_devolucion_control',CAST(NEW.`fianza_id` AS CHAR),'INSERT',NULL,JSON_OBJECT('fianza_id',NEW.`fianza_id`,'usuario_id',NEW.`usuario_id`,'confirmado_en',NEW.`confirmado_en`));
DROP TRIGGER IF EXISTS aa_aud_fianzas_devolucion_control_u;
CREATE TRIGGER aa_aud_fianzas_devolucion_control_u AFTER UPDATE ON fianzas_devolucion_control FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'fianzas_devolucion_control',CAST(NEW.`fianza_id` AS CHAR),'UPDATE',JSON_OBJECT('fianza_id',OLD.`fianza_id`,'usuario_id',OLD.`usuario_id`,'confirmado_en',OLD.`confirmado_en`),JSON_OBJECT('fianza_id',NEW.`fianza_id`,'usuario_id',NEW.`usuario_id`,'confirmado_en',NEW.`confirmado_en`) WHERE NOT (OLD.`fianza_id` <=> NEW.`fianza_id` AND OLD.`usuario_id` <=> NEW.`usuario_id` AND OLD.`confirmado_en` <=> NEW.`confirmado_en`);
DROP TRIGGER IF EXISTS aa_aud_fianzas_devolucion_control_d;
CREATE TRIGGER aa_aud_fianzas_devolucion_control_d AFTER DELETE ON fianzas_devolucion_control FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'fianzas_devolucion_control',CAST(OLD.`fianza_id` AS CHAR),'DELETE',JSON_OBJECT('fianza_id',OLD.`fianza_id`,'usuario_id',OLD.`usuario_id`,'confirmado_en',OLD.`confirmado_en`),NULL);
DROP TRIGGER IF EXISTS aa_aud_contratos_facturacion_i;
CREATE TRIGGER aa_aud_contratos_facturacion_i AFTER INSERT ON contratos_facturacion FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'contratos_facturacion',CAST(NEW.`inquilino_id` AS CHAR),'INSERT',NULL,JSON_OBJECT('inquilino_id',NEW.`inquilino_id`,'desde_mes',NEW.`desde_mes`,'usuario_id',NEW.`usuario_id`));
DROP TRIGGER IF EXISTS aa_aud_contratos_facturacion_u;
CREATE TRIGGER aa_aud_contratos_facturacion_u AFTER UPDATE ON contratos_facturacion FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'contratos_facturacion',CAST(NEW.`inquilino_id` AS CHAR),'UPDATE',JSON_OBJECT('inquilino_id',OLD.`inquilino_id`,'desde_mes',OLD.`desde_mes`,'usuario_id',OLD.`usuario_id`),JSON_OBJECT('inquilino_id',NEW.`inquilino_id`,'desde_mes',NEW.`desde_mes`,'usuario_id',NEW.`usuario_id`) WHERE NOT (OLD.`inquilino_id` <=> NEW.`inquilino_id` AND OLD.`desde_mes` <=> NEW.`desde_mes` AND OLD.`usuario_id` <=> NEW.`usuario_id`);
DROP TRIGGER IF EXISTS aa_aud_contratos_facturacion_d;
CREATE TRIGGER aa_aud_contratos_facturacion_d AFTER DELETE ON contratos_facturacion FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'contratos_facturacion',CAST(OLD.`inquilino_id` AS CHAR),'DELETE',JSON_OBJECT('inquilino_id',OLD.`inquilino_id`,'desde_mes',OLD.`desde_mes`,'usuario_id',OLD.`usuario_id`),NULL);
DROP TRIGGER IF EXISTS aa_aud_cargos_recurrentes_i;
CREATE TRIGGER aa_aud_cargos_recurrentes_i AFTER INSERT ON cargos_recurrentes FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'cargos_recurrentes',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'unidad_id',NEW.`unidad_id`,'inquilino_id',NEW.`inquilino_id`,'tipo',NEW.`tipo`,'concepto',NEW.`concepto`,'importe',NEW.`importe`,'periodicidad',NEW.`periodicidad`,'fecha_inicio',NEW.`fecha_inicio`,'fecha_fin',NEW.`fecha_fin`,'pagado_por',NEW.`pagado_por`,'activo',NEW.`activo`));
DROP TRIGGER IF EXISTS aa_aud_cargos_recurrentes_u;
CREATE TRIGGER aa_aud_cargos_recurrentes_u AFTER UPDATE ON cargos_recurrentes FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'cargos_recurrentes',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'unidad_id',OLD.`unidad_id`,'inquilino_id',OLD.`inquilino_id`,'tipo',OLD.`tipo`,'concepto',OLD.`concepto`,'importe',OLD.`importe`,'periodicidad',OLD.`periodicidad`,'fecha_inicio',OLD.`fecha_inicio`,'fecha_fin',OLD.`fecha_fin`,'pagado_por',OLD.`pagado_por`,'activo',OLD.`activo`),JSON_OBJECT('id',NEW.`id`,'unidad_id',NEW.`unidad_id`,'inquilino_id',NEW.`inquilino_id`,'tipo',NEW.`tipo`,'concepto',NEW.`concepto`,'importe',NEW.`importe`,'periodicidad',NEW.`periodicidad`,'fecha_inicio',NEW.`fecha_inicio`,'fecha_fin',NEW.`fecha_fin`,'pagado_por',NEW.`pagado_por`,'activo',NEW.`activo`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`unidad_id` <=> NEW.`unidad_id` AND OLD.`inquilino_id` <=> NEW.`inquilino_id` AND OLD.`tipo` <=> NEW.`tipo` AND OLD.`concepto` <=> NEW.`concepto` AND OLD.`importe` <=> NEW.`importe` AND OLD.`periodicidad` <=> NEW.`periodicidad` AND OLD.`fecha_inicio` <=> NEW.`fecha_inicio` AND OLD.`fecha_fin` <=> NEW.`fecha_fin` AND OLD.`pagado_por` <=> NEW.`pagado_por` AND OLD.`activo` <=> NEW.`activo`);
DROP TRIGGER IF EXISTS aa_aud_cargos_recurrentes_d;
CREATE TRIGGER aa_aud_cargos_recurrentes_d AFTER DELETE ON cargos_recurrentes FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'cargos_recurrentes',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'unidad_id',OLD.`unidad_id`,'inquilino_id',OLD.`inquilino_id`,'tipo',OLD.`tipo`,'concepto',OLD.`concepto`,'importe',OLD.`importe`,'periodicidad',OLD.`periodicidad`,'fecha_inicio',OLD.`fecha_inicio`,'fecha_fin',OLD.`fecha_fin`,'pagado_por',OLD.`pagado_por`,'activo',OLD.`activo`),NULL);
DROP TRIGGER IF EXISTS aa_aud_cargos_recurrentes_precios_i;
CREATE TRIGGER aa_aud_cargos_recurrentes_precios_i AFTER INSERT ON cargos_recurrentes_precios FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'cargos_recurrentes_precios',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'recurrente_id',NEW.`recurrente_id`,'fecha_efecto',NEW.`fecha_efecto`,'importe',NEW.`importe`));
DROP TRIGGER IF EXISTS aa_aud_cargos_recurrentes_precios_u;
CREATE TRIGGER aa_aud_cargos_recurrentes_precios_u AFTER UPDATE ON cargos_recurrentes_precios FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'cargos_recurrentes_precios',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'recurrente_id',OLD.`recurrente_id`,'fecha_efecto',OLD.`fecha_efecto`,'importe',OLD.`importe`),JSON_OBJECT('id',NEW.`id`,'recurrente_id',NEW.`recurrente_id`,'fecha_efecto',NEW.`fecha_efecto`,'importe',NEW.`importe`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`recurrente_id` <=> NEW.`recurrente_id` AND OLD.`fecha_efecto` <=> NEW.`fecha_efecto` AND OLD.`importe` <=> NEW.`importe`);
DROP TRIGGER IF EXISTS aa_aud_cargos_recurrentes_precios_d;
CREATE TRIGGER aa_aud_cargos_recurrentes_precios_d AFTER DELETE ON cargos_recurrentes_precios FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'cargos_recurrentes_precios',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'recurrente_id',OLD.`recurrente_id`,'fecha_efecto',OLD.`fecha_efecto`,'importe',OLD.`importe`),NULL);
DROP TRIGGER IF EXISTS aa_aud_recurrentes_clasificacion_i;
CREATE TRIGGER aa_aud_recurrentes_clasificacion_i AFTER INSERT ON recurrentes_clasificacion FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'recurrentes_clasificacion',CAST(NEW.`recurrente_id` AS CHAR),'INSERT',NULL,JSON_OBJECT('recurrente_id',NEW.`recurrente_id`,'naturaleza',NEW.`naturaleza`,'usuario_id',NEW.`usuario_id`));
DROP TRIGGER IF EXISTS aa_aud_recurrentes_clasificacion_u;
CREATE TRIGGER aa_aud_recurrentes_clasificacion_u AFTER UPDATE ON recurrentes_clasificacion FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'recurrentes_clasificacion',CAST(NEW.`recurrente_id` AS CHAR),'UPDATE',JSON_OBJECT('recurrente_id',OLD.`recurrente_id`,'naturaleza',OLD.`naturaleza`,'usuario_id',OLD.`usuario_id`),JSON_OBJECT('recurrente_id',NEW.`recurrente_id`,'naturaleza',NEW.`naturaleza`,'usuario_id',NEW.`usuario_id`) WHERE NOT (OLD.`recurrente_id` <=> NEW.`recurrente_id` AND OLD.`naturaleza` <=> NEW.`naturaleza` AND OLD.`usuario_id` <=> NEW.`usuario_id`);
DROP TRIGGER IF EXISTS aa_aud_recurrentes_clasificacion_d;
CREATE TRIGGER aa_aud_recurrentes_clasificacion_d AFTER DELETE ON recurrentes_clasificacion FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'recurrentes_clasificacion',CAST(OLD.`recurrente_id` AS CHAR),'DELETE',JSON_OBJECT('recurrente_id',OLD.`recurrente_id`,'naturaleza',OLD.`naturaleza`,'usuario_id',OLD.`usuario_id`),NULL);
DROP TRIGGER IF EXISTS aa_aud_ubicaciones_i;
CREATE TRIGGER aa_aud_ubicaciones_i AFTER INSERT ON ubicaciones FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'ubicaciones',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'nombre',NEW.`nombre`,'tipo',NEW.`tipo`,'estado',NEW.`estado`));
DROP TRIGGER IF EXISTS aa_aud_ubicaciones_u;
CREATE TRIGGER aa_aud_ubicaciones_u AFTER UPDATE ON ubicaciones FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'ubicaciones',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'nombre',OLD.`nombre`,'tipo',OLD.`tipo`,'estado',OLD.`estado`),JSON_OBJECT('id',NEW.`id`,'nombre',NEW.`nombre`,'tipo',NEW.`tipo`,'estado',NEW.`estado`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`nombre` <=> NEW.`nombre` AND OLD.`tipo` <=> NEW.`tipo` AND OLD.`estado` <=> NEW.`estado`);
DROP TRIGGER IF EXISTS aa_aud_ubicaciones_d;
CREATE TRIGGER aa_aud_ubicaciones_d AFTER DELETE ON ubicaciones FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'ubicaciones',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'nombre',OLD.`nombre`,'tipo',OLD.`tipo`,'estado',OLD.`estado`),NULL);
DROP TRIGGER IF EXISTS aa_aud_unidades_i;
CREATE TRIGGER aa_aud_unidades_i AFTER INSERT ON unidades FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'unidades',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'ubicacion_id',NEW.`ubicacion_id`,'nombre',NEW.`nombre`,'tipo',NEW.`tipo`,'estado',NEW.`estado`));
DROP TRIGGER IF EXISTS aa_aud_unidades_u;
CREATE TRIGGER aa_aud_unidades_u AFTER UPDATE ON unidades FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'unidades',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'ubicacion_id',OLD.`ubicacion_id`,'nombre',OLD.`nombre`,'tipo',OLD.`tipo`,'estado',OLD.`estado`),JSON_OBJECT('id',NEW.`id`,'ubicacion_id',NEW.`ubicacion_id`,'nombre',NEW.`nombre`,'tipo',NEW.`tipo`,'estado',NEW.`estado`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`ubicacion_id` <=> NEW.`ubicacion_id` AND OLD.`nombre` <=> NEW.`nombre` AND OLD.`tipo` <=> NEW.`tipo` AND OLD.`estado` <=> NEW.`estado`);
DROP TRIGGER IF EXISTS aa_aud_unidades_d;
CREATE TRIGGER aa_aud_unidades_d AFTER DELETE ON unidades FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'unidades',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'ubicacion_id',OLD.`ubicacion_id`,'nombre',OLD.`nombre`,'tipo',OLD.`tipo`,'estado',OLD.`estado`),NULL);
DROP TRIGGER IF EXISTS aa_aud_usuarios_i;
CREATE TRIGGER aa_aud_usuarios_i AFTER INSERT ON usuarios FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'usuarios',CAST(NEW.`id` AS CHAR),'INSERT',NULL,JSON_OBJECT('id',NEW.`id`,'nombre',NEW.`nombre`,'rol',NEW.`rol`,'activo',NEW.`activo`));
DROP TRIGGER IF EXISTS aa_aud_usuarios_u;
CREATE TRIGGER aa_aud_usuarios_u AFTER UPDATE ON usuarios FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
SELECT NULLIF(@app_actor,0),'usuarios',CAST(NEW.`id` AS CHAR),'UPDATE',JSON_OBJECT('id',OLD.`id`,'nombre',OLD.`nombre`,'rol',OLD.`rol`,'activo',OLD.`activo`),JSON_OBJECT('id',NEW.`id`,'nombre',NEW.`nombre`,'rol',NEW.`rol`,'activo',NEW.`activo`) WHERE NOT (OLD.`id` <=> NEW.`id` AND OLD.`nombre` <=> NEW.`nombre` AND OLD.`rol` <=> NEW.`rol` AND OLD.`activo` <=> NEW.`activo`);
DROP TRIGGER IF EXISTS aa_aud_usuarios_d;
CREATE TRIGGER aa_aud_usuarios_d AFTER DELETE ON usuarios FOR EACH ROW
INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues)
VALUES(NULLIF(@app_actor,0),'usuarios',CAST(OLD.`id` AS CHAR),'DELETE',JSON_OBJECT('id',OLD.`id`,'nombre',OLD.`nombre`,'rol',OLD.`rol`,'activo',OLD.`activo`),NULL);
