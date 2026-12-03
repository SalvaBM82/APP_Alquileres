<?php
declare(strict_types=1);
require_once __DIR__.'/economy.php';
require_once __DIR__.'/contract_economy.php';

/** Propuesta determinista en céntimos. No inventa ingresos ni aplica a otros meses. */
function assisted_plan(array $charges,array $incomes,array $templates,array $protected,string $today): array {
    $plan=['classification'=>[],'rules'=>[],'payments'=>[],'skipped'=>[]];
    $months=[];$templateCandidates=[];
    usort($charges,static fn($a,$b)=>strcmp($a['periodo'],$b['periodo'])?:((int)$a['id']<=>(int)$b['id']));
    foreach($charges as $c){
        $id=(int)$c['id'];$nature=$c['naturaleza'];$templateId=(int)($c['recurrente_id']??0);
        $t=$templates[$templateId]??null;
        $amount=economy_cents($c['importe']);$applied=economy_cents($c['aplicado'])+economy_historical_amount($c);
        $period=economy_month_param($c['periodo'],'');
        if($period===''||$period>substr($today,0,7)||$c['fecha']>$today)continue;
        if($nature==='REVISAR'&&$applied===0){
            $suggest=$t&&in_array($t['naturaleza'],['COBRAR','GASTO'],true)?$t['naturaleza']:economy_suggest_nature($c['tipo'],$c['pagado_por']);
            if($suggest!=='REVISAR'){
                $nature=$suggest;
                $plan['classification'][$id]=['id'=>$id,'period'=>$period,'concept'=>$c['concepto'],'amount'=>$amount,'nature'=>$nature,'template'=>$templateId];
            }
        }
        if($t&&$t['naturaleza']==='REVISAR'){
            $suggest=economy_suggest_nature($t['tipo'],$t['pagado_por']);
            // Nunca aplicar una regla general si contradice un cargo existente de la plantilla.
            if(!isset($templateCandidates[$templateId]))$templateCandidates[$templateId]=['valid'=>$suggest!=='REVISAR','nature'=>$suggest,'concept'=>$t['concepto'],'scope'=>$t['inquilino_id']?'Inquilino':'Unidad'];
            if($nature!==$suggest)$templateCandidates[$templateId]['valid']=false;
        }
        if(!isset($months[$period]))$months[$period]=['uncertain'=>false,'links'=>[],'charges'=>[]];
        if($nature==='REVISAR'||$applied>$amount){$months[$period]['uncertain']=true;continue;}
        if($nature!=='COBRAR')continue;
        $months[$period]['links'][(int)($c['contrato_id']??0)]=true;
        if($amount>$applied)$months[$period]['charges'][$id]=['left'=>$amount-$applied,'concept'=>$c['concepto'],'type'=>economy_payment_type($c['tipo'])];
    }
    foreach($templateCandidates as $id=>$t)if($t['valid'])$plan['rules'][$id]=['id'=>$id,'nature'=>$t['nature'],'concept'=>$t['concept'],'scope'=>$t['scope']];
    usort($incomes,static fn($a,$b)=>strcmp($a['fecha'],$b['fecha'])?:((int)$a['id']<=>(int)$b['id']));
    foreach($incomes as $i){
        if($i['origen']!=='NORMAL')continue;
        $id=(int)$i['id'];$available=economy_cents($i['importe'])-economy_cents($i['aplicado']);
        if($available<=0)continue;
        $resolution=economy_income_period($i);$period=$resolution['period'];
        $types=economy_payment_types($i['concepto']);
        $reason='';
        if(isset($protected[$id]))$reason='Recibo emitido';
        elseif($i['fecha']>$today)$reason='Fecha futura';
        elseif($resolution['conflict']&&economy_cents($i['aplicado'])>0)$reason='El concepto contradice el mes guardado y ya hay aplicaciones; revisar manualmente';
        elseif($period==='')$reason=$resolution['source'];
        elseif(!isset($months[$period]))$reason='No hay cargos de ese mes';
        elseif($months[$period]['uncertain'])$reason='Hay cargos sin clasificar o inconsistentes en ese mes';
        elseif(count($months[$period]['links'])>1)$reason='Más de un contrato o vinculación ambigua en ese mes';
        if($reason!==''){$plan['skipped'][]=['id'=>$id,'date'=>$i['fecha'],'concept'=>$i['concepto'],'available'=>$available,'period'=>$period,'reason'=>$reason];continue;}
        $left=$available;$items=[];
        foreach($months[$period]['charges'] as $cid=>&$c){
            if($types&&!in_array($c['type'],$types,true))continue;
            $part=min($left,$c['left']);if($part<=0)continue;
            $items[$cid]=['amount'=>$part,'concept'=>$c['concept']];$c['left']-=$part;$left-=$part;
            if(!$left)break;
        }unset($c);
        if($items)$plan['payments'][$id]=['id'=>$id,'date'=>$i['fecha'],'concept'=>$i['concepto'],'period'=>$period,'source'=>$resolution['source'],'conflict'=>$resolution['conflict'],'previously_applied'=>economy_cents($i['aplicado']),'available'=>$available,'applied'=>$available-$left,'left'=>$left,'items'=>$items];
        else $plan['skipped'][]=['id'=>$id,'date'=>$i['fecha'],'concept'=>$i['concepto'],'available'=>$available,'period'=>$period,'reason'=>'No hay deuda del concepto disponible en ese mes'];
    }
    return $plan;
}
function assisted_load(PDO $pdo,int $tenant,bool $lock=false,int $onlyIncome=0): array {
    if($lock){
        economy_lock_tenant($pdo,$tenant);
        foreach(['cargos','ingresos'] as $table){$q=$pdo->prepare("SELECT id FROM $table WHERE inquilino_id=? ORDER BY id FOR UPDATE");$q->execute([$tenant]);$q->fetchAll();}
        // Bloquear plantillas antes de confirmar sus reglas.
        if(economy_rules_ready($pdo)){$q=$pdo->prepare('SELECT r.id FROM cargos_recurrentes r WHERE r.id IN (SELECT c.recurrente_id FROM cargos c WHERE c.inquilino_id=?) ORDER BY r.id FOR UPDATE');$q->execute([$tenant]);$q->fetchAll();}
    }
    $linked=contract_economy_ready($pdo);
    $q=$pdo->prepare('SELECT c.*,'.($linked?'COALESCE(cc.contrato_id,0)':'0').' contrato_id FROM ('.economy_charge_sql().') c'.($linked?' LEFT JOIN contrato_cargos cc ON cc.cargo_id=c.id':'').' WHERE c.inquilino_id=? ORDER BY c.periodo,c.id');$q->execute([$tenant]);$charges=$q->fetchAll();
    $q=$pdo->prepare(economy_income_sql()." WHERE i.inquilino_id=? AND i.origen='NORMAL' ORDER BY i.fecha,i.id");$q->execute([$tenant]);$incomes=$q->fetchAll();if($onlyIncome)$incomes=array_values(array_filter($incomes,static fn($i)=>(int)$i['id']===$onlyIncome));
    $templates=[];
    if(economy_rules_ready($pdo)){
        $q=$pdo->prepare("SELECT r.*,COALESCE(k.naturaleza,'REVISAR') naturaleza FROM cargos_recurrentes r LEFT JOIN recurrentes_clasificacion k ON k.recurrente_id=r.id WHERE r.id IN (SELECT c.recurrente_id FROM cargos c WHERE c.inquilino_id=?) ORDER BY r.id");$q->execute([$tenant]);foreach($q->fetchAll() as $t)$templates[(int)$t['id']]=$t;
        // Una plantilla de unidad puede tener cargos de otros inquilinos. No sugerir una regla que contradiga su historial ya clasificado.
        $q=$pdo->prepare("SELECT DISTINCT c.recurrente_id,k.naturaleza FROM cargos c JOIN cargos_clasificacion k ON k.cargo_id=c.id WHERE c.recurrente_id IN (SELECT r.recurrente_id FROM cargos r WHERE r.inquilino_id=?)");$q->execute([$tenant]);foreach($q->fetchAll() as $r){$id=(int)$r['recurrente_id'];if(isset($templates[$id])&&$r['naturaleza']!==economy_suggest_nature($templates[$id]['tipo'],$templates[$id]['pagado_por']))$templates[$id]['rule_conflict']=true;}
    }
    require_once __DIR__.'/management.php';$protected=[];
    if(management_ready($pdo)){$q=$pdo->prepare("SELECT DISTINCT r.movimiento_id FROM recibos r JOIN ingresos i ON i.id=r.movimiento_id WHERE r.tipo='INGRESO' AND r.anulado=0 AND i.inquilino_id=?");$q->execute([$tenant]);$protected=array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN),true);}
    $plan=assisted_plan($charges,$incomes,$templates,$protected,date('Y-m-d'));
    foreach($templates as $id=>$t)if(!empty($t['rule_conflict']))unset($plan['rules'][$id]);
    return $plan;
}
function assisted_fingerprint(array $plan): string {return hash('sha256',json_encode($plan,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
function assisted_confirm(PDO $pdo,int $tenant,array $plan,bool $payments,bool $rules,int $actor): void {
    foreach(['COBRAR','GASTO'] as $nature){$ids=[];foreach($plan['classification'] as $c)if($c['nature']===$nature)$ids[]=$c['id'];if($ids)economy_classify($pdo,$tenant,$ids,$nature,$actor);}
    if($rules){
        $q=$pdo->prepare('INSERT INTO recurrentes_clasificacion(recurrente_id,naturaleza,usuario_id) VALUES(?,?,?)');
        foreach($plan['rules'] as $r)$q->execute([$r['id'],$r['nature'],$actor]);
    }
    if($payments)foreach($plan['payments'] as $i){
        $amounts=[];foreach($i['items'] as $id=>$item)$amounts[$id]=$item['amount'];
        economy_apply($pdo,$tenant,$i['id'],$amounts,$actor);
        // Solo una mensualidad confirmada de un ingreso que no tenía aplicaciones previas.
        if(!$i['previously_applied'])$pdo->prepare("UPDATE ingresos SET periodo_alquiler=? WHERE id=? AND origen='NORMAL'")->execute([$i['period'],$i['id']]);
    }
}


/** Registro de ingreso nuevo: una sola transacción, nunca concilia otros ingresos. */
function assisted_apply_new_income(PDO $pdo,int $tenant,int $income,string $period,int $actor): int {
    $plan=assisted_load($pdo,$tenant,true,$income);
    $payment=$plan['payments'][$income]??null;
    if(!$payment||$payment['period']!==$period||$payment['conflict'])return 0;
    $plan['classification']=array_filter($plan['classification'],static fn($c)=>$c['period']===$period);
    assisted_confirm($pdo,$tenant,$plan,true,false,$actor);
    return $payment['applied'];
}


/** La revisión de una mensualidad no confirma movimientos de otros periodos. */
function assisted_scope(array $plan,int $year,int $month,bool $history): array {
    if($history)return $plan;
    $matches=static fn(array $r):bool=>$month?($r['period']??'')===sprintf('%04d-%02d',$year,$month):substr($r['period']??'',0,4)===(string)$year;
    $plan['classification']=array_filter($plan['classification'],$matches);
    $plan['payments']=array_filter($plan['payments'],$matches);
    $plan['skipped']=array_values(array_filter($plan['skipped'],static fn($r)=>empty($r['period'])||$matches($r)));
    $ids=array_fill_keys(array_column($plan['classification'],'template'),true);
    $plan['rules']=array_filter($plan['rules'],static fn($r)=>isset($ids[$r['id']]));
    return $plan;
}
