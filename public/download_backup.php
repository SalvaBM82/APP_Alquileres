<?php
require __DIR__.'/../app/bootstrap.php';require_admin();require_once __DIR__.'/../app/backup_service.php';
$name=$_GET['name']??'';if(!is_string($name)||!backup_local_name($name)){http_response_code(400);exit('Nombre no válido');}
try{
    backup_lock(function()use($name){
        $path=backup_existing($name);
        header('Content-Type: application/sql');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="'.$name.'"');
        header('Content-Length: '.filesize($path));readfile($path);
    });
}catch(Throwable $e){if(!headers_sent()){http_response_code(409);exit('Copia no disponible. Comprueba el listado y vuelve a intentarlo.');}}
exit;
