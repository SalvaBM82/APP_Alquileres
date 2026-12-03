<?php
declare(strict_types=1);

/** Los estados históricos de cargo no equivalen a dinero recibido. */
function economy_ready(PDO $pdo): bool {
    static $ready=null;
    if($ready===null) $ready=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('cargos_clasificacion','ingresos_aplicaciones')")->fetchColumn()===2;
    return $ready;
}
function economy_cents($value): int {
    $s=trim((string)$value);
    if(!preg_match('/^\d{1,8}(?:[.,]\d{1,2})?$/D',$s)) throw new RuntimeException('Introduce un importe válido con un máximo de dos decimales.');
    $parts=explode('.',str_replace(',','.',$s));
    return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
}
function economy_decimal(int $c): string {return sprintf('%d.%02d',intdiv($c,100),$c%100);}
function economy_lock_tenant(PDO $pdo,int $id): void {
    $q=$pdo->prepare('SELECT id FROM inquilinos WHERE id=? FOR UPDATE');
    $q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('Inquilino no encontrado.');
}
function economy_lock_record(PDO $pdo,string $table,int $id): void {
    if(!in_array($table,['cargos','ingresos'],true))throw new LogicException('Tabla no válida.');
    $q=$pdo->prepare("SELECT id FROM $table WHERE id=? FOR UPDATE");$q->execute([$id]);
    if(!$q->fetchColumn())throw new RuntimeException('Movimiento no encontrado.');
}
function economy_receipt_guard(PDO $pdo,string $type,int $id): void {
    require_once __DIR__.'/management.php';
    if(!management_ready($pdo))return;
    $q=$pdo->prepare('SELECT id FROM recibos WHERE tipo=? AND movimiento_id=? AND anulado=0 LIMIT 1 FOR UPDATE');$q->execute([$type,$id]);
    if($q->fetchColumn())throw new RuntimeException('Este movimiento tiene un recibo activo. Anula el recibo con motivo antes de rectificar sus datos.');
}
function economy_assert_unallocated(PDO $pdo,string $table,int $id): void {
    if(!economy_ready($pdo)||!$id)return;
    economy_lock_record($pdo,$table,$id);
    if($table==='ingresos')economy_receipt_guard($pdo,'INGRESO',$id);else economy_historical_guard($pdo,$id);
    $column=$table==='cargos'?'cargo_id':'ingreso_id';
    $q=$pdo->prepare("SELECT id FROM ingresos_aplicaciones WHERE $column=? LIMIT 1 FOR UPDATE");
    $q->execute([$id]);if($q->fetchColumn())throw new RuntimeException('El movimiento tiene cobros conciliados. Desvincúlalos primero en Control de cobros.');
}
function economy_historical_ready(?PDO $connection=null): bool {
    $connection=$connection??($GLOBALS['pdo']??null);
    if(!$connection instanceof PDO)return false;
    static $ready=null;
    if($ready===null)$ready=(int)$connection->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cargos_pagos_historicos'")->fetchColumn()===1;
    return $ready;
}
function economy_historical_amount(array $c): int {return economy_cents($c['historico']??'0');}
function economy_charge_pending(array $c): int {return economy_cents($c['importe'])-economy_cents($c['aplicado']??'0')-economy_historical_amount($c);}
function economy_historical_guard(PDO $pdo,int $id): void {
    if(!economy_historical_ready($pdo))return;
    $q=$pdo->prepare('SELECT cargo_id FROM cargos_pagos_historicos WHERE cargo_id=? FOR UPDATE');$q->execute([$id]);
    if($q->fetchColumn())throw new RuntimeException('Este cargo tiene un pago histórico confirmado. Retira el reconocimiento en Regularización histórica antes de modificarlo o aplicarle un ingreso.');
}
function economy_charge_sql(): string {
    $historical=economy_historical_ready();
    return "SELECT c.*,COALESCE(k.naturaleza,'REVISAR') naturaleza,COALESCE(a.total,0) aplicado,".($historical?'COALESCE(h.importe,0)':'0')." historico,COALESCE(NULLIF(c.mes,''),DATE_FORMAT(c.fecha,'%Y-%m')) periodo FROM cargos c LEFT JOIN cargos_clasificacion k ON k.cargo_id=c.id LEFT JOIN (SELECT cargo_id,SUM(importe) total FROM ingresos_aplicaciones GROUP BY cargo_id)a ON a.cargo_id=c.id".($historical?' LEFT JOIN cargos_pagos_historicos h ON h.cargo_id=c.id':'');
}
function economy_income_sql(): string {
    return "SELECT i.*,COALESCE(a.total,0) aplicado FROM ingresos i LEFT JOIN (SELECT ingreso_id,SUM(importe) total FROM ingresos_aplicaciones GROUP BY ingreso_id)a ON a.ingreso_id=i.id";
}
function economy_classify(PDO $pdo,int $tenant,array $ids,string $nature,int $user): void {
    if(!in_array($nature,['COBRAR','GASTO','REVISAR'],true)||!$ids)throw new RuntimeException('Selecciona cargos y una clasificación.');
    $q=$pdo->prepare('SELECT inquilino_id FROM cargos WHERE id=? FOR UPDATE');
    $check=$pdo->prepare('SELECT id FROM ingresos_aplicaciones WHERE cargo_id=? LIMIT 1 FOR UPDATE');
    foreach(array_unique(array_map('intval',$ids)) as $id){
        $q->execute([$id]);if((int)$q->fetchColumn()!==$tenant)throw new RuntimeException('Cargo ajeno al inquilino seleccionado.');
        if($nature!=='COBRAR')economy_historical_guard($pdo,$id);
        $check->execute([$id]);
        if($check->fetchColumn()&&$nature!=='COBRAR')throw new RuntimeException('Desvincula los cobros antes de reclasificar este cargo.');
        if($nature==='REVISAR')$pdo->prepare('DELETE FROM cargos_clasificacion WHERE cargo_id=?')->execute([$id]);
        else $pdo->prepare('INSERT INTO cargos_clasificacion(cargo_id,naturaleza,usuario_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE naturaleza=VALUES(naturaleza),usuario_id=VALUES(usuario_id)')->execute([$id,$nature,$user]);
    }
}
function economy_apply(PDO $pdo,int $tenant,int $income,array $amounts,int $user): void {
    $q=$pdo->prepare("SELECT * FROM ingresos WHERE id=? AND inquilino_id=? AND origen IN ('NORMAL','COMPENSACION_DEUDA') FOR UPDATE");
    $q->execute([$income,$tenant]);$i=$q->fetch();if(!$i)throw new RuntimeException('Ingreso no válido para conciliación.');
    economy_receipt_guard($pdo,'INGRESO',$income);
    $sumI=$pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM ingresos_aplicaciones WHERE ingreso_id=?');
    $sumI->execute([$income]);$available=economy_cents($i['importe'])-economy_cents($sumI->fetchColumn());
    $chargeQ=$pdo->prepare("SELECT c.importe,k.naturaleza FROM cargos c LEFT JOIN cargos_clasificacion k ON k.cargo_id=c.id WHERE c.id=? AND c.inquilino_id=? FOR UPDATE");
    $sumC=$pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM ingresos_aplicaciones WHERE cargo_id=?');
    $insert=$pdo->prepare('INSERT INTO ingresos_aplicaciones(ingreso_id,cargo_id,importe,usuario_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE importe=importe+VALUES(importe),usuario_id=VALUES(usuario_id)');
    foreach($amounts as $id=>$cents){
        $id=(int)$id;if($cents<=0)continue;
        if($cents>$available)throw new RuntimeException('Las aplicaciones superan el importe disponible del cobro.');
        $chargeQ->execute([$id,$tenant]);$c=$chargeQ->fetch();
        if($i['origen']==='COMPENSACION_DEUDA'&&function_exists('contract_economy_ready')&&contract_economy_ready($pdo)){
            $fContract=contract_movement_id($pdo,'fianzas',(int)$i['fianza_id']);$cContract=contract_movement_id($pdo,'cargos',$id);
            if($fContract!==$cContract)throw new RuntimeException('Una compensación de fianza solo se aplica a cargos del mismo contrato.');
        }
        if(!$c||$c['naturaleza']!=='COBRAR')throw new RuntimeException('Solo se pueden conciliar cargos clasificados como deuda del mismo inquilino.');
        economy_historical_guard($pdo,$id);
        $sumC->execute([$id]);$due=economy_cents($c['importe'])-economy_cents($sumC->fetchColumn());
        if($cents>$due)throw new RuntimeException('El importe supera la deuda pendiente del cargo.');
        $insert->execute([$income,$id,economy_decimal($cents),$user]);$available-=$cents;
        economy_sync_charge_payment($pdo,$id);
    }
}
/** Liquidación conciliada: no interpreta el estado manual como un cobro. */
function economy_deposit_plan(PDO $pdo,int $tenant,int $deposit,int $damage,int $contract=0): array {
    economy_lock_tenant($pdo,$tenant);
    $q=$pdo->prepare('SELECT id FROM cargos WHERE inquilino_id=? ORDER BY id FOR UPDATE');$q->execute([$tenant]);$q->fetchAll();
    $q=$pdo->prepare('SELECT id FROM ingresos WHERE inquilino_id=? ORDER BY id FOR UPDATE');$q->execute([$tenant]);$q->fetchAll();
    $q=$pdo->prepare(economy_charge_sql().' WHERE c.inquilino_id=? ORDER BY periodo,c.id');$q->execute([$tenant]);$charges=$q->fetchAll();
    $q=$pdo->prepare(economy_income_sql()." WHERE i.inquilino_id=? AND i.origen IN ('NORMAL','COMPENSACION_DEUDA')");$q->execute([$tenant]);
    foreach($q->fetchAll() as $income){
        if(economy_cents($income['importe'])!==economy_cents($income['aplicado']))throw new RuntimeException('Hay ingresos sin aplicar. Revisa Control de cobros antes de liquidar la fianza.');
    }
    $debt=0;$plan=[];$left=$deposit;
    $links=[];
    if($contract){
      $q=$pdo->prepare('SELECT cc.cargo_id,cc.contrato_id FROM contrato_cargos cc JOIN cargos c ON c.id=cc.cargo_id WHERE c.inquilino_id=?');$q->execute([$tenant]);$links=$q->fetchAll(PDO::FETCH_KEY_PAIR);
      foreach($charges as $c)if(!isset($links[$c['id']]))throw new RuntimeException('Hay cargos del inquilino sin contrato. Vincúlalos antes de liquidar.');
    }
    foreach($charges as $c){
        if($contract&&(int)$links[$c['id']]!==$contract)continue;
        if($c['naturaleza']==='REVISAR')throw new RuntimeException('Hay cargos sin clasificar. Revisa Control de cobros antes de liquidar la fianza.');
        if($c['naturaleza']!=='COBRAR')continue;
        $pending=economy_charge_pending($c);
        if($pending<0)throw new RuntimeException('Hay un cargo con exceso de aplicaciones. Revisa la conciliación.');
        $debt+=$pending;
        $part=min($pending,$left);if($part>0)$plan[(int)$c['id']]=$part;$left-=$part;
    }
    $debtPart=$deposit-$left;$damagePart=min($damage,$left);
    return ['debt'=>$debt,'debtPart'=>$debtPart,'damagePart'=>$damagePart,'refund'=>$left-$damagePart,'plan'=>$plan];
}

