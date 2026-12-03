<?php
declare(strict_types=1);
require_once __DIR__.'/economy_assisted.php';
require_once __DIR__.'/management.php';

/** Solo propone confirmar marcas antiguas sin aplicaciones ni dinero pendiente de asignar.
 * Nunca crea ingresos ni modifica los importes originales.
 */
function history_candidates(array $charges,array $incomes,array $plan,string $today): array {
    $available=0;$allocated=[];
    foreach($incomes as $i)if(in_array($i['origen'],['NORMAL','COMPENSACION_DEUDA'],true)){
        $available+=max(0,economy_cents($i['importe'])-economy_cents($i['aplicado'])-($plan['payments'][(int)$i['id']]['applied']??0));
    }
    foreach($plan['payments'] as $p)foreach($p['items'] as $id=>$item)$allocated[$id]=($allocated[$id]??0)+$item['amount'];
    $candidates=[];$blocked=[];
    foreach($charges as $c){
        $id=(int)$c['id'];$nature=$plan['classification'][$id]['nature']??$c['naturaleza'];
        if($nature!=='COBRAR'||($c['estado_pago']??'')!=='PAGADO'||economy_historical_amount($c)||economy_cents($c['aplicado'])>0||($allocated[$id]??0)>0)continue;
        if(!economy_month_param($c['periodo'],'')||$c['periodo']>substr($today,0,7)||$c['fecha']>$today||(!empty($c['fecha_pago'])&&$c['fecha_pago']>$today))continue;
        $amount=economy_cents($c['importe']);if(!$amount)continue;
        $row=['id'=>$id,'period'=>$c['periodo'],'concept'=>$c['concepto'],'amount'=>$amount,'payment_date'=>$c['fecha_pago']??null];
        if($available>0)$blocked[$id]=$row;else $candidates[$id]=$row;
    }
    return ['candidates'=>$candidates,'blocked'=>$blocked,'available'=>$available];
}
function history_load(PDO $pdo,bool $lock=false): array {
    $people=$pdo->query('SELECT id,nombre,estado FROM inquilinos ORDER BY id'.($lock?' FOR UPDATE':''))->fetchAll();
    if($lock){
        // Lock all existing movements before establishing a consistent read snapshot.
        foreach(['cargos','ingresos'] as $table)$pdo->query("SELECT id FROM $table ORDER BY id FOR UPDATE")->fetchAll();
        if(economy_rules_ready($pdo))$pdo->query('SELECT id FROM cargos_recurrentes ORDER BY id FOR UPDATE')->fetchAll();
    }
    $out=[];
    foreach($people as $t){
        $id=(int)$t['id'];$plan=assisted_load($pdo,$id,$lock);
        // A date-based proposed month is shown as such; confirmation is always explicit.
        $q=$pdo->prepare(economy_charge_sql().' WHERE c.inquilino_id=? ORDER BY periodo,c.id');$q->execute([$id]);$charges=$q->fetchAll();
        $q=$pdo->prepare(economy_income_sql().' WHERE i.inquilino_id=? ORDER BY i.fecha,i.id');$q->execute([$id]);$incomes=$q->fetchAll();
        // Keep proposed allocations visible, including the original month and its source.
        $history=history_candidates($charges,$incomes,$plan,date('Y-m-d'));
        $classified=count($plan['classification']);$payments=count($plan['payments']);
        $review=0;foreach($charges as $c)if($c['naturaleza']==='REVISAR'&&!isset($plan['classification'][(int)$c['id']]))$review++;
        if($classified||$payments||$history['candidates']||$history['blocked']||$plan['skipped']||$review){
            $out[$id]=['tenant'=>$t,'plan'=>$plan,'history'=>$history,'review'=>$review];
        }
    }
    return $out;
}
function history_fingerprint(array $rows): string {return hash('sha256',json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
function history_confirm(PDO $pdo,array $rows,array $chosen,int $actor): array {
    if(!$pdo->inTransaction())throw new LogicException('Se requiere una transacción.');
    $counts=['classified'=>0,'payments'=>0,'historical'=>0];
    $q=$pdo->prepare('INSERT INTO cargos_pagos_historicos(cargo_id,importe,usuario_id,motivo) VALUES(?,?,?,?)');
    foreach($rows as $id=>$row){
        $plan=$row['plan'];
        assisted_confirm($pdo,(int)$id,$plan,true,false,$actor);
        $counts['classified']+=count($plan['classification']);$counts['payments']+=count($plan['payments']);
        foreach($row['history']['candidates'] as $cid=>$c){
            if(!isset($chosen[$cid]))continue;
            economy_lock_record($pdo,'cargos',(int)$cid);economy_assert_unallocated($pdo,'cargos',(int)$cid);
            $check=$pdo->prepare(economy_charge_sql().' WHERE c.id=? AND c.inquilino_id=?');$check->execute([$cid,$id]);$fresh=$check->fetch();
            if(!$fresh||$fresh['naturaleza']!=='COBRAR'||$fresh['estado_pago']!=='PAGADO'||economy_cents($fresh['importe'])!==$c['amount']||economy_cents($fresh['aplicado'])!==0)throw new RuntimeException('Un cargo histórico ha cambiado; vuelve a analizar.');
            $q->execute([$cid,economy_decimal($c['amount']),$actor,'Marca antigua de pagado, confirmada expresamente por el administrador']);
            management_audit($pdo,'pagos_historicos',$cid,'confirmar',null,$c);$counts['historical']++;
        }
        if($plan['classification']||$plan['payments'])management_audit($pdo,'regularizacion',$id,'conciliar',null,['clasificados'=>array_keys($plan['classification']),'ingresos'=>array_keys($plan['payments'])]);
    }
    return $counts;
}
function history_revoke(PDO $pdo,int $id,string $reason): void {
    $q=$pdo->prepare('SELECT inquilino_id FROM cargos WHERE id=?');$q->execute([$id]);$tenant=(int)$q->fetchColumn();if(!$tenant)throw new RuntimeException('Cargo no encontrado.');
    economy_lock_tenant($pdo,$tenant);economy_lock_record($pdo,'cargos',$id);
    $q=$pdo->prepare('SELECT * FROM cargos_pagos_historicos WHERE cargo_id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();if(!$old)throw new RuntimeException('Reconocimiento no encontrado.');
    $pdo->prepare('DELETE FROM cargos_pagos_historicos WHERE cargo_id=?')->execute([$id]);
    economy_sync_charge_payment($pdo,$id);
    management_audit($pdo,'pagos_historicos',$id,'retirar',$old,['motivo'=>$reason]);
}


/** Cierre expresamente confirmado de un antiguo inquilino: solo el saldo residual.
 * No modifica ingresos ya aplicados, ni reconoce gastos del propietario como cobros.
 */
function history_close_rows(array $charges,array $plan,string $today): array {
    $allocated=[];
    foreach($plan['payments'] as $p)foreach($p['items'] as $id=>$item)$allocated[$id]=($allocated[$id]??0)+$item['amount'];
    $rows=[];
    foreach($charges as $c){
        $id=(int)$c['id'];$nature=$plan['classification'][$id]['nature']??$c['naturaleza'];
        if($nature==='GASTO')continue;
        $amount=economy_cents($c['importe']);$applied=economy_cents($c['aplicado']);$historical=economy_historical_amount($c);
        $proposed=$allocated[$id]??0;$left=$amount-$applied-$historical-$proposed;
        if($left<0)throw new RuntimeException('Hay un cargo con exceso de aplicaciones. Rectifícalo antes del cierre.');
        if($left===0&&$nature!=='REVISAR')continue;
        $period=economy_month_param($c['periodo'],'');
        $eligible=$period!==''&&$period<=substr($today,0,7)&&$c['fecha']<=$today&&$historical===0;
        $rows[$id]=['id'=>$id,'period'=>$c['periodo'],'date'=>$c['fecha'],'concept'=>$c['concepto'],'type'=>$c['tipo'],'payer'=>$c['pagado_por'],'nature'=>$nature,'original_nature'=>$c['naturaleza'],'state'=>$c['estado_pago'],'payment_date'=>$c['fecha_pago']??null,'amount'=>$amount,'applied'=>$applied,'proposed'=>$proposed,'historical'=>$historical,'left'=>$left,'eligible'=>$eligible];
    }
    return $rows;
}
function history_close_ids($raw): array {
    if(!is_array($raw)||count($raw)>500)throw new RuntimeException('Selección de inquilinos no válida.');
    $ids=[];
    foreach($raw as $id){
        if(!is_string($id)||!ctype_digit($id)||(int)$id<=0)throw new RuntimeException('Selección de inquilinos no válida.');
        $ids[(int)$id]=(int)$id;
    }
    sort($ids,SORT_NUMERIC);return $ids;
}
function history_close_load(PDO $pdo,array $ids,bool $lock=false): array {
    if(!$ids)return [];
    $people=[];$q=$pdo->prepare('SELECT id,nombre,estado,fecha_salida FROM inquilinos WHERE id=?'.($lock?' FOR UPDATE':''));
    foreach($ids as $id){
        $q->execute([$id]);$t=$q->fetch();
        if(!$t||$t['estado']!=='INACTIVO')throw new RuntimeException('Solo se permite cerrar inquilinos inactivos.');
        $people[$id]=$t;
    }
    $today=date('Y-m-d');$linked=contract_economy_ready($pdo);
    foreach($ids as $id){
        if($linked){
            $q=$pdo->prepare('SELECT id,fecha_salida FROM contratos WHERE inquilino_id=? ORDER BY id'.($lock?' FOR UPDATE':''));
            $q->execute([$id]);foreach($q->fetchAll() as $contract)if(empty($contract['fecha_salida'])||$contract['fecha_salida']>=$today)throw new RuntimeException('Hay un contrato sin finalizar de '.$people[$id]['nombre'].'. Revisa el contrato antes del cierre.');
        }
        if($lock)foreach(['cargos','ingresos'] as $table){
            $q=$pdo->prepare("SELECT id FROM $table WHERE inquilino_id=? ORDER BY id FOR UPDATE");$q->execute([$id]);$q->fetchAll();
        }
    }
    $out=[];
    foreach($people as $id=>$t){
        $plan=assisted_load($pdo,$id,$lock);
        $q=$pdo->prepare(economy_charge_sql().' WHERE c.inquilino_id=? ORDER BY periodo,c.id');$q->execute([$id]);$charges=$q->fetchAll();
        $q=$pdo->prepare(economy_income_sql().' WHERE i.inquilino_id=? ORDER BY i.fecha,i.id');$q->execute([$id]);$incomes=$q->fetchAll();
        $left=0;foreach($incomes as $i)if(in_array($i['origen'],['NORMAL','COMPENSACION_DEUDA'],true))$left+=max(0,economy_cents($i['importe'])-economy_cents($i['aplicado'])-($plan['payments'][(int)$i['id']]['applied']??0));
        $out[$id]=['tenant'=>$t,'plan'=>$plan,'rows'=>history_close_rows($charges,$plan,$today),'available'=>$left];
    }
    return $out;
}
function history_close_confirm(PDO $pdo,array $preview,array $choices,int $actor,string $reason): array {
    if(!$pdo->inTransaction())throw new LogicException('Se requiere una transacción.');
    $unknown=[];
    foreach($preview as $row)foreach($row['rows'] as $c)if($c['eligible']&&$c['nature']==='REVISAR')$unknown[$c['id']]=true;
    foreach($choices as $id=>$nature)if(!isset($unknown[$id])||!is_string($nature)||!in_array($nature,['COBRAR','GASTO','REVISAR'],true))throw new RuntimeException('Clasificación no válida. Vuelve a analizar.');
    $counts=['payments'=>0,'historical'=>0,'amount'=>0,'review'=>0];
    $insert=$pdo->prepare('INSERT INTO cargos_pagos_historicos(cargo_id,importe,usuario_id,motivo) VALUES(?,?,?,?)');
    foreach($preview as $id=>$row){
        // El estado se ha bloqueado y comprobado en history_close_load.
        assisted_confirm($pdo,(int)$id,$row['plan'],true,false,$actor);
        $counts['payments']+=count($row['plan']['payments']);
        foreach($row['rows'] as $cid=>$c){
            if(!$c['eligible']){$counts['review']++;continue;}
            $nature=$c['nature'];
            if($nature==='REVISAR'){
                $nature=$choices[$cid]??'REVISAR';
                if($nature==='REVISAR'){$counts['review']++;continue;}
                economy_classify($pdo,(int)$id,[(int)$cid],$nature,$actor);
                management_audit($pdo,'cargos_clasificacion',$cid,'regularizar',['naturaleza'=>'REVISAR'],['naturaleza'=>$nature]);
            }
            if($nature==='GASTO'||!$c['left'])continue;
            economy_lock_record($pdo,'cargos',(int)$cid);
            economy_historical_guard($pdo,(int)$cid);
            $q=$pdo->prepare(economy_charge_sql().' WHERE c.id=? AND c.inquilino_id=?');$q->execute([$cid,$id]);$fresh=$q->fetch();
            if(!$fresh||$fresh['naturaleza']!=='COBRAR'||economy_historical_amount($fresh)!==0||economy_charge_pending($fresh)!==$c['left'])throw new RuntimeException('El saldo ha cambiado. Repite el análisis.');
            $insert->execute([$cid,economy_decimal($c['left']),$actor,$reason]);
            // No inventar fecha de cobro: conservar solo la que ya constaba.
            $pdo->prepare("UPDATE cargos SET estado_pago='PAGADO',fecha_pago=? WHERE id=?")->execute([$c['payment_date']?:null,$cid]);
            management_audit($pdo,'pagos_historicos',$cid,'confirmar_cierre',['estado_pago'=>$fresh['estado_pago'],'aplicado'=>$fresh['aplicado']],['importe'=>economy_decimal($c['left']),'motivo'=>$reason]);
            $counts['historical']++;$counts['amount']+=$c['left'];
        }
        management_audit($pdo,'regularizacion',$id,'cierre_inactivo',null,['clasificados'=>array_keys($row['plan']['classification']),'ingresos'=>array_keys($row['plan']['payments']),'motivo'=>$reason]);
    }
    return $counts;
}
