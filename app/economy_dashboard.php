<?php
$period=economy_month_param($_GET['mes']??null,date('Y-m'));
$data=economy_summary($pdo,$globalTenant,$globalLocation);
$reportTenants=$data['people'];
$unassignedProperty=economy_property_totals($data['property_scope'],$period,$period,-1);
$unknownCash=0;$unknownCharges=0;
foreach($unassignedProperty as $g){$unknownCash+=economy_cash_totals($g['incomes'],$period,$period)['cash'];$v=$g['totals'];$unknownCharges+=$v['due']+$v['expense']+$v['review_amount'];}
$tot=economy_period_totals($data['periods'],$period,$period);
$previous=(new DateTimeImmutable($period.'-01'))->modify('-1 month')->format('Y-m');
$older=economy_period_totals($data['periods'],'',$previous);
$cash=economy_cash_totals($data['incomes'],$period,$period);
$control=economy_control_url($globalTenant,$globalLocation,$period);
$historicControl=economy_control_url($globalTenant,0,$period!==''?substr($period,0,4).'-01':'');
$historicControl=preg_replace('/mes=1$/','mes=0',$historicControl);
$olderLink='estadisticas.php?'.http_build_query(['ubicacion_id'=>$globalLocation,'inquilino_id'=>$globalTenant,'desde_mes'=>min(array_key_first($data['periods'])??$previous,$previous),'hasta_mes'=>$previous]);
$depositOpen=0;$depositCalculated=0;
if((current_user()['rol']??'')==='ADMIN'){
 require_once __DIR__.'/backup_service.php';
 try{
  $backupAlert=backup_state();$backupPrefs=backup_settings();$backupHeartbeat=(int)(backup_read_json('.cloud-heartbeat.json')['at']??0);
  $backupStale=(int)$backupPrefs['hours']>0&&(!$backupHeartbeat||time()-$backupHeartbeat>7200);
 }catch(Throwable $ex){$backupAlert=['status'=>'ERROR','message'=>'No se puede leer el estado de las copias.'];$backupStale=false;}
 if(($backupAlert['status']??'')==='ERROR'||($backupAlert['last_backup_status']??'')==='ERROR'||$backupStale):?><div class="notice error"><?=$backupStale?'No se detecta la programación automática de copias en las últimas dos horas.':'Hay un error reciente de copias de seguridad.'?> <a href="backup.php">Revisar copias de seguridad</a>.</div><?php endif;
}$refundPending=0;$refundUnknown=0;
if(contract_economy_ready($pdo)){
 $depositIds=array_fill_keys(array_column($data['deposits'],'id'),true);
 foreach(contract_refund_rows($pdo) as $f){if(!isset($depositIds[$f['id']]))continue;if((int)$f['verificada'])$refundPending+=max(0,economy_cents($f['a_devolver'])-economy_cents($f['devuelto']));elseif(economy_cents($f['a_devolver'])>0)$refundUnknown++;}
}
foreach($data['deposits'] as $f){if(!(int)$f['liquidada'])$depositOpen+=economy_cents($f['pagada']);else $depositCalculated+=economy_cents($f['a_devolver']);}
$months=economy_dashboard_months($data,$period);
$max=1;$hasActivity=false;
foreach($months as $v){$max=max($max,$v['cash'],$v['due'],$v['applied'],$v['review_amount'],$v['expense']);if($v['registered']||$v['cash']||$v['applied'])$hasActivity=true;}
$incomeByTenant=[];
foreach($data['incomes'] as $income)$incomeByTenant[(int)$income['inquilino_id']][]=$income;
$allCash=economy_cash_totals($data['incomes']);
?>
<div class="page-head"><div><h1>Resumen económico</h1><p class="muted">Control de alquileres por periodo y cobros reales por fecha de recepción.</p></div><a class="btn primary" href="<?=e($control)?>">Control de cobros</a></div>
<section class="panel"><form method="get" class="actions"><input type="hidden" name="page" value="dashboard"><label for="dash-month">Mes de consulta</label><input id="dash-month" type="month" name="mes" value="<?=e($period)?>" required><button class="btn outline">Consultar</button><a class="btn outline" href="estadisticas.php?anio=<?=substr($period,0,4)?>&ubicacion_id=<?=$globalLocation?>&inquilino_id=<?=$globalTenant?>">Estadísticas</a></form></section>
<div class="kpis">
<?php foreach(['Ingresos recibidos en el mes'=>$cash['cash'],'Ingresos recibidos (historial)'=>$allCash['cash'],'Cargos registrados del mes'=>$tot['due']+$tot['expense']+$tot['review_amount'],'A cobrar (clasificado)'=>$tot['due'],'Aplicado al periodo'=>$tot['applied'],'Pendiente conciliado'=>$tot['pending'],'Deuda anterior al mes'=>$older['pending'],'Cargos por revisar (mes)'=>$tot['review_amount'],'Gastos del propietario'=>$tot['expense'],'Fianzas sin liquidar'=>$depositOpen,'Ingresos sin aplicar (historial)'=>$cash['unassigned']] as $label=>$amount):?>
<a class="kpi" href="<?=e($label==='Fianzas sin liquidar'?'index.php?page=fianzas':($label==='Deuda anterior al mes'?$olderLink:(in_array($label,['Ingresos sin aplicar (historial)','Ingresos recibidos (historial)'],true)?$historicControl:($label==='Ingresos recibidos en el mes'?'estadisticas.php?'.http_build_query(['ubicacion_id'=>$globalLocation,'inquilino_id'=>$globalTenant,'desde_mes'=>$period,'hasta_mes'=>$period]):$control))))?>"><span><?=e($label)?></span><strong class="<?=str_contains($label,'Pendiente')||str_contains($label,'Deuda')?'red':(str_contains($label,'Aplicado')?'green':'')?>"><?=economy_euro($amount)?></strong><?php if($label==='Pendiente conciliado'&&$tot['review']):?><small>Saldo incompleto: faltan cargos por revisar</small><?php elseif($label==='Ingresos recibidos en el mes'&&$cash['unassigned_cash_period']>0):?><small><?=economy_euro($cash['unassigned_cash_period'])?> sin aplicar</small><?php endif;?></a>
<?php endforeach;?>
</div>
<?php if($tot['review']||$older['review']):?><div class="notice">Hay <?=$tot['review']+$older['review']?> cargos sin clasificar del mes y anteriores (<?=economy_euro($tot['review_amount']+$older['review_amount'])?>). Los ingresos recibidos se muestran siempre, aunque no estén aplicados. La deuda conciliada es incompleta hasta revisar estos cargos. <a href="<?=e($historicControl)?>">Revisar cargos</a> · <a href="<?=e(economy_control_url($globalTenant,0,$period,'registrar-cobro').'&modo=asistida')?>">Conciliación asistida</a>.</div><?php endif;?>
<?php if(contract_economy_ready($pdo)):?><section class="panel"><div class="page-head"><div><h3>Devoluciones de fianzas</h3><p>Pendiente confirmado: <strong><?=economy_euro($refundPending)?></strong> · Liquidaciones antiguas por verificar: <?=$refundUnknown?></p></div><a class="btn outline" href="devoluciones.php">Ver devoluciones</a></div></section><p class="muted">Los movimientos vinculados se atribuyen al inmueble del contrato. Sin contrato registrado se conserva la ubicación de la ficha como provisional. Los movimientos sin inmueble confirmado se muestran en <a href="estadisticas.php?ubicacion_id=-1&amp;desde_mes=<?=e($period)?>&amp;hasta_mes=<?=e($period)?>">Estadísticas</a>.</p><?php endif;?>
<?php if($unknownCash||$unknownCharges):?><div class="notice">Sin inmueble confirmado en el mes: ingresos <?=economy_euro($unknownCash)?> · cargos <?=economy_euro($unknownCharges)?>. <?=$globalLocation?'Estos importes no se incluyen en el inmueble seleccionado.':'Están incluidos en el total general.'?> <a href="estadisticas.php?ubicacion_id=-1&amp;inquilino_id=<?=$globalTenant?>&amp;desde_mes=<?=e($period)?>&amp;hasta_mes=<?=e($period)?>">Revisar</a>.</div><?php endif;?>
<?php require_once __DIR__.'/calendar.php';if(management_ready($pdo)):$alerts=calendar_events($pdo,date('Y-m-d'),date('Y-m-d',strtotime('+30 days')),$globalTenant,$globalLocation,true);?><section class="panel"><div class="page-head"><div><h3>Calendario y avisos</h3><p class="muted"><?=count($alerts)?> avisos pendientes o próximos (30 días)</p></div><a class="btn outline" href="calendario.php">Ver calendario</a></div><?php if($alerts):?><div class="table-wrap"><table><thead><tr><th>Fecha</th><th>Aviso</th><th>Detalle</th></tr></thead><tbody><?php foreach(array_slice($alerts,0,6) as $alert):?><tr><td class="<?=$alert['late']?'red':''?>"><?=e($alert['date'])?></td><td><a href="<?=e($alert['url'])?>"><?=e($alert['label'])?></a></td><td><?=e($alert['detail'])?></td></tr><?php endforeach;?></tbody></table></div><?php else:?><p>No hay avisos calculados. Revisa los movimientos sin conciliar por separado.</p><?php endif;?></section><?php endif;?>
<p class="muted">Aplicado incluye pagos y compensaciones asignados al periodo, aunque se hayan recibido en otro mes. Los ingresos recibidos solo incluyen ingresos ordinarios. Las fianzas sin liquidar muestran importes registrados, no una confirmación bancaria de custodia. Devoluciones calculadas históricas: <?=economy_euro($depositCalculated)?> (no acredita pago efectivo).</p>
<section class="panel"><div class="page-head"><div><h3>Evolución económica de los últimos seis meses</h3><p class="muted">Ingresos por fecha de recepción y cargos por mes de alquiler. No se suman entre sí.</p></div></div>
<?php if(!$hasActivity):?><p class="economy-empty">No hay cargos ni ingresos registrados en estos seis meses con los filtros seleccionados. Cambia el mes o consulta el historial.</p><?php else:?>
<div class="economy-chart">
<?php foreach($months as $m=>$v):?><div class="economy-chart-month"><a class="economy-month-label" href="<?=e(economy_control_url($globalTenant,$globalLocation,$m))?>"><?=e($m)?></a><div class="economy-chart-series">
<?php foreach(['cash'=>['Ingresos recibidos','cash'],'due'=>['A cobrar clasificado','due'],'applied'=>['Aplicado a cargos','applied'],'review_amount'=>['Cargos sin revisar','review'],'expense'=>['Gastos del propietario','expense']] as $key=>$series):?>
<div class="economy-chart-row"><span><?=e($series[0])?></span><div class="economy-track" aria-hidden="true"><div class="economy-bar economy-bar-<?=e($series[1])?>" style="width:<?=max(0,min(100,$v[$key]/$max*100))?>%"></div></div><strong><?=economy_euro($v[$key])?></strong></div>
<?php endforeach;?>
<?php if($v['unassigned_cash_period']>0):?><small class="muted">Ingresos de este mes aún sin asignar: <?=economy_euro($v['unassigned_cash_period'])?></small><?php endif;?>
</div></div><?php endforeach;?></div><?php endif;?>
<p class="muted">Los importes sin clasificar se muestran por separado. Los ingresos ordinarios no desaparecen aunque aún no estén asignados a un cargo. El estado manual «Pagado» no equivale por sí solo a un ingreso.</p></section>
<section class="panel"><h3>Situación por inquilino</h3><div class="table-wrap"><table><thead><tr><th>Inquilino</th><th>Inmuebles con movimientos</th><th>Ingresos recibidos mes</th><th>A cobrar clasificado</th><th>Aplicado</th><th>Pendiente conciliado</th><th>Deuda anterior</th><th>Por revisar (hasta el mes)</th><th>Acciones</th></tr></thead><tbody>
<?php foreach($reportTenants as $t):$id=(int)$t['id'];if($globalLocation&&!isset($data['tenant_properties'][$id]))continue;$periods=$data['tenants'][$id]??[];$v=$periods[$period]??economy_empty_totals();$prev=economy_period_totals($periods,'',$previous);$tenantCash=economy_cash_totals($incomeByTenant[$id]??[],$period,$period);if($t['estado']!=='ACTIVO'&&!$v['due']&&!$prev['pending']&&!$v['review']&&!$prev['review']&&!$tenantCash['cash']&&!$tenantCash['unassigned']&&!$v['expense'])continue;?>
<tr><td><a href="ficha_inquilino.php?id=<?=$id?>"><strong><?=e($t['nombre'])?></strong></a><br><small><?=e($t['estado'])?></small></td><td><?php $props=$data['tenant_properties'][$id]??[];$names=[];foreach($props as $prop)$names[$prop['label'].($prop['kind']==='legacy'?' (ficha provisional)':'')]=true;echo e($names?implode(' · ',array_keys($names)):($t['ubicacion_nombre'].' / '.$t['unidad_nombre'].' (ficha)'));?></td><td><strong class="green"><?=economy_euro($tenantCash['cash'])?></strong><?php if($tenantCash['unassigned_cash_period']>0):?><br><small><?=economy_euro($tenantCash['unassigned_cash_period'])?> sin aplicar</small><?php endif;?></td><td><?=economy_euro($v['due'])?></td><td><?=economy_euro($v['applied'])?></td><td><?=economy_euro($v['pending'])?><?php if($v['review']):?><br><small>Incompleto</small><?php endif;?></td><td><?=economy_euro($prev['pending'])?><?php if($prev['review']):?><br><small>Incompleto</small><?php endif;?></td><td><?php if($v['review']+$prev['review']):?><a href="<?=e(economy_control_url($id,0,'','cargos'))?>"><strong><?=$v['review']+$prev['review']?> cargos</strong><br><?=economy_euro($v['review_amount']+$prev['review_amount'])?></a><?php else:?>—<?php endif;?></td><td><a class="btn outline" href="<?=e(economy_control_url($id,0,$period,'registrar-cobro'))?>">Cobros</a></td></tr>
<?php endforeach;?></tbody></table></div></section>
