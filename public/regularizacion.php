<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_admin();
require_once __DIR__.'/../app/economy_history.php';
require_once __DIR__.'/../app/tabs.php';
$ready=economy_ready($pdo)&&economy_historical_ready($pdo)&&management_ready($pdo);
$tabs=['analisis'=>['Analizar historial','regularizacion.php'],'confirmados'=>['Pagos históricos confirmados','regularizacion.php?tab=confirmados']];
$tab=app_tab($tabs,'analisis');$error='';$rows=[];$confirmed=[];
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
<?php else:?><section class="panel"><h2>Pagos históricos confirmados</h2><p class="muted">No son movimientos de caja. Puedes retirar un reconocimiento para devolver el cargo a pendiente y conciliar un ingreso real si lo localizas.</p><div class="table-wrap"><table><thead><tr><th>Inquilino</th><th>Periodo / cargo</th><th>Importe</th><th>Confirmado</th><th>Acciones</th></tr></thead><tbody><?php foreach($confirmed as $r):?><tr><td><?=e($r['nombre'])?></td><td><?=e(($r['mes']?:substr($r['fecha'],0,7)).' · '.$r['concepto'])?></td><td><?=money($r['importe'])?></td><td><?=e($r['confirmado_en'].' · '.($r['actor']??'Usuario eliminado'))?></td><td><button class="btn outline" type="button" data-mgmt-open="revoke-<?=$r['cargo_id']?>">Rectificar</button></td></tr><?php endforeach;if(!$confirmed):?><tr><td colspan="5">No hay reconocimientos históricos.</td></tr><?php endif;?></tbody></table></div></section>
<?php foreach($confirmed as $r):?><dialog class="mgmt" id="revoke-<?=$r['cargo_id']?>"><h2>Retirar pago histórico</h2><p><?=e($r['nombre'].' · '.$r['concepto'])?> · <?=money($r['importe'])?></p><form method="post"><?php management_csrf();?><input type="hidden" name="action" value="revoke"><input type="hidden" name="cargo_id" value="<?=$r['cargo_id']?>"><label>Motivo<textarea name="motivo" maxlength="255" required></textarea></label><div class="actions"><button class="btn danger">Retirar reconocimiento</button><button type="button" class="btn outline" data-mgmt-close>Cancelar</button></div></form></dialog><?php endforeach;?>
<?php endif;management_end();?>
