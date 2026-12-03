<?php
require __DIR__.'/../app/bootstrap.php';
require_login();
require_once __DIR__.'/../app/recurring_charges.php';
require_once __DIR__.'/../app/economy.php';
$user=current_user();$manage=in_array($user['rol'],['ADMIN','GESTOR'],true);
$ready=economy_ready($pdo);
$year=(int)($_GET['anio']??date('Y'));if($year<1900||$year>2100)$year=(int)date('Y');
$tenant=(int)($_GET['inquilino']??0);$location=(int)($_GET['ubicacion']??0);$monthFilter=(int)($_GET['mes']??0);if($monthFilter<0||$monthFilter>12)$monthFilter=0;
$error='';$ok=(string)($_SESSION['economy_flash']??'');unset($_SESSION['economy_flash']);
if($ready&&$_SERVER['REQUEST_METHOD']!=='POST'&&$manage)sync_recurring_charges($pdo);
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  if(!$ready||!$manage)throw new RuntimeException('Función no disponible.');
  $tenant=(int)($_POST['inquilino']??0);$action=$_POST['action']??'';
  $pdo->beginTransaction();economy_lock_tenant($pdo,$tenant);
  if($action==='classify'){
   $ids=$_POST['cargos']??[];if(!is_array($ids))throw new RuntimeException('Selección no válida.');
   economy_classify($pdo,$tenant,$ids,(string)($_POST['naturaleza']??''),(int)$user['id']);
   $ok='Clasificación guardada.';
  }elseif($action==='apply'){
   $amounts=[];foreach(($_POST['aplicar']??[]) as $id=>$v){if(trim((string)$v)!==''){$c=economy_cents($v);if($c>0)$amounts[(int)$id]=$c;}}
   $income=(int)($_POST['ingreso_id']??0);
   if(!$income){
    $amount=economy_cents($_POST['importe']??'');$date=(string)($_POST['fecha']??'');$method=(string)($_POST['metodo']??'');$concept=trim((string)($_POST['concepto']??''));
    if($amount<=0||$concept===''||strlen($concept)>255||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))||!in_array($method,['Transferencia','Bizum','Efectivo','Otro'],true))throw new RuntimeException('Revisa la fecha, importe, concepto y método del nuevo cobro.');
    $period=(string)($_POST['periodo_alquiler']??'');if($period!==''&&economy_month_param($period,'')==='')throw new RuntimeException('Mensualidad no válida.');
    $q=$pdo->prepare("INSERT INTO ingresos(fecha,importe,concepto,inquilino_id,metodo,periodo_alquiler,origen) VALUES(?,?,?,?,?,?,'NORMAL')");
    $q->execute([$date,economy_decimal($amount),$concept,$tenant,$method,$period?:null]);$income=(int)$pdo->lastInsertId();
   }elseif(!$amounts)throw new RuntimeException('Indica al menos un importe a aplicar.');
   economy_apply($pdo,$tenant,$income,$amounts,(int)$user['id']);$ok='Cobro guardado y aplicaciones registradas. El sobrante permanece sin aplicar.';
  }elseif($action==='unlink'){
   $id=(int)($_POST['aplicacion_id']??0);
   $q=$pdo->prepare('SELECT a.ingreso_id FROM ingresos_aplicaciones a JOIN ingresos i ON i.id=a.ingreso_id WHERE a.id=? AND i.inquilino_id=? FOR UPDATE');$q->execute([$id,$tenant]);$source=(int)$q->fetchColumn();if(!$source)throw new RuntimeException('Aplicación no encontrada.');
   economy_receipt_guard($pdo,'INGRESO',$source);
   $q=$pdo->prepare("DELETE a FROM ingresos_aplicaciones a JOIN ingresos i ON i.id=a.ingreso_id WHERE a.id=? AND i.inquilino_id=? AND i.origen='NORMAL'");
   $q->execute([$id,$tenant]);if(!$q->rowCount())throw new RuntimeException('Aplicación no encontrada o protegida.');
   $ok='Aplicación retirada; se conserva el ingreso original.';
  }else throw new RuntimeException('Operación no válida.');
  $pdo->commit();$_SESSION['economy_flash']=$ok;
  header('Location: cobros.php?anio='.$year.'&ubicacion='.$location.'&inquilino='.$tenant.'&mes='.$monthFilter);exit;
 }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex instanceof PDOException?'No se pudo completar la operación. No se guardaron cambios.':$ex->getMessage();}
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
 $summary['pending']=$summary['due']-$summary['applied'];
 if($tenant){
  $q=$pdo->prepare(economy_charge_sql().' WHERE c.inquilino_id=? ORDER BY periodo DESC,c.id DESC');$q->execute([$tenant]);$charges=$q->fetchAll();
  $q=$pdo->prepare(economy_income_sql()." WHERE i.inquilino_id=? AND i.origen IN ('NORMAL','COMPENSACION_DEUDA') ORDER BY i.fecha DESC,i.id DESC");$q->execute([$tenant]);$incomes=$q->fetchAll();
  $q=$pdo->prepare('SELECT a.*,i.fecha,i.concepto ingreso,i.origen,c.concepto cargo FROM ingresos_aplicaciones a JOIN ingresos i ON i.id=a.ingreso_id JOIN cargos c ON c.id=a.cargo_id WHERE i.inquilino_id=? ORDER BY a.id DESC');$q->execute([$tenant]);$applications=$q->fetchAll();
 }
}
function ec_money(int $c): string {return money($c/100);}
function ec_link(int $year,int $location,int $tenant=0,int $month=0): string{return 'cobros.php?'.http_build_query(['anio'=>$year,'ubicacion'=>$location,'inquilino'=>$tenant,'mes'=>$month]);}
$target=ec_link($year,$location,$tenant,$monthFilter);
$reviewCharges=array_filter($charges,fn($c)=>!$monthFilter||$c['periodo']===sprintf('%04d-%02d',$year,$monthFilter));
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Control de cobros · <?=e(app_setting('nombre_app','APP Alquileres'))?></title><link rel="icon" href="assets/favicon.svg"><link rel="stylesheet" href="assets/app.css"><style>:root{--blue:<?=e(app_setting('color_principal','#2859a6'))?>}.ec-cell{display:block;min-width:76px;text-align:center;padding:7px;border-radius:6px;background:#f0f3f6}.ec-paid{background:#e5f5ec;color:#176b3e}.ec-partial{background:#fff1d8;color:#8a5809}.ec-pending{background:#fce8e7;color:#9c2626}.ec-review{outline:2px solid #d5a44b}.ec-cell small{display:block}.ec-form input[type=number]{width:115px}.ec-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.ec-form .table-wrap{grid-column:1/-1}.ec-form [hidden]{display:none!important}.ec-form label{display:block}.ec-check{width:auto!important;min-height:0!important}.ec-filters{display:flex;flex-wrap:wrap;gap:10px;align-items:end}.ec-filters select,.ec-filters input{padding:9px;border:1px solid var(--line);border-radius:8px}.ec-form .full{grid-column:1/-1}</style></head>
<body><header class="topbar"><a class="brand" href="index.php"><img src="<?=e(app_setting('logo_url','assets/logo.svg'))?>" alt="APP Alquileres" style="width:220px;max-width:45vw"></a><div class="userbox"><span><?=e($user['nombre'])?></span><a class="btn outline" href="index.php">Volver</a></div></header>
<div class="layout"><?php require_once __DIR__.'/../app/sidebar.php'; render_sidebar('cobros'); ?>
<main class="content"><div class="page-head"><div><h1>Control de cobros</h1><p class="muted">Cargos clasificados, cobros aplicados y saldos por periodo.</p></div><?php if($ready&&$manage):?><a class="btn primary" href="conciliacion_asistida.php?inquilino=<?=$tenant?>">Conciliación asistida</a><?php endif;?></div>
<?php if(!$ready):?><div class="notice error">Esta función requiere la migración migrations/20261203_conciliacion.sql. Haz un backup e impórtala en la base de datos activa antes de continuar.</div>
<?php else:?>
<?php if($error):?><div class="notice error" role="alert"><?=e($error)?></div><?php endif;?><?php if($ok):?><div class="notice" role="status"><?=e($ok)?></div><?php endif;?>
<section class="panel"><form class="ec-filters" method="get"><div><label>Año</label><input type="number" name="anio" min="1900" max="2100" value="<?=$year?>"></div><div><label>Mes</label><select name="mes"><option value="0">Todo el año</option><?php foreach(['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'] as $n=>$label):?><option value="<?=$n+1?>" <?=$monthFilter===$n+1?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></div><div><label>Ubicación</label><select name="ubicacion"><option value="0">Todas</option><?php foreach($locations as $l):?><option value="<?=$l['id']?>" <?=$location===(int)$l['id']?'selected':''?>><?=e($l['nombre'])?></option><?php endforeach;?></select></div><div><label>Inquilino</label><select name="inquilino"><option value="0">Todos</option><?php foreach($tenants as $t):?><option value="<?=$t['id']?>" <?=$tenant===(int)$t['id']?'selected':''?>><?=e($t['nombre'].' · '.($t['ubicacion']??''))?></option><?php endforeach;?></select></div><button class="btn primary">Filtrar</button></form></section>
<div class="kpis"><?php foreach(['due'=>'A cobrar','applied'=>'Cobros aplicados','pending'=>'Pendiente conciliado','expense'=>'Gastos del propietario','review'=>'Cargos por revisar'] as $k=>$label):?><div class="kpi"><span><?=e($label)?></span><strong><?=$k==='review'?(int)$summary[$k]:ec_money($summary[$k])?></strong></div><?php endforeach;?></div>
<?php if(contract_economy_ready($pdo)):?><p class="muted">El control anual utiliza la ubicación contractual de los cargos. Al seleccionar un inquilino, su ficha de conciliación muestra todos sus movimientos para poder repartir un cobro entre contratos. <a href="estadisticas.php">Consultar informes por inmueble</a>.</p><?php endif;?>
<p class="muted">Resumen de <?=$monthFilter?sprintf('%02d/%04d',$monthFilter,$year):$year?>. El pendiente solo incluye cargos clasificados como deuda; no incluye registros sin revisar. Las aplicaciones pueden incluir compensaciones de fianza y pagos de otras fechas. No es un informe de caja.</p>
<section class="panel"><h2>Control anual · <?=$year?></h2><div class="table-wrap"><table><thead><tr><th>Inquilino / unidad</th><?php foreach(['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'] as $m):?><th><?=e($m)?></th><?php endforeach;?></tr></thead><tbody>
<?php foreach($visible as $t):$tid=(int)$t['id'];if($tenant&&$tid!==$tenant)continue;if(!isset($annual[$tid])&&$t['estado']!=='ACTIVO')continue;?><tr><td><a href="ficha_inquilino.php?id=<?=$tid?>"><strong><?=e($t['nombre'])?></strong></a><br><a href="<?=e(ec_link($year,$location,$tid))?>#cargos"><small>Conciliar cargos</small></a><br><small><?=e(($t['ubicacion']??'').' / '.($t['unidad']??'').' · '.$t['estado'])?></small></td>
<?php for($m=1;$m<=12;$m++):$c=$annual[$tid][$m]??['due'=>0,'applied'=>0,'review'=>0,'expense'=>0];$pending=$c['due']-$c['applied'];$state=$c['due']>0?($pending===0?'Pagado':($c['applied']>0?'Parcial':'Pendiente')):($c['review']?'Revisar':'—');$class=$c['due']>0?($pending===0?'ec-paid':($c['applied']>0?'ec-partial':'ec-pending')):'';?>
<td><a class="ec-cell <?=$class?> <?=$c['review']?'ec-review':''?>" href="<?=e(ec_link($year,$location,$tid,$m))?>#cargos" title="<?=e($state)?>"><?=e($state)?><?php if($pending>0):?><small><?=ec_money($pending)?></small><?php endif;?><?php if($c['review']):?><small><?=$c['review']?> revisar</small><?php endif;?></a></td><?php endfor;?></tr><?php endforeach;?></tbody></table></div><p class="muted">Selecciona un inquilino para clasificar y conciliar sus cargos. Los estados representan conciliación, no vencimiento por fecha.</p></section>
<?php if($selected):?><div class="page-head"><div><h2><?=e($selected['nombre'])?></h2><p class="muted"><?=e(($selected['ubicacion']??'').' / '.($selected['unidad']??''))?> · Historial completo</p></div><div class="actions"><a class="btn outline" href="ficha_inquilino.php?id=<?=$tenant?>">Ficha del inquilino</a><a class="btn outline" href="pdf_inquilino.php?id=<?=$tenant?>">PDF histórico</a></div></div>
<section class="panel" id="cargos"><h3>Clasificar cargos <?=$monthFilter?'· '.sprintf('%02d/%04d',$monthFilter,$year):'· Historial completo'?></h3><?php if($monthFilter):?><p><a class="btn outline" href="<?=e(ec_link($year,$location,$tenant))?>#cargos">Ver todos los periodos</a></p><?php endif;?><p class="muted">Marca varios registros. «Cobrar» representa deuda del inquilino; «Gasto» es un coste del propietario. El antiguo estado manual no acredita un cobro.</p>
<form method="post" action="<?=e($target)?>"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="classify"><input type="hidden" name="inquilino" value="<?=$tenant?>">
<div class="table-wrap"><table><thead><tr><?php if($manage):?><th><input type="checkbox" class="ec-check" id="select-all" aria-label="Seleccionar todos"></th><?php endif;?><th>Mes</th><th>Concepto</th><th>Pagado por (antiguo)</th><th>Importe</th><th>Clasificación</th><th>Estado manual</th><th>Aplicado</th></tr></thead><tbody><?php foreach($reviewCharges as $c):?><tr><?php if($manage):?><td><input type="checkbox" class="ec-check charge-select" name="cargos[]" value="<?=$c['id']?>" aria-label="Seleccionar cargo <?=e($c['concepto'])?>"></td><?php endif;?><td><?=e($c['periodo'])?></td><td><?=e($c['concepto'])?></td><td><?=e($c['pagado_por'])?></td><td><?=money($c['importe'])?></td><td><?=e(['COBRAR'=>'Cobrar','GASTO'=>'Gasto','REVISAR'=>'Sin revisar'][$c['naturaleza']])?></td><td><?=e($c['estado_pago'])?></td><td><?=money($c['aplicado'])?></td></tr><?php endforeach;?></tbody></table></div>
<?php if($manage):?><div class="ec-actions"><select name="naturaleza"><option value="COBRAR">Deuda del inquilino</option><option value="GASTO">Gasto del propietario</option><option value="REVISAR">Sin revisar</option></select><button class="btn primary">Clasificar seleccionados</button></div><?php endif;?></form></section>
<?php $unassigned=0;foreach($incomes as $i)$unassigned+=economy_cents($i['importe'])-economy_cents($i['aplicado']);?>
<section class="panel"><h3>Cobros registrados</h3><p class="muted">Saldo sin aplicar de todo el historial: <strong><?=ec_money($unassigned)?></strong>. No se descuenta automáticamente de la deuda.</p><div class="table-wrap"><table><thead><tr><th>Fecha</th><th>Concepto</th><th>Importe</th><th>Aplicado</th><th>Disponible</th></tr></thead><tbody><?php foreach($incomes as $i):?><tr><td><?=e($i['fecha'])?></td><td><?=e($i['concepto'])?><br><small><?=e($i['origen'])?></small></td><td><?=money($i['importe'])?></td><td><?=money($i['aplicado'])?></td><td><?=ec_money(economy_cents($i['importe'])-economy_cents($i['aplicado']))?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php if($manage):?><section class="panel" id="registrar-cobro"><h3>Registrar o aplicar un cobro</h3><form id="payment-form" method="post" action="<?=e($target)?>" class="form-grid ec-form"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="apply"><input type="hidden" name="inquilino" value="<?=$tenant?>">
<div class="full"><label>Origen del dinero</label><select name="ingreso_id" id="income-id"><option value="0">Registrar cobro nuevo</option><?php foreach($incomes as $i):$available=economy_cents($i['importe'])-economy_cents($i['aplicado']);if($available<=0)continue;?><option value="<?=$i['id']?>" data-available="<?=$available?>" data-period="<?=e(economy_month_param($i['periodo_alquiler']?:substr($i['fecha'],0,7),''))?>"><?=e($i['fecha'].' · '.$i['concepto'].' · disponible '.ec_money($available))?></option><?php endforeach;?></select></div>
<div class="new-income"><label>Fecha</label><input type="date" name="fecha" value="<?=date('Y-m-d')?>"></div><div class="new-income"><label>Importe recibido (€)</label><input type="number" id="received-amount" name="importe" min=".01" step=".01"></div><div class="new-income"><label>Concepto</label><input name="concepto" maxlength="255" value="Cobro alquiler"></div><div class="new-income"><label>Método</label><select name="metodo"><?php foreach(['Transferencia','Bizum','Efectivo','Otro'] as $method):?><option><?=e($method)?></option><?php endforeach;?></select></div>
<div class="full"><label for="allocation-period">Repartir el cobro</label><select id="allocation-period" name="periodo_alquiler"><option value="">Sin limitar mes (deudas antiguas primero)</option><?php foreach(array_unique(array_column(array_reverse($charges),'periodo')) as $month):?><option value="<?=e($month)?>" <?=$monthFilter&&$month===sprintf('%04d-%02d',$year,$monthFilter)?'selected':''?>>Solo <?=e($month)?></option><?php endforeach;?></select><div class="ec-actions" style="margin-top:8px"><button type="button" class="btn outline" id="propose-payment">Proponer distribución</button><button type="button" class="btn outline" id="clear-payment">Limpiar reparto</button></div><p class="muted">La propuesta es editable. No se guarda hasta confirmar. Si faltan cargos clasificados, usa <a href="conciliacion_asistida.php?inquilino=<?=$tenant?>">Conciliación asistida</a>.</p><p id="allocation-summary" aria-live="polite"></p></div>
<div class="table-wrap"><table><thead><tr><th>Periodo / cargo</th><th>Pendiente</th><th>Aplicar (€)</th></tr></thead><tbody><?php $allocationCharges=$charges;usort($allocationCharges,fn($a,$b)=>strcmp($a['periodo'],$b['periodo'])?:((int)$a['id']<=>(int)$b['id']));foreach($allocationCharges as $c):$due=economy_cents($c['importe'])-economy_cents($c['aplicado']);if($c['naturaleza']!=='COBRAR'||$due<=0)continue;?><tr><td><?=e($c['periodo'].' · '.$c['concepto'])?></td><td><?=ec_money($due)?></td><td><input type="number" step=".01" min="0" max="<?=economy_decimal($due)?>" class="allocation-input" data-period="<?=e($c['periodo'])?>" data-due="<?=$due?>" name="aplicar[<?=$c['id']?>]" aria-label="Importe a aplicar a <?=e($c['concepto'])?>"></td></tr><?php endforeach;?></tbody></table></div>
<div class="full"><p class="muted">Puedes repartir un cobro entre varios meses o dejar parte sin aplicar. No introduzcas de nuevo pagos que ya están registrados: selecciónalos arriba.</p><button class="btn primary">Guardar cobro y aplicaciones</button></div></form></section><?php endif;?>
<section class="panel"><h3>Aplicaciones registradas</h3><div class="table-wrap"><table><thead><tr><th>Ingreso</th><th>Cargo</th><th>Importe</th><th>Acción</th></tr></thead><tbody><?php foreach($applications as $a):?><tr><td><?=e($a['fecha'].' · '.$a['ingreso'])?></td><td><?=e($a['cargo'])?></td><td><?=money($a['importe'])?></td><td><?php if($manage&&$a['origen']==='NORMAL'):?><form method="post" action="<?=e($target)?>" onsubmit="return confirm('¿Retirar la aplicación conservando el ingreso?')"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="unlink"><input type="hidden" name="inquilino" value="<?=$tenant?>"><input type="hidden" name="aplicacion_id" value="<?=$a['id']?>"><button class="btn outline">Desvincular</button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php endif;endif;?></main></div>
<script>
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
 const propose=()=>{let left=available();inputs.forEach(x=>{x.value='';if(!period.value||period.value===x.dataset.period){const a=Math.min(left,Number(x.dataset.due));if(a>0)x.value=(a/100).toFixed(2);left-=a;}});update();};
 const date=document.querySelector('#payment-form [name=fecha]');
 const initialMonth=period.value;let edited=false,chosen=false;
 const selectPeriod=m=>{if(!/^(19\d{2}|20\d{2}|2100)-(0[1-9]|1[0-2])$/.test(m||''))return false;if(!Array.from(period.options).some(o=>o.value===m))period.add(new Option('Solo '+m,m));period.value=m;return true;};
 const sync=()=>{document.querySelectorAll('.new-income').forEach(d=>{const show=income.value==='0';d.hidden=!show;d.querySelectorAll('input,select').forEach(x=>x.disabled=!show)});edited=false;chosen=false;clear();const m=income.value==='0'?(initialMonth||date.value.slice(0,7)):income.selectedOptions[0].dataset.period;if(selectPeriod(m))propose();else period.value='';};
 income.addEventListener('change',sync);
 received.addEventListener('input',()=>{if(income.value==='0'&&!edited&&period.value)propose();else update();});
 date.addEventListener('change',()=>{if(!edited&&!chosen&&selectPeriod(date.value.slice(0,7)))propose();});
 period.addEventListener('change',()=>{chosen=true;if(!edited&&period.value)propose();else update();});
 inputs.forEach(x=>x.addEventListener('input',()=>{edited=true;update();}));
 document.getElementById('clear-payment').addEventListener('click',()=>{edited=true;clear();});
 document.getElementById('propose-payment').addEventListener('click',()=>{edited=false;propose();});
 document.getElementById('payment-form').addEventListener('submit',ev=>{if(total()>available()){ev.preventDefault();alert('El reparto supera el importe disponible.');}});
 const selectedIncome=new URLSearchParams(location.search).get('ingreso');
 if(selectedIncome&&Array.from(income.options).some(o=>o.value===selectedIncome))income.value=selectedIncome;
 sync();
}
</script></body></html>
