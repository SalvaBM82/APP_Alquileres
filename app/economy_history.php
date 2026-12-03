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
        // Historical recognition is more conservative than the ordinary assisted workflow.
        // Do not guess receipt month for payments lacking an explicit reference.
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
