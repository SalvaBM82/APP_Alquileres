<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_admin();
require_once __DIR__.'/../app/economy_history.php';
require_once __DIR__.'/../app/tabs.php';
$ready=economy_ready($pdo)&&economy_historical_ready($pdo)&&management_ready($pdo);
$tabs=['analisis'=>['Analizar historial','regularizacion.php'],'cierre'=>['Cerrar antiguos inquilinos','regularizacion.php?tab=cierre'],'confirmados'=>['Pagos históricos confirmados','regularizacion.php?tab=confirmados']];
$tab=app_tab($tabs,'analisis');$error='';$rows=[];$confirmed=[];$closure=[];$selectedIds=[];
if($tab==='cierre'){
    try{$selectedIds=history_close_ids($_GET['inquilinos']??[]);}catch(Throwable $ex){$error=$ex->getMessage();}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        if(!$ready)throw new RuntimeException('Instala las migraciones necesarias.');
        $action=$_POST['action']??'';
        $pdo->beginTransaction();
        if($action==='confirm'){
            if(($_POST['confirmar']??'')!=='1')throw new RuntimeException('Confirma que has revisado la propuesta y dispones de una copia de seguridad.');
            $fresh=history_load($pdo,true);
            if(!is_string($_POST['fingerprint']??null)||!hash_equals(history_fingerprint($fresh),$_POST['fingerprint']))throw new RuntimeException('Los datos han cambiado. Revisa de nuevo el análisis antes de confirmar.');
            $chosen=[];$selected=$_POST['historicos']??[];
            if(!is_array($selected))throw new RuntimeException('Selección de pagos históricos no válida.');
            $allowed=[];foreach($fresh as $row)foreach($row['history']['candidates'] as $id=>$c)$allowed[$id]=true;
            foreach($selected as $id){if(!is_string($id)||!ctype_digit($id)||!isset($allowed[(int)$id]))throw new RuntimeException('Hay un pago histórico que ya no es elegible. Revisa el análisis.');$chosen[(int)$id]=true;}
            if($chosen&&($_POST['confirmar_historicos']??'')!=='1')throw new RuntimeException('Confirma expresamente que los pagos históricos seleccionados fueron cobrados.');
            $result=history_confirm($pdo,$fresh,$chosen,management_actor());
            $message='Regularización completada: '.$result['classified'].' cargos clasificados, '.$result['payments'].' ingresos aplicados y '.$result['historical'].' pagos históricos confirmados. No se han creado ingresos.';
        }elseif($action==='close_inactive'){
            if(($_POST['confirmar']??'')!=='1'||($_POST['pagados']??'')!=='1')throw new RuntimeException('Confirma los pagos y la copia de seguridad.');
            $selectedIds=history_close_ids($_POST['inquilinos']??[]);
            if(!$selectedIds)throw new RuntimeException('Selecciona inquilinos inactivos.');
            $fresh=history_close_load($pdo,$selectedIds,true);
            if(!is_string($_POST['fingerprint']??null)||!hash_equals(history_fingerprint($fresh),$_POST['fingerprint']))throw new RuntimeException('Los datos han cambiado. Revisa de nuevo el análisis.');
            $choices=$_POST['naturaleza']??[];
            if(!is_array($choices))throw new RuntimeException('Clasificación no válida.');
            $reason='Inquilino anterior: saldo histórico confirmado al día';
            $result=history_close_confirm($pdo,$fresh,$choices,management_actor(),$reason);
            $tab='cierre';$message='Cierre completado: '.$result['payments'].' ingresos conciliados, '.$result['historical'].' saldos históricos reconocidos ('.economy_euro($result['amount']).'). '.$result['review'].' cargos requieren revisión. No se han creado ingresos.';
        }elseif($action==='revoke'){
            $reason=management_text($_POST['motivo']??'',255,'el motivo de rectificación',true);
            history_revoke($pdo,(int)($_POST['cargo_id']??0),$reason);$tab='confirmados';$message='Reconocimiento retirado. Se ha recalculado la deuda sin modificar los ingresos.';
        }else throw new RuntimeException('Operación no válida.');
        $pdo->commit();management_redirect('regularizacion.php?tab='.$tab,$message);
    }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex instanceof PDOException?'No se pudo completar la regularización. No se han guardado cambios.':$ex->getMessage();}
}
if($ready){
    try{
        if($tab==='analisis')$rows=history_load($pdo);
        elseif($tab==='cierre')$closure=history_close_load($pdo,$selectedIds);
        else $confirmed=$pdo->query('SELECT h.*,c.concepto,c.mes,c.fecha,t.nombre,u.nombre actor FROM cargos_pagos_historicos h JOIN cargos c ON c.id=h.cargo_id JOIN inquilinos t ON t.id=c.inquilino_id LEFT JOIN usuarios u ON u.id=h.usuario_id ORDER BY h.confirmado_en DESC,c.id DESC')->fetchAll();
    }catch(Throwable $ex){$error='No se pudo preparar el análisis. Comprueba los movimientos y las migraciones.';$rows=[];}
}
management_head('Regularización histórica','configuracion','Recupera los cobros anteriores sin volver a introducir movimientos.');
render_config_tabs('regularizacion');render_app_tabs($tabs,$tab,'Regularización histórica');management_message($error);
if(!$ready):?><div class="notice warning">Importa las migraciones de conciliación, gestión ampliada y <strong>migrations/20261203_regularizacion.sql</strong> para habilitar esta herramienta.</div>
<?php elseif($tab==='analisis'):
$counts=['classification'=>0,'payments'=>0,'applied'=>0,'historical'=>0,'amount'=>0,'blocked'=>0,'review'=>0];
foreach($rows as $row){$p=$row['plan'];$h=$row['history'];$counts['classification']+=count($p['classification']);$counts['payments']+=count($p['payments']);$counts['applied']+=array_sum(array_column($p['payments'],'applied'));$counts['historical']+=count($h['candidates']);$counts['amount']+=array_sum(array_column($h['candidates'],'amount'));$counts['blocked']+=count($h['blocked']);$counts['review']+=$row['review'];}
?>
<div class="kpis"><?php foreach(['Inquilinos con movimientos por revisar'=>count($rows),'Cargos a clasificar'=>$counts['classification'],'Ingresos a aplicar'=>$counts['payments'],'Importe a aplicar'=>economy_euro($counts['applied']),'Pagos históricos elegibles'=>$counts['historical'],'Importe histórico elegible'=>economy_euro($counts['amount'])] as $label=>$value):?><div class="kpi"><span><?=e($label)?></span><strong><?=e((string)$value)?></strong></div><?php endforeach;?></div>
<section class="panel"><h2>Vista previa de todos los inquilinos</h2><p>Incluye activos e inactivos y todos los años. No se modifica nada hasta confirmar. Se conservan los ingresos, importes, fechas y vinculaciones existentes. Las propuestas de mensualidad pueden corregir el mes guardado: revisa las discrepancias.</p>
<p class="muted">Los reconocimientos históricos no generan ingresos ni recibos. Solo se ofrecen para cargos marcados como pagados sin aplicaciones, después de proponer los cobros existentes y cuando el inquilino no conserva ingresos sin asignar. Los casos dudosos quedan pendientes de revisión.</p>
<?php if(!$rows):?><p>No hay movimientos que regularizar.</p><?php endif;?>
<?php foreach($rows as $id=>$row):$p=$row['plan'];$h=$row['history'];?>
<details class="panel"><summary><strong><?=e($row['tenant']['nombre'])?></strong> · <?=e($row['tenant']['estado'])?> · <?=count($p['classification'])?> cargos · <?=count($p['payments'])?> ingresos · <?=count($h['candidates'])?> pagos históricos</summary>
<p><a href="<?=e(economy_control_url((int)$id).'&tab=conciliar&modo=asistida&alcance=historial')?>">Revisar individualmente</a></p>
<?php if($p['classification']):?><h3>Clasificación propuesta</h3><div class="table-wrap"><table><thead><tr><th>Mes</th><th>Cargo</th><th>Importe</th><th>Clasificación</th></tr></thead><tbody><?php foreach($p['classification'] as $c):?><tr><td><?=e($c['period'])?></td><td><?=e($c['concept'])?></td><td><?=economy_euro($c['amount'])?></td><td><?=e($c['nature'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
<?php if($p['payments']):?><h3>Ingresos existentes a aplicar</h3><div class="table-wrap"><table><thead><tr><th>Ingreso</th><th>Mes propuesto</th><th>Distribución</th><th>Aplicar</th><th>Sobrante</th></tr></thead><tbody><?php foreach($p['payments'] as $i):?><tr><td><?=e($i['date'].' · '.$i['concept'])?></td><td><?=e($i['period'])?><br><small><?=e($i['source'])?><?=$i['conflict']?' · comprobar discrepancia':''?></small></td><td><?php foreach($i['items'] as $item):?><div><?=e($item['concept'])?>: <?=economy_euro($item['amount'])?></div><?php endforeach;?></td><td><?=economy_euro($i['applied'])?></td><td><?=economy_euro($i['left'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
<?php if($h['candidates']):?><h3>Pagos históricos candidatos (opcional)</h3><div class="table-wrap"><table><thead><tr><th>Confirmar</th><th>Mes</th><th>Concepto</th><th>Importe</th><th>Fecha antigua de pago</th></tr></thead><tbody><?php foreach($h['candidates'] as $c):?><tr><td><input type="checkbox" class="mgmt-check historical-select" form="regularization-confirm" name="historicos[]" value="<?=$c['id']?>" aria-label="Reconocer <?=e($c['concept'].' '.$c['period'])?>"></td><td><?=e($c['period'])?></td><td><?=e($c['concept'])?></td><td><?=economy_euro($c['amount'])?></td><td><?=e($c['payment_date']??'No consta')?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
<?php if($h['blocked']||$p['skipped']||$row['review']):?><h3>Revisión manual</h3><p><?=count($h['blocked'])?> marcas antiguas bloqueadas por ingresos disponibles (<?=economy_euro($h['available'])?>). <?=$row['review']?> cargos sin clasificación segura.</p><?php foreach($h['blocked'] as $c):?><p class="muted"><?=e($c['period'].' · '.$c['concept'])?> (<?=economy_euro($c['amount'])?>) · revisa primero los ingresos disponibles.</p><?php endforeach;foreach($p['skipped'] as $i):?><p class="muted"><?=e($i['date'].' · '.$i['concept'].' · '.$i['reason'])?> (<?=economy_euro($i['available'])?>)</p><?php endforeach;?><?php endif;?>
</details><?php endforeach;?></section>
<?php if($counts['classification']||$counts['payments']||$counts['historical']):?><section class="panel"><h2>Confirmar regularización</h2><form method="post" id="regularization-confirm"><?php management_csrf();?><input type="hidden" name="action" value="confirm"><input type="hidden" name="fingerprint" value="<?=e(history_fingerprint($rows))?>">
<?php if($counts['historical']):?><div class="actions"><button type="button" class="btn outline" id="history-select-all">Seleccionar todos los pagos históricos elegibles</button><button type="button" class="btn outline" id="history-select-none">Limpiar selección</button></div><p class="muted" id="history-selection" aria-live="polite">Ningún pago histórico seleccionado.</p><label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="confirmar_historicos" value="1"><span>Confirmo que los pagos históricos seleccionados realmente se cobraron. Reconocerlos sin crear ingresos.</span></label><script>(()=>{const boxes=[...document.querySelectorAll('.historical-select')],label=document.getElementById('history-selection');const update=()=>label.textContent=boxes.filter(x=>x.checked).length+' de '+boxes.length+' pagos históricos seleccionados.';boxes.forEach(x=>x.addEventListener('change',update));document.getElementById('history-select-all').addEventListener('click',()=>{boxes.forEach(x=>x.checked=true);update();});document.getElementById('history-select-none').addEventListener('click',()=>{boxes.forEach(x=>x.checked=false);update();});})();</script><?php endif;?>
<label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="confirmar" value="1" required><span>He revisado las propuestas de todos los inquilinos y tengo una copia de seguridad reciente.</span></label><div class="actions"><button class="btn primary">Regularizar historial completo</button><a class="btn outline" href="backup.php">Copias de seguridad</a></div></form></section><?php endif;?>
<?php elseif($tab==='cierre'):?>
<?php $inactive=$pdo->query("SELECT id,nombre,fecha_salida FROM inquilinos WHERE estado='INACTIVO' ORDER BY nombre,id")->fetchAll();?>
<section class="panel"><h2>Cerrar saldo de antiguos inquilinos</h2><p>Utiliza esta opción únicamente cuando sabes que el inquilino anterior está al día. No afecta a inquilinos activos, contratos abiertos, fianzas ni ingresos existentes. Primero se proponen las aplicaciones de ingresos identificables; el resto se reconoce como pago histórico, incluso si estaba pendiente o parcialmente pagado.</p>
<form method="get" action="regularizacion.php"><input type="hidden" name="tab" value="cierre">
<?php foreach($inactive as $t):?><label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="inquilinos[]" value="<?=$t['id']?>" <?=in_array((int)$t['id'],$selectedIds,true)?'checked':''?>><span><?=e($t['nombre'])?> · Salida: <?=e($t['fecha_salida']??'No consta')?></span></label><?php endforeach;if(!$inactive):?><p>No hay inquilinos inactivos.</p><?php endif;?>
<div class="actions"><button class="btn primary" <?=$inactive?'':'disabled'?>>Analizar seleccionados</button></div></form></section>
<?php if($closure):$doubtfulCount=0;foreach($closure as $entry)foreach($entry['rows'] as $c)if($c['eligible']&&$c['nature']==='REVISAR')$doubtfulCount++;?><form method="post" action="regularizacion.php?tab=cierre" id="close-history-form"><?php management_csrf();?><input type="hidden" name="action" value="close_inactive"><input type="hidden" name="fingerprint" value="<?=e(history_fingerprint($closure))?>"><?php foreach($selectedIds as $id):?><input type="hidden" name="inquilinos[]" value="<?=$id?>"><?php endforeach;?>
<?php foreach($closure as $row):$total=0;$unknown=0;foreach($row['rows'] as $c){if(!$c['eligible'])continue;if($c['nature']==='COBRAR')$total+=$c['left'];else $unknown+=$c['left'];}?>
<section class="panel"><h2><?=e($row['tenant']['nombre'])?></h2><p>Ingresos existentes a aplicar: <strong><?=economy_euro(array_sum(array_column($row['plan']['payments'],'applied')))?></strong> · Saldo a reconocer: <strong><?=economy_euro($total)?></strong> · Sin clasificar: <?=economy_euro($unknown)?></p>
<?php if($row['available']):?><div class="notice warning">Quedarán <?=economy_euro($row['available'])?> de ingresos sin asignar. No se aplicarán a ciegas: revisa si corresponden a estos cargos antes de confirmar. El reconocimiento histórico no suma ingresos ni mueve dinero.</div><?php endif;?>
<?php if($row['plan']['classification']||$row['plan']['payments']):?><details><summary>Ver clasificación y aplicaciones propuestas</summary><?php foreach($row['plan']['classification'] as $c):?><p><?=e($c['period'].' · '.$c['concept'].' · '.$c['nature'])?> · <?=economy_euro($c['amount'])?></p><?php endforeach;foreach($row['plan']['payments'] as $i):?><p><strong><?=e($i['date'].' · '.$i['concept'].' · '.$i['period'].' · '.$i['source'])?></strong><?php foreach($i['items'] as $item):?><br><?=e($item['concept'])?>: <?=economy_euro($item['amount'])?><?php endforeach;?></p><?php endforeach;?></details><?php endif;?>
<?php if($row['rows']):?><div class="table-wrap"><table><thead><tr><th>Mes / cargo</th><th>Pagador anterior</th><th>Importe</th><th>Aplicado (incl. propuesta)</th><th>Saldo</th><th>Tratamiento</th></tr></thead><tbody><?php foreach($row['rows'] as $c):?><tr><td><?=e($c['period'].' · '.$c['concept'])?></td><td><?=e($c['payer'])?></td><td><?=economy_euro($c['amount'])?></td><td><?=economy_euro($c['applied']+$c['proposed'])?></td><td><?=economy_euro($c['left'])?></td><td><?php if(!$c['eligible']):?>Revisión manual (fecha futura, inválida o reconocimiento existente)<?php elseif($c['nature']==='REVISAR'):?><select name="naturaleza[<?=$c['id']?>]" class="close-classification" aria-label="Clasificación <?=e($c['concept'])?>"><option value="REVISAR">Dejar por revisar</option><option value="COBRAR">Cobrado por el propietario</option><option value="GASTO">Gasto del propietario</option></select><?php else:?>Se reconocerá como pago histórico<?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php else:?><p>No hay saldos restantes en este inquilino.</p><?php endif;?>
</section><?php endforeach;?>
<section class="panel"><h2>Confirmar cierre histórico</h2>
<?php if($doubtfulCount>0):?>
<p class="muted">Hay <?=$doubtfulCount?> cargos dudosos que puedes clasificar individualmente en las tablas anteriores o en bloque. Los que dejes por revisar no se reconocerán como pagados.</p>
<div class="actions"><button type="button" class="btn outline" data-close-nature="COBRAR">Clasificar todos los dudosos como cobros</button><button type="button" class="btn outline" data-close-nature="GASTO">Clasificar todos los dudosos como gastos</button><button type="button" class="btn outline" data-close-nature="REVISAR">Restablecer clasificación</button></div>
<p id="close-classification-status" class="muted" role="status" aria-live="polite"><?=$doubtfulCount?> por revisar · 0 como cobros · 0 como gastos.</p>
<?php else:?><p class="muted">No hay cargos dudosos que puedas clasificar en este cierre. Los saldos elegibles ya tienen una clasificación.</p><?php endif;?>
<p class="muted">El motivo del cierre se registrará automáticamente en el historial de cambios.</p>
<label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="pagados" value="1" required><span>Confirmo que todos los saldos a reconocer de los inquilinos seleccionados están realmente pagados, incluso si hay ingresos sin asignar. He revisado las clasificaciones y aplicaciones propuestas.</span></label>
<label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="confirmar" value="1" required><span>Tengo una copia de seguridad reciente.</span></label>
<div class="actions"><button class="btn primary">Confirmar cierre histórico</button><a class="btn outline" href="backup.php">Copias de seguridad</a></div></section></form>
<?php if($doubtfulCount>0):?><script>
(()=>{
 const form=document.getElementById('close-history-form');
 const fields=Array.from(form.querySelectorAll('.close-classification'));
 const status=document.getElementById('close-classification-status');
 const update=()=>{
    const counts={REVISAR:0,COBRAR:0,GASTO:0};
    fields.forEach(s=>counts[s.value]++);
    status.textContent=counts.REVISAR+' por revisar · '+counts.COBRAR+' como cobros · '+counts.GASTO+' como gastos.';
 };
 fields.forEach(s=>s.addEventListener('change',update));
 form.querySelectorAll('[data-close-nature]').forEach(b=>b.addEventListener('click',()=>{
    fields.forEach(s=>s.value=b.dataset.closeNature);update();
 }));
 update();
})();
</script><?php endif;endif;?>
<?php else:?><section class="panel"><h2>Pagos históricos confirmados</h2><p class="muted">No son movimientos de caja. Puedes retirar un reconocimiento para devolver el cargo a pendiente y conciliar un ingreso real si lo localizas.</p><div class="table-wrap"><table><thead><tr><th>Inquilino</th><th>Periodo / cargo</th><th>Importe</th><th>Confirmado</th><th>Acciones</th></tr></thead><tbody><?php foreach($confirmed as $r):?><tr><td><?=e($r['nombre'])?></td><td><?=e(($r['mes']?:substr($r['fecha'],0,7)).' · '.$r['concepto'])?></td><td><?=money($r['importe'])?></td><td><?=e($r['confirmado_en'].' · '.($r['actor']??'Usuario eliminado'))?></td><td><button class="btn outline" type="button" data-mgmt-open="revoke-<?=$r['cargo_id']?>">Rectificar</button></td></tr><?php endforeach;if(!$confirmed):?><tr><td colspan="5">No hay reconocimientos históricos.</td></tr><?php endif;?></tbody></table></div></section>
<?php foreach($confirmed as $r):?><dialog class="mgmt" id="revoke-<?=$r['cargo_id']?>"><h2>Retirar pago histórico</h2><p><?=e($r['nombre'].' · '.$r['concepto'])?> · <?=money($r['importe'])?></p><form method="post"><?php management_csrf();?><input type="hidden" name="action" value="revoke"><input type="hidden" name="cargo_id" value="<?=$r['cargo_id']?>"><label>Motivo<textarea name="motivo" maxlength="255" required></textarea></label><div class="actions"><button class="btn danger">Retirar reconocimiento</button><button type="button" class="btn outline" data-mgmt-close>Cancelar</button></div></form></dialog><?php endforeach;?>
<?php endif;management_end();?>
