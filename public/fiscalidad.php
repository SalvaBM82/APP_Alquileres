<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_login();
require_once __DIR__.'/../app/management.php';
require_once __DIR__.'/../app/tabs.php';
require_once __DIR__.'/../app/fiscality.php';
$ready=management_ready($pdo)&&fiscal_ready($pdo);
$can=management_can_edit();
$year=(int)date('Y');$error='';
try{$year=fiscal_year($_GET['ejercicio']??$year);}catch(Throwable $e){$error=$e->getMessage();}
$tab=($_GET['tab']??'')==='historico'?'historico':'fiscalidad';
$base='fiscalidad.php?ejercicio='.$year;
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        if(!$ready||!$can)throw new RuntimeException('Operación no disponible.');
        $pdo->beginTransaction();
        $action=$_POST['action']??'';
        if($action==='save'){
            $year=fiscal_year($_POST['ejercicio']??null);
            fiscal_save($pdo,$_POST);$message='Ficha fiscal guardada. No se han modificado los movimientos.';
        }elseif($action==='rate'){
            $year=fiscal_year($_POST['ejercicio']??null);
            fiscal_save_rate($pdo,fiscal_id($_POST['propietario_id']??null),$year,fiscal_rate($_POST['tipo_marginal']??null));$message='Tipo marginal de referencia guardado para el propietario y ejercicio. Las fichas anteriores conservan su porcentaje.';
        }elseif($action==='delete'){
            fiscal_delete($pdo,fiscal_id($_POST['id']??null),management_text($_POST['motivo']??'',255,'el motivo',true));$message='Ficha fiscal eliminada. La contabilidad no se ha modificado.';
        }else throw new RuntimeException('Operación no válida.');
        $pdo->commit();management_redirect('fiscalidad.php?ejercicio='.$year,$message);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof PDOException?'No se pudo guardar la ficha fiscal.':$e->getMessage();}
}
$owners=$locations=$contracts=$rates=$rows=[];$reference=null;$draft=null;
if($ready){
    $owners=$pdo->query('SELECT id,nombre FROM propietarios ORDER BY nombre,id')->fetchAll();
    $locations=$pdo->query('SELECT id,nombre FROM ubicaciones ORDER BY nombre,id')->fetchAll();
    $q=$pdo->prepare('SELECT c.id,u.ubicacion_id,t.nombre,c.fecha_inicio,c.fecha_salida FROM contratos c JOIN unidades u ON u.id=c.unidad_id JOIN inquilinos t ON t.id=c.inquilino_id WHERE c.fecha_inicio<=? AND (c.fecha_salida IS NULL OR c.fecha_salida>=?) ORDER BY c.id');$q->execute([$year.'-12-31',$year.'-01-01']);$contracts=$q->fetchAll();
    $q=$pdo->prepare('SELECT * FROM fiscal_propietarios WHERE ejercicio=?');$q->execute([$year]);$rates=array_column($q->fetchAll(),'tipo_marginal','propietario_id');
    $q=$pdo->prepare('SELECT f.*,p.nombre propietario,l.nombre inmueble FROM fiscal_alquileres f JOIN propietarios p ON p.id=f.propietario_id JOIN ubicaciones l ON l.id=f.ubicacion_id'.($tab==='historico'?'':' WHERE f.ejercicio=?').' ORDER BY f.ejercicio DESC,p.nombre,l.nombre,f.contrato_id');
    $q->execute($tab==='historico'?[]:[$year]);$rows=$q->fetchAll();
    try{
        if($can&&$tab==='fiscalidad'){
            if(isset($_GET['editar'])){
                $id=fiscal_id($_GET['editar']);foreach($rows as $r)if((int)$r['id']===$id)$draft=$r;
                if(!$draft)throw new RuntimeException('Ficha no encontrada en este ejercicio.');
            }elseif(isset($_GET['nueva'])){
                $owner=fiscal_id($_GET['propietario']??null);$location=fiscal_id($_GET['ubicacion']??null);$contract=fiscal_id($_GET['contrato']??'0',true);
                if(!in_array($owner,array_map('intval',array_column($owners,'id')),true)||!in_array($location,array_map('intval',array_column($locations,'id')),true))throw new RuntimeException('Selecciona propietario e inmueble.');
                if($contract){$valid=false;foreach($contracts as $c)if((int)$c['id']===$contract&&(int)$c['ubicacion_id']===$location)$valid=true;if(!$valid)throw new RuntimeException('Selecciona un contrato compatible con el inmueble.');}
                $draft=['id'=>0,'propietario_id'=>$owner,'ubicacion_id'=>$location,'contrato_id'=>$contract,'ejercicio'=>$year,'tipo_marginal'=>$rates[$owner]??'','reduccion'=>'0','amortizacion'=>'','impuesto_definitivo'=>null,'notas'=>''];
            }
            if($draft&&economy_ready($pdo)){
                $reference=fiscal_reference(economy_property_scope($pdo),profit_load($pdo),$year,(int)$draft['ubicacion_id'],(int)$draft['contrato_id']);
            }
        }
    }catch(Throwable $e){$error=$e instanceof PDOException?'No se pudo cargar la referencia contable.':$e->getMessage();}
}
if($ready&&($_GET['exportar']??'')==='csv'){
    header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="fiscalidad-'.($tab==='historico'?'historico':$year).'.csv"');header('Cache-Control: no-store');
    $f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");
    fputcsv($f,['Ejercicio','Propietario ID','Inmueble ID','Contrato ID','Alquiler fiscal','Servicios fiscales','Otros fiscales','Gastos propios deducibles','Servicios deducibles','Amortización','Reducción %','Tipo marginal %','Rendimiento neto','Base tras reducción','IRPF estimado','IRPF definitivo','Resultado económico antes','Resultado después (estimado o definitivo)'],';','"','');
    foreach($rows as $r){$v=fiscal_calculate($r);$fmt=static fn($n)=>number_format($n/100,2,',','');fputcsv($f,[$r['ejercicio'],$r['propietario_id'],$r['ubicacion_id'],$r['contrato_id']??'',...array_map(static fn($k)=>str_replace('.',',',(string)$r[$k]),['alquiler_fiscal','servicios_fiscales','otros_fiscales','gastos_propios','gastos_servicios','amortizacion','reduccion','tipo_marginal']),$fmt($v['net']),$fmt($v['base']),$fmt($v['estimated']),$v['actual']===null?'':$fmt($v['actual']),$fmt($v['economic']),$fmt($v['after'])],';','"','');}
    fclose($f);exit;
}
management_head('Rentabilidad','rentabilidad','Fiscalidad anual de los alquileres, independiente de la contabilidad.');
render_app_tabs(['resumen'=>['Resumen','rentabilidad.php?anio='.$year],'fiscalidad'=>['Fiscalidad',$base],'historico'=>['Histórico fiscal','fiscalidad.php?tab=historico']],$tab,'Rentabilidad');
management_message($error);
if(!$ready):?><div class="notice warning">Importa migrations/20261203_fiscalidad.sql después de las migraciones de gestión ampliada.</div><?php management_end();exit;endif;?>
<div class="notice">Estimación orientativa del IRPF de personas físicas residentes en España. No es una declaración de renta. Usa importes exigibles y deducciones revisadas por tu gestoría; no presupone una reducción para alquiler de habitación. <a href="https://sede.agenciatributaria.gob.es/Sede/vivienda-otros-inmuebles/tributacion-arrendador-viviendas-otros-inmuebles/calculo-rendimiento-alquiler-inmueble.html" target="_blank" rel="noopener noreferrer">Criterios de la Agencia Tributaria</a>.</div>
<form method="get" class="panel profit-filters"><div><label for="fy">Ejercicio</label><input id="fy" name="ejercicio" type="number" min="1900" max="2100" value="<?=$year?>"></div><button class="btn primary">Consultar</button><a class="btn outline" href="<?=e($base.'&tab='.$tab.'&exportar=csv')?>">Exportar CSV fiscal</a></form>
<?php if($tab==='fiscalidad'):
$sum=['economic'=>0,'estimated'=>0,'tax'=>0,'after'=>0];$final=0;
foreach($rows as $r){$v=fiscal_calculate($r);foreach($sum as $k=>$n)$sum[$k]+=$v[$k];if($v['actual']!==null)$final++;}
?>
<?php if($rows):?><div class="profit-kpis">
<?php foreach(['Resultado antes de impuestos'=>$sum['economic'],'IRPF estimado'=>$sum['estimated'],'IRPF aplicado (real o estimado)'=>$sum['tax'],'Resultado después de impuestos'=>$sum['after']] as $label=>$n):?><section class="panel profit-kpi"><span><?=e($label)?></span><strong><?=economy_euro($n)?></strong></section><?php endforeach;?>
</div><p class="muted">Solo fichas fiscales guardadas del ejercicio: <?=$final?> de <?=count($rows)?> con impuesto definitivo. No implica que todos los inmuebles estén incluidos.</p><?php else:?><section class="panel"><h2>Configura tu primera estimación</h2><p>No se ha calculado ningún impuesto todavía. Crea una ficha anual y confirma los datos fiscales.</p></section><?php endif;?>
<?php if($can):?>
<section class="panel"><h2>Nueva ficha fiscal</h2>
<p class="muted">Elige un total anual por propietario e inmueble o un desglose por contrato. Si hay varios propietarios, introduce únicamente la parte de cada uno. No se asignan porcentajes de propiedad automáticamente.</p>
<form method="get" class="profit-filters"><input type="hidden" name="ejercicio" value="<?=$year?>"><input type="hidden" name="nueva" value="1">
<div><label>Propietario</label><select name="propietario" required><option value="">Seleccionar</option><?php foreach($owners as $o):?><option value="<?=$o['id']?>"><?=e($o['nombre'])?></option><?php endforeach;?></select></div>
<div><label>Inmueble</label><select name="ubicacion" required><option value="">Seleccionar</option><?php foreach($locations as $l):?><option value="<?=$l['id']?>"><?=e($l['nombre'])?></option><?php endforeach;?></select></div>
<div><label>Contrato (opcional)</label><select name="contrato"><option value="0">Total del inmueble</option><?php foreach($contracts as $c):?><option value="<?=$c['id']?>">#<?=$c['id']?> · <?=e($c['nombre'])?></option><?php endforeach;?></select></div><button class="btn primary">Preparar ficha</button></form>
<details><summary>Tipo marginal de referencia por propietario</summary><form method="post" class="profit-filters"><?php management_csrf();?><input type="hidden" name="action" value="rate"><input type="hidden" name="ejercicio" value="<?=$year?>">
<div><label>Propietario</label><select name="propietario_id" required><?php foreach($owners as $o):?><option value="<?=$o['id']?>"><?=e($o['nombre'].(isset($rates[$o['id']])?' · '.$rates[$o['id']].' %':''))?></option><?php endforeach;?></select></div><div><label>Tipo marginal estimado (%)</label><input name="tipo_marginal" type="number" min="0" max="100" step="0.01" required></div><button class="btn outline">Guardar referencia</button></form><p class="muted">Se propone en nuevas fichas; no altera las existentes ni los ejercicios anteriores.</p></details>
</section>
<?php if($draft):?>
<section class="panel" id="fiscal-editor"><h2><?=$draft['id']?'Editar ficha':'Preparar estimación'?> · <?=$year?></h2>
<p class="muted">Propietario: <?=e(array_column($owners,'nombre','id')[$draft['propietario_id']]??'')?> · Inmueble: <?=e(array_column($locations,'nombre','id')[$draft['ubicacion_id']]??'')?> · <?=empty($draft['contrato_id'])?'Total del inmueble':'Contrato #'.(int)$draft['contrato_id']?></p>
<?php if($reference):?><details open><summary>Referencia de la aplicación (no validada fiscalmente)</summary><p>Los cargos se agrupan por mensualidad; los gastos por fecha registrada. No se comprueba exigibilidad, deducibilidad, reparto entre propietarios ni duplicidades. Los gastos generales pueden quedar fuera del desglose por contrato. Cargos por revisar: <?=economy_euro($reference['review'])?>; atribución provisional: <?=economy_euro($reference['provisional'])?>. No incluye movimientos sin inmueble confirmado.</p><div class="actions"><button type="button" class="btn outline" id="fiscal-copy">Copiar referencias a la ficha</button></div><p class="muted">Comprueba y ajusta cada importe antes de guardar. La amortización y los porcentajes nunca se rellenan por inferencia.</p></details><?php endif;?>
<form method="post" class="form-grid fiscal-form" id="fiscal-form"><?php management_csrf();?><input type="hidden" name="action" value="save">
<?php foreach(['id','propietario_id','ubicacion_id','contrato_id','ejercicio'] as $k):?><input type="hidden" name="<?=$k?>" value="<?=e((string)($draft[$k]??0))?>"><?php endforeach;?>
<?php foreach(['alquiler_fiscal'=>'Alquiler fiscal exigible','servicios_fiscales'=>'Servicios repercutidos fiscalmente computables','otros_fiscales'=>'Otros ingresos fiscales','gastos_propios'=>'Gastos propios deducibles (sin amortización)','gastos_servicios'=>'Costes deducibles de servicios','amortizacion'=>'Amortización fiscal deducible','reduccion'=>'Reducción fiscal aplicable (%)','tipo_marginal'=>'Tipo marginal estimado (%)','resultado_economico'=>'Resultado económico del alquiler antes de impuestos','impuesto_definitivo'=>'IRPF definitivo atribuible (opcional)'] as $k=>$label):?>
<div><label for="f-<?=$k?>"><?=e($label)?></label><input id="f-<?=$k?>" name="<?=$k?>" type="number" step="0.01" <?=$k==='resultado_economico'?'':'min="0"'?> <?=in_array($k,['reduccion','tipo_marginal'],true)?'max="100"':'max="99999999.99"'?> <?=$k==='impuesto_definitivo'?'':'required'?> value="<?=e((string)($draft[$k]??''))?>"><?php if($reference&&isset($reference[$k])):?><small class="muted">Referencia: <?=economy_euro($reference[$k])?></small><?php endif;?></div>
<?php endforeach;?>
<div class="full"><label for="f-notas">Notas / criterio fiscal (obligatorio si hay reducción)</label><textarea id="f-notas" name="notas" maxlength="1000"><?=e($draft['notas']??'')?></textarea></div>
<div class="full fiscal-preview" id="fiscal-preview" aria-live="polite">Completa los importes para ver una estimación.</div>
<div class="full"><label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="confirmar" value="1" required><span>Confirmo que los datos, deducciones y porcentajes corresponden al propietario y ámbito indicado, sin duplicar rentas o gastos.</span></label></div>
<div class="full actions"><button class="btn primary">Guardar ficha fiscal</button><a class="btn outline" href="<?=e($base)?>">Cancelar</a></div>
</form>
<script>
(()=>{
const f=document.getElementById('fiscal-form'),out=document.getElementById('fiscal-preview');
const fields=['alquiler_fiscal','servicios_fiscales','otros_fiscales','gastos_propios','gastos_servicios','amortizacion','reduccion','tipo_marginal','resultado_economico'];
const money=v=>new Intl.NumberFormat('es-ES',{style:'currency',currency:'EUR'}).format(v/100);
const update=()=>{if(fields.some(k=>f.elements[k].value===''||!f.elements[k].validity.valid)){out.textContent='Completa los importes para ver una estimación.';return;}const n=k=>Math.round(Number(f.elements[k].value)*100),net=n('alquiler_fiscal')+n('servicios_fiscales')+n('otros_fiscales')-n('gastos_propios')-n('gastos_servicios')-n('amortizacion'),base=net-Math.round(Math.max(0,net)*n('reduccion')/10000),tax=Math.round(Math.max(0,base)*n('tipo_marginal')/10000),actual=f.elements.impuesto_definitivo;
if(actual.value!==''&&!actual.validity.valid){out.textContent='Revisa el impuesto definitivo.';return;}
out.textContent='Rendimiento fiscal: '+money(net)+' · IRPF estimado: '+money(tax)+' · Resultado después de impuestos: '+money(n('resultado_economico')-(actual.value===''?tax:n('impuesto_definitivo')));};
f.addEventListener('input',update);
const copy=document.getElementById('fiscal-copy'),ref=<?=json_encode($reference,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
if(copy&&ref)copy.addEventListener('click',()=>{for(const [k,v] of Object.entries(ref))if(f.elements[k]&&fields.includes(k))f.elements[k].value=(v/100).toFixed(2);update();});
update();
})();
</script>
</section>
<?php endif;endif;endif;?>
<section class="panel"><h2><?=$tab==='historico'?'Histórico de ejercicios':'Fichas fiscales del ejercicio'?></h2>
<?php if(!$rows):?><p class="muted">No hay fichas guardadas.</p><?php endif;?>
<?php foreach($rows as $r):$v=fiscal_calculate($r);?>
<div class="fiscal-record"><div class="profit-heading"><div><h3><?=e($r['propietario'].' · '.$r['inmueble'])?></h3><span class="muted"><?=$r['ejercicio']?> · <?=$r['contrato_id']?'Contrato #'.(int)$r['contrato_id']:'Total inmueble'?> · <?=$v['actual']===null?'Estimación':'Impuesto definitivo registrado'?></span></div><?php if($can):?><div class="actions"><a class="btn outline" href="fiscalidad.php?ejercicio=<?=$r['ejercicio']?>&editar=<?=$r['id']?>#fiscal-editor">Editar</a><button type="button" class="btn outline" data-mgmt-open="delete-fiscal-<?=$r['id']?>">Eliminar</button></div><?php endif;?></div>
<div class="profit-columns"><div><div class="profit-line"><span>Alquiler fiscal</span><strong><?=money($r['alquiler_fiscal'])?></strong></div><div class="profit-line"><span>Servicios fiscales</span><strong><?=money($r['servicios_fiscales'])?></strong></div><div class="profit-line"><span>Otros ingresos fiscales</span><strong><?=money($r['otros_fiscales'])?></strong></div><div class="profit-line"><span>Deducciones incl. amortización</span><strong><?=economy_euro($v['expenses'])?></strong></div><div class="profit-line"><span>Rendimiento neto fiscal</span><strong><?=economy_euro($v['net'])?></strong></div><div class="profit-line"><span>Base tras reducción (<?=e($r['reduccion'])?> %)</span><strong><?=economy_euro($v['base'])?></strong></div></div><div><div class="profit-line"><span>IRPF estimado (<?=e($r['tipo_marginal'])?> %)</span><strong><?=economy_euro($v['estimated'])?></strong></div><div class="profit-line"><span>IRPF definitivo</span><strong><?=$v['actual']===null?'No registrado':economy_euro($v['actual'])?></strong></div><div class="profit-line"><span>Reserva mensual media estimada</span><strong><?=economy_euro($v['reserve'])?></strong></div><div class="profit-line"><span>Resultado económico previo</span><strong><?=economy_euro($v['economic'])?></strong></div><div class="profit-line profit-total"><span>Resultado después de IRPF <?=$v['actual']===null?'estimado':'definitivo'?></span><strong><?=economy_euro($v['after'])?></strong></div></div></div>
<?php if($r['notas']):?><p class="muted"><?=e($r['notas'])?></p><?php endif;?>
</div>
<?php if($can):?><dialog class="mgmt" id="delete-fiscal-<?=$r['id']?>"><h2>Eliminar ficha fiscal</h2><p>No elimina cargos ni ingresos.</p><form method="post"><?php management_csrf();?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$r['id']?>"><label>Motivo<textarea name="motivo" maxlength="255" required></textarea></label><div class="actions"><button class="btn danger">Eliminar ficha</button><button type="button" class="btn outline" data-mgmt-close>Cancelar</button></div></form></dialog><?php endif;?>
<?php endforeach;?>
</section>
<p class="muted">El IRPF se aproxima multiplicando el rendimiento positivo tras la reducción por el tipo marginal indicado. No calcula tramos estatales/autonómicos, límites de deducción, pérdidas compensables, imputación por días vacíos ni la declaración completa. La amortización es una deducción fiscal, no una salida de caja. El impuesto definitivo debe ser únicamente la parte atribuible al alquiler, no el total de la declaración personal.</p>
<?php management_end();?>
