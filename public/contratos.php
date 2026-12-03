<?php
require __DIR__.'/../app/bootstrap.php';require_login();
require_once __DIR__.'/../app/contracts.php';
$user=current_user();$manage=in_array($user['rol'],['ADMIN','GESTOR'],true);$ready=contracts_ready($pdo);
$today=date('Y-m-d');$error='';$ok=(string)($_SESSION['contract_flash']??'');unset($_SESSION['contract_flash']);
$tenant=max(0,(int)($_GET['inquilino']??0));$unit=max(0,(int)($_GET['unidad']??0));$status=$_GET['estado']??'';if(!in_array($status,['','PROGRAMADO','VIGENTE','FINALIZADO'],true))$status='';
$search=is_string($_GET['q']??null)?trim($_GET['q']):'';
$filters=['inquilino'=>$tenant,'unidad'=>$unit,'estado'=>$status,'q'=>$search];
$back='contratos.php?'.http_build_query($filters);
$show=false;$form=[];$mode='new';
if($ready&&$manage&&$_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        if(($_POST['action']??'')!=='save')throw new RuntimeException('Operación no válida.');
        // Un único bloqueo por base evita carreras entre comprobación e inserción.
        $name='contratos:'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,40);
        $lock=$pdo->prepare('SELECT GET_LOCK(?,5)');$lock->execute([$name]);
        if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Hay otra gestión de contratos en curso. Inténtalo otra vez.');
        try{$saved=contracts_save($pdo,$_POST,(int)$user['id']);}finally{$unlock=$pdo->prepare('SELECT RELEASE_LOCK(?)');$unlock->execute([$name]);}
        $_SESSION['contract_flash']='Contrato #'.$saved.' guardado. No se han modificado cargos ni cobros.';
        header('Location: '.$back);exit;
    }catch(Throwable $ex){$error=$ex instanceof PDOException?'No se pudo guardar el contrato. Comprueba los datos.':$ex->getMessage();$form=$_POST;$show=true;}
}elseif($_SERVER['REQUEST_METHOD']==='POST'){http_response_code(403);exit('Función no disponible o sin permiso.');}
if($ready&&$manage&&!$show){
    if(isset($_GET['edit'])){
        $q=$pdo->prepare('SELECT * FROM contratos WHERE id=?');$q->execute([(int)$_GET['edit']]);$form=$q->fetch()?:[];
        if($form)$show=true;else $error='Contrato no encontrado.';
    }elseif(isset($_GET['nuevo'])){
        $show=true;$form=['inquilino_id'=>$tenant,'unidad_id'=>$unit,'fecha_inicio'=>$today,'renta_mensual'=>'0.00','dia_vencimiento'=>1,'fianza_acordada'=>'0.00'];
        if($tenant){
            $q=$pdo->prepare('SELECT unidad_id,fecha_entrada,fecha_salida,alquiler_mensual,estado FROM inquilinos WHERE id=?');$q->execute([$tenant]);$t=$q->fetch();
            if($t){$form['unidad_id']=$unit?:$t['unidad_id'];$form['renta_mensual']=$t['alquiler_mensual'];
                if(isset($_GET['desde_ficha'])){$form['fecha_inicio']=$t['fecha_entrada']??'';$form['fecha_salida']=$t['fecha_salida']??'';}}
        }
    }
}
$editing=!empty($form['id']);$rows=[];$tenants=[];$units=[];
if($ready){
    $tenants=$pdo->query('SELECT id,nombre,estado FROM inquilinos ORDER BY nombre,id')->fetchAll();
    $units=$pdo->query('SELECT u.id,u.nombre,u.estado,l.nombre ubicacion,l.estado ubicacion_estado FROM unidades u JOIN ubicaciones l ON l.id=u.ubicacion_id ORDER BY l.nombre,u.nombre')->fetchAll();
    $sql=contracts_query().' WHERE 1=1';$args=[];
    if($tenant){$sql.=' AND c.inquilino_id=?';$args[]=$tenant;}
    if($unit){$sql.=' AND c.unidad_id=?';$args[]=$unit;}
    if($search!==''){$sql.=' AND (t.nombre LIKE ? OR u.nombre LIKE ? OR l.nombre LIKE ? OR c.referencia LIKE ?)';for($i=0;$i<4;$i++)$args[]='%'.$search.'%';}
    $q=$pdo->prepare($sql.' ORDER BY c.fecha_inicio DESC,c.id DESC');$q->execute($args);
    foreach($q->fetchAll() as $r){$r['estado_contrato']=contracts_status($r,$today);if(!$status||$r['estado_contrato']===$status)$rows[]=$r;}
}
function cv(array $r,string $key,$default=''): string {return e(is_scalar($r[$key]??null)?$r[$key]:$default);}
$labels=['PROGRAMADO'=>'Programado','VIGENTE'=>'Vigente','FINALIZADO'=>'Finalizado'];
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Contratos · APP Alquileres</title><link rel="icon" href="assets/favicon.svg"><link rel="stylesheet" href="assets/app.css"><style>:root{--blue:<?=e(app_setting('color_principal','#2859a6'))?>}.contract-filters{display:flex;flex-wrap:wrap;gap:12px;align-items:end}.contract-filters input,.contract-filters select{max-width:100%;padding:8px;border:1px solid var(--line);border-radius:8px}.contract-filters label{display:block;font-size:12px}.contract-status{font-weight:700}.contract-VIGENTE{color:var(--green)}.contract-PROGRAMADO{color:var(--blue)}.contract-FINALIZADO{color:var(--muted)}</style></head>
<body><header class="topbar"><a class="brand" href="index.php"><img src="<?=e(app_setting('logo_url','assets/logo.svg'))?>" alt="APP Alquileres" style="width:230px;max-width:30vw;height:auto"></a><div class="userbox"><span><?=e($user['nombre'])?> · <?=e($user['rol'])?></span><a class="btn outline" href="logout.php">Cerrar sesión</a></div></header>
<div class="layout"><?php require_once __DIR__.'/../app/sidebar.php';render_sidebar('contratos');?><main class="content">
<div class="page-head"><div><h1>Contratos e historial de ocupación</h1><p class="muted">Consulta los periodos de alquiler de cada inquilino y unidad.</p></div><?php if($ready&&$manage):?><a class="btn primary" href="<?=e($back.'&nuevo=1')?>">+ Nuevo contrato</a><?php endif;?></div>
<?php if(!$ready):?><div class="notice error">Para habilitar esta sección, realiza una copia de seguridad e importa migrations/20261203_contratos.sql en la base activa.</div>
<?php else:?>
<div class="notice">Guardar un contrato no cambia por sí solo la facturación. En Movimientos puedes activar la facturación contractual desde un mes libre; los nuevos cargos se vincularán al contrato. La ficha anterior no se traslada automáticamente. La salida real es el último día de ocupación, inclusive; el fin previsto es informativo.</div>
<?php if($error&&!$show):?><div class="notice error" role="alert"><?=e($error)?></div><?php endif;?><?php if($ok):?><div class="notice" role="status"><?=e($ok)?></div><?php endif;?>
<section class="panel"><form class="contract-filters" method="get"><div><label for="contract-search">Buscar</label><input id="contract-search" name="q" value="<?=e($search)?>" placeholder="Nombre, unidad, referencia"></div><div><label>Inquilino</label><select name="inquilino"><option value="0">Todos</option><?php foreach($tenants as $t):?><option value="<?=$t['id']?>" <?=$tenant===(int)$t['id']?'selected':''?>><?=e($t['nombre'])?></option><?php endforeach;?></select></div><div><label>Unidad</label><select name="unidad"><option value="0">Todas</option><?php foreach($units as $u):?><option value="<?=$u['id']?>" <?=$unit===(int)$u['id']?'selected':''?>><?=e($u['ubicacion'].' / '.$u['nombre'])?></option><?php endforeach;?></select></div><div><label>Estado</label><select name="estado"><option value="">Todos</option><?php foreach($labels as $v=>$label):?><option value="<?=$v?>" <?=$status===$v?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></div><button class="btn primary">Filtrar</button><a class="btn outline" href="contratos.php">Limpiar</a></form></section>
<div class="kpis"><?php foreach($labels as $v=>$label):?><div class="kpi"><span><?=e($label)?>s (filtrados)</span><strong><?=count(array_filter($rows,fn($r)=>$r['estado_contrato']===$v))?></strong></div><?php endforeach;?></div>
<section class="panel"><h2>Contratos registrados</h2><div class="table-wrap"><table><thead><tr><th>Referencia</th><th>Inquilino</th><th>Ubicación / unidad</th><th>Entrada</th><th>Fin previsto / salida real</th><th>Renta / mes</th><th>Fianza acordada</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td>#<?=$r['id']?><br><small><?=e($r['referencia']??'')?></small></td><td><a href="ficha_inquilino.php?id=<?=$r['inquilino_id']?>&amp;tab=contratos"><strong><?=e($r['inquilino'])?></strong></a></td><td><?=e($r['ubicacion'].' / '.$r['unidad'])?></td><td><?=e($r['fecha_inicio'])?></td><td><?=e($r['fecha_fin_prevista']??'Sin fecha prevista')?><br><small>Salida: <?=e($r['fecha_salida']??'No registrada')?></small></td><td><?=money($r['renta_mensual'])?><br><small>Vence día <?=$r['dia_vencimiento']?></small></td><td><?=money($r['fianza_acordada'])?></td><td><span class="contract-status contract-<?=e($r['estado_contrato'])?>"><?=e($labels[$r['estado_contrato']])?></span><?php if($r['estado_contrato']==='VIGENTE'&&$r['fecha_fin_prevista']&&$r['fecha_fin_prevista']<$today):?><br><small>Fin previsto superado</small><?php endif;?></td><td><a class="btn outline" href="contrato_movimientos.php?id=<?=$r['id']?>">Movimientos</a><?php if($manage):?><a class="btn outline" href="<?=e($back.'&edit='.$r['id'])?>">Editar / salida</a><?php endif;?></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="9">No hay contratos registrados con estos filtros. Los datos antiguos no se han importado automáticamente.</td></tr><?php endif;?></tbody></table></div></section>
<?php if($show&&$manage):?><div class="modal-backdrop" id="contract-modal"><section class="panel modal-panel" role="dialog" aria-modal="true" aria-labelledby="contract-title"><div class="page-head"><h2 id="contract-title"><?=$editing?'Editar contrato':'Nuevo contrato'?></h2><a id="contract-close" class="btn outline" href="<?=e($back)?>">✕ Cerrar</a></div>
<?php if($error):?><div class="notice error" role="alert"><?=e($error)?></div><?php endif;?>
<form method="post" class="form-grid" action="<?=e($back)?>"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=cv($form,'id',0)?>">
<div><label>Inquilino *</label><?php if($editing):?><input type="hidden" name="inquilino_id" value="<?=cv($form,'inquilino_id')?>"><?php endif;?><select name="<?=$editing?'tenant_display':'inquilino_id'?>" <?=$editing?'disabled':'required'?>><option value="">Selecciona</option><?php foreach($tenants as $t):?><option value="<?=$t['id']?>" <?=(int)($form['inquilino_id']??0)===(int)$t['id']?'selected':''?>><?=e($t['nombre'].' · '.$t['estado'])?></option><?php endforeach;?></select></div>
<div><label>Unidad *</label><?php if($editing):?><input type="hidden" name="unidad_id" value="<?=cv($form,'unidad_id')?>"><?php endif;?><select name="<?=$editing?'unit_display':'unidad_id'?>" <?=$editing?'disabled':'required'?>><option value="">Selecciona</option><?php foreach($units as $u):?><option value="<?=$u['id']?>" <?=(int)($form['unidad_id']??0)===(int)$u['id']?'selected':''?>><?=e($u['ubicacion'].' / '.$u['nombre'].($u['estado']==='ACTIVA'&&$u['ubicacion_estado']==='ACTIVA'?'':' (inactiva)'))?></option><?php endforeach;?></select></div>
<div><label>Referencia</label><input name="referencia" maxlength="100" value="<?=cv($form,'referencia')?>"></div><div><label>Renta mensual (€) *</label><input type="number" name="renta_mensual" min="0" max="99999999.99" step=".01" required value="<?=cv($form,'renta_mensual','0.00')?>"></div>
<div><label>Fecha de inicio *</label><input type="date" name="fecha_inicio" required value="<?=cv($form,'fecha_inicio')?>"></div><div><label>Fecha de fin prevista</label><input type="date" name="fecha_fin_prevista" value="<?=cv($form,'fecha_fin_prevista')?>"><small>Informativa: no cierra el contrato.</small></div>
<div><label>Salida real</label><input type="date" name="fecha_salida" max="<?=e($today)?>" value="<?=cv($form,'fecha_salida')?>"><small>Completa solo cuando haya terminado la ocupación.</small></div><div><label>Día de vencimiento *</label><input type="number" name="dia_vencimiento" min="1" max="31" step="1" required value="<?=cv($form,'dia_vencimiento',1)?>"></div>
<div><label>Fianza acordada (€)</label><input type="number" name="fianza_acordada" min="0" max="99999999.99" step=".01" required value="<?=cv($form,'fianza_acordada','0.00')?>"><small>No registra una fianza recibida.</small></div><div class="full"><label>Notas</label><textarea name="notas" rows="3" maxlength="10000"><?=cv($form,'notas')?></textarea></div>
<div class="full actions"><button class="btn primary">Guardar contrato</button><a class="btn outline" href="<?=e($back)?>">Cancelar</a></div></form></section></div>
<script>(()=>{const modal=document.getElementById('contract-modal');const close=document.getElementById('contract-close');document.addEventListener('keydown',e=>{if(e.key==='Escape')location.href=close.href;});modal.addEventListener('click',e=>{if(e.target===modal)location.href=close.href;});})();</script><?php endif;?>
<?php endif;?><footer>APP Alquileres · Contratos</footer></main></div></body></html>
