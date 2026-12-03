<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_login();
require_once __DIR__.'/../app/management.php';
require_once __DIR__.'/../app/profitability.php';
require_once __DIR__.'/../app/tabs.php';
$year=filter_var($_GET['anio']??date('Y'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1900,'max_range'=>2100]])?: (int)date('Y');
$month=filter_var($_GET['mes']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>12]]);if($month===false)$month=0;
$basis=($_GET['gastos']??'')==='paid'?'paid':'registered';
$location=max(-1,(int)($_GET['ubicacion']??0));
$locations=$pdo->query('SELECT id,nombre FROM ubicaciones ORDER BY nombre')->fetchAll();
$labels=array_column($locations,'nombre','id');$labels[0]='Sin inmueble confirmado';
if($location>0&&!isset($labels[$location]))$location=0;
$names=['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
$ready=economy_ready($pdo);$error='';$report=null;
if($ready){try{$report=profit_report(profit_load($pdo),(int)$year,(int)$month,$location);}catch(Throwable $e){$error='No se pudo calcular la rentabilidad. Comprueba los movimientos y las migraciones.';}}
$url='rentabilidad.php?'.http_build_query(['anio'=>$year,'mes'=>$month,'ubicacion'=>$location,'gastos'=>$basis]);
if($report&&($_GET['exportar']??'')==='csv'){
    header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="rentabilidad-'.$year.($month?'-'.$month:'').'.csv"');header('Cache-Control: no-store');
    $f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");
    fputcsv($f,['Mes','Alquiler cobrado','Servicios cobrados','Otros o sin identificar','Gastos propios registrados','Gastos propios marcados pagados','Costes servicios registrados','Costes servicios marcados pagados','Resultado alquiler ('.$basis.')','Saldo servicios ('.$basis.')','Resultado conjunto ('.$basis.')'],';','"','');
    foreach($report['months'] as $m=>$t){$v=profit_results($t,$basis);$values=[$t['rent'],$t['service'],$t['other'],$t['own_registered'],$t['own_paid'],$t['service_registered'],$t['service_paid'],$v['rent_result'],$v['service_result'],$v['total']];fputcsv($f,array_merge([$m],array_map(static fn($n)=>number_format($n/100,2,',',''),$values)),';','"','');}
    fclose($f);exit;
}
management_head('Rentabilidad','rentabilidad','Lo que ganas con el alquiler, separado de los servicios que gestionas.');
render_app_tabs(['resumen'=>['Resumen',$url],'fiscalidad'=>['Fiscalidad','fiscalidad.php?ejercicio='.$year],'historico'=>['Histórico fiscal','fiscalidad.php?tab=historico']],'resumen','Rentabilidad');
management_message($error);
if(!$ready):?><div class="notice warning">Importa la migración de conciliación para consultar la rentabilidad.</div><?php management_end();exit;endif;?>
<form method="get" class="panel profit-filters">
<div><label for="profit-year">Año</label><input id="profit-year" name="anio" type="number" min="1900" max="2100" value="<?=$year?>" required></div>
<div><label for="profit-month">Periodo</label><select id="profit-month" name="mes"><option value="0">Todo el año</option><?php foreach($names as $i=>$name):?><option value="<?=$i+1?>" <?=$month===$i+1?'selected':''?>><?=e($name)?></option><?php endforeach;?></select></div>
<div><label for="profit-location">Inmueble</label><select id="profit-location" name="ubicacion"><option value="0">Todos los inmuebles</option><?php foreach($locations as $l):?><option value="<?=$l['id']?>" <?=$location===(int)$l['id']?'selected':''?>><?=e($l['nombre'])?></option><?php endforeach;?><option value="-1" <?=$location===-1?'selected':''?>>Sin inmueble confirmado</option></select></div>
<div><label for="profit-basis">Gastos incluidos</label><select id="profit-basis" name="gastos"><option value="registered" <?=$basis==='registered'?'selected':''?>>Todos los registrados</option><option value="paid" <?=$basis==='paid'?'selected':''?>>Solo marcados pagados</option></select></div>
<button class="btn primary">Consultar</button>
<?php if($report):?><a class="btn outline" href="<?=e($url.'&exportar=csv')?>">Exportar Excel (CSV)</a><?php endif;?>
</form>
<?php if(!$report){management_end();exit;}
$t=$report['total'];$v=profit_results($t,$basis);$own=$t['own_'.$basis];$services=$t['service_'.$basis];
$sign=static fn(int $n):string=>$n<0?'profit-negative':'profit-positive';
?>
<div class="profit-heading"><h2><?=e($month?$names[$month-1].' de '.$year:(string)$year)?></h2><span class="muted">Cobros por fecha de recepción · antes de impuestos</span></div>
<div class="profit-kpis">
<section class="panel profit-kpi profit-main"><span class="profit-icon"><?=app_icon('rentabilidad')?></span><span>Resultado del alquiler</span><strong class="<?=$sign($v['rent_result'])?>"><?=economy_euro($v['rent_result'])?></strong><small>Alquiler cobrado − gastos propios del inmueble</small></section>
<section class="panel profit-kpi"><span class="profit-icon"><?=app_icon('ingresos')?></span><span>Alquiler cobrado</span><strong><?=economy_euro($t['rent'])?></strong><small>Sin servicios ni fianzas</small></section>
<section class="panel profit-kpi"><span class="profit-icon"><?=app_icon('gastos')?></span><span>Gastos propios</span><strong><?=economy_euro($own)?></strong><small><?=$basis==='paid'?'Marcados pagados':'Registrados'?></small></section>
<section class="panel profit-kpi"><span class="profit-icon"><?=app_icon('estadisticas')?></span><span>Margen del alquiler</span><strong><?=$v['margin']===null?'—':number_format($v['margin'],1,',','.').' %'?></strong><small>Resultado sobre alquiler cobrado</small></section>
</div>
<div class="profit-columns">
<section class="panel"><h2>Servicios · dinero repercutido</h2><p class="muted">Agua, luz, internet, basura y otros suministros. No se suman al resultado del alquiler.</p>
<div class="profit-line"><span>Servicios cobrados</span><strong><?=economy_euro($t['service'])?></strong></div>
<div class="profit-line"><span>Costes de servicios registrados<?=$basis==='paid'?' como pagados':''?></span><strong><?=economy_euro($services)?></strong></div>
<div class="profit-line profit-total"><span>Saldo de servicios</span><strong class="<?=$sign($v['service_result'])?>"><?=economy_euro($v['service_result'])?></strong></div>
<?php if($t['service']>0&&$services===0):?><p class="muted">No constan costes de servicios en este periodo y filtro. Registra las facturas que hayas asumido; este saldo no es ganancia del alquiler.</p><?php endif;?>
</section>
<section class="panel"><h2>Balance de movimientos registrados</h2>
<div class="profit-line"><span>Total ingresos ordinarios</span><strong><?=economy_euro($v['income'])?></strong></div>
<div class="profit-line"><span>Total gastos incluidos</span><strong><?=economy_euro($v['expense'])?></strong></div>
<div class="profit-line"><span>Otros ingresos / sin identificar</span><strong><?=economy_euro($t['other'])?></strong></div>
<div class="profit-line profit-total"><span>Resultado conjunto</span><strong class="<?=$sign($v['total'])?>"><?=economy_euro($v['total'])?></strong></div>
<p class="muted">Incluye el saldo de servicios y los ingresos sin identificar. No equivale al beneficio exclusivo del alquiler ni a un extracto bancario.</p>
</section>
</div>
<section class="panel"><h2>Evolución del alquiler</h2><p class="muted">Alquiler cobrado frente a gastos propios. Los servicios se muestran aparte.</p>
<?php $max=1;foreach($report['months'] as $m=>$r)$max=max($max,$r['rent'],$r['own_'.$basis],$r['service'],$r['service_'.$basis]);?>
<div class="profit-legend"><span><i class="profit-dot rent"></i> Alquiler</span><span><i class="profit-dot own"></i> Gastos propios</span><span><i class="profit-dot service"></i> Servicios cobrados</span></div>
<div class="profit-chart"><?php foreach($report['months'] as $m=>$r):$res=profit_results($r,$basis);?><div class="profit-chart-row"><strong><?=e($names[(int)substr($m,5,2)-1])?></strong><div class="profit-bars"><?php foreach(['rent'=>$r['rent'],'own'=>$r['own_'.$basis],'service'=>$r['service']] as $kind=>$n):?><div class="profit-bar-line"><div class="profit-track"><span class="profit-bar <?=$kind?>" style="width:<?=100*$n/$max?>%"></span></div><span><?=economy_euro($n)?></span></div><?php endforeach;?></div><div class="profit-chart-result"><small>Resultado alquiler</small><strong class="<?=$sign($res['rent_result'])?>"><?=economy_euro($res['rent_result'])?></strong></div></div><?php endforeach;?></div>
</section>
<section class="panel"><h2>Por inmueble</h2><div class="table-wrap"><table><thead><tr><th>Inmueble</th><th>Alquiler cobrado</th><th>Gastos propios</th><th>Resultado alquiler</th><th>Servicios cobrados</th><th>Costes servicios</th></tr></thead><tbody><?php foreach($report['properties'] as $id=>$r):$res=profit_results($r,$basis);?><tr><td><?=e($labels[$id]??('Inmueble #'.$id))?></td><td><?=economy_euro($r['rent'])?></td><td><?=economy_euro($r['own_'.$basis])?></td><td class="<?=$sign($res['rent_result'])?>"><strong><?=economy_euro($res['rent_result'])?></strong></td><td><?=economy_euro($r['service'])?></td><td><?=economy_euro($r['service_'.$basis])?></td></tr><?php endforeach;if(!$report['properties']):?><tr><td colspan="6">Sin movimientos en el periodo.</td></tr><?php endif;?></tbody></table></div></section>
<details class="panel profit-notes"><summary>Cómo se calculan los importes y qué falta revisar</summary>
<p>Los cobros ordinarios se separan por los cargos a los que están aplicados. Los ingresos completos sin aplicar con concepto inequívoco se atribuyen provisionalmente a alquiler o servicios: <?=economy_euro($t['rent_concept'])?> de alquiler y <?=economy_euro($t['service_concept'])?> de servicios. Los conceptos mixtos no resueltos, contradictorios y sobrantes se mantienen en Otros / sin identificar.</p>
<p>Los gastos se incluyen por fecha registrada, no por una fecha bancaria inferida. Los marcados como pagados son un subconjunto de los registrados. Gastos propios pendientes de marcar pagados: <?=economy_euro($t['own_registered']-$t['own_paid'])?>; servicios: <?=economy_euro($t['service_registered']-$t['service_paid'])?>.</p>
<p>Solo se cuentan cargos clasificados como gasto y gastos directos no anulados. Un cargo de servicio repercutido al inquilino no es por sí mismo una factura pagada por el propietario. Registra ese coste una sola vez en <a href="gastos_inmueble.php">Gastos de inmuebles</a> si lo has asumido y no existe ya en Cargos. Los gastos directos de servicios se detectan por su concepto; los restantes se consideran gastos propios.</p>
<p>Pagos históricos confirmados excluidos de ingresos: <?=economy_euro($t['historical'])?>. No se incluyen fianzas, compensaciones ni retenciones por daños. Cargos sin clasificar excluidos de gastos: <?=economy_euro($t['review'])?>.</p>
<p>Ingresos sin inmueble confirmado: <?=economy_euro($t['unknown_income'])?>; gastos sin inmueble confirmado: <?=economy_euro($t['unknown_expense'])?>. Atribución provisional por ficha: ingresos <?=economy_euro($t['provisional_income'])?> y gastos <?=economy_euro($t['provisional_expense'])?>. Todos están incluidos en el total general; no se asignan a otro inmueble automáticamente.</p>
</details>
<?php if($t['other']||$t['review']||$t['unknown_income']||$t['unknown_expense']||$t['rent_concept']||$t['service_concept']):?><p class="muted">Resultado orientativo de los movimientos disponibles. Hay importes pendientes de identificar o con atribución provisional. Consulta el detalle anterior.</p><?php endif;?>
<?php management_end();?>
