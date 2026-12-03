<?php
$period=economy_month_param($_GET['mes']??null,date('Y-m'));
$data=economy_summary($pdo,$globalTenant,$globalLocation);
$tot=economy_period_totals($data['periods'],$period,$period);
$previous=(new DateTimeImmutable($period.'-01'))->modify('-1 month')->format('Y-m');
$older=economy_period_totals($data['periods'],'',$previous);
$cash=economy_cash_totals($data['incomes'],$period,$period);
$control=economy_control_url($globalTenant,$globalLocation,$period);
$historicControl=economy_control_url($globalTenant,$globalLocation,$period!==''?substr($period,0,4).'-01':'');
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
$months=[];for($i=5;$i>=0;$i--){$m=(new DateTimeImmutable($period.'-01'))->modify("-$i months")->format('Y-m');$months[$m]=$data['periods'][$m]??economy_empty_totals();}
$max=1;foreach($months as $v)$max=max($max,$v['due'],$v['applied']);
?>
<div class="page-head"><div><h1>Resumen económico</h1><p class="muted">Control de alquileres por periodo y cobros reales por fecha de recepción.</p></div><a class="btn primary" href="<?=e($control)?>">Control de cobros</a></div>
<section class="panel"><form method="get" class="actions"><input type="hidden" name="page" value="dashboard"><label for="dash-month">Mes de consulta</label><input id="dash-month" type="month" name="mes" value="<?=e($period)?>" required><button class="btn outline">Consultar</button><a class="btn outline" href="estadisticas.php?anio=<?=substr($period,0,4)?>&ubicacion_id=<?=$globalLocation?>&inquilino_id=<?=$globalTenant?>">Estadísticas</a></form></section>
<div class="kpis">
<?php foreach(['A cobrar'=>$tot['due'],'Aplicado al periodo'=>$tot['applied'],'Pendiente del periodo'=>$tot['pending'],'Deuda anterior al mes'=>$older['pending'],'Ingresos recibidos en el mes'=>$cash['cash'],'Gastos del propietario'=>$tot['expense'],'Fianzas sin liquidar'=>$depositOpen,'Ingresos sin aplicar (historial)'=>$cash['unassigned']] as $label=>$amount):?>
<a class="kpi" href="<?=e($label==='Fianzas sin liquidar'?'index.php?page=fianzas':($label==='Deuda anterior al mes'?$olderLink:($label==='Ingresos sin aplicar (historial)'?$historicControl:$control)))?>"><span><?=e($label)?></span><strong class="<?=str_contains($label,'Pendiente')||str_contains($label,'Deuda')?'red':(str_contains($label,'Aplicado')?'green':'')?>"><?=economy_euro($amount)?></strong></a>
<?php endforeach;?>
</div>
<?php if($tot['review']||$older['review']):?><div class="notice">Hay <?=$tot['review']+$older['review']?> cargos sin clasificar del mes y anteriores (<?=economy_euro($tot['review_amount']+$older['review_amount'])?>). No se incluyen en la deuda hasta revisarlos. <a href="<?=e($historicControl)?>">Revisar cargos</a>.</div><?php endif;?>
<?php if(contract_economy_ready($pdo)):?><section class="panel"><div class="page-head"><div><h3>Devoluciones de fianzas</h3><p>Pendiente confirmado: <strong><?=economy_euro($refundPending)?></strong> · Liquidaciones antiguas por verificar: <?=$refundUnknown?></p></div><a class="btn outline" href="devoluciones.php">Ver devoluciones</a></div></section><p class="muted">Los filtros de ubicación de este resumen siguen usando la ficha anterior. Para comprobar un inmueble ocupado en un contrato distinto, consulta <a href="contratos.php">Contratos → Movimientos</a>.</p><?php endif;?>
<p class="muted">Aplicado incluye pagos y compensaciones asignados al periodo, aunque se hayan recibido en otro mes. Los ingresos recibidos solo incluyen ingresos ordinarios. Las fianzas sin liquidar muestran importes registrados, no una confirmación bancaria de custodia. Devoluciones calculadas históricas: <?=economy_euro($depositCalculated)?> (no acredita pago efectivo).</p>
<section class="panel"><h3>Evolución de los últimos seis meses</h3><div style="display:grid;gap:14px"><?php foreach($months as $m=>$v):?><div><strong><?=e($m)?></strong><div style="display:grid;gap:4px;margin-top:4px"><div style="display:flex;align-items:center;gap:8px"><div style="height:12px;background:var(--blue);border-radius:8px;width:<?=max(0,$v['due']/$max*75)?>%"></div><small>A cobrar <?=economy_euro($v['due'])?></small></div><div style="display:flex;align-items:center;gap:8px"><div style="height:12px;background:var(--green);border-radius:8px;width:<?=max(0,$v['applied']/$max*75)?>%"></div><small>Aplicado <?=economy_euro($v['applied'])?></small></div></div></div><?php endforeach;?></div></section>
<section class="panel"><h3>Situación por inquilino</h3><div class="table-wrap"><table><thead><tr><th>Inquilino</th><th>Unidad</th><th>A cobrar</th><th>Aplicado</th><th>Pendiente mes</th><th>Deuda anterior</th><th>Por revisar</th><th>Acciones</th></tr></thead><tbody>
<?php foreach($tenants as $t):$id=(int)$t['id'];$periods=$data['tenants'][$id]??[];$v=$periods[$period]??economy_empty_totals();$prev=economy_period_totals($periods,'',$previous);if($t['estado']!=='ACTIVO'&&!$v['due']&&!$prev['pending']&&!$v['review']&&!$prev['review'])continue;?>
<tr><td><a href="ficha_inquilino.php?id=<?=$id?>"><strong><?=e($t['nombre'])?></strong></a><br><small><?=e($t['estado'])?></small></td><td><?=e($t['ubicacion_nombre'].' / '.$t['unidad_nombre'])?></td><td><?=economy_euro($v['due'])?></td><td><?=economy_euro($v['applied'])?></td><td><?=economy_euro($v['pending'])?></td><td><?=economy_euro($prev['pending'])?></td><td><?=$v['review']+$prev['review']?></td><td><a class="btn outline" href="<?=e(economy_control_url($id,$globalLocation,$period,'registrar-cobro'))?>">Cobros</a></td></tr>
<?php endforeach;?></tbody></table></div></section>
