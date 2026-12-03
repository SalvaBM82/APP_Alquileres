<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/../app/backup_service.php';
try{
    $cfg=require __DIR__.'/../config/config.php';date_default_timezone_set($cfg['timezone']??'Europe/Madrid');
    $pdo=new PDO("mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4",$cfg['db_user'],$cfg['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $result=backup_lock(fn()=>backup_job($pdo,true));echo $result.PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"No se pudo completar la copia programada. Consulta el centro de copias.\n");exit(1);}
