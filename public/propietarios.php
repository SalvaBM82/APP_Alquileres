<?php
require __DIR__.'/../app/bootstrap.php';require_login();require_once __DIR__.'/../app/management.php';require_once __DIR__.'/../app/photos.php';
$ready=management_ready($pdo);$manage=management_can_edit();$error='';$edit=null;
require_once __DIR__.'/../app/tabs.php';
$tabs=['propietarios'=>['Propietarios','propietarios.php?tab=propietarios'],'ubicaciones'=>['Asignar inmuebles','propietarios.php?tab=ubicaciones'],'contratos'=>['Asignar contratos','propietarios.php?tab=contratos']];
$tab=app_tab($tabs,'propietarios');
if($ready&&$_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();try{
  if(!$manage)throw new RuntimeException('Sin permiso.');
  $pdo->beginTransaction();$action=$_POST['action']??'';
  if($action==='save'){$tab='propietarios';$photo=photo_input($pdo,'propietarios');
   $id=(int)($_POST['id']??0);$old=$id?management_row($pdo,'propietarios',$id,true):null;
   $values=[];foreach(['nombre'=>160,'identificacion'=>40,'direccion'=>255,'email'=>190,'telefono'=>40,'iban'=>42] as $k=>$max)$values[]=management_text($_POST[$k]??'',$max,$k,$k==='nombre');
   $values[4]=contact_phone_save($values[4],$old['telefono']??null);
   if($values[3]&&!filter_var($values[3],FILTER_VALIDATE_EMAIL))throw new RuntimeException('Correo no válido.');
   $values[]=isset($_POST['activo'])?1:0;
   if($id)$pdo->prepare('UPDATE propietarios SET nombre=?,identificacion=?,direccion=?,email=?,telefono=?,iban=?,activo=? WHERE id=?')->execute(array_merge($values,[$id]));
   else{$pdo->prepare('INSERT INTO propietarios(nombre,identificacion,direccion,email,telefono,iban,activo) VALUES(?,?,?,?,?,?,?)')->execute($values);$id=(int)$pdo->lastInsertId();}
   photo_save($pdo,'propietarios',$id,$photo);
   management_audit($pdo,'propietarios',$id,$old?'editar':'crear',$old,management_row($pdo,'propietarios',$id));
  }elseif($action==='assign'){
   $kind=$_POST['kind']??'';if(!in_array($kind,['ubicaciones','contratos'],true))throw new RuntimeException('Tipo no válido.');
   $tab=$kind;$id=(int)($_POST['target']??0);$owner=(int)($_POST['propietario_id']??0);management_row($pdo,$kind,$id,true);
   if($owner&&!(int)management_row($pdo,'propietarios',$owner)['activo'])throw new RuntimeException('El propietario está inactivo.');
   $column=$kind==='ubicaciones'?'ubicacion_id':'contrato_id';$table='propietarios_'.$kind;
   $q=$pdo->prepare("SELECT propietario_id FROM $table WHERE $column=? FOR UPDATE");$q->execute([$id]);$old=(int)$q->fetchColumn();
   if($kind==='contratos'&&$old&&$old!==$owner){$q=$pdo->prepare('SELECT COUNT(*) FROM recibos WHERE contrato_id=? AND anulado=0');$q->execute([$id]);if((int)$q->fetchColumn())throw new RuntimeException('Hay recibos activos de este contrato. Anúlalos antes de cambiar el propietario.');}
   if($owner)$pdo->prepare("INSERT INTO $table($column,propietario_id) VALUES(?,?) ON DUPLICATE KEY UPDATE propietario_id=VALUES(propietario_id)")->execute([$id,$owner]);
   else $pdo->prepare("DELETE FROM $table WHERE $column=?")->execute([$id]);
   management_audit($pdo,$table,$id,'asignar',['propietario_id'=>$old],['propietario_id'=>$owner]);
  }else throw new RuntimeException('Acción no válida.');
  $pdo->commit();management_redirect('propietarios.php?tab='.$tab,'Datos guardados.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof PDOException?'No se pudo guardar.':$e->getMessage();}
}
$owners=$ready?$pdo->query('SELECT * FROM propietarios ORDER BY activo DESC,nombre')->fetchAll():[];
$locations=$ready?$pdo->query('SELECT l.id,l.nombre,p.propietario_id FROM ubicaciones l LEFT JOIN propietarios_ubicaciones p ON p.ubicacion_id=l.id ORDER BY l.nombre')->fetchAll():[];
$contracts=$ready?$pdo->query('SELECT c.id,t.nombre inquilino,l.nombre ubicacion,u.nombre unidad,p.propietario_id FROM contratos c JOIN inquilinos t ON t.id=c.inquilino_id JOIN unidades u ON u.id=c.unidad_id JOIN ubicaciones l ON l.id=u.ubicacion_id LEFT JOIN propietarios_contratos p ON p.contrato_id=c.id ORDER BY c.id DESC')->fetchAll():[];
management_head('Propietarios','propietarios','Datos de arrendadores y asignaciones por inmueble o contrato.');management_message($error);
if(!$ready){management_migration_notice();management_end();exit;}
?>
<?php render_app_tabs($tabs,$tab,'Propietarios');if($tab==='propietarios'):?><section class="panel"><div class="page-head"><h2>Propietarios</h2><?php if($manage):?><button type="button" class="btn primary" data-mgmt-open="owner-0">+ Nuevo propietario</button><?php endif;?></div><div class="table-wrap"><table><thead><tr><th>Nombre</th><th>Identificación</th><th>Contacto</th><th>Estado</th><th>Acciones</th></tr></thead><tbody><?php foreach($owners as $r):?><tr><td><div class="person-name"><?php photo_avatar($pdo,'propietarios',(int)$r['id'],$r['nombre']);?><strong><?=e($r['nombre'])?></strong></div></td><td><?=e($r['identificacion'])?></td><td><?php contact_render($r['telefono'],$r['email']);?></td><td><?=$r['activo']?'Activo':'Inactivo'?></td><td><?php if($manage):?><button type="button" class="btn outline" data-mgmt-open="owner-<?=$r['id']?>">Editar</button><?php endif;?></td></tr><?php endforeach;?><?php if(!$owners):?><tr><td colspan="5">Sin propietarios registrados.</td></tr><?php endif;?></tbody></table></div></section>
<?php if($manage):foreach(array_merge([['id'=>0,'activo'=>1]],$owners) as $r):?><dialog class="mgmt" id="owner-<?=$r['id']?>"><h2><?=$r['id']?'Editar propietario':'Nuevo propietario'?></h2><form method="post" enctype="multipart/form-data" class="form-grid"><?php management_csrf();?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=$r['id']?>"><?php photo_fields($pdo,'propietarios',(int)$r['id'],(string)($r['nombre']??''));foreach(['nombre'=>'Nombre / razón social','identificacion'=>'NIF / identificación','direccion'=>'Dirección','email'=>'Correo','telefono'=>'Teléfono','iban'=>'IBAN (opcional)'] as $k=>$label):?><div><label><?=e($label)?></label><input name="<?=$k?>" type="<?=$k==='telefono'?'tel':($k==='email'?'email':'text')?>" value="<?=e($k==='telefono'?contact_phone_display($r[$k]??''):($r[$k]??''))?>" <?=$k==='telefono'?'autocomplete="tel" maxlength="40" placeholder="600 123 456"':''?> <?=$k==='nombre'?'required':''?>></div><?php endforeach;?><div class="full"><label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="activo" <?=$r['activo']?'checked':''?>><span>Activo</span></label></div><div class="full actions"><button class="btn primary">Guardar</button><button type="button" class="btn outline" data-mgmt-close>Cancelar</button></div></form></dialog><?php endforeach;endif;?>
<?php else:foreach(['ubicaciones'=>$locations,'contratos'=>$contracts] as $kind=>$rows):if($kind!==$tab)continue;?><section class="panel"><h2><?=$kind==='ubicaciones'?'Propietario actual de cada ubicación':'Arrendador de cada contrato'?></h2><p class="muted">Las asignaciones de contrato son independientes de las de ubicación. No se asigna retroactivamente ningún propietario.</p><div class="table-wrap"><table><thead><tr><th><?=$kind==='ubicaciones'?'Ubicación':'Contrato'?></th><th>Propietario</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=e($r['nombre']??('#'.$r['id'].' · '.$r['inquilino'].' / '.$r['ubicacion'].' / '.$r['unidad']))?></td><td><?php if($manage):?><form method="post" class="actions"><?php management_csrf();?><input type="hidden" name="action" value="assign"><input type="hidden" name="kind" value="<?=$kind?>"><input type="hidden" name="target" value="<?=$r['id']?>"><select name="propietario_id"><option value="0">Sin asignar</option><?php foreach($owners as $o):if(!$o['activo']&&(int)$o['id']!==(int)$r['propietario_id'])continue;?><option value="<?=$o['id']?>" <?=(int)$o['id']===(int)$r['propietario_id']?'selected':''?>><?=e($o['nombre'])?></option><?php endforeach;?></select><button class="btn outline">Guardar</button></form><?php else:?><?=e(array_column($owners,'nombre','id')[$r['propietario_id']]??'Sin asignar')?><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section><?php endforeach;endif;management_end();?>
