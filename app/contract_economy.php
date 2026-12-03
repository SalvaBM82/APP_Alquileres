<?php
declare(strict_types=1);
require_once __DIR__.'/contracts.php';
function contract_economy_ready(PDO $pdo): bool {
 static $ready=null;
 if($ready===null)$ready=contracts_ready($pdo)&&(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('contrato_cargos','contrato_fianzas','fianzas_devolucion_control','fianzas_devoluciones')")->fetchColumn()===4;
 return $ready;
}
function contract_movement_id(PDO $pdo,string $kind,int $id): int {
 if(!contract_economy_ready($pdo))return 0;
 $table=['cargos'=>'contrato_cargos','fianzas'=>'contrato_fianzas'][$kind]??null;
 if(!$table)throw new LogicException('Movimiento no válido.');
 $column=$kind==='cargos'?'cargo_id':'fianza_id';
 $q=$pdo->prepare("SELECT contrato_id FROM $table WHERE $column=?");$q->execute([$id]);return (int)$q->fetchColumn();
}
function contract_assert_unlinked(PDO $pdo,string $kind,int $id): void {
 if(contract_movement_id($pdo,$kind,$id))throw new RuntimeException('Este movimiento pertenece a un contrato. No se puede editar o eliminar desde el listado general.');
}
function contract_attach(PDO $pdo,int $contract,string $kind,array $ids,int $actor): void {
 if(!contract_economy_ready($pdo)||!economy_ready($pdo)||!$ids||!in_array($kind,['cargos','fianzas'],true))throw new RuntimeException('Selecciona movimientos y comprueba las migraciones.');
 $q=$pdo->prepare('SELECT inquilino_id FROM contratos WHERE id=? FOR UPDATE');$q->execute([$contract]);$tenant=(int)$q->fetchColumn();if(!$tenant)throw new RuntimeException('Contrato no encontrado.');
 economy_lock_tenant($pdo,$tenant);
 $column=$kind==='cargos'?'cargo_id':'fianza_id';$table=$kind==='cargos'?'contrato_cargos':'contrato_fianzas';
 $q=$pdo->prepare("SELECT * FROM $kind WHERE id=? FOR UPDATE");$put=$pdo->prepare("INSERT INTO $table($column,contrato_id,usuario_id) VALUES(?,?,?)");
 foreach(array_unique(array_map('intval',$ids)) as $id){
  $q->execute([$id]);$row=$q->fetch();
  if(!$row||(int)$row['inquilino_id']!==$tenant)throw new RuntimeException('Movimiento ajeno al inquilino.');
  $existing=contract_movement_id($pdo,$kind,$id);if($existing===$contract)continue;if($existing)throw new RuntimeException('Movimiento asignado a otro contrato.');
  if($kind==='cargos'){
   $check=$pdo->prepare("SELECT COUNT(*) FROM ingresos_aplicaciones a JOIN ingresos i ON i.id=a.ingreso_id LEFT JOIN contrato_fianzas cf ON cf.fianza_id=i.fianza_id WHERE a.cargo_id=? AND i.origen='COMPENSACION_DEUDA' AND cf.contrato_id IS NOT NULL AND cf.contrato_id<>?");
  }else{
   $check=$pdo->prepare("SELECT COUNT(*) FROM ingresos i JOIN ingresos_aplicaciones a ON a.ingreso_id=i.id LEFT JOIN contrato_cargos cc ON cc.cargo_id=a.cargo_id WHERE i.fianza_id=? AND (cc.contrato_id IS NULL OR cc.contrato_id<>?)");
  }
  $check->execute([$id,$contract]);if((int)$check->fetchColumn())throw new RuntimeException('Existe una compensación de fianza histórica que no coincide con este contrato. No se ha modificado.');
  if($kind==='cargos'){
   $check=$pdo->prepare("SELECT COUNT(*) FROM ingresos_aplicaciones a JOIN ingresos i ON i.id=a.ingreso_id JOIN ingresos i2 ON i2.fianza_id=i.fianza_id AND i2.origen='COMPENSACION_DEUDA' JOIN ingresos_aplicaciones a2 ON a2.ingreso_id=i2.id JOIN contrato_cargos cc ON cc.cargo_id=a2.cargo_id WHERE a.cargo_id=? AND i.origen='COMPENSACION_DEUDA' AND cc.contrato_id<>?");
   $check->execute([$id,$contract]);if((int)$check->fetchColumn())throw new RuntimeException('Otros cargos compensados por esa misma fianza ya pertenecen a otro contrato.');
  }
  $put->execute([$id,$contract,$actor]);
 }
}
function contract_refund_record(PDO $pdo,int $id,array $post,int $actor): void {
 $q=$pdo->prepare('SELECT * FROM fianzas WHERE id=? FOR UPDATE');$q->execute([$id]);$f=$q->fetch();
 if(!$f||!(int)$f['liquidada'])throw new RuntimeException('Primero liquida la fianza.');
 $limit=economy_cents($f['a_devolver']);
 if($limit>economy_cents($f['pagada']))throw new RuntimeException('El importe de la liquidación es incoherente.');
 $q=$pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM fianzas_devoluciones WHERE fianza_id=?');$q->execute([$id]);$total=economy_cents($q->fetchColumn());
 if(($post['action']??'')==='confirm'){
  if(($post['verificado']??'')!=='1')throw new RuntimeException('Confirma que has comprobado todas las devoluciones previas.');
  $pdo->prepare('INSERT INTO fianzas_devolucion_control(fianza_id,usuario_id) VALUES(?,?) ON DUPLICATE KEY UPDATE usuario_id=usuario_id')->execute([$id,$actor]);return;
 }
 if(($post['action']??'')!=='refund')throw new RuntimeException('Acción no válida.');
 $amount=economy_cents($post['importe']??'');$date=contracts_date($post['fecha']??null,true);$method=$post['metodo']??'';$reference=contracts_text($post['referencia']??'',190,'La referencia');
 if($date>date('Y-m-d')||$date<$f['fecha']||$amount<=0||$amount>$limit-$total||!in_array($method,['Transferencia','Bizum','Efectivo','Otro'],true))throw new RuntimeException('Revisa fecha, método e importe. La devolución no puede superar el importe calculado restante.');
 if(($post['realizado']??'')!=='1')throw new RuntimeException('Confirma que el dinero se ha devuelto realmente.');
 $pdo->prepare('INSERT INTO fianzas_devoluciones(fianza_id,fecha,importe,metodo,referencia,usuario_id) VALUES(?,?,?,?,?,?)')->execute([$id,$date,economy_decimal($amount),$method,$reference?:null,$actor]);
}
function contract_refund_rows(PDO $pdo): array {
 return $pdo->query("SELECT f.*,t.nombre,cf.contrato_id,CASE WHEN v.fianza_id IS NULL THEN 0 ELSE 1 END verificada,COALESCE(d.total,0) devuelto FROM fianzas f JOIN inquilinos t ON t.id=f.inquilino_id LEFT JOIN contrato_fianzas cf ON cf.fianza_id=f.id LEFT JOIN fianzas_devolucion_control v ON v.fianza_id=f.id LEFT JOIN (SELECT fianza_id,SUM(importe) total FROM fianzas_devoluciones GROUP BY fianza_id)d ON d.fianza_id=f.id WHERE f.liquidada=1 ORDER BY f.fecha DESC,f.id DESC")->fetchAll();
}

function contract_billing_activate(PDO $pdo,int $contract,string $month,int $actor): void {
 if(!contract_economy_ready($pdo)||!contract_billing_ready($pdo)||!economy_rules_ready($pdo))throw new RuntimeException('Instala todas las migraciones anteriores.');
 $current=date('Y-m');$next=(new DateTimeImmutable($current.'-01'))->modify('+1 month')->format('Y-m');
 if(!in_array($month,[$current,$next],true))throw new RuntimeException('Selecciona el mes actual o el siguiente.');
 $q=$pdo->prepare('SELECT * FROM contratos WHERE id=?');$q->execute([$contract]);$c=$q->fetch();if(!$c)throw new RuntimeException('Contrato no encontrado.');
 $tenant=(int)$c['inquilino_id'];economy_lock_tenant($pdo,$tenant);
 $q=$pdo->prepare('SELECT * FROM contratos WHERE inquilino_id=? ORDER BY fecha_inicio,id FOR UPDATE');$q->execute([$tenant]);$contracts=$q->fetchAll();
 if(contract_billing_month($pdo,$tenant))throw new RuntimeException('La facturación contractual ya está configurada.');
 $covered=false;$last='';
 foreach($contracts as $r){
  $start=max(substr($r['fecha_inicio'],0,7),$month);$end=$r['fecha_salida']?substr($r['fecha_salida'],0,7):'9999-12';
  if($start>$end)continue;
  if($last!==''&&$start<=$last)throw new RuntimeException('Hay dos contratos en el mismo mes. Revisa las fechas antes de activar.');
  $last=$end;if($start===$month)$covered=true;
 }
 if(!$covered)throw new RuntimeException('Registra un contrato que cubra el mes de transición.');
 $q=$pdo->prepare("SELECT id FROM cargos WHERE inquilino_id=? AND COALESCE(NULLIF(mes,''),DATE_FORMAT(fecha,'%Y-%m'))>=? LIMIT 1 FOR UPDATE");$q->execute([$tenant,$month]);
 if($q->fetchColumn())throw new RuntimeException('Ya hay cargos desde ese mes. Selecciona el siguiente mes libre para evitar duplicados.');
 $pdo->prepare('INSERT INTO contratos_facturacion(inquilino_id,desde_mes,usuario_id) VALUES(?,?,?)')->execute([$tenant,$month,$actor]);
}
