<?php
declare(strict_types=1);
require_once __DIR__.'/profitability.php';

function fiscal_ready(PDO $pdo): bool {
    return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('fiscal_propietarios','fiscal_alquileres')")->fetchColumn()===2;
}
function fiscal_money($v,bool $signed=false): int {
    if(!is_string($v)&&!is_int($v))throw new RuntimeException('Introduce un importe válido.');
    $v=trim((string)$v);
    if($signed&&str_starts_with($v,'-'))return -economy_cents(substr($v,1));
    return economy_cents($v);
}
function fiscal_decimal(int $n): string {
    return ($n<0?'-':'').economy_decimal(abs($n));
}
function fiscal_rate($v): int {
    $n=fiscal_money($v);
    if($n>10000)throw new RuntimeException('El porcentaje debe estar entre 0 y 100.');
    return $n;
}
function fiscal_year($v): int {
    $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1900,'max_range'=>2100]]);
    if($n===false)throw new RuntimeException('Ejercicio no válido.');
    return $n;
}
function fiscal_id($v,bool $optional=false): int {
    $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$optional?0:1]]);
    if($n===false)throw new RuntimeException('Selecciona un registro válido.');
    return $n;
}
/** Enteros en céntimos y porcentajes en centésimas; no simula toda la declaración. */
function fiscal_calculate(array $r): array {
    $income=fiscal_money($r['alquiler_fiscal'])+fiscal_money($r['servicios_fiscales'])+fiscal_money($r['otros_fiscales']);
    $expenses=fiscal_money($r['gastos_propios'])+fiscal_money($r['gastos_servicios'])+fiscal_money($r['amortizacion']);
    $net=$income-$expenses;
    $reduction=intdiv(max(0,$net)*fiscal_rate($r['reduccion'])+5000,10000);
    $base=$net-$reduction;
    // No presupone ahorro fiscal por pérdidas ni compensación entre contribuyentes.
    $estimated=intdiv(max(0,$base)*fiscal_rate($r['tipo_marginal'])+5000,10000);
    $actual=$r['impuesto_definitivo']===null?null:fiscal_money($r['impuesto_definitivo']);
    $economic=fiscal_money($r['resultado_economico'],true);
    $tax=$actual??$estimated;
    return ['income'=>$income,'expenses'=>$expenses,'net'=>$net,'reduction'=>$reduction,'base'=>$base,'estimated'=>$estimated,'actual'=>$actual,'tax'=>$tax,'economic'=>$economic,'after'=>$economic-$tax,'reserve'=>max(0,intdiv($estimated+6,12))];
}
/** Referencias contables no fiscales: no se imputa automáticamente a propietarios. */
function fiscal_reference(array $scope,array $events,int $year,int $location,int $contract=0): array {
    $r=['alquiler_fiscal'=>0,'servicios_fiscales'=>0,'otros_fiscales'=>0,'gastos_propios'=>0,'gastos_servicios'=>0,'resultado_economico'=>0,'review'=>0,'provisional'=>0];
    $prefix=(string)$year.'-';
    foreach($scope['charges'] as $c){
        $p=$c['property'];
        if(!economy_property_matches($p,$location,0,$contract))continue;
        if(!str_starts_with($c['naturaleza']==='GASTO'?substr($c['fecha'],0,7):$c['periodo'],$prefix))continue;
        $amount=economy_cents($c['importe']);$kind=profit_kind((string)($c['tipo']??''),(string)$c['concepto']);
        if($p['kind']==='legacy')$r['provisional']+=$amount;
        if($c['naturaleza']==='REVISAR')$r['review']+=$amount;
        elseif($c['naturaleza']==='COBRAR')$r[['rent'=>'alquiler_fiscal','service'=>'servicios_fiscales','other'=>'otros_fiscales'][$kind]]+=$amount;
        elseif($c['naturaleza']==='GASTO')$r[$kind==='service'?'gastos_servicios':'gastos_propios']+=$amount;
    }
    $cash=profit_empty();
    foreach($events as $e)if(str_starts_with($e['month'],$prefix)&&economy_property_matches($e['property'],$location,0,$contract))profit_add($cash,$e);
    $r['resultado_economico']=profit_results($cash)['rent_result'];
    return $r;
}
function fiscal_lock_owner(PDO $pdo,int $owner): void {
    $q=$pdo->prepare('SELECT id FROM propietarios WHERE id=? FOR UPDATE');$q->execute([$owner]);
    if(!$q->fetchColumn())throw new RuntimeException('Propietario no encontrado.');
}
function fiscal_save_rate(PDO $pdo,int $owner,int $year,int $rate): void {
    fiscal_lock_owner($pdo,$owner);
    $q=$pdo->prepare('SELECT * FROM fiscal_propietarios WHERE propietario_id=? AND ejercicio=? FOR UPDATE');$q->execute([$owner,$year]);$old=$q->fetch()?:null;
    $pdo->prepare('INSERT INTO fiscal_propietarios(propietario_id,ejercicio,tipo_marginal) VALUES(?,?,?) ON DUPLICATE KEY UPDATE tipo_marginal=VALUES(tipo_marginal)')->execute([$owner,$year,fiscal_decimal($rate)]);
    management_audit($pdo,'fiscal_propietarios',$owner.':'.$year,'guardar',$old,['tipo_marginal'=>fiscal_decimal($rate)]);
}
function fiscal_save(PDO $pdo,array $input): int {
    $owner=fiscal_id($input['propietario_id']??null);$year=fiscal_year($input['ejercicio']??null);
    $location=fiscal_id($input['ubicacion_id']??null);$contract=fiscal_id($input['contrato_id']??'0',true);
    $id=fiscal_id($input['id']??'0',true);
    fiscal_lock_owner($pdo,$owner);
    management_row($pdo,'ubicaciones',$location,true);
    if($contract){
        $q=$pdo->prepare('SELECT c.id FROM contratos c JOIN unidades u ON u.id=c.unidad_id WHERE c.id=? AND u.ubicacion_id=? AND c.fecha_inicio<=? AND (c.fecha_salida IS NULL OR c.fecha_salida>=?)');
        $q->execute([$contract,$location,$year.'-12-31',$year.'-01-01']);
        if(!$q->fetchColumn())throw new RuntimeException('El contrato no pertenece al inmueble o ejercicio.');
    }
    $q=$pdo->prepare('SELECT * FROM fiscal_alquileres WHERE propietario_id=? AND ejercicio=? AND ubicacion_id=? ORDER BY id FOR UPDATE');
    $q->execute([$owner,$year,$location]);$old=null;
    foreach($q->fetchAll() as $existing){
        if((int)$existing['id']===$id){$old=$existing;continue;}
        $other=(int)$existing['contrato_id'];
        if(!$contract||!$other||$other===$contract)throw new RuntimeException('Ya existe una ficha que se solapa. Usa un total por inmueble o fichas por contrato, nunca ambos para el mismo propietario y año.');
    }
    if($id&&(!$old||(int)$old['contrato_id']!==$contract))throw new RuntimeException('La ficha no pertenece al ámbito seleccionado.');
    $data=[];
    foreach(['alquiler_fiscal','servicios_fiscales','otros_fiscales','gastos_propios','gastos_servicios','amortizacion'] as $key)$data[$key]=fiscal_decimal(fiscal_money($input[$key]??null));
    foreach(['reduccion','tipo_marginal'] as $key)$data[$key]=fiscal_decimal(fiscal_rate($input[$key]??null));
    $data['resultado_economico']=fiscal_decimal(fiscal_money($input['resultado_economico']??null,true));
    $actual=$input['impuesto_definitivo']??'';
    $data['impuesto_definitivo']=$actual===''?null:fiscal_decimal(fiscal_money($actual));
    $data['notas']=management_text($input['notas']??'',1000,'las notas');
    if($data['reduccion']!=='0.00'&&$data['notas']==='')throw new RuntimeException('Anota el fundamento de la reducción fiscal aplicada.');
    if(($input['confirmar']??'')!=='1')throw new RuntimeException('Confirma que los importes y porcentajes corresponden a este propietario y ámbito, sin duplicidades.');
    $data['actualizado_por']=management_actor();
    if($old){
        $set=implode(',',array_map(static fn($k)=>$k.'=?',array_keys($data)));
        $pdo->prepare('UPDATE fiscal_alquileres SET '.$set.' WHERE id=?')->execute(array_merge(array_values($data),[$id]));
    }else{
        $data=['propietario_id'=>$owner,'ubicacion_id'=>$location,'contrato_id'=>$contract?:null,'ejercicio'=>$year]+$data;
        $pdo->prepare('INSERT INTO fiscal_alquileres('.implode(',',array_keys($data)).') VALUES('.implode(',',array_fill(0,count($data),'?')).')')->execute(array_values($data));
        $id=(int)$pdo->lastInsertId();
    }
    management_audit($pdo,'fiscal_alquileres',$id,$old?'editar':'crear',$old,$data);
    return $id;
}
function fiscal_delete(PDO $pdo,int $id,string $reason): void {
    $q=$pdo->prepare('SELECT propietario_id FROM fiscal_alquileres WHERE id=?');$q->execute([$id]);$owner=(int)$q->fetchColumn();
    if(!$owner)throw new RuntimeException('Ficha no encontrada.');
    fiscal_lock_owner($pdo,$owner);
    $q=$pdo->prepare('SELECT * FROM fiscal_alquileres WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
    if(!$old)throw new RuntimeException('Ficha no encontrada.');
    $pdo->prepare('DELETE FROM fiscal_alquileres WHERE id=?')->execute([$id]);
    management_audit($pdo,'fiscal_alquileres',$id,'eliminar',$old,['motivo'=>$reason]);
}
