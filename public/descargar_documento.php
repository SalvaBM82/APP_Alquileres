<?php
require __DIR__.'/../app/bootstrap.php';require_login();require_once __DIR__.'/../app/management.php';
if(!management_ready($pdo)){http_response_code(404);exit;}
$q=$pdo->prepare('SELECT nombre_archivo,mime,bytes,sha256,contenido FROM documentos WHERE id=?');$q->execute([(int)($_GET['id']??0)]);$r=$q->fetch();
if(!$r){http_response_code(404);exit('Documento no encontrado.');}
$data=$r['contenido'];if(is_resource($data))$data=stream_get_contents($data);
if(!is_string($data)||strlen($data)!==(int)$r['bytes']||!hash_equals($r['sha256'],hash('sha256',$data))){http_response_code(500);exit('El documento no supera la verificación de integridad.');}
$ext=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$r['mime']]??null;if(!$ext){http_response_code(415);exit;}
header('Content-Type: application/octet-stream');header('X-Content-Type-Options: nosniff');header('Cache-Control: no-store, private');header('Content-Disposition: attachment; filename="documento_'.(int)$_GET['id'].'.'.$ext.'"; filename*=UTF-8\'\''.rawurlencode(pathinfo($r['nombre_archivo'],PATHINFO_FILENAME).'.'.$ext));header('Content-Length: '.strlen($data));echo $data;exit;
