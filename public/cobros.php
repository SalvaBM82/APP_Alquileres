<?php
require __DIR__.'/../app/bootstrap.php';
require_login();
require_once __DIR__.'/../app/recurring_charges.php';
require_once __DIR__.'/../app/economy.php';
require_once __DIR__.'/../app/economy_assisted.php';
require_once __DIR__.'/../app/management.php';
$user=current_user();$manage=in_array($user['rol'],['ADMIN','GESTOR'],true);
$ready=economy_ready($pdo);
$year=(int)($_GET['anio']??date('Y'));if($year<1900||$year>2100)$year=(int)date('Y');
$tenant=(int)($_GET['inquilino']??0);$location=(int)($_GET['ubicacion']??0);$monthFilter=(int)($_GET['mes']??0);if($monthFilter<0||$monthFilter>12)$monthFilter=0;
$tabs=['resumen'=>'Resumen','cargos'=>'Cargos','cobros'=>'Cobros','conciliar'=>'Conciliar','historial'=>'Historial'];
$tab=is_string($_GET['tab']??null)&&isset($tabs[$_GET['tab']])?$_GET['tab']:(isset($_GET['ingreso'])?'conciliar':'resumen');
$mode=($_GET['modo']??'')==='asistida'?'asistida':'manual';
$history=($_GET['alcance']??'')==='historial';
$incomeBasis=($_GET['criterio']??'')==='fecha'?'fecha':'mensualidad';
$paymentError=false;$plan=null;
$error='';$ok=(string)($_SESSION['economy_flash']??'');unset($_SESSION['economy_flash']);
if($ready&&$_SERVER['REQUEST_METHOD']!=='POST'&&$manage)sync_recurring_charges($pdo);
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  if(!$ready||!$manage)throw new RuntimeException('Función no disponible.');
  $tenant=(int)($_POST['inquilino']??0);$action=$_POST['action']??'';
  if($action==='classify')$tab='cargos';
  elseif($action==='apply'){$tab=in_array($tab,['cobros','conciliar'],true)?$tab:'conciliar';$mode='manual';}
  elseif($action==='unlink')$tab='historial';
  elseif(in_array($action,['assisted_all','assisted_classify'],true)){$tab='conciliar';$mode='asistida';}
  $pdo->beginTransaction();economy_lock_tenant($pdo,$tenant);
  if(in_array($action,['assisted_all','assisted_classify'],true)){
   if(($_POST['confirmar']??'')!=='1')throw new RuntimeException('Confirma que has revisado la propuesta.');
   $fresh=assisted_scope(assisted_load($pdo,$tenant,true),$year,$monthFilter,$history);
   if(!is_string($_POST['fingerprint']??null)||!hash_equals(assisted_fingerprint($fresh),$_POST['fingerprint']))throw new RuntimeException('Los movimientos han cambiado. Revisa la nueva propuesta antes de confirmar.');
   $withPayments=$action==='assisted_all';$withRules=isset($_POST['rules'])&&economy_rules_ready($pdo);
   assisted_confirm($pdo,$tenant,$fresh,$withPayments,$withRules,(int)$user['id']);
   $ok='Clasificados: '.count($fresh['classification']).' cargos · Aplicados: '.($withPayments?count($fresh['payments']):0).' ingresos · Reglas guardadas: '.($withRules?count($fresh['rules']):0).'. No se han creado cobros nuevos.';
  }elseif($action==='classify'){
   $ids=$_POST['cargos']??[];if(!is_array($ids))throw new RuntimeException('Selección no válida.');
   economy_classify($pdo,$tenant,$ids,(string)($_POST['naturaleza']??''),(int)$user['id']);
   $ok='Clasificación guardada.';
  }elseif($action==='apply'){
   $amounts=[];foreach(($_POST['aplicar']??[]) as $id=>$v){if(trim((string)$v)!==''){$c=economy_cents($v);if($c>0)$amounts[(int)$id]=$c;}}
   $income=(int)($_POST['ingreso_id']??0);$auto=!$income&&($_POST['conciliar_ahora']??'')==='1';$autoApplied=0;
   if($auto&&$amounts)throw new RuntimeException('Selecciona el reparto automático o manual, no ambos.');
   if(!$income){
    $amount=economy_cents($_POST['importe']??'');$date=(string)($_POST['fecha']??'');$method=(string)($_POST['metodo']??'');$concept=trim((string)($_POST['concepto']??''));
    if($amount<=0||$concept===''||strlen($concept)>255||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))||!in_array($method,['Transferencia','Bizum','Efectivo','Otro'],true))throw new RuntimeException('Revisa la fecha, importe, concepto y método del nuevo cobro.');
    $period=(string)($_POST['periodo_alquiler']??'');if($period!==''&&economy_month_param($period,'')==='')throw new RuntimeException('Mensualidad no válida.');
    if($period===''&&!isset($_POST['sin_mensualidad']))throw new RuntimeException('Indica la mensualidad o confirma que es un cobro sin una única mensualidad.');
    if($auto&&$period==='')throw new RuntimeException('Indica la mensualidad para conciliar al guardar.');
    if($date>date('Y-m-d'))throw new RuntimeException('No registres como recibido un ingreso futuro.');
    $hint=economy_concept_period($concept);if($period!==''&&($hint['ambiguous']||($hint['period']!==''&&$hint['period']!==$period)||($hint['month']&&(int)substr($period,5,2)!==$hint['month'])))throw new RuntimeException('El concepto y la mensualidad no coinciden. Corrige uno de los dos.');
    $q=$pdo->prepare("INSERT INTO ingresos(fecha,importe,concepto,inquilino_id,metodo,periodo_alquiler,origen) VALUES(?,?,?,?,?,?,'NORMAL')");
    $q->execute([$date,economy_decimal($amount),$concept,$tenant,$method,$period?:null]);$income=(int)$pdo->lastInsertId();
    if($auto)$autoApplied=assisted_apply_new_income($pdo,$tenant,$income,$period,(int)$user['id']);
   }elseif(!$amounts)throw new RuntimeException('Indica al menos un importe a aplicar.');
   if(!$auto)economy_apply($pdo,$tenant,$income,$amounts,(int)$user['id']);
   if($amounts){
     $q=$pdo->prepare("SELECT DISTINCT COALESCE(NULLIF(c.mes,''),DATE_FORMAT(c.fecha,'%Y-%m')) FROM ingresos_aplicaciones a JOIN cargos c ON c.id=a.cargo_id WHERE a.ingreso_id=?");$q->execute([$income]);$months=$q->fetchAll(PDO::FETCH_COLUMN);
     $selectedMonth=economy_month_param($_POST['periodo_alquiler']??null,'');
     if(count($months)===1&&$selectedMonth===$months[0])$pdo->prepare("UPDATE ingresos SET periodo_alquiler=? WHERE id=? AND origen='NORMAL'")->execute([$selectedMonth,$income]);
   }
   $ok=$auto?'Ingreso guardado. Aplicado: '.economy_euro($autoApplied).' · Disponible: '.economy_euro($amount-$autoApplied).($autoApplied?'':' · No hay reparto inequívoco; revisa la conciliación manual o asistida.'):'Cobro guardado y aplicaciones registradas. El sobrante permanece sin aplicar.';
  }elseif($action==='unlink'){
   $id=(int)($_POST['aplicacion_id']??0);
   $q=$pdo->prepare('SELECT a.ingreso_id,a.cargo_id FROM ingresos_aplicaciones a JOIN ingresos i ON i.id=a.ingreso_id WHERE a.id=? AND i.inquilino_id=? FOR UPDATE');$q->execute([$id,$tenant]);$link=$q->fetch();if(!$link)throw new RuntimeException('Aplicación no encontrada.');$source=(int)$link['ingreso_id'];economy_lock_record($pdo,'cargos',(int)$link['cargo_id']);
   economy_historical_guard($pdo,(int)$link['cargo_id']);
   economy_receipt_guard($pdo,'INGRESO',$source);
   $q=$pdo->prepare("DELETE a FROM ingresos_aplicaciones a JOIN ingresos i ON i.id=a.ingreso_id WHERE a.id=? AND i.inquilino_id=? AND i.origen='NORMAL'");
   $q->execute([$id,$tenant]);if(!$q->rowCount())throw new RuntimeException('Aplicación no encontrada o protegida.');
   economy_sync_charge_payment($pdo,(int)$link['cargo_id']);$ok='Aplicación retirada; se conserva el ingreso original.';
  }else throw new RuntimeException('Operación no válida.');
  $pdo->commit();$_SESSION['economy_flash']=$ok;
  header('Location: '.ec_link($year,$location,$tenant,$monthFilter,$tab,$history,$mode));exit;
 }catch(Throwable $ex){$paymentError=($action??'')==='apply';if($pdo->inTransaction())$pdo->rollBack();$error=$ex instanceof PDOException?'No se pudo completar la operación. No se guardaron cambios.':$ex->getMessage();}
}
$locations=$pdo->query('SELECT id,nombre FROM ubicaciones ORDER BY nombre')->fetchAll();
$tenants=$pdo->query("SELECT t.id,t.nombre,t.estado,u.nombre unidad,l.nombre ubicacion,l.id ubicacion_id FROM inquilinos t LEFT JOIN unidades u ON u.id=t.unidad_id LEFT JOIN ubicaciones l ON l.id=u.ubicacion_id ORDER BY l.nombre,u.nombre,t.nombre")->fetchAll();
$propertyReport=$ready?economy_summary($pdo,0,$location):null;
$visible=array_filter($tenants,fn($t)=>!$location||isset($propertyReport['tenant_properties'][(int)$t['id']])||(!$ready&&(int)$t['ubicacion_id']===$location)||($tenant&&(int)$t['id']===$tenant));
$selected=null;foreach($visible as $t)if((int)$t['id']===$tenant)$selected=$t;
if(!$selected)$tenant=0;
$annual=[];$charges=[];$incomes=[];$applications=[];$summary=economy_empty_totals();
if($ready){
 $reportCharges=array_filter($propertyReport['property_scope']['charges'],fn($c)=>empty($c['direct_expense'])&&$c['periodo']>=$year.'-01'&&$c['periodo']<=$year.'-12'&&economy_property_matches($c['property'],$location));
 foreach($reportCharges as $c){
  $tid=(int)$c['inquilino_id'];$month=(int)substr($c['periodo'],5,2);
  if(!isset($annual[$tid][$month]))$annual[$tid][$month]=economy_empty_totals();
  economy_add_charge($annual[$tid][$month],$c);
  if((!$tenant||$tid===$tenant)&&(!$monthFilter||$month===$monthFilter))economy_add_charge($summary,$c);
 }
 // El saldo ya incluye los reconocimientos históricos por separado.
 if($tenant){
  $q=$pdo->prepare(economy_charge_sql().' WHERE c.inquilino_id=? ORDER BY periodo DESC,c.id DESC');$q->execute([$tenant]);$charges=$q->fetchAll();
  $q=$pdo->prepare(economy_income_sql()." WHERE i.inquilino_id=? AND i.origen IN ('NORMAL','COMPENSACION_DEUDA') ORDER BY i.fecha DESC,i.id DESC");$q->execute([$tenant]);$incomes=$q->fetchAll();
  $q=$pdo->prepare('SELECT a.*,i.fecha,i.concepto ingreso,i.origen,c.concepto cargo,COALESCE(NULLIF(c.mes,\'\'),DATE_FORMAT(c.fecha,\'%Y-%m\')) periodo FROM ingresos_aplicaciones a JOIN ingresos i ON i.id=a.ingreso_id JOIN cargos c ON c.id=a.cargo_id WHERE i.inquilino_id=? ORDER BY a.id DESC');$q->execute([$tenant]);$applications=$q->fetchAll();
 }
}
function ec_money(int $c): string {return money($c/100);}
function ec_link(int $year,int $location,int $tenant=0,int $month=0,string $tab='resumen',bool $history=false,string $mode='manual'): string {
 global $incomeBasis;
 $params=['anio'=>$year,'ubicacion'=>$location,'inquilino'=>$tenant,'mes'=>$month,'tab'=>$tab,'criterio'=>$incomeBasis];
 if($history)$params['alcance']='historial';
 if($tab==='conciliar'&&$mode==='asistida')$params['modo']='asistida';
 return 'cobros.php?'.http_build_query($params);
}
$target=ec_link($year,$location,$tenant,$monthFilter,$tab,$history,$mode);
$inPeriod=static fn(string $period):bool=>$history||($monthFilter?$period===sprintf('%04d-%02d',$year,$monthFilter):substr($period,0,4)===(string)$year);
$reviewCharges=array_filter($charges,fn($c)=>$inPeriod($c['periodo']));
$incomePeriods=[];foreach($applications as $a){$iid=(int)$a['ingreso_id'];$m=$a['periodo'];$incomePeriods[$iid][$m]=($incomePeriods[$iid][$m]??0)+economy_cents($a['importe']);}
$visibleIncomes=[];$registered=0;$unassigned=0;
foreach($incomes as $i){
 $iid=(int)$i['id'];$amount=economy_cents($i['importe']);$left=$amount-economy_cents($i['aplicado']);$unassigned+=$left;
 $resolution=economy_income_period($i);$actual=$incomePeriods[$iid]??[];
 // Las aplicaciones confirmadas mandan; el resto se atribuye solo al mes propuesto.
 $targetMonth=$resolution['period'];if($actual&&count($actual)===1)$targetMonth=(string)array_key_first($actual);
 $portion=0;$match=false;
 if($incomeBasis==='fecha'||$history){$match=$inPeriod(substr($i['fecha'],0,7));$portion=$match?$amount:0;}
 else{
  foreach($actual as $m=>$n)if($inPeriod($m)){$match=true;$portion+=$n;}
  if($left>0&&$targetMonth!==''&&$inPeriod($targetMonth)){$match=true;$portion+=$left;}
 }
 if(!$match)continue;
 $i['view_amount']=$portion;$i['view_periods']=implode(', ',array_keys($actual))?:($targetMonth?:'Sin mensualidad');
 $i['view_source']=$actual?'Aplicaciones confirmadas'.($left?' · con sobrante':''):$resolution['source'].' · sin aplicar';
 $visibleIncomes[]=$i;if($i['origen']==='NORMAL')$registered+=$portion;
}
$visibleApplications=array_filter($applications,fn($a)=>$inPeriod($incomeBasis==='fecha'?substr($a['fecha'],0,7):$a['periodo']));
$requestedIncome=max(0,(int)($_GET['ingreso']??0));
if($paymentError)$requestedIncome=max(0,(int)($_POST['ingreso_id']??0));
$availableIncomeIds=[];foreach($incomes as $i)if(economy_cents($i['importe'])>economy_cents($i['aplicado']))$availableIncomeIds[]=(int)$i['id'];
$missingIncome=$requestedIncome&&!in_array($requestedIncome,$availableIncomeIds,true);
if($ready&&$tenant&&$tab==='conciliar'&&$mode==='asistida'){
 try{$plan=assisted_scope(assisted_load($pdo,$tenant),$year,$monthFilter,$history);}catch(Throwable $ex){$error='No se pudo preparar la propuesta. Revisa los movimientos del inquilino.';}
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Control de cobros · <?=e(app_setting('nombre_app','APP Alquileres'))?></title><link rel="icon" href="assets/favicon.svg"><link rel="stylesheet" href="assets/app.css?v=<?=filemtime(__DIR__ . '/assets/app.css')?>"><style>:root{--blue:<?=e(app_setting('color_principal','#2859a6'))?>}.ec-cell{display:block;min-width:76px;text-align:center;padding:7px;border-radius:6px;background:#f0f3f6}.ec-paid{background:#e5f5ec;color:#176b3e}.ec-partial{background:#fff1d8;color:#8a5809}.ec-pending{background:#fce8e7;color:#9c2626}.ec-review{outline:2px solid #d5a44b}.ec-cell small{display:block}.ec-form input[type=number]{width:115px}.ec-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.ec-form .table-wrap{grid-column:1/-1}.ec-form [hidden]{display:none!important}.ec-form label{display:block}.ec-check{width:auto!important;min-height:0!important}.ec-filters{display:flex;flex-wrap:wrap;gap:10px;align-items:end}.ec-filters select,.ec-filters input{padding:9px;border:1px solid var(--line);border-radius:8px}.ec-form .full{grid-column:1/-1}.ec-subnav{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}.ec-scope{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.ec-scope p{margin:0}.ec-actions select{padding:9px;border:1px solid var(--line);border-radius:8px;background:#fff}.ec-actions{margin-top:8px}.ec-check{width:16px!important;height:16px;min-height:0!important;padding:0!important;margin:0!important}.ec-empty{text-align:center;padding:24px;color:var(--muted)}dialog.ec-dialog{width:min(920px,94vw);max-height:90vh;overflow:auto;border:1px solid var(--line);border-radius:12px;padding:24px;color:var(--ink)}dialog.ec-dialog::backdrop{background:#10203080}.ec-dialog .page-head{margin-bottom:12px}.mgmt-check-label{display:flex!important;align-items:center;gap:8px;margin:8px 0}.mgmt-check-label input[type=checkbox]{width:16px!important;height:16px;min-height:0!important;padding:0!important;margin:0!important;flex:0 0 16px}.mgmt-check-label span{min-width:0}</style><?php require __DIR__.'/../app/pwa_head.php';?></head>
<body><?php require_once __DIR__.'/../app/topbar.php'; render_topbar(); ?>
<div class="layout"><?php require_once __DIR__.'/../app/sidebar.php'; render_sidebar('cobros'); ?>
<main class="content"><div class="page-head"><div><h1>Control de cobros</h1><p class="muted">Cargos clasificados, cobros aplicados y saldos por periodo.</p></div><?php if($ready&&$manage):?><a class="btn primary" href="<?=e(ec_link($year,$location,$tenant,$monthFilter,'conciliar',false,'asistida'))?>">Conciliación asistida</a><?php endif;?></div>
<?php if(!$ready):?><div class="notice error">Esta función requiere la migración migrations/20261203_conciliacion.sql. Haz un backup e impórtala en la base de datos activa antes de continuar.</div>
<?php else:?>
<?php if($error):?><div class="notice error" role="alert"><?=e($error)?></div><?php endif;?><?php if($ok):?><div class="notice" role="status"><?=e($ok)?></div><?php endif;?>
<section class="panel"><form class="ec-filters" method="get"><input type="hidden" name="tab" value="<?=e($tab)?>"><input type="hidden" name="criterio" value="<?=e($incomeBasis)?>"><?php if($mode==='asistida'&&$tab==='conciliar'):?><input type="hidden" name="modo" value="asistida"><?php endif;?><div><label>Año</label><input type="number" name="anio" min="1900" max="2100" value="<?=$year?>"></div><div><label>Mes</label><select name="mes"><option value="0">Todo el año</option><?php foreach(['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'] as $n=>$label):?><option value="<?=$n+1?>" <?=$monthFilter===$n+1?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></div><div><label>Ubicación</label><select name="ubicacion"><option value="0">Todas</option><?php foreach($locations as $l):?><option value="<?=$l['id']?>" <?=$location===(int)$l['id']?'selected':''?>><?=e($l['nombre'])?></option><?php endforeach;?></select></div><div><label>Inquilino</label><select name="inquilino"><option value="0">Todos</option><?php foreach($tenants as $t):?><option value="<?=$t['id']?>" <?=$tenant===(int)$t['id']?'selected':''?>><?=e($t['nombre'].' · '.($t['ubicacion']??''))?></option><?php endforeach;?></select></div><button class="btn primary">Filtrar</button></form></section>
<nav class="app-tabs ec-tabs" aria-label="Control de cobros"><?php foreach($tabs as $k=>$label):?><a class="<?=$tab===$k?'active':''?>" <?=$tab===$k?'aria-current="page"':''?> href="<?=e(ec_link($year,$location,$tenant,$monthFilter,$k,false,$k==='conciliar'?$mode:'manual'))?>"><?=e($label)?></a><?php endforeach;?></nav>
<?php if($selected):?><div class="page-head"><div><h2><?=e($selected['nombre'])?></h2><p class="muted"><?=e(($selected['ubicacion']??'').' / '.($selected['unidad']??''))?> · Ficha del inquilino</p></div><div class="actions"><a class="btn outline" href="ficha_inquilino.php?id=<?=$tenant?>">Ficha del inquilino</a><a class="btn outline" href="pdf_inquilino.php?id=<?=$tenant?>">PDF histórico</a></div></div><?php endif;?>
<?php if($tab==='resumen'):?>
<div class="kpis"><?php if($selected):?><div class="kpi"><span><?=$incomeBasis==='fecha'?'Ingresos por fecha de recepción':'Ingresos atribuidos o propuestos al periodo'?></span><strong><?=ec_money($registered)?></strong></div><?php endif;?><?php foreach(['due'=>'A cobrar','applied'=>'Cobros aplicados','historical'=>'Pagos históricos confirmados','pending'=>'Pendiente conciliado','expense'=>'Gastos del propietario','review'=>'Cargos por revisar'] as $k=>$label):?><div class="kpi"><span><?=e($label)?></span><strong><?=$k==='review'?(int)$summary[$k]:ec_money($summary[$k])?></strong></div><?php endforeach;?></div>
<?php if(contract_economy_ready($pdo)):?><p class="muted">El control anual utiliza la ubicación contractual de los cargos. Al seleccionar un inquilino, su ficha de conciliación muestra todos sus movimientos para poder repartir un cobro entre contratos. <a href="estadisticas.php">Consultar informes por inmueble</a>.</p><?php endif;?>
<p class="muted">Resumen de <?=$monthFilter?sprintf('%02d/%04d',$monthFilter,$year):$year?>. El pendiente solo incluye cargos clasificados como deuda; no incluye registros sin revisar. Las aplicaciones pueden incluir compensaciones de fianza y pagos de otras fechas. No es un informe de caja.</p>
<section class="panel"><h2>Control anual · <?=$year?></h2><p class="mobile-table-hint muted">Desliza la tabla para consultar todas las mensualidades.</p><div class="table-wrap mobile-wide-table"><table><thead><tr><th>Inquilino / unidad</th><?php foreach(['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'] as $m):?><th><?=e($m)?></th><?php endforeach;?></tr></thead><tbody>
<?php foreach($visible as $t):$tid=(int)$t['id'];if($tenant&&$tid!==$tenant)continue;if(!isset($annual[$tid])&&$t['estado']!=='ACTIVO')continue;?><tr><td><a href="ficha_inquilino.php?id=<?=$tid?>"><strong><?=e($t['nombre'])?></strong></a><br><a href="<?=e(ec_link($year,$location,$tid,0,'cargos'))?>"><small>Conciliar cargos</small></a><br><small><?=e(($t['ubicacion']??'').' / '.($t['unidad']??'').' · '.$t['estado'])?></small></td>
<?php for($m=1;$m<=12;$m++):$c=$annual[$tid][$m]??['due'=>0,'applied'=>0,'review'=>0,'expense'=>0];$covered=$c['applied']+($c['historical']??0);$pending=$c['due']-$covered;$state=$c['due']>0?($pending===0?(($c['historical']??0)>0?'Pagado histórico':'Pagado'):($covered>0?'Parcial':'Pendiente')):($c['review']?'Revisar':'—');$class=$c['due']>0?($pending===0?'ec-paid':($covered>0?'ec-partial':'ec-pending')):'';?>
<td><a class="ec-cell <?=$class?> <?=$c['review']?'ec-review':''?>" href="<?=e(ec_link($year,$location,$tid,$m,'cargos'))?>" title="<?=e($state)?>"><?=e($state)?><?php if($pending>0):?><small><?=ec_money($pending)?></small><?php endif;?><?php if($c['review']):?><small><?=$c['review']?> revisar</small><?php endif;?></a></td><?php endfor;?></tr><?php endforeach;?></tbody></table></div><p class="muted">Selecciona un inquilino para clasificar y conciliar sus cargos. Los estados representan conciliación, no vencimiento por fecha.</p></section>
<?php if($selected):?><section class="panel"><div class="ec-scope"><div><strong>Saldo sin asignar del historial: <?=ec_money($unassigned)?></strong><p class="muted">Consulta los cobros recibidos o prepara una conciliación.</p></div><div class="actions"><a class="btn outline" href="<?=e(ec_link($year,$location,$tenant,$monthFilter,'cobros'))?>">Ver cobros</a><?php if($manage):?><a class="btn outline" href="<?=e(ec_link($year,$location,$tenant,$monthFilter,'conciliar',false,'asistida'))?>">Conciliación asistida</a><?php endif;?></div></div></section><?php endif;?>
<?php elseif(!$selected):?><section class="panel"><p>Selecciona un inquilino en los filtros superiores para consultar esta pestaña.</p><a class="btn outline" href="<?=e(ec_link($year,$location,0,$monthFilter))?>">Ver resumen anual</a></section>
<?php else:?>
<?php if(in_array($tab,['cargos','cobros','historial'],true)):?><div class="ec-scope"><p class="muted"><?=$history?'Historial completo':($monthFilter?sprintf('%02d/%04d',$monthFilter,$year):'Año '.$year)?> · <?=$tab==='cargos'?'Mes del cargo':($incomeBasis==='fecha'?'Fecha de recepción':'Mensualidad del cobro')?>. La gestión individual incluye todos los contratos del inquilino.</p><a class="btn outline" href="<?=e(ec_link($year,$location,$tenant,$monthFilter,$tab,!$history))?>"><?=$history?'Volver al periodo filtrado':'Ver historial completo'?></a></div><?php endif;?>
<?php if($tab==='cargos'):?>
<section class="panel" id="cargos"><h3>Clasificar cargos</h3><p class="muted">Marca varios registros. «Cobrar» representa deuda del inquilino; «Gasto» es un coste del propietario. El antiguo estado manual no acredita un cobro.</p>
<form method="post" action="<?=e($target)?>"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="classify"><input type="hidden" name="inquilino" value="<?=$tenant?>">
<div class="table-wrap"><table><thead><tr><?php if($manage):?><th><input type="checkbox" class="ec-check" id="select-all" aria-label="Seleccionar todos"></th><?php endif;?><th>Mes</th><th>Concepto</th><th>Pagado por (antiguo)</th><th>Importe</th><th>Clasificación</th><th>Estado del cobro</th><th>Aplicado</th></tr></thead><tbody><?php foreach($reviewCharges as $c):?><tr><?php if($manage):?><td><input type="checkbox" class="ec-check charge-select" name="cargos[]" value="<?=$c['id']?>" aria-label="Seleccionar cargo <?=e($c['concepto'])?>"></td><?php endif;?><td><?=e($c['periodo'])?></td><td><?=e($c['concepto'])?></td><td><?=e($c['pagado_por'])?></td><td><?=money($c['importe'])?></td><td><?=e(['COBRAR'=>'Cobrar','GASTO'=>'Gasto','REVISAR'=>'Sin revisar'][$c['naturaleza']])?></td><td><?=e(economy_charge_state($c))?></td><td><?=money($c['aplicado'])?><?php if(economy_historical_amount($c)):?><br><small>Histórico: <?=economy_euro(economy_historical_amount($c))?></small><?php endif;?></td></tr><?php endforeach;?><?php if(!$reviewCharges):?><tr><td colspan="<?=$manage?8:7?>" class="ec-empty">No hay cargos en este periodo.</td></tr><?php endif;?></tbody></table></div>
<?php if($manage&&$reviewCharges):?><div class="ec-actions"><select name="naturaleza"><option value="COBRAR">Deuda del inquilino</option><option value="GASTO">Gasto del propietario</option><option value="REVISAR">Sin revisar</option></select><button class="btn primary">Clasificar seleccionados</button></div><?php endif;?></form></section>
<?php elseif($tab==='cobros'):?>
<section class="panel"><div class="page-head"><h3>Cobros registrados</h3><?php if($manage):?><button type="button" class="btn primary" data-new-payment>+ Registrar cobro</button><?php endif;?></div><div class="ec-subnav"><a class="btn <?=$incomeBasis==='mensualidad'?'primary':'outline'?>" href="<?=e(preg_replace('/criterio=[^&]+/','criterio=mensualidad',$target))?>">Por mensualidad</a><a class="btn <?=$incomeBasis==='fecha'?'primary':'outline'?>" href="<?=e(preg_replace('/criterio=[^&]+/','criterio=fecha',$target))?>">Por fecha de recepción</a></div><p>Ingresos ordinarios del periodo mostrado: <strong><?=ec_money($registered)?></strong></p><p class="muted">Los ingresos sin aplicar se muestran según su mensualidad propuesta; no reducen la deuda hasta confirmar. Si el ingreso cubre varios meses, solo se suma la parte correspondiente al periodo.</p><p class="muted">Saldo sin aplicar de todo el historial: <strong><?=ec_money($unassigned)?></strong>. No se descuenta automáticamente de la deuda.</p><div class="table-wrap"><table><thead><tr><th>Fecha de recepción</th><th>Concepto / mensualidad</th><th>Ingreso total</th><th>Del periodo</th><th>Aplicado total</th><th>Disponible</th><?php if($manage):?><th>Acciones</th><?php endif;?></tr></thead><tbody><?php foreach($visibleIncomes as $i):?><tr><td><?=e($i['fecha'])?></td><td><?=e($i['concepto'])?><br><small><?=e($i['view_periods'].' · '.$i['view_source'])?></small></td><td><?=money($i['importe'])?></td><td><?=ec_money($i['view_amount'])?></td><td><?=money($i['aplicado'])?></td><td><?=ec_money(economy_cents($i['importe'])-economy_cents($i['aplicado']))?></td><?php if($manage):?><td><?php if(economy_cents($i['importe'])>economy_cents($i['aplicado'])):?><a class="btn outline" href="<?=e(ec_link($year,$location,$tenant,$monthFilter,'conciliar',$history).'&ingreso='.(int)$i['id'])?>">Aplicar</a><?php else:?>—<?php endif;?></td><?php endif;?></tr><?php endforeach;?><?php if(!$visibleIncomes):?><tr><td colspan="<?=$manage?7:6?>" class="ec-empty">No hay cobros en este periodo.</td></tr><?php endif;?></tbody></table></div></section>
<?php elseif($tab==='conciliar'):?>
<section class="panel"><h3>Conciliación de cobros</h3><p class="muted">Puedes repartir ingresos entre todos los cargos del inquilino, incluso de otros meses o contratos. Los filtros superiores no limitan el reparto.</p><div class="ec-subnav"><a class="btn <?=$mode==='manual'?'primary':'outline'?>" href="<?=e(ec_link($year,$location,$tenant,$monthFilter,'conciliar'))?>">Manual</a><a class="btn <?=$mode==='asistida'?'primary':'outline'?>" href="<?=e(ec_link($year,$location,$tenant,$monthFilter,'conciliar',false,'asistida'))?>">Asistida</a></div><?php if($mode==='manual'):?><p>Disponible sin aplicar (historial): <strong><?=ec_money($unassigned)?></strong></p><?php if($manage):?><button class="btn primary" type="button" data-open-payment>Registrar o aplicar un cobro</button><?php else:?><p class="muted">Tu perfil permite consultar, pero no modificar cobros.</p><?php endif;?><?php else:?><p class="muted">Propuesta de <?=$history?'todo el historial':($monthFilter?sprintf('%02d/%04d',$monthFilter,$year):$year)?>. Revísala antes de confirmar.</p><a class="btn outline" href="<?=e(ec_link($year,$location,$tenant,$monthFilter,'conciliar',!$history,'asistida'))?>"><?=$history?'Volver al periodo filtrado':'Revisar historial completo'?></a><?php endif;?></section>
<?php if($mode==='asistida')require __DIR__.'/../app/cobros_assisted_view.php';?>
<?php elseif($tab==='historial'):?>
<section class="panel"><h3>Aplicaciones registradas</h3><?php if(($user['rol']??'')==='ADMIN'):?><p class="muted">Los pagos históricos sin ingreso asociado se consultan y rectifican en <a href="regularizacion.php?tab=confirmados">Regularización histórica</a>.</p><?php endif;?><div class="ec-subnav"><a class="btn <?=$incomeBasis==='mensualidad'?'primary':'outline'?>" href="<?=e(preg_replace('/criterio=[^&]+/','criterio=mensualidad',$target))?>">Por mensualidad</a><a class="btn <?=$incomeBasis==='fecha'?'primary':'outline'?>" href="<?=e(preg_replace('/criterio=[^&]+/','criterio=fecha',$target))?>">Por fecha de recepción</a></div><div class="table-wrap"><table><thead><tr><th>Ingreso</th><th>Cargo</th><th>Importe</th><th>Acción</th></tr></thead><tbody><?php foreach($visibleApplications as $a):?><tr><td><?=e($a['fecha'].' · '.$a['ingreso'])?></td><td><?=e($a['periodo'].' · '.$a['cargo'])?></td><td><?=money($a['importe'])?></td><td><?php if($manage&&$a['origen']==='NORMAL'):?><form method="post" action="<?=e($target)?>" data-app-confirm="¿Retirar la aplicación conservando el ingreso?"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="unlink"><input type="hidden" name="inquilino" value="<?=$tenant?>"><input type="hidden" name="aplicacion_id" value="<?=$a['id']?>"><button class="btn outline">Desvincular</button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?><?php if(!$visibleApplications):?><tr><td colspan="4" class="ec-empty">No hay aplicaciones en este periodo.</td></tr><?php endif;?></tbody></table></div></section>
<?php endif;?>
<?php if($manage&&($tab==='cobros'||($tab==='conciliar'&&$mode==='manual'))):?><dialog class="ec-dialog" id="payment-dialog" aria-labelledby="payment-title"><div class="page-head"><h3 id="payment-title">Registrar o aplicar un cobro</h3><button type="button" class="btn outline" data-close-payment>Cerrar</button></div><?php if($paymentError&&$error):?><div class="notice error" role="alert"><?=e($error)?></div><?php endif;?><?php if($missingIncome):?><div class="notice error">El ingreso solicitado ya no está disponible. Selecciona otro ingreso o vuelve al listado.</div><?php endif;?><form id="payment-form" method="post" action="<?=e($target)?>" class="form-grid ec-form"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="apply"><input type="hidden" name="inquilino" value="<?=$tenant?>">
<div class="full"><label>Origen del dinero</label><select name="ingreso_id" id="income-id"><option value="0">Registrar cobro nuevo</option><?php foreach($incomes as $i):$available=economy_cents($i['importe'])-economy_cents($i['aplicado']);if($available<=0)continue;?><option value="<?=$i['id']?>" data-available="<?=$available?>" data-period="<?=e(economy_income_period($i)['period'])?>" data-types="<?=e(implode(',',economy_payment_types($i['concepto'])))?>"><?=e($i['fecha'].' · '.$i['concepto'].' · disponible '.ec_money($available))?></option><?php endforeach;?></select></div>
<div class="new-income"><label>Fecha</label><input type="date" name="fecha" value="<?=e($paymentError?($_POST['fecha']??date('Y-m-d')):date('Y-m-d'))?>"></div><div class="new-income"><label>Importe recibido (€)</label><input type="number" id="received-amount" name="importe" min=".01" step=".01" value="<?=e($paymentError?($_POST['importe']??''):'')?>"></div><div class="new-income"><label>Concepto</label><input name="concepto" maxlength="255" value="<?=e($paymentError?($_POST['concepto']??'Cobro mensual'):'Cobro mensual')?>"></div><div class="new-income"><label>Método</label><select name="metodo"><?php foreach(['Transferencia','Bizum','Efectivo','Otro'] as $method):?><option <?=$paymentError&&($_POST['metodo']??'')===$method?'selected':''?>><?=e($method)?></option><?php endforeach;?></select></div>
<div class="full new-income"><label class="mgmt-check-label"><input type="checkbox" class="mgmt-check" id="auto-payment" name="conciliar_ahora" value="1" <?=(!$paymentError||isset($_POST['conciliar_ahora']))?'checked':''?>><span>Conciliar automáticamente al guardar (clasifica cargos inequívocos y aplica el importe al mes y concepto indicados).</span></label></div>
<div class="full"><label for="allocation-period">Mensualidad / reparto del cobro</label><select id="allocation-period" name="periodo_alquiler"><option value="">Sin mensualidad / reparto manual entre meses</option><?php foreach(array_unique(array_column(array_reverse($charges),'periodo')) as $month):?><option value="<?=e($month)?>" <?=$monthFilter&&$month===sprintf('%04d-%02d',$year,$monthFilter)?'selected':''?>>Solo <?=e($month)?></option><?php endforeach;?></select><div id="manual-payment-controls" style="margin-top:8px"><div class="ec-actions"><button type="button" class="btn outline" id="propose-payment">Proponer distribución</button><button type="button" class="btn outline" id="clear-payment">Limpiar reparto</button></div><p class="muted">La propuesta es editable. No se guarda hasta confirmar. Si faltan cargos clasificados, usa <a href="<?=e(ec_link($year,$location,$tenant,$monthFilter,'conciliar',false,'asistida'))?>">Conciliación asistida</a>.</p><p id="allocation-summary" aria-live="polite"></p></div><p id="auto-payment-help" class="muted" hidden>Se guardará un único ingreso y se distribuirá únicamente entre cargos inequívocos de la mensualidad y concepto indicados. Si no se puede conciliar, quedará registrado como disponible. Desmarca la opción automática para revisar el reparto manual.</p></div>
<div class="table-wrap" id="manual-payment-table"><table><thead><tr><th>Periodo / cargo</th><th>Pendiente</th><th>Aplicar (€)</th></tr></thead><tbody><?php $allocationCharges=$charges;usort($allocationCharges,fn($a,$b)=>strcmp($a['periodo'],$b['periodo'])?:((int)$a['id']<=>(int)$b['id']));foreach($allocationCharges as $c):$due=economy_charge_pending($c);if($c['naturaleza']!=='COBRAR'||$due<=0)continue;?><tr><td><?=e($c['periodo'].' · '.$c['concepto'])?></td><td><?=ec_money($due)?></td><td><input type="number" step=".01" min="0" max="<?=economy_decimal($due)?>" class="allocation-input" data-period="<?=e($c['periodo'])?>" data-type="<?=e(economy_payment_type($c['tipo']))?>" data-due="<?=$due?>" name="aplicar[<?=$c['id']?>]" aria-label="Importe a aplicar a <?=e($c['concepto'])?>"></td></tr><?php endforeach;?></tbody></table></div>
<div class="full"><label class="mgmt-check-label new-income"><input type="checkbox" class="mgmt-check" name="sin_mensualidad" value="1" <?=$paymentError&&isset($_POST['sin_mensualidad'])?'checked':''?>><span>Este nuevo cobro no corresponde a una única mensualidad.</span></label><p class="muted">Puedes repartir un cobro entre varios meses o dejar parte sin aplicar. No introduzcas de nuevo pagos que ya están registrados: selecciónalos arriba.</p><div class="actions"><button class="btn primary" id="save-payment">Guardar cobro y aplicaciones</button><button type="button" class="btn outline" data-close-payment>Cancelar</button></div></div></form></dialog><?php endif;?>
<?php endif;endif;?></main></div>
<script>
// Compatibilidad con enlaces antiguos que usaban fragmentos.
const oldTab=location.hash==='#cargos'?'cargos':location.hash==='#registrar-cobro'?'conciliar':'';
if(oldTab&&!new URLSearchParams(location.search).has('tab')){const u=new URL(location.href);u.searchParams.set('tab',oldTab);u.hash='';location.replace(u.toString());}
const all=document.getElementById('select-all');if(all)all.addEventListener('change',()=>document.querySelectorAll('.charge-select').forEach(x=>x.checked=all.checked));
const income=document.getElementById('income-id');
if(income){
 const received=document.getElementById('received-amount'),period=document.getElementById('allocation-period'),inputs=Array.from(document.querySelectorAll('.allocation-input')),output=document.getElementById('allocation-summary');
 const cents=v=>{const s=String(v).replace(',','.');return /^\d{1,8}(\.\d{1,2})?$/.test(s)?Math.round(Number(s)*100):0;};
 const euro=v=>new Intl.NumberFormat('es-ES',{style:'currency',currency:'EUR'}).format(v/100);
 const available=()=>income.value==='0'?cents(received.value):Number(income.selectedOptions[0].dataset.available||0);
 const total=()=>inputs.reduce((a,x)=>a+cents(x.value),0);
 const update=()=>{const v=available(),a=total();output.textContent='Disponible: '+euro(v)+' · Aplicado: '+euro(a)+' · '+(a>v?'Exceso: ':'Sin aplicar: ')+euro(Math.abs(v-a));output.style.color=a>v?'#c33434':'';};
 const clear=()=>{inputs.forEach(x=>x.value='');update();};
 const concept=document.querySelector('#payment-form [name=concepto]');
 const types=()=>{if(income.value!=='0')return (income.selectedOptions[0].dataset.types||'').split(',').filter(Boolean);const t=concept.value.toLowerCase();return Object.entries({alquiler:/\b(alquiler|renta)\b/,basura:/\bbasura\b/,internet:/\binternet\b/,luz:/\b(luz|electricidad)\b/,agua:/\bagua\b/}).filter(([k,re])=>re.test(t)).map(([k])=>k);};
 const propose=()=>{if(isAuto()){clear();return;}let left=available();const kinds=types();inputs.forEach(x=>{x.value='';if(period.value===x.dataset.period&&(!kinds.length||kinds.includes(x.dataset.type))){const a=Math.min(left,Number(x.dataset.due));if(a>0)x.value=(a/100).toFixed(2);left-=a;}});update();};
 concept.addEventListener('input',()=>{if(income.value==='0'&&!edited&&period.value)propose();});
 const date=document.querySelector('#payment-form [name=fecha]');
 const auto=document.getElementById('auto-payment'),noMonth=document.querySelector('#payment-form [name=sin_mensualidad]');
 const isAuto=()=>income.value==='0'&&auto.checked&&!noMonth.checked;
 const syncMethod=()=>{const automatic=isAuto();document.getElementById('manual-payment-controls').hidden=automatic;document.getElementById('manual-payment-table').hidden=automatic;document.getElementById('auto-payment-help').hidden=!automatic;inputs.forEach(x=>x.disabled=automatic);auto.disabled=income.value!=='0'||noMonth.checked;if(automatic)clear();};
 auto.addEventListener('change',()=>{syncMethod();if(!isAuto()&&period.value)propose();});
 noMonth.addEventListener('change',()=>{if(noMonth.checked){auto.checked=false;period.value='';clear();}syncMethod();});

 const initialMonth=period.value;let edited=false,chosen=false;
 const selectPeriod=m=>{if(!/^(19\d{2}|20\d{2}|2100)-(0[1-9]|1[0-2])$/.test(m||''))return false;if(!Array.from(period.options).some(o=>o.value===m))period.add(new Option('Solo '+m,m));period.value=m;return true;};
 const sync=()=>{document.querySelectorAll('.new-income').forEach(d=>{const show=income.value==='0';d.hidden=!show;d.querySelectorAll('input,select').forEach(x=>x.disabled=!show)});edited=false;chosen=false;clear();const m=income.value==='0'?(initialMonth||date.value.slice(0,7)):income.selectedOptions[0].dataset.period;if(selectPeriod(m))propose();else period.value='';if(income.value==='0'&&noMonth.checked)period.value='';syncMethod();};
 income.addEventListener('change',sync);
 received.addEventListener('input',()=>{if(income.value==='0'&&!edited&&period.value)propose();else update();});
 date.addEventListener('change',()=>{if(!edited&&!chosen&&selectPeriod(date.value.slice(0,7)))propose();});
 period.addEventListener('change',()=>{chosen=true;if(period.value&&income.value==='0')noMonth.checked=false;syncMethod();if(!edited&&period.value)propose();else update();});
 inputs.forEach(x=>x.addEventListener('input',()=>{edited=true;update();}));
 document.getElementById('clear-payment').addEventListener('click',()=>{edited=true;clear();});
 document.getElementById('propose-payment').addEventListener('click',()=>{edited=false;propose();});
 document.getElementById('payment-form').addEventListener('submit',ev=>{if(income.value==='0'&&!period.value&&(!noMonth.checked||isAuto())){ev.preventDefault();window.appNotice('Selecciona una mensualidad o indica que el cobro no corresponde a una única mensualidad.');return;}if(!isAuto()&&total()>available()){ev.preventDefault();window.appNotice('El reparto supera el importe disponible.');}});
 const dialog=document.getElementById('payment-dialog');
 const selectedIncome=<?=json_encode((string)$requestedIncome)?>;
 const missing=<?=json_encode((bool)$missingIncome)?>;
 const failed=<?=json_encode($paymentError)?>;
 const posted=<?=json_encode($paymentError&&is_array($_POST['aplicar']??null)?(object)$_POST['aplicar']:(object)[],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
 const postedPeriod=<?=json_encode($paymentError?(string)($_POST['periodo_alquiler']??''):'',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
 const save=document.getElementById('save-payment');
 if(selectedIncome!=='0'&&Array.from(income.options).some(o=>o.value===selectedIncome))income.value=selectedIncome;
 sync();
 if(failed&&!missing){if(postedPeriod)selectPeriod(postedPeriod);else period.value='';inputs.forEach(x=>{const key=x.name.match(/\[(\d+)\]/);x.value=key&&Object.hasOwn(posted,key[1])?posted[key[1]]:'';});edited=true;syncMethod();update();}
 if(missing){save.disabled=true;income.addEventListener('change',()=>save.disabled=false,{once:true});}
 document.querySelectorAll('[data-new-payment]').forEach(x=>x.addEventListener('click',()=>{income.value='0';auto.checked=true;noMonth.checked=false;sync();save.disabled=false;dialog.showModal();}));
 document.querySelectorAll('[data-open-payment]').forEach(x=>x.addEventListener('click',()=>dialog.showModal()));
 document.querySelectorAll('[data-close-payment]').forEach(x=>x.addEventListener('click',()=>dialog.close()));
 if((selectedIncome!=='0'||failed||new URLSearchParams(location.search).has('nuevo'))&&!dialog.open)dialog.showModal();
}
</script></body></html>
