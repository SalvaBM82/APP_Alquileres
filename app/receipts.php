<?php
declare(strict_types=1);
require_once __DIR__.'/management.php';
/** Justificante de un movimiento existente; no crea ni modifica movimientos. */
function receipt_source(PDO $pdo,string $type,int $id,int $contract,int $owner): array {
 if($id<1||$owner<1)throw new RuntimeException('Selecciona el movimiento y el arrendador.');
 $table=['INGRESO'=>'ingresos','FIANZA'=>'fianzas','DEVOLUCION'=>'fianzas_devoluciones'][$type]??null;
 if(!$table)throw new RuntimeException('Tipo de recibo no válido.');
 $r=management_row($pdo,$table,$id,true);
 if($type==='INGRESO'&&$r['origen']!=='NORMAL')throw new RuntimeException('Solo se emiten recibos de ingresos ordinarios.');
 $f=$type==='DEVOLUCION'?management_row($pdo,'fianzas',(int)$r['fianza_id'],true):($type==='FIANZA'?$r:null);
 if($type==='DEVOLUCION'){$q=$pdo->prepare('SELECT 1 FROM fianzas_devoluciones_anuladas WHERE devolucion_id=?');$q->execute([$id]);if($q->fetchColumn())throw new RuntimeException('La devolución está anulada.');}
 $tid=(int)($f['inquilino_id']??$r['inquilino_id']);$tenant=management_row($pdo,'inquilinos',$tid);
 $issuer=management_row($pdo,'propietarios',$owner);if(!$issuer['nombre'])throw new RuntimeException('Arrendador no válido.');
 $amount=economy_cents($r['importe']??$r['pagada']);$lines=[];$property='Sin inmueble confirmado';
 $linked=$f&&contract_economy_ready($pdo)?contract_movement_id($pdo,'fianzas',(int)$f['id']):0;
 if($f&&$contract!==$linked)throw new RuntimeException('Vincula la fianza a su contrato antes de emitir el justificante.');
 if($contract){
   $c=management_row($pdo,'contratos',$contract,true);if((int)$c['inquilino_id']!==$tid)throw new RuntimeException('El contrato no pertenece al inquilino.');
   $q=$pdo->prepare('SELECT propietario_id FROM propietarios_contratos WHERE contrato_id=?');$q->execute([$contract]);if((int)$q->fetchColumn()!==$owner)throw new RuntimeException('Asigna primero el arrendador del contrato en Propietarios.');
   $u=management_row($pdo,'unidades',(int)$c['unidad_id']);$l=management_row($pdo,'ubicaciones',(int)$u['ubicacion_id']);$property=$l['nombre'].' / '.$u['nombre'];
 }else{
   if(contracts_ready($pdo)){$q=$pdo->prepare('SELECT COUNT(*) FROM contratos WHERE inquilino_id=?');$q->execute([$tid]);if((int)$q->fetchColumn())throw new RuntimeException('Este inquilino tiene contratos. Selecciona el contrato correcto.');}
   if($tenant['unidad_id']){$u=management_row($pdo,'unidades',(int)$tenant['unidad_id']);$l=management_row($pdo,'ubicaciones',(int)$u['ubicacion_id']);$property=$l['nombre'].' / '.$u['nombre'].' (ficha histórica)';}
 }
 if($type==='INGRESO'&&economy_ready($pdo)){
   $join=contract_economy_ready($pdo)?' LEFT JOIN contrato_cargos cc ON cc.cargo_id=c.id':'';
   $expr=contract_economy_ready($pdo)?'COALESCE(cc.contrato_id,0)':'0';
   $q=$pdo->prepare('SELECT a.importe,c.concepto,COALESCE(NULLIF(c.mes,\'\'),DATE_FORMAT(c.fecha,\'%Y-%m\')) periodo,'.$expr.' contrato FROM ingresos_aplicaciones a JOIN cargos c ON c.id=a.cargo_id'.$join.' WHERE a.ingreso_id=? ORDER BY periodo,c.id');$q->execute([$id]);
   $sum=0;$all=0;
   foreach($q->fetchAll() as $a){$v=economy_cents($a['importe']);$all+=$v;if((int)$a['contrato']===$contract){$sum+=$v;$lines[]=$a['periodo'].' · '.$a['concepto'].' · '.economy_euro($v);}}
   if($contract){if($sum<=0)throw new RuntimeException('No hay importe aplicado a ese contrato. Concilia el cobro antes de emitir su recibo.');$amount=$sum;}
   elseif($all!==$sum)throw new RuntimeException('El ingreso contiene aplicaciones a contratos. Emite los recibos por contrato.');
   if(!$contract&&$amount>$sum)$lines[]='Importe no aplicado a cargos: '.economy_euro($amount-$sum);
 }elseif($type==='INGRESO'&&$contract)throw new RuntimeException('Instala la conciliación antes de emitir por contrato.');
 if($amount<=0)throw new RuntimeException('El movimiento no tiene un importe positivo.');
 if($r['fecha']>date('Y-m-d'))throw new RuntimeException('No se puede emitir un justificante de un movimiento futuro.');
 return ['tipo'=>$type,'movimiento'=>$id,'contrato'=>$contract,'fecha'=>$r['fecha'],'importe'=>$amount,'metodo'=>$r['metodo']??'No registrado','concepto'=>$r['concepto']??($type==='FIANZA'?'Fianza recibida':'Devolución efectiva de fianza'),'inquilino'=>$tenant['nombre'],'dni'=>$tenant['dni_nie']??'','arrendador'=>$issuer['nombre'],'nif'=>$issuer['identificacion']??'','direccion'=>$issuer['direccion']??'','inmueble'=>$property,'detalle'=>$lines];
}
function receipt_issue(PDO $pdo,string $type,int $id,int $contract,int $owner): int {
 $data=receipt_source($pdo,$type,$id,$contract,$owner);
 $q=$pdo->prepare('SELECT id FROM recibos WHERE tipo=? AND movimiento_id=? AND anulado=0 AND (contrato_id=? OR contrato_id=0 OR ?=0) FOR UPDATE');$q->execute([$type,$id,$contract,$contract]);
 if($q->fetchColumn())throw new RuntimeException('Ya existe un recibo activo para ese movimiento o contrato. Descárgalo desde el listado.');
 $pdo->prepare('INSERT INTO recibos(tipo,movimiento_id,contrato_id,propietario_id,datos,usuario_id) VALUES(?,?,?,?,?,?)')->execute([$type,$id,$contract,$owner,json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),management_actor()]);
 $rid=(int)$pdo->lastInsertId();management_audit($pdo,'recibos',$rid,'emitir',null,$data);return $rid;
}
function receipt_pdf_text(string $s): string {
 $s=str_replace(["\r","\n","\t"],' ',$s);
 $encoded=function_exists('iconv')?iconv('UTF-8','Windows-1252//TRANSLIT',$s):false;
 if($encoded===false)throw new RuntimeException('El servidor necesita iconv para generar PDF.');
 return str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$encoded);
}
function receipt_pdf(array $r): string {
 $d=json_decode($r['datos'],true,512,JSON_THROW_ON_ERROR);
 $title=['INGRESO'=>'RECIBO DE COBRO','FIANZA'=>'JUSTIFICANTE DE FIANZA','DEVOLUCION'=>'JUSTIFICANTE DE DEVOLUCION'][$r['tipo']];
 $lines=[['APP ALQUILERES',10],[$title,21],['Nº '.str_pad((string)$r['id'],6,'0',STR_PAD_LEFT).'  |  Emitido: '.$r['creado_en'],11]];
 if($r['anulado'])$lines[]=['ANULADO: '.$r['motivo_anulacion'],14];
 $lines=array_merge($lines,[[' ',10],['ARRENDADOR',10],[$d['arrendador'].' · '.$d['nif'],12],[$d['direccion'],10],[' ',10],['INQUILINO',10],[$d['inquilino'].' · '.$d['dni'],12],['Inmueble: '.$d['inmueble'],11],['Contrato: '.($d['contrato']?'#'.$d['contrato']:'Sin contrato registrado'),10],['Fecha del movimiento: '.$d['fecha'].' · '.$d['metodo'],11],['Concepto: '.$d['concepto'],11],[' ',10],['IMPORTE: '.economy_euro((int)$d['importe']),20],['Detalle de aplicaciones (si existen):',10]]);
 foreach($d['detalle'] as $line)$lines[]=[$line,10];
 $lines[]=[' ',10];$lines[]=['Justificante de un movimiento registrado, no factura fiscal ni comprobante bancario.',9];
 $wrapped=[];foreach($lines as [$line,$size]){foreach(explode("\n",wordwrap($line,$size>14?48:85,"\n",false)) as $part)$wrapped[]=[$part,$size];}
 $pages=array_chunk($wrapped,36);$objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];$refs=[];
 foreach($pages as $i=>$page){$pn=4+$i*2;$cn=$pn+1;$refs[]="$pn 0 R";$y=785;$stream="0.15 0.25 0.40 rg\n";
  foreach($page as [$line,$size]){$stream.="BT /F1 $size Tf 1 0 0 1 45 $y Tm (".receipt_pdf_text($line).") Tj ET\n";$y-=max(18,$size+7);}
  $objects[$pn]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents $cn 0 R >>";$objects[$cn]="<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream";
 }
 $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$refs).'] /Count '.count($pages).' >>';ksort($objects);
 $pdf="%PDF-1.4\n";$offsets=[];foreach($objects as $n=>$obj){$offsets[$n]=strlen($pdf);$pdf.="$n 0 obj\n$obj\nendobj\n";}
 $start=strlen($pdf);$n=count($objects)+1;$pdf.="xref\n0 $n\n0000000000 65535 f \n";for($i=1;$i<$n;$i++)$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);return $pdf."trailer\n<< /Size $n /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
}
