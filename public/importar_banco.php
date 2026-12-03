<?php
require __DIR__.'/../app/bootstrap.php';require_login();require_once __DIR__.'/../app/management.php';
$manage=management_can_edit();$ready=management_ready($pdo)&&(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='importaciones_bancarias'")->fetchColumn()===1;
$error='';$preview=$_SESSION['bank_preview']??[];if(!is_array($preview)||($preview['expires']??0)<time()){$preview=[];unset($_SESSION['bank_preview']);}
if($ready&&$_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();try{
  if(!$manage)throw new RuntimeException('Sin permiso.');
  $action=$_POST['action']??'';
  if($action==='preview'){
   $f=$_FILES['csv']??[];if(($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||$f['size']>1024*1024)throw new RuntimeException('Selecciona un CSV de hasta 1 MB.');
   $fp=fopen($f['tmp_name'],'rb');if(!$fp)throw new RuntimeException('No se pudo abrir el CSV.');$rows=[];
   try{
    $line=fgetcsv($fp,0,';','"','');if(!$line)throw new RuntimeException('CSV vacío.');
    $line=array_map(fn($v)=>strtolower(trim((string)$v)),$line);$line[0]=preg_replace('/^\xEF\xBB\xBF/','',$line[0]);
    if($line!==['fecha','importe','concepto','referencia'])throw new RuntimeException('Usa el encabezado exacto: fecha;importe;concepto;referencia (UTF-8).');
    $num=1;
    while(($line=fgetcsv($fp,0,';','"',''))!==false){$num++;if($line===[null])continue;if($num>201||count($line)!==4)throw new RuntimeException('Máximo 200 filas, con cuatro columnas.');
     [$date,$amount,$concept,$ref]=$line;
     if(!preg_match('//u',implode('',$line)))throw new RuntimeException('El CSV debe estar codificado en UTF-8.');
     $date=contracts_date(trim($date),true);if($date>date('Y-m-d'))throw new RuntimeException('Fecha futura en fila '.$num);
     $amount=trim($amount);if(str_starts_with($amount,'-'))continue; // solo entradas, no convertir débitos en cobros
     $cents=economy_cents($amount);if(!$cents)continue;
     $concept=management_text($concept,255,'concepto',true);$ref=management_text($ref,190,'referencia');
     $key=hash('sha256',json_encode([$date,$cents,$concept,$ref],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
     if(isset($rows[$key]))throw new RuntimeException('Hay filas idénticas. Usa referencias distintas para operaciones realmente diferentes.');
     $rows[$key]=['date'=>$date,'amount'=>$cents,'concept'=>$concept,'ref'=>$ref];
    }
   }finally{fclose($fp);}
   if(!$rows)throw new RuntimeException('No hay ingresos positivos para revisar.');
   $preview=['expires'=>time()+1800,'token'=>bin2hex(random_bytes(16)),'rows'=>$rows];$_SESSION['bank_preview']=$preview;
  }elseif($action==='discard'){unset($_SESSION['bank_preview']);management_redirect('importar_banco.php','Vista previa descartada.');}
  elseif($action==='import'){
   if(!$preview||!is_string($_POST['token']??null)||!hash_equals($preview['token'],$_POST['token']))throw new RuntimeException('Vista previa caducada. Vuelve a cargar el archivo.');
   $selected=$_POST['tenant']??[];if(!is_array($selected))throw new RuntimeException('Selección no válida.');
   $pdo->beginTransaction();$count=0;$seen=0;
   // Bloqueo de cada inquilino en orden estable. Todo el lote se confirma o se revierte.
   $ids=array_values(array_unique(array_filter(array_map('intval',$selected))));sort($ids,SORT_NUMERIC);foreach($ids as $tid)economy_lock_tenant($pdo,$tid);
   foreach($preview['rows'] as $key=>$r){
    $tid=(int)($selected[$key]??0);if(!$tid)continue;
    $q=$pdo->prepare('SELECT ingreso_id FROM importaciones_bancarias WHERE huella=? FOR UPDATE');$q->execute([$key]);if($q->fetchColumn()){$seen++;continue;}
    $q=$pdo->prepare("SELECT id FROM ingresos WHERE inquilino_id=? AND fecha=? AND importe=? AND origen='NORMAL' LIMIT 1 FOR UPDATE");$q->execute([$tid,$r['date'],economy_decimal($r['amount'])]);
    if($q->fetchColumn()&&($_POST['aceptar_duplicado'][$key]??'')!=='1')throw new RuntimeException('Posible cobro ya registrado: '.$r['date'].' · '.economy_euro($r['amount']).'. Omite esa fila o confirma que es una operación distinta.');
    $pdo->prepare("INSERT INTO ingresos(fecha,importe,concepto,inquilino_id,metodo,origen) VALUES(?,?,?,?,'Transferencia','NORMAL')")->execute([$r['date'],economy_decimal($r['amount']),$r['concept'],$tid]);$income=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO importaciones_bancarias(huella,ingreso_id,referencia,usuario_id) VALUES(?,?,?,?)')->execute([$key,$income,$r['ref']?:null,management_actor()]);management_audit($pdo,'importaciones_bancarias',$income,'importar',null,['fecha'=>$r['date'],'importe'=>economy_decimal($r['amount']),'inquilino_id'=>$tid,'referencia'=>$r['ref']]);$count++;
   }
   if(!$count&&!$seen)throw new RuntimeException('Selecciona al menos un inquilino.');
   $pdo->commit();unset($_SESSION['bank_preview']);management_redirect('importar_banco.php',$count.' ingresos importados, '.$seen.' ya existentes omitidos. Los cobros permanecen sin aplicar.');
  }else throw new RuntimeException('Acción no válida.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof PDOException?'No se pudo completar la importación. No se guardaron cambios.':$e->getMessage();}
}
management_head('Importar extracto bancario','importar_banco','Revisa un CSV y asigna cada entrada al inquilino correcto.');management_message($error);if(!$ready){management_migration_notice();management_end();exit;}
$tenants=$pdo->query('SELECT id,nombre FROM inquilinos ORDER BY nombre')->fetchAll();
?>
<section class="panel"><h2>Importación de transferencias</h2><p>Formato CSV UTF-8 separado por punto y coma. Fecha AAAA-MM-DD; importe positivo sin separadores de miles; concepto y referencia. Los débitos se omiten. No se conecta a tu banco ni se concilia automáticamente.</p><pre>fecha;importe;concepto;referencia
2026-12-03;450,00;Alquiler diciembre;REF123</pre><?php if($manage):?><form method="post" enctype="multipart/form-data" class="actions"><?php management_csrf();?><input type="hidden" name="action" value="preview"><input type="file" name="csv" accept=".csv,text/csv" required><button class="btn primary">Revisar archivo</button></form><?php endif;?></section>
<?php if($manage&&$preview):?><section class="panel"><h2>Vista previa</h2><p class="muted">Selecciona el inquilino de cada transferencia. Sin seleccionar = omitir. Si hay una coincidencia por fecha e importe con un cobro existente, confirma solo si son operaciones diferentes. Las referencias importadas se protegen frente a repetir exactamente la misma fila.</p><form method="post"><?php management_csrf();?><input type="hidden" name="token" value="<?=e($preview['token'])?>"><div class="table-wrap"><table><thead><tr><th>Fecha</th><th>Concepto / referencia</th><th>Importe</th><th>Inquilino</th><th>Posible duplicado</th></tr></thead><tbody><?php foreach($preview['rows'] as $key=>$r):$q=$pdo->prepare('SELECT ingreso_id FROM importaciones_bancarias WHERE huella=?');$q->execute([$key]);$existing=$q->fetchColumn();?><tr><td><?=e($r['date'])?></td><td><?=e($r['concept'])?><br><small><?=e($r['ref'])?></small></td><td><?=economy_euro($r['amount'])?></td><td><?php if($existing):?>Ya importado #<?=$existing?><?php else:?><select name="tenant[<?=e($key)?>]"><option value="0">Omitir</option><?php foreach($tenants as $t):?><option value="<?=$t['id']?>" <?=(int)($_POST['tenant'][$key]??0)===(int)$t['id']?'selected':''?>><?=e($t['nombre'])?></option><?php endforeach;?></select><?php endif;?></td><td><?php if(!$existing):?><label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="aceptar_duplicado[<?=e($key)?>]" value="1"><span>Es otro cobro distinto, si coincide</span></label><?php endif;?></td></tr><?php endforeach;?></tbody></table></div><div class="actions"><button class="btn primary" name="action" value="import">Confirmar importación</button><button class="btn outline" name="action" value="discard">Descartar</button></div></form></section><?php endif;?>
<p><a class="btn outline" href="cobros.php">Ir a Control de cobros</a></p><?php management_end();?>
