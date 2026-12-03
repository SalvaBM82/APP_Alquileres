<?php
declare(strict_types=1);
require_once __DIR__.'/economy.php';

function contracts_ready(PDO $pdo): bool {
    static $ready=null;
    if($ready===null)$ready=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='contratos'")->fetchColumn()===1;
    return $ready;
}
function contracts_date($v,bool $required=false): ?string {
    if($v===null||$v===''){
        if($required)throw new RuntimeException('Indica la fecha de inicio.');
        return null;
    }
    if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4))||$v<'1900-01-01'||$v>'2100-12-31')throw new RuntimeException('Introduce una fecha válida entre 1900 y 2100.');
    return $v;
}
function contracts_status(array $row,string $today): string {
    if($row['fecha_inicio']>$today)return 'PROGRAMADO';
    if($row['fecha_salida']!==null&&$row['fecha_salida']<=$today)return 'FINALIZADO';
    return 'VIGENTE';
}
function contracts_query(): string {
    return 'SELECT c.*,t.nombre inquilino,u.nombre unidad,l.nombre ubicacion,u.ubicacion_id FROM contratos c JOIN inquilinos t ON t.id=c.inquilino_id JOIN unidades u ON u.id=c.unidad_id JOIN ubicaciones l ON l.id=u.ubicacion_id';
}
function contracts_for_tenant(PDO $pdo,int $id): array {
    $q=$pdo->prepare(contracts_query().' WHERE c.inquilino_id=? ORDER BY c.fecha_inicio DESC,c.id DESC');$q->execute([$id]);return $q->fetchAll();
}
function contracts_text($v,int $max,string $label): string {
    if(!is_string($v))throw new RuntimeException('Revisa '.$label.'.');
    $v=trim($v);
    if((function_exists('mb_strlen')?mb_strlen($v,'UTF-8'):strlen($v))>$max)throw new RuntimeException($label.' es demasiado largo.');
    return $v;
}
/** Las fechas de salida son inclusivas. No se supone que una fecha prevista sea una salida efectiva. */
function contracts_save(PDO $pdo,array $input,int $actor): int {
    $id=(int)($input['id']??0);$tenant=(int)($input['inquilino_id']??0);$unit=(int)($input['unidad_id']??0);
    $start=contracts_date($input['fecha_inicio']??null,true);$planned=contracts_date($input['fecha_fin_prevista']??null);$exit=contracts_date($input['fecha_salida']??null);
    if(($planned&&$planned<$start)||($exit&&$exit<$start))throw new RuntimeException('La fecha de fin o salida no puede preceder al inicio.');
    if($exit&&$exit>date('Y-m-d'))throw new RuntimeException('La salida real no puede estar en el futuro. Usa la fecha de fin prevista.');
    $rent=economy_cents($input['renta_mensual']??'');$deposit=economy_cents($input['fianza_acordada']??'0');
    $day=filter_var($input['dia_vencimiento']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>31]]);
    if($day===false)throw new RuntimeException('El día de vencimiento debe estar entre 1 y 31.');
    $reference=contracts_text($input['referencia']??'',100,'La referencia');$notes=contracts_text($input['notas']??'',10000,'Las notas');
    if($tenant<1||$unit<1||$id<0)throw new RuntimeException('Selecciona inquilino y unidad.');
    // Serializa las altas y ediciones del registro, incluso en distintas sesiones.
    // El bloqueo nombrado se obtiene y libera fuera de esta función por el controlador.
    $pdo->beginTransaction();
    try{
        $old=null;
        if($id){
            $q=$pdo->prepare('SELECT * FROM contratos WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
            if(!$old)throw new RuntimeException('Contrato no encontrado.');
            if((int)$old['inquilino_id']!==$tenant||(int)$old['unidad_id']!==$unit)throw new RuntimeException('El inquilino y la unidad de un contrato guardado no se pueden cambiar. Registra otro contrato para una nueva ocupación.');
        }
        $q=$pdo->prepare('SELECT id FROM inquilinos WHERE id=? FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new RuntimeException('Inquilino no encontrado.');
        $q=$pdo->prepare('SELECT u.estado unidad_estado,l.estado ubicacion_estado FROM unidades u JOIN ubicaciones l ON l.id=u.ubicacion_id WHERE u.id=? FOR UPDATE');$q->execute([$unit]);$u=$q->fetch();if(!$u)throw new RuntimeException('Unidad no encontrada.');
        if(!$id&&!$exit&&($u['unidad_estado']!=='ACTIVA'||$u['ubicacion_estado']!=='ACTIVA'))throw new RuntimeException('Selecciona una unidad y ubicación activas para una nueva ocupación abierta.');
        $cutover=contract_billing_month($pdo,$tenant);
        if($cutover){
            contract_assert_months($pdo,$tenant,$id,$start,$exit,$cutover);
            if($old){
                $q=$pdo->prepare("SELECT MIN(c.mes) primero,MAX(c.mes) ultimo FROM cargos c JOIN contrato_cargos cc ON cc.cargo_id=c.id WHERE cc.contrato_id=? AND c.recurrente_id IS NOT NULL AND c.mes>=?");
                $q->execute([$id,$cutover]);$generated=$q->fetch();
                if($generated['primero']&&($start!==$old['fecha_inicio']||$rent!==economy_cents($old['renta_mensual'])||($exit&&substr($exit,0,7)<$generated['ultimo'])))throw new RuntimeException('El contrato ya generó cargos. No cambies su inicio o renta ni cierres antes de un mes facturado. Para nuevas condiciones registra otro contrato desde un mes posterior.');
            }
        }
        $limit=$exit??'9999-12-31';
        $q=$pdo->prepare("SELECT id,inquilino_id,unidad_id FROM contratos WHERE id<>? AND (inquilino_id=? OR unidad_id=?) AND fecha_inicio<=? AND COALESCE(fecha_salida,'9999-12-31')>=? LIMIT 1 FOR UPDATE");
        $q->execute([$id,$tenant,$unit,$limit,$start]);$overlap=$q->fetch();
        if($overlap)throw new RuntimeException('Las fechas se solapan con el contrato #'.$overlap['id'].'. El inquilino y la unidad deben tener una sola ocupación a la vez. Registra primero la salida real del contrato anterior.');
        $values=[$reference?:null,$start,$planned,$exit,economy_decimal($rent),$day,economy_decimal($deposit),$notes,$actor];
        if($id){
            $values[]=$id;$pdo->prepare('UPDATE contratos SET referencia=?,fecha_inicio=?,fecha_fin_prevista=?,fecha_salida=?,renta_mensual=?,dia_vencimiento=?,fianza_acordada=?,notas=?,actualizado_por=? WHERE id=?')->execute($values);
        }else{
            $pdo->prepare('INSERT INTO contratos(referencia,fecha_inicio,fecha_fin_prevista,fecha_salida,renta_mensual,dia_vencimiento,fianza_acordada,notas,actualizado_por,inquilino_id,unidad_id,creado_por) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute(array_merge($values,[$tenant,$unit,$actor]));$id=(int)$pdo->lastInsertId();
        }
        $pdo->commit();return $id;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function contract_billing_ready(PDO $pdo): bool {
 static $ready=null;
 if($ready===null)$ready=contracts_ready($pdo)&&(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='contratos_facturacion'")->fetchColumn()===1;
 return $ready;
}
function contract_billing_month(PDO $pdo,int $tenant): string {
 if(!contract_billing_ready($pdo))return '';
 $q=$pdo->prepare('SELECT desde_mes FROM contratos_facturacion WHERE inquilino_id=?');$q->execute([$tenant]);return (string)$q->fetchColumn();
}
/** Solo una ocupación por mes facturado; el sistema anterior no admite prorrateos. */
function contract_assert_months(PDO $pdo,int $tenant,int $id,string $start,?string $exit,string $cutover): void {
 if(!$cutover)return;
 $from=max(substr($start,0,7),$cutover);$to=$exit?substr($exit,0,7):'9999-12';
 if($from>$to)return;
 $q=$pdo->prepare("SELECT id FROM contratos WHERE inquilino_id=? AND id<>? AND LEFT(fecha_inicio,7)<=? AND COALESCE(LEFT(fecha_salida,7),'9999-12')>=? LIMIT 1 FOR UPDATE");
 $q->execute([$tenant,$id,$to,$from]);
 if($q->fetchColumn())throw new RuntimeException('La facturación mensual no admite dos contratos del mismo inquilino en un mismo mes. Ajusta la transición a meses distintos; no se realizan prorrateos automáticos.');
}
