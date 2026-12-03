<?php
declare(strict_types=1);
/** Atribución de informes, nunca modifica movimientos ni infiere contratos por fecha.
 * Un inquilino sin contratos conserva la ubicación histórica provisional.
 * Con contratos, los movimientos sin vínculo permanecen en una bolsa independiente.
 */
function economy_property_scope(PDO $pdo,int $tenant=0): array {
    $ready=contract_economy_ready($pdo);
    $query=$pdo->prepare('SELECT t.id,t.nombre,t.estado,t.unidad_id,u.nombre unidad_nombre,u.ubicacion_id,l.nombre ubicacion_nombre FROM inquilinos t LEFT JOIN unidades u ON u.id=t.unidad_id LEFT JOIN ubicaciones l ON l.id=u.ubicacion_id'.($tenant?' WHERE t.id=?':''));
    $args=$tenant?[$tenant]:[];$query->execute($args);
    $people=[];foreach($query->fetchAll() as $t)$people[(int)$t['id']]=$t;
    $contracts=[];$has=[];
    if($ready){
        $query=$pdo->prepare(contracts_query().($tenant?' WHERE c.inquilino_id=?':''));
        $query->execute($args);
        foreach($query->fetchAll() as $c){$contracts[(int)$c['id']]=$c;$has[(int)$c['inquilino_id']]=true;}
    }
    $fallback=static function(int $tid)use($people,$has): array {
        $t=$people[$tid]??[];
        if(isset($has[$tid])||empty($t['unidad_id'])||empty($t['ubicacion_id']))return ['key'=>'unknown','contract'=>0,'location'=>0,'unit'=>0,'label'=>'Sin inmueble confirmado','kind'=>'unknown'];
        return ['key'=>'legacy:'.(int)$t['unidad_id'],'contract'=>0,'location'=>(int)$t['ubicacion_id'],'unit'=>(int)$t['unidad_id'],'label'=>$t['ubicacion_nombre'].' / '.$t['unidad_nombre'],'kind'=>'legacy'];
    };
    $resolve=static function(int $tid,int $cid)use($contracts,$fallback): array {
        $c=$contracts[$cid]??null;
        if($c&&(int)$c['inquilino_id']===$tid)return ['key'=>'contract:'.$cid,'contract'=>$cid,'location'=>(int)$c['ubicacion_id'],'unit'=>(int)$c['unidad_id'],'label'=>$c['ubicacion'].' / '.$c['unidad'],'kind'=>'contract'];
        if($cid)return ['key'=>'unknown','contract'=>0,'location'=>0,'unit'=>0,'label'=>'Sin inmueble confirmado','kind'=>'unknown'];
        return $fallback($tid);
    };
    $chargeLink=$ready?' LEFT JOIN contrato_cargos cc ON cc.cargo_id=c.id':'';
    $chargeExpr=$ready?'COALESCE(cc.contrato_id,0)':'0';
    // La subconsulta conserva exactamente el cálculo de clasificación y aplicaciones.
    $q=$pdo->prepare('SELECT c.*,'.$chargeExpr.' contrato_id FROM ('.economy_charge_sql().') c'.$chargeLink.($tenant?' WHERE c.inquilino_id=?':'').' ORDER BY c.periodo,c.id');
    $q->execute($args);$charges=[];$chargeScopes=[];
    foreach($q->fetchAll() as $c){$scope=$resolve((int)$c['inquilino_id'],(int)$c['contrato_id']);$c['property']=$scope;$charges[]=$c;$chargeScopes[(int)$c['id']]=$scope;}
    $q=$pdo->prepare('SELECT f.*,'.($ready?'COALESCE(cf.contrato_id,0)':'0').' contrato_id FROM fianzas f'.($ready?' LEFT JOIN contrato_fianzas cf ON cf.fianza_id=f.id':'').($tenant?' WHERE f.inquilino_id=?':'').' ORDER BY f.fecha DESC,f.id DESC');
    $q->execute($args);$deposits=[];$depositScopes=[];
    foreach($q->fetchAll() as $f){$scope=$resolve((int)$f['inquilino_id'],(int)$f['contrato_id']);$f['property']=$scope;$deposits[]=$f;$depositScopes[(int)$f['id']]=$scope;}
    $q=$pdo->prepare(economy_income_sql().($tenant?' WHERE i.inquilino_id=?':'').' ORDER BY i.fecha DESC,i.id DESC');$q->execute($args);$incomes=$q->fetchAll();
    $q=$pdo->prepare('SELECT a.ingreso_id,a.cargo_id,a.importe FROM ingresos_aplicaciones a JOIN ingresos i ON i.id=a.ingreso_id'.($tenant?' WHERE i.inquilino_id=?':'').' ORDER BY a.id');
    $q->execute($args);$applications=[];
    foreach($q->fetchAll() as $a)$applications[(int)$a['ingreso_id']][]=$a;
    $portions=[];
    foreach($incomes as $i){
        $tid=(int)$i['inquilino_id'];$amount=economy_cents($i['importe']);$applied=economy_cents($i['aplicado']);
        $split=[];$sum=0;
        foreach($applications[(int)$i['id']]??[] as $a){
            $scope=$chargeScopes[(int)$a['cargo_id']]??['key'=>'unknown','contract'=>0,'location'=>0,'unit'=>0,'label'=>'Sin inmueble confirmado','kind'=>'unknown'];
            $cents=economy_cents($a['importe']);$key=$scope['key'];$sum+=$cents;
            if(!isset($split[$key]))$split[$key]=['scope'=>$scope,'amount'=>0,'applied'=>0];
            $split[$key]['amount']+=$cents;$split[$key]['applied']+=$cents;
        }
        // Un saldo inconsistente no se atribuye a un inmueble; se conserva el ingreso total.
        if($sum!==$applied||$sum>$amount){
            $scope=['key'=>'unknown','contract'=>0,'location'=>0,'unit'=>0,'label'=>'Sin inmueble confirmado','kind'=>'unknown'];
            $split=['unknown'=>['scope'=>$scope,'amount'=>$amount,'applied'=>$applied]];
        }else{
            $rest=$amount-$sum;
            $scope=$i['origen']!=='NORMAL'&&!empty($i['fianza_id'])?($depositScopes[(int)$i['fianza_id']]??$fallback($tid)):$fallback($tid);
            if($rest>0||!$split){
                $key=$scope['key'];if(!isset($split[$key]))$split[$key]=['scope'=>$scope,'amount'=>0,'applied'=>0];
                $split[$key]['amount']+=$rest;
            }
        }
        foreach($split as $part){
            $row=$i;$row['importe']=economy_decimal($part['amount']);$row['aplicado']=economy_decimal($part['applied']);$row['property']=$part['scope'];$portions[]=$row;
        }
    }
    // Los gastos directos no pertenecen a un inquilino ni a un contrato. No se crean deudas ficticias.
    if(!$tenant&&economy_direct_expenses_ready($pdo)){
        $q=$pdo->query("SELECT g.*,u.nombre unidad,l.nombre ubicacion,l.id ubicacion_id FROM gastos_inmueble g JOIN unidades u ON u.id=g.unidad_id JOIN ubicaciones l ON l.id=u.ubicacion_id WHERE g.anulado=0 ORDER BY g.fecha,g.id");
        foreach($q->fetchAll() as $g){
            $scope=['key'=>'expense:'.$g['unidad_id'],'contract'=>0,'location'=>(int)$g['ubicacion_id'],'unit'=>(int)$g['unidad_id'],'label'=>$g['ubicacion'].' / '.$g['unidad'],'kind'=>'property'];
            $charges[]=['id'=>'G-'.$g['id'],'inquilino_id'=>0,'periodo'=>substr($g['fecha'],0,7),'fecha'=>$g['fecha'],'concepto'=>$g['concepto'],'importe'=>$g['importe'],'aplicado'=>'0.00','naturaleza'=>'GASTO','property'=>$scope,'direct_expense'=>true];
        }
    }
    return ['people'=>$people,'charges'=>$charges,'incomes'=>$incomes,'portions'=>$portions,'deposits'=>$deposits,'contract_aware'=>$ready];
}
function economy_property_matches(array $scope,int $location=0,int $unit=0,int $contract=0): bool {
    if($location===-1&&$scope['location']!==0)return false;
    if($location>0&&$scope['location']!==$location)return false;
    if($unit>0&&$scope['unit']!==$unit)return false;
    return !$contract||$scope['contract']===$contract;
}
function economy_property_totals(array $scope,string $from,string $to,int $location=0,int $unit=0,int $contract=0): array {
    $groups=[];
    $keyFor=static function(array $p): string {return $p['key'];};
    $make=static function(array $p): array {return ['property'=>$p,'totals'=>economy_empty_totals(),'incomes'=>[],'deposits'=>[]];};
    foreach($scope['charges'] as $c){
        $p=$c['property'];if(!economy_property_matches($p,$location,$unit,$contract)||$c['periodo']<$from||$c['periodo']>$to)continue;
        $key=$keyFor($p);if(!isset($groups[$key]))$groups[$key]=$make($p);economy_add_charge($groups[$key]['totals'],$c);
    }
    foreach($scope['portions'] as $i){
        $p=$i['property'];$month=substr($i['fecha'],0,7);if(!economy_property_matches($p,$location,$unit,$contract)||$month<$from||$month>$to)continue;
        $key=$keyFor($p);if(!isset($groups[$key]))$groups[$key]=$make($p);$groups[$key]['incomes'][]=$i;
    }
    uasort($groups,static fn($a,$b)=>strcmp($a['property']['label'],$b['property']['label'])?:($a['property']['contract']<=>$b['property']['contract']));
    return $groups;
}

/** Consolidar contratos de una misma unidad o ubicación sin sumar dos veces los ingresos. */
function economy_property_rollup(array $groups,string $level,array $labels=[]): array {
    if(!in_array($level,['location','unit'],true))throw new LogicException('Agrupación no válida.');
    $out=[];
    foreach($groups as $g){
        $p=$g['property'];$id=(int)$p[$level];
        if(!isset($out[$id]))$out[$id]=['id'=>$id,'label'=>$id?($labels[$id]??$p['label']):'Sin inmueble confirmado','totals'=>economy_empty_totals(),'incomes'=>[],'provisional'=>false];
        foreach($out[$id]['totals'] as $k=>$v)$out[$id]['totals'][$k]+=$g['totals'][$k];
        foreach($g['incomes'] as $i)$out[$id]['incomes'][]=$i;
        if(in_array($p['kind'],['legacy','unknown'],true)||$g['totals']['review'])$out[$id]['provisional']=true;
    }
    uasort($out,static fn($a,$b)=>strcmp($a['label'],$b['label']));
    return $out;
}

function economy_direct_expenses_ready(PDO $pdo): bool {
 static $ready=null;
 if($ready===null)$ready=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='gastos_inmueble'")->fetchColumn()===1;
 return $ready;
}
