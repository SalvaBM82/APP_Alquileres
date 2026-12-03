<?php
declare(strict_types=1);
require_once __DIR__.'/economy.php';
require_once __DIR__.'/contract_economy.php';
require_once __DIR__.'/economy_properties.php';

/** Classification for reporting only. Never changes the accounting records. */
function profit_kind(string $type,string $concept): string {
    $type=economy_payment_type($type);
    $words=strtolower(trim($type.' '.$concept));
    $rent=$type==='alquiler'||preg_match('/\b(alquiler|renta)\b/u',$words);
    $service=in_array($type,['basura','internet','luz','agua','gas','suministros','servicios'],true)
        ||preg_match('/\b(agua|luz|electricidad|internet|fibra|basura|gas|suministros?|servicios)\b/u',$words);
    if($rent&&$service)return 'other';
    if($rent)return 'rent';
    if($service)return 'service';
    return 'other';
}
function profit_empty(): array {
    return array_fill_keys(['rent','service','other','rent_concept','service_concept','own_registered','own_paid','service_registered','service_paid','review','unknown_income','unknown_expense','provisional_income','provisional_expense','historical'],0);
}
function profit_unknown(): array {
    return ['key'=>'unknown','contract'=>0,'location'=>0,'unit'=>0,'label'=>'Sin inmueble confirmado','kind'=>'unknown'];
}
function profit_event(string $month,array $property,string $field,int $amount): array {
    return ['month'=>$month,'property'=>$property,'field'=>$field,'amount'=>$amount];
}
/** Split each receipt exactly once, using its applications, then its unallocated remainder.
 * Explicit concepts on unallocated money are provisional. Mixed or conflicting concepts
 * are kept outside rent and services until reviewed. Deposits are never ordinary income.
 */
function profit_income_events(array $i,array $links,array $charges,array $portions): array {
    if($i['origen']!=='NORMAL')return [];
    $month=substr($i['fecha'],0,7);$amount=economy_cents($i['importe']);$applied=economy_cents($i['aplicado']);
    $sum=0;foreach($links as $a)$sum+=economy_cents($a['importe']);
    if($sum!==$applied||$sum>$amount)return [profit_event($month,profit_unknown(),'other',$amount)];
    $events=[];$hint=profit_kind('',(string)$i['concepto']);
    foreach($links as $a){
        $c=$charges[(int)$a['cargo_id']]??null;$scope=$c['property']??profit_unknown();
        $kind=$c&&$c['naturaleza']==='COBRAR'?profit_kind((string)$c['tipo'],(string)$c['concepto']):'other';
        if($hint!=='other'&&$hint!==$kind)$kind='other';
        $events[]=profit_event($month,$scope,$kind,economy_cents($a['importe']));
    }
    $rest=$amount-$sum;
    if(!$rest)return $events;
    $unallocated=[];$restSum=0;
    foreach($portions as $p){
        $n=economy_cents($p['importe'])-economy_cents($p['aplicado']);
        if($n>0){$restSum+=$n;$unallocated[]=[$p['property'],$n];}
    }
    if($restSum!==$rest)$unallocated=[[profit_unknown(),$rest]];
    foreach($unallocated as [$scope,$n]){
        // A remaining balance after applying an income is not automatically rental revenue.
        $kind=$sum>0?'other':$hint;
        $events[]=profit_event($month,$scope,$kind,$n);
        if($kind!=='other')$events[]=profit_event($month,$scope,$kind.'_concept',$n);
    }
    return $events;
}
/** Expenses are counted once, at their recorded month. Paid status is not a bank date. */
function profit_expense_events(array $c,bool $paid): array {
    $month=substr($c['fecha'],0,7);$p=$c['property'];$n=economy_cents($c['importe']);
    if($c['naturaleza']==='REVISAR')return [profit_event($month,$p,'review',$n)];
    if($c['naturaleza']!=='GASTO')return [];
    $kind=profit_kind((string)($c['tipo']??''),(string)$c['concepto'])==='service'?'service':'own';
    $events=[profit_event($month,$p,$kind.'_registered',$n)];
    if($paid)$events[]=profit_event($month,$p,$kind.'_paid',$n);
    return $events;
}
function profit_add(array &$t,array $event): void {
    $k=$event['field'];$n=$event['amount'];$t[$k]+=$n;
    $kind=$event['property']['kind'];
    if(in_array($k,['rent','service','other'],true)){
        if($kind==='unknown')$t['unknown_income']+=$n;
        elseif($kind==='legacy')$t['provisional_income']+=$n;
    }
    if(in_array($k,['own_registered','service_registered'],true)){
        if($kind==='unknown')$t['unknown_expense']+=$n;
        elseif($kind==='legacy')$t['provisional_expense']+=$n;
    }
}
function profit_results(array $t,string $basis='registered'): array {
    $basis=$basis==='paid'?'paid':'registered';
    $own=$t['own_'.$basis];$service=$t['service_'.$basis];
    return ['income'=>$t['rent']+$t['service']+$t['other'],'expense'=>$own+$service,'rent_result'=>$t['rent']-$own,'service_result'=>$t['service']-$service,'total'=>$t['rent']+$t['service']+$t['other']-$own-$service,'margin'=>$t['rent']>0?100*($t['rent']-$own)/$t['rent']:null];
}
function profit_load(PDO $pdo): array {
    $scope=economy_property_scope($pdo);
    $charges=[];foreach($scope['charges'] as $c)if(empty($c['direct_expense']))$charges[(int)$c['id']]=$c;
    $links=[];foreach($pdo->query('SELECT ingreso_id,cargo_id,importe FROM ingresos_aplicaciones ORDER BY id')->fetchAll() as $a)$links[(int)$a['ingreso_id']][]=$a;
    $portions=[];foreach($scope['portions'] as $p)$portions[(int)$p['id']][]=$p;
    $events=[];
    foreach($scope['incomes'] as $i)foreach(profit_income_events($i,$links[(int)$i['id']]??[],$charges,$portions[(int)$i['id']]??[]) as $event)$events[]=$event;
    $paid=[];
    if(economy_direct_expenses_ready($pdo)){
        foreach($pdo->query('SELECT id,pagado FROM gastos_inmueble WHERE anulado=0')->fetchAll() as $g)$paid['G-'.$g['id']]=(bool)$g['pagado'];
    }
    foreach($scope['charges'] as $c){
        $isPaid=!empty($c['direct_expense'])?($paid[$c['id']]??false):(($c['estado_pago']??'')==='PAGADO');
        foreach(profit_expense_events($c,$isPaid) as $event)$events[]=$event;
        if($c['naturaleza']==='COBRAR'&&economy_historical_amount($c)>0)$events[]=profit_event($c['periodo'],$c['property'],'historical',economy_historical_amount($c));
    }
    return $events;
}
function profit_report(array $events,int $year,int $month,int $location): array {
    $total=profit_empty();$months=[];$properties=[];
    for($m=1;$m<=12;$m++)if(!$month||$m===$month)$months[sprintf('%04d-%02d',$year,$m)]=profit_empty();
    foreach($events as $e){
        $p=$e['property'];$m=$e['month'];
        if(!isset($months[$m])||!economy_property_matches($p,$location))continue;
        profit_add($total,$e);profit_add($months[$m],$e);
        $id=(int)$p['location'];if(!isset($properties[$id]))$properties[$id]=profit_empty();
        profit_add($properties[$id],$e);
    }
    return ['total'=>$total,'months'=>$months,'properties'=>$properties];
}