function economy_rules_ready(PDO $pdo): bool {
    static $ready=null;
    if($ready===null)$ready=economy_ready($pdo)&&(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='recurrentes_clasificacion'")->fetchColumn()===1;
    return $ready;
}
function economy_template_rules(PDO $pdo): array {
    return economy_rules_ready($pdo)?$pdo->query('SELECT recurrente_id,naturaleza FROM recurrentes_clasificacion')->fetchAll(PDO::FETCH_KEY_PAIR):[];
}

/** Importes en céntimos; los periodos representan el cargo, no la fecha de caja. */
function economy_empty_totals(): array {
    return ['due'=>0,'applied'=>0,'historical'=>0,'pending'=>0,'expense'=>0,'review'=>0,'review_amount'=>0];
}
function economy_add_charge(array &$totals,array $charge): void {
    $amount=economy_cents($charge['importe']);
    if($charge['naturaleza']==='COBRAR'){
        $applied=economy_cents($charge['aplicado']);
        $totals['due']+=$amount;$totals['applied']+=$applied;$totals['historical']+=economy_historical_amount($charge);$totals['pending']+=economy_charge_pending($charge);
    }elseif($charge['naturaleza']==='GASTO')$totals['expense']+=$amount;
    else {$totals['review']++;$totals['review_amount']+=$amount;}
}
function economy_summary(PDO $pdo,int $tenant=0,int $location=0,int $unit=0,int $contract=0): array {
    require_once __DIR__.'/contract_economy.php';
    require_once __DIR__.'/economy_properties.php';
    $scope=economy_property_scope($pdo,$tenant);
    $out=['periods'=>[],'tenants'=>[],'charges'=>[],'incomes'=>[],'deposits'=>[],'people'=>$scope['people'],'property_scope'=>$scope,'tenant_properties'=>[]];
    $mark=static function(int $tid,array $p)use(&$out): void {$out['tenant_properties'][$tid][$p['key']]=$p;};
    foreach($scope['charges'] as $c){
        if(!economy_property_matches($c['property'],$location,$unit,$contract))continue;
        $period=$c['periodo'];$tid=(int)$c['inquilino_id'];$mark($tid,$c['property']);
        if(!isset($out['periods'][$period]))$out['periods'][$period]=economy_empty_totals();
        economy_add_charge($out['periods'][$period],$c);
        if($tid){if(!isset($out['tenants'][$tid][$period]))$out['tenants'][$tid][$period]=economy_empty_totals();economy_add_charge($out['tenants'][$tid][$period],$c);}
        if($tenant)$out['charges'][]=$c;
    }
    // Sin filtro de inmueble, conservar cada ingreso original para la ficha y los totales.
    foreach($scope['portions'] as $i)if(economy_property_matches($i['property'],$location,$unit,$contract)){
        $mark((int)$i['inquilino_id'],$i['property']);
        if($location||$unit||$contract)$out['incomes'][]=$i;
    }
    if(!$location&&!$unit&&!$contract)$out['incomes']=$scope['incomes'];
    foreach($scope['deposits'] as $f)if(economy_property_matches($f['property'],$location,$unit,$contract)){
        $mark((int)$f['inquilino_id'],$f['property']);$out['deposits'][]=$f;
    }
    return $out;
}
function economy_period_totals(array $periods,string $from='',string $to=''): array {
    $out=economy_empty_totals();
    foreach($periods as $period=>$totals){
        if(($from!==''&&$period<$from)||($to!==''&&$period>$to))continue;
        foreach($out as $key=>$v)$out[$key]+=$totals[$key];
    }
    return $out;
}
function economy_cash_totals(array $incomes,string $from='',string $to=''): array {
    $out=['cash'=>0,'compensation'=>0,'damage'=>0,'unassigned'=>0,'unassigned_cash_period'=>0];
    foreach($incomes as $i){
        $period=substr($i['fecha'],0,7);$amount=economy_cents($i['importe']);
        if(in_array($i['origen'],['NORMAL','COMPENSACION_DEUDA'],true))$out['unassigned']+=$amount-economy_cents($i['aplicado']);
        if(($from!==''&&$period<$from)||($to!==''&&$period>$to))continue;
        $key=['NORMAL'=>'cash','COMPENSACION_DEUDA'=>'compensation','RETENCION_DANOS'=>'damage'][$i['origen']]??null;
        if($key)$out[$key]+=$amount;
        if($i['origen']==='NORMAL')$out['unassigned_cash_period']+=$amount-economy_cents($i['aplicado']);
    }
    return $out;
}
function economy_euro(int $c): string {return money($c/100);}
function economy_control_url(int $tenant=0,int $location=0,string $period='',string $anchor=''): string {
    $params=['inquilino'=>$tenant,'ubicacion'=>$location,'anio'=>$period!==''?(int)substr($period,0,4):(int)date('Y'),'mes'=>$period!==''?(int)substr($period,5,2):0];
    if($anchor==='cargos')$params['tab']='cargos';
    elseif($anchor==='registrar-cobro')$params['tab']='conciliar';
    return 'cobros.php?'.http_build_query($params).(in_array($anchor,['cargos','registrar-cobro',''],true)?'':'#'.$anchor);
}
function economy_month_param($value,string $fallback): string {
    return is_string($value)&&preg_match('/^(19\d{2}|20\d{2}|2100)-(0[1-9]|1[0-2])$/D',$value)?$value:$fallback;
}

/** Los cobros registrados se muestran por fecha de recepción, sin exigir conciliación. */
function economy_dashboard_months(array $data,string $period): array {
    $months=[];
    for($i=5;$i>=0;$i--){
        $m=(new DateTimeImmutable($period.'-01'))->modify("-$i months")->format('Y-m');
        $tot=$data['periods'][$m]??economy_empty_totals();
        $cash=economy_cash_totals($data['incomes'],$m,$m);
        $months[$m]=array_merge($tot,['cash'=>$cash['cash'],'unassigned_cash_period'=>$cash['unassigned_cash_period'],'registered'=>$tot['due']+$tot['expense']+$tot['review_amount']]);
    }
    return $months;
}


/** Sugerencia conservadora: pagado_por no acredita un pago ni determina por sí solo la deuda. */
function economy_suggest_nature(string $type,string $payer): string {
    $type=economy_payment_type($type);
    if($type==='alquiler')return 'COBRAR';
    if($payer==='Inquilino'&&in_array($type,['basura','internet','luz','agua','electricidad'],true))return 'COBRAR';
    if($payer==='Propietario'&&in_array($type,['seguro','seguros','seguro de vivienda','seguro del propietario'],true))return 'GASTO';
    return 'REVISAR';
}


/** Identifica únicamente mensualidades inequívocas escritas en el concepto. */
function economy_concept_period(string $concept): array {
    $names=['enero'=>1,'febrero'=>2,'marzo'=>3,'abril'=>4,'mayo'=>5,'junio'=>6,'julio'=>7,'agosto'=>8,'septiembre'=>9,'setiembre'=>9,'octubre'=>10,'noviembre'=>11,'diciembre'=>12];
    $text=strtolower($concept);$periods=[];$mentioned=[];
    preg_match_all('/\b('.implode('|',array_keys($names)).')\b(?:\s+(?:de\s+)?(19\d{2}|20\d{2}|2100)\b)?/u',$text,$matches,PREG_SET_ORDER);
    foreach($matches as $m){$month=$names[$m[1]];$mentioned[$month]=true;if(isset($m[2]))$periods[sprintf('%04d-%02d',(int)$m[2],$month)]=true;}
    preg_match_all('/(?<![\d-])(19\d{2}|20\d{2}|2100)-(0[1-9]|1[0-2])(?![\d-])/',$text,$matches,PREG_SET_ORDER);
    foreach($matches as $m){$periods[$m[0]]=true;$mentioned[(int)$m[2]]=true;}
    $period=count($periods)===1&&count($mentioned)===1?(string)array_key_first($periods):'';
    return ['period'=>$period,'ambiguous'=>count($periods)>1||count($mentioned)>1,'month'=>count($mentioned)===1?(int)array_key_first($mentioned):0];
}
function economy_income_period(array $i): array {
    $stored=economy_month_param($i['periodo_alquiler']??null,'');
    $concept=economy_concept_period((string)$i['concepto']);
    if($concept['ambiguous'])return ['period'=>'','source'=>'Concepto con varias mensualidades','conflict'=>false];
    if($concept['period']!==''){
        $conflict=$stored!==''&&$stored!==$concept['period'];
        return ['period'=>$concept['period'],'source'=>$conflict?'Concepto · mes guardado: '.$stored:'Mensualidad del concepto','conflict'=>$conflict];
    }
    if($stored!==''){
        if($concept['month']&&(int)substr($stored,5,2)!==$concept['month'])return ['period'=>'','source'=>'Mes del concepto sin año; contradice el guardado','conflict'=>true];
        return ['period'=>$stored,'source'=>'Mensualidad guardada','conflict'=>false];
    }
    if($concept['month'])return ['period'=>'','source'=>'El concepto indica un mes sin año','conflict'=>false];
    return ['period'=>economy_month_param(substr((string)$i['fecha'],0,7),''),'source'=>'Mes de recepción (propuesto)','conflict'=>false];
}
/** Si el concepto identifica alquiler o suministros, no los mezcla en propuestas. */
function economy_payment_types(string $concept): array {
    $types=[];$concept=strtolower($concept);
    foreach(['alquiler'=>['alquiler','renta'],'basura'=>['basura'],'internet'=>['internet'],'luz'=>['luz','electricidad'],'agua'=>['agua']] as $type=>$words)
        if(preg_match('/\b(?:'.implode('|',$words).')\b/u',$concept))$types[]=$type;
    return $types;
}
function economy_payment_type(string $type): string {
    $type=strtolower(trim($type));
    $aliases=['electricidad'=>'luz','facturas de internet'=>'internet','factura de internet'=>'internet','facturas de luz'=>'luz','factura de luz'=>'luz','facturas de electricidad'=>'luz','factura de electricidad'=>'luz','facturas de agua'=>'agua','factura de agua'=>'agua','tasa de basura'=>'basura','recibo de basura'=>'basura','renta'=>'alquiler'];
    return $aliases[$type]??$type;
}
/** Estado efectivo; la marca histórica por sí sola no prueba un ingreso. */
function economy_charge_state(array $c): string {
    if(($c['naturaleza']??'REVISAR')!=='COBRAR')return ($c['estado_pago']??'')==='PAGADO'?'Pagado (manual)':'Pendiente (manual)';
    $applied=economy_cents($c['aplicado']??'0');$amount=economy_cents($c['importe']);
    if(economy_historical_amount($c)>0&&economy_charge_pending($c)<=0)return 'Pago histórico confirmado';
    if($applied>=$amount)return 'Pagado';
    if($applied>0)return 'Parcial';
    return ($c['estado_pago']??'')==='PAGADO'?'Sin conciliar (marcado pagado)':'Pendiente';
}
/** Ejecutar dentro de la transacción que modifica las aplicaciones. */
function economy_sync_charge_payment(PDO $pdo,int $id): void {
    $q=$pdo->prepare("SELECT c.importe,k.naturaleza,COALESCE(SUM(a.importe),0) total,MAX(i.fecha) ultima_fecha FROM cargos c LEFT JOIN cargos_clasificacion k ON k.cargo_id=c.id LEFT JOIN ingresos_aplicaciones a ON a.cargo_id=c.id LEFT JOIN ingresos i ON i.id=a.ingreso_id WHERE c.id=? GROUP BY c.id,c.importe,k.naturaleza");$q->execute([$id]);$r=$q->fetch();
    if(!$r||$r['naturaleza']!=='COBRAR')return;
    $paid=economy_cents($r['total'])>=economy_cents($r['importe']);
    $pdo->prepare('UPDATE cargos SET estado_pago=?,fecha_pago=? WHERE id=?')->execute([$paid?'PAGADO':'PENDIENTE',$paid?$r['ultima_fecha']:null,$id]);
}
