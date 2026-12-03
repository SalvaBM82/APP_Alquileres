<?php
require __DIR__.'/../app/bootstrap.php';require_login();require_once __DIR__.'/../app/management.php';
$ready=management_ready($pdo);$manage=management_can_edit();$error='';
$fields=['inquilino_id'=>'inquilinos','contrato_id'=>'contratos','unidad_id'=>'unidades','incidencia_id'=>'incidencias'];$filters=[];foreach($fields as $k=>$table)$filters[$k]=max(0,(int)($_GET[$k]??0));
$base='documentos.php?'.http_build_query($filters);
$categories=['CONTRATO'=>'Contrato','JUSTIFICANTE'=>'Justificante','INVENTARIO'=>'Inventario','FOTO'=>'Fotografía','FACTURA'=>'Factura','OTRO'=>'Otro'];
if($ready&&$_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();try{
  if(!$manage)throw new RuntimeException('Sin permiso.');
  $pdo->beginTransaction();$action=$_POST['action']??'';
  if($action==='upload'){
   $ids=[];foreach($fields as $k=>$table){$v=max(0,(int)($_POST[$k]??0));$ids[$k]=$v?:null;}
   if($ids['incidencia_id']){
    $r=management_row($pdo,'incidencias',$ids['incidencia_id'],true);
    if(($ids['unidad_id']&&$ids['unidad_id']!==(int)$r['unidad_id'])||($ids['contrato_id']&&$ids['contrato_id']!==(int)$r['contrato_id']))throw new RuntimeException('La incidencia no coincide con el contrato o unidad.');
    $ids['unidad_id']=(int)$r['unidad_id'];$ids['contrato_id']=$r['contrato_id']?(int)$r['contrato_id']:null;
   }
   if($ids['contrato_id']){
    $r=management_row($pdo,'contratos',$ids['contrato_id'],true);
    if(($ids['inquilino_id']&&$ids['inquilino_id']!==(int)$r['inquilino_id'])||($ids['unidad_id']&&$ids['unidad_id']!==(int)$r['unidad_id']))throw new RuntimeException('El contrato no coincide con el inquilino o unidad.');
    $ids['inquilino_id']=(int)$r['inquilino_id'];$ids['unidad_id']=(int)$r['unidad_id'];
   }
   if(!$ids['contrato_id']&&$ids['inquilino_id']&&$ids['unidad_id'])throw new RuntimeException('Para vincular simultáneamente inquilino y unidad, selecciona su contrato.');
   if(!array_filter($ids))throw new RuntimeException('Selecciona al menos un registro relacionado.');
   foreach($fields as $k=>$table)if($ids[$k])management_row($pdo,$table,$ids[$k]);
   $f=$_FILES['archivo']??[];if(($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']))throw new RuntimeException('Selecciona un archivo. Revisa los límites PHP de subida.');
   $size=filesize($f['tmp_name']);if(!$size||$size>5*1024*1024)throw new RuntimeException('Máximo 5 MB por documento.');
   $packet=(int)$pdo->query('SELECT @@max_allowed_packet')->fetchColumn();if($size*2+65536>$packet)throw new RuntimeException('El servidor de base de datos necesita aumentar max_allowed_packet.');
   $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$extensions=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
   if(!isset($extensions[$mime]))throw new RuntimeException('Solo se admiten PDF, JPG, PNG y WebP.');
   $title=management_text($_POST['titulo']??'',160,'título',true);$category=$_POST['categoria']??'';if(!isset($categories[$category]))throw new RuntimeException('Categoría no válida.');
   $filename=management_text(basename(str_replace('\\','/',$f['name'])),255,'nombre de archivo',true);
   $data=file_get_contents($f['tmp_name']);if($data===false||strlen($data)!==$size)throw new RuntimeException('Archivo incompleto.');
   $hash=hash('sha256',$data);$q=$pdo->prepare('INSERT INTO documentos(inquilino_id,contrato_id,unidad_id,incidencia_id,titulo,categoria,nombre_archivo,mime,bytes,sha256,contenido,usuario_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
   $values=array_merge(array_values($ids),[$title,$category,$filename,$mime,$size,$hash,$data,management_actor()]);
   foreach($values as $i=>$v)$q->bindValue($i+1,$v,$i===10?PDO::PARAM_LOB:($v===null?PDO::PARAM_NULL:(is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR)));
   $q->execute();$id=(int)$pdo->lastInsertId();management_audit($pdo,'documentos',$id,'subir',null,array_merge($ids,['titulo'=>$title,'sha256'=>$hash,'bytes'=>$size]));
  }elseif(in_array($action,['archive','recover'],true)){
   $id=(int)($_POST['id']??0);$q=$pdo->prepare('SELECT id,archivado FROM documentos WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();if(!$old)throw new RuntimeException('Documento no encontrado.');
   $archived=$action==='archive'?1:0;$pdo->prepare('UPDATE documentos SET archivado=? WHERE id=?')->execute([$archived,$id]);management_audit($pdo,'documentos',$id,$action,$old,['archivado'=>$archived]);
  }else throw new RuntimeException('Acción no válida.');
  $pdo->commit();management_redirect($base,'Documento actualizado.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof PDOException?'No se pudo guardar el documento.':$e->getMessage();}
}
management_head('Documentos','documentos','Contratos, justificantes, inventarios y fotografías privadas.');management_message($error);
if(!$ready){management_migration_notice();management_end();exit;}
$showArchived=isset($_GET['archivados']);$where=['d.archivado=?'];$args=[$showArchived?1:0];foreach($filters as $k=>$v)if($v){$where[]='d.'.$k.'=?';$args[]=$v;}
$q=$pdo->prepare('SELECT d.id,d.titulo,d.categoria,d.nombre_archivo,d.bytes,d.creado_en,d.archivado,d.contrato_id,t.nombre inquilino,u.nombre unidad,l.nombre ubicacion,i.titulo incidencia FROM documentos d LEFT JOIN inquilinos t ON t.id=d.inquilino_id LEFT JOIN unidades u ON u.id=d.unidad_id LEFT JOIN ubicaciones l ON l.id=u.ubicacion_id LEFT JOIN incidencias i ON i.id=d.incidencia_id WHERE '.implode(' AND ',$where).' ORDER BY d.id DESC');$q->execute($args);$rows=$q->fetchAll();
$options=['inquilino_id'=>$pdo->query('SELECT id,nombre label FROM inquilinos ORDER BY nombre')->fetchAll(),'contrato_id'=>$pdo->query("SELECT c.id,CONCAT('#',c.id,' · ',t.nombre,' / ',u.nombre) label FROM contratos c JOIN inquilinos t ON t.id=c.inquilino_id JOIN unidades u ON u.id=c.unidad_id ORDER BY c.id DESC")->fetchAll(),'unidad_id'=>$pdo->query("SELECT u.id,CONCAT(l.nombre,' / ',u.nombre) label FROM unidades u JOIN ubicaciones l ON l.id=u.ubicacion_id ORDER BY l.nombre,u.nombre")->fetchAll(),'incidencia_id'=>$pdo->query('SELECT id,titulo label FROM incidencias ORDER BY id DESC')->fetchAll()];
?>
<section class="panel"><div class="page-head"><div class="actions"><a class="btn outline" href="documentos.php">Todos</a><a class="btn outline" href="<?=e($base.($showArchived?'':'&archivados=1'))?>"><?=$showArchived?'Ver activos':'Ver archivados'?></a></div><?php if($manage):?><button class="btn primary" type="button" data-mgmt-open="doc-upload">+ Añadir documento</button><?php endif;?></div>
<form method="get" class="form-grid"><?php foreach($options as $k=>$list):?><div><label><?=e(str_replace('_id','',$k))?></label><select name="<?=$k?>"><option value="0">Todos</option><?php foreach($list as $o):?><option value="<?=$o['id']?>" <?=$filters[$k]===(int)$o['id']?'selected':''?>><?=e($o['label'])?></option><?php endforeach;?></select></div><?php endforeach;?><div class="full"><button class="btn outline">Filtrar</button></div></form>
<div class="table-wrap"><table><thead><tr><th>Documento</th><th>Relacionado con</th><th>Fecha</th><th>Tamaño</th><th>Acciones</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><strong><?=e($r['titulo'])?></strong><br><small><?=e($categories[$r['categoria']].' · '.$r['nombre_archivo'])?></small></td><td><?=e(implode(' · ',array_filter([$r['inquilino'],$r['ubicacion'],$r['unidad'],$r['contrato_id']?'Contrato #'.$r['contrato_id']:'',$r['incidencia']])))?></td><td><?=e($r['creado_en'])?></td><td><?=number_format($r['bytes']/1024,1,',','.')?> KB</td><td><a class="btn outline" href="descargar_documento.php?id=<?=$r['id']?>">Descargar</a><?php if($manage):?><form method="post" class="actions"><?php management_csrf();?><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn outline" name="action" value="<?=$r['archivado']?'recover':'archive'?>"><?=$r['archivado']?'Recuperar':'Archivar'?></button></form><?php endif;?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="5">No hay documentos para estos filtros.</td></tr><?php endif;?></tbody></table></div></section>
<?php if($manage):?><dialog class="mgmt" id="doc-upload"><h2>Añadir documento</h2><form method="post" enctype="multipart/form-data" class="form-grid"><?php management_csrf();?><input type="hidden" name="action" value="upload"><div><label>Título</label><input name="titulo" maxlength="160" required></div><div><label>Categoría</label><select name="categoria"><?php foreach($categories as $k=>$v):?><option value="<?=$k?>"><?=e($v)?></option><?php endforeach;?></select></div><?php foreach($options as $k=>$list):?><div><label><?=e(str_replace('_id','',$k))?></label><select name="<?=$k?>"><option value="0">Sin asignar</option><?php foreach($list as $o):?><option value="<?=$o['id']?>" <?=$filters[$k]===(int)$o['id']?'selected':''?>><?=e($o['label'])?></option><?php endforeach;?></select></div><?php endforeach;?><div class="full"><label>Archivo (PDF, JPG, PNG, WebP · 5 MB)</label><input type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png,.webp" required></div><div class="full actions"><button class="btn primary">Guardar documento</button><button class="btn outline" type="button" data-mgmt-close>Cancelar</button></div></form></dialog><?php endif;management_end();?>
