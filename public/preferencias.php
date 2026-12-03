<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../app/preferences.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function preferences_response(int $status,array $body): void {
    http_response_code($status);echo json_encode($body,JSON_UNESCAPED_UNICODE);exit;
}
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');preferences_response(405,['ok'=>false]);}
if(!current_user())preferences_response(401,['ok'=>false]);
require_authenticated();
verify_csrf();
$theme=$_POST['tema']??null;
if(!preferences_theme_valid($theme))preferences_response(422,['ok'=>false,'message'=>'Apariencia no válida.']);
try{
    if(!preferences_ready($pdo))preferences_response(503,['ok'=>false,'message'=>'Falta instalar la migración de preferencias.']);
    $id=(int)current_user()['id'];
    preferences_save_theme($pdo,$id,$theme);
    preferences_response(200,['ok'=>true,'theme'=>$theme]);
}catch(Throwable $e){preferences_response(500,['ok'=>false,'message'=>'No se pudo guardar la apariencia.']);}
