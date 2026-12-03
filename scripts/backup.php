<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/../app/backup_service.php';
try{
    $cfg=require __DIR__.'/../config/config.php';date_default_timezone_set($cfg['timezone']??'Europe/Madrid');
    $result=backup_lock(function()use($cfg){
        $settings=backup_settings();$hours=(int)$settings['hours'];
        backup_write_json('.cloud-heartbeat.json',['at'=>time()]);
        if(!in_array($hours,[4,8,12,24,168],true))return 'Automatización desactivada.';
        $last=(int)(backup_state()['last_success']??0);
        if($last&&time()-$last<$hours*3600)return 'Todavía no corresponde generar una copia.';
        try{
            $pdo=new PDO("mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4",$cfg['db_user'],$cfg['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        }catch(Throwable $e){backup_event('ERROR','La tarea programada no pudo conectar con la base de datos.',['last_backup_status'=>'ERROR']);throw $e;}
        return backup_job($pdo,true);
    });
    echo $result.PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"No se pudo completar la copia programada. Consulta el centro de copias.\n");exit(1);}
