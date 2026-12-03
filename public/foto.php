<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../app/photos.php';
// No redirigir una petición de imagen al formulario de acceso.
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
if($_SERVER['REQUEST_METHOD']!=='GET'||!current_user()){http_response_code(404);exit;}
require_authenticated();
$kind=$_GET['tipo']??'';$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!is_string($kind)||!in_array($kind,['inquilinos','propietarios','usuarios'],true)||!$id){http_response_code(404);exit;}
$user=current_user();
if($kind==='usuarios'&&(int)$user['id']!==$id&&$user['rol']!=='ADMIN'){http_response_code(404);exit;}
if(!photo_ready($pdo,$kind)){http_response_code(404);exit;}
$table=photo_table($kind);$q=$pdo->prepare("SELECT imagen FROM $table WHERE persona_id=?");$q->execute([$id]);$data=$q->fetchColumn();
if(!is_string($data)||$data===''){http_response_code(404);exit;}
header('Content-Type: image/jpeg');
header('Content-Length: '.strlen($data));
echo $data;
