<?php
declare(strict_types=1);

/** Configuración de infraestructura: solo archivo local administrado por el servidor, nunca POST. */
function backup_runtime_config(): array {
    static $cfg=null;
    if($cfg===null){
        $file=__DIR__.'/../config/backup-runtime.local.php';
        $cfg=is_file($file)?require $file:[];
        if(!is_array($cfg))throw new RuntimeException('Configuración de infraestructura de copias no válida.');
        $env=getenv('APP_BACKUP_DIR');if($env!==false&&$env!=='')$cfg['directory']=$env;
    }
    return $cfg;
}
function backup_require_private_path(string $path): void {
    $norm=static function(string $p): string {
        $p=rtrim(str_replace('\\','/',$p),'/');
        return PHP_OS_FAMILY==='Windows'?strtolower($p):$p;
    };
    $roots=[realpath(__DIR__.'/..')];
    if(!empty($_SERVER['DOCUMENT_ROOT']))$roots[]=realpath($_SERVER['DOCUMENT_ROOT']);
    // CLI no tiene DocumentRoot; el administrador debe indicar todos los document roots adicionales.
    foreach((backup_runtime_config()['web_roots']??[]) as $root)$roots[]=realpath($root);
    foreach($roots as $root){
        if($root===false||$root==='')continue;
        if(str_starts_with($norm($path).'/',$norm($root).'/'))throw new RuntimeException('El directorio privado debe estar fuera de las raíces web y del proyecto.');
    }
}
function backup_dir(): string {
    $cfg=backup_runtime_config();
    $custom=$cfg['directory']??'';
    $dir=$custom!==''?$custom:__DIR__.'/../backups';
    if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('No se pudo crear la carpeta de copias.');
    $real=realpath($dir);
    if($real===false||!is_dir($real))throw new RuntimeException('Directorio de copias no válido.');
    if($custom!=='')backup_require_private_path($real);
    return $real;
}
function backup_local_name(string $name): bool {
    return preg_match('/^(backup|uploaded)_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}(?:-\d{8,9})?\.sql$/D',$name)===1;
}
function backup_managed_name(string $name): bool {
    return preg_match('/^backup_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}-\d{8}\.sql$/D',$name)===1;
}
function backup_remote_name(string $name): bool {
    return preg_match('/^appalquileres_(?:backup|uploaded)_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}(?:-\d{8,9})?\.sql\.[a-f0-9]{64}\.gz$/D',$name)===1;
}
function backup_new_path(string $prefix='backup',bool $managed=false): string {
    if(!in_array($prefix,['backup','uploaded'],true))throw new LogicException('Prefijo no válido.');
    // 8 dígitos: programada y sujeta a retención. 9: manual, importada o previa a restaurar.
    do{$suffix=$managed&&$prefix==='backup'?sprintf('%08d',random_int(0,99999999)):sprintf('%09d',random_int(0,999999999));$path=backup_dir().'/'.$prefix.'_'.date('Y-m-d_H-i-s').'-'.$suffix.'.sql';}while(file_exists($path));
    return $path;
}
function backup_existing(string $name): string {
    $path=backup_dir().'/'.$name;
    if(!backup_local_name($name)||!is_file($path)||is_link($path))throw new RuntimeException('Copia local no válida.');
    return $path;
}
function backup_temp(): string {
    $dir=backup_dir();$p=tempnam($dir,'.tmp-');
    if($p===false)throw new RuntimeException('No se pudo crear el archivo temporal.');
    if(realpath(dirname($p))!==realpath($dir)){@unlink($p);throw new RuntimeException('La carpeta privada de copias no permite crear archivos temporales.');}
    @chmod($p,0600);return $p;
}
function backup_read_json(string $name,array $default=[]): array {
    $p=backup_dir().'/'.$name;if(!is_file($p))return $default;
    $raw=file_get_contents($p);if($raw===false)throw new RuntimeException('No se pudo leer la configuración de copias.');
    $v=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($v))throw new RuntimeException('Configuración de copias no válida.');
    return $v;
}
function backup_write_json(string $name,array $value): void {
    $tmp=backup_temp();
    try{
        $data=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
        if(file_put_contents($tmp,$data,LOCK_EX)!==strlen($data)||!rename($tmp,backup_dir().'/'.$name))throw new RuntimeException('No se pudo guardar la configuración de copias.');
    }finally{if(is_file($tmp))@unlink($tmp);}
}
function backup_lock(callable $fn) {
    $fp=fopen(backup_dir().'/.backup.lock','c');
    if(!$fp)throw new RuntimeException('No se pudo abrir el bloqueo de copias.');
    try{
        if(!flock($fp,LOCK_EX|LOCK_NB))throw new RuntimeException('Hay otra operación de copia en curso.');
        return $fn();
    }finally{flock($fp,LOCK_UN);fclose($fp);}
}
function backup_settings(): array {
    return array_replace(['enabled'=>false,'hours'=>0,'keep_local'=>7,'keep_remote'=>30,'prune'=>false],backup_read_json('.cloud-settings.json'));
}
function backup_state(): array {return backup_read_json('.cloud-state.json');}
function backup_event(string $status,string $message,array $extra=[]): void {
    $state=array_replace(backup_state(),['status'=>$status,'message'=>$message,'at'=>date(DATE_ATOM)],$extra);
    backup_write_json('.cloud-state.json',$state);
    $p=backup_dir().'/.cloud-history.log';
    if(is_file($p)&&filesize($p)>1024*1024){@unlink($p.'.old');@rename($p,$p.'.old');}
    file_put_contents($p,date(DATE_ATOM).' '.$status.' '.str_replace(["\r","\n"],' ',$message).PHP_EOL,FILE_APPEND|LOCK_EX);
}
function backup_run(array $cmd,?string $input=null,?string $output=null,?array $env=null): string {
    if(!function_exists('proc_open'))throw new RuntimeException('PHP necesita proc_open habilitado.');
    $out=$output??backup_temp();$err=backup_temp();
    try{
        $descriptors=[['file',$input??(PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null'),'r'],['file',$out,'w'],['file',$err,'w']];
        $proc=proc_open($cmd,$descriptors,$pipes,null,$env,['bypass_shell'=>true]);
        if(!is_resource($proc))throw new RuntimeException('No se pudo iniciar el proceso de copia.');
        $code=proc_close($proc);
        // No mostrar la salida de error externa: puede contener rutas, tokens o datos SQL.
        if($code!==0)throw new RuntimeException('El proceso de copia devolvió un error (código '.$code.'). Revisa la instalación y la conexión.');
        if($output!==null)return '';
        $s=file_get_contents($out);if($s===false)throw new RuntimeException('No se pudo leer la respuesta del proceso.');return $s;
    }finally{if($output===null)@unlink($out);@unlink($err);}
}
function backup_db_target(PDO $pdo): array {
    $r=$pdo->query('SELECT DATABASE() db,@@port port,VERSION() version')->fetch();
    if(!$r||!$r['db'])throw new RuntimeException('No se pudo identificar la base activa.');
    return $r;
}
function backup_find_binary(array $names): ?string {
    $dirs=explode(PATH_SEPARATOR,(string)getenv('PATH'));
    if(PHP_OS_FAMILY!=='Windows')$dirs=array_merge(['/usr/bin','/usr/local/bin','/bin'],$dirs);
    foreach($names as $name){
        foreach($dirs as $dir){
            if($dir===''||!preg_match('~^(?:/|[A-Za-z]:[\\\\/])~',$dir))continue;
            $candidate=rtrim($dir,'/\\').DIRECTORY_SEPARATOR.$name.(PHP_OS_FAMILY==='Windows'?'.exe':'');
            if(is_file($candidate)&&(PHP_OS_FAMILY==='Windows'||is_executable($candidate)))return realpath($candidate)?:$candidate;
        }
    }
    return null;
}
function backup_db_binary(bool $dump,bool $maria): string {
    $cfg=backup_runtime_config();
    $key=$maria?($dump?'mariadb_dump':'mariadb_client'):($dump?'mysql_dump':'mysql_client');
    if(!empty($cfg[$key])){
        $path=$cfg[$key];if(!is_string($path)||!is_file($path)||(PHP_OS_FAMILY!=='Windows'&&!is_executable($path)))throw new RuntimeException('Revisa el ejecutable de base de datos configurado por el administrador.');
        return realpath($path)?:$path;
    }
    $names=$maria?($dump?['mariadb-dump','mysqldump']:['mariadb','mysql']):($dump?['mysqldump']:['mysql']);
    if(PHP_OS_FAMILY==='Windows'){
        // Compatibilidad con instalaciones locales existentes.
        $root='C:/wamp64/bin/';
        $patterns=$maria?($dump?['mariadb/mariadb*/bin/mariadb-dump.exe','mariadb/mariadb*/bin/mysqldump.exe']:['mariadb/mariadb*/bin/mariadb.exe','mariadb/mariadb*/bin/mysql.exe']):($dump?['mysql/mysql*/bin/mysqldump.exe']:['mysql/mysql*/bin/mysql.exe']);
        foreach($patterns as $pattern){$files=glob($root.$pattern)?:[];rsort($files,SORT_NATURAL);foreach($files as $f)if(is_file($f))return $f;}
    }
    $binary=backup_find_binary($names);
    if($binary!==null)return $binary;
    throw new RuntimeException('No se encuentra el cliente '.($maria?'MariaDB':'MySQL').' correspondiente. Pide al administrador del servidor que instale el cliente o configure su ruta.');
}
function backup_db_command(PDO $pdo,bool $dump,?string $input,?string $output): void {
    $cfg=require __DIR__.'/../config/config.php';$target=backup_db_target($pdo);
    $maria=stripos($target['version'],'MariaDB')!==false;$bin=backup_db_binary($dump,$maria);
    // No exponer la contraseña en los argumentos del proceso.
    $opts=backup_temp();
    try{
        $quote=static function($v): string {return '"'.str_replace(["\\","\"","\r","\n"],["\\\\","\\\"","\\r","\\n"],(string)$v).'"';};
        $content="[client]\nuser=".$quote($cfg['db_user'])."\npassword=".$quote($cfg['db_pass'])."\n";
        if(file_put_contents($opts,$content)!==strlen($content))throw new RuntimeException('No se pudieron preparar las credenciales temporales.');
        $cmd=[$bin,'--defaults-extra-file='.$opts,'--protocol=TCP','--host='.$cfg['db_host'],'--port='.$target['port'],'--default-character-set=utf8mb4','--max-allowed-packet=64M'];
        if($dump){$cmd=array_merge($cmd,['--single-transaction','--quick','--skip-lock-tables','--hex-blob','--skip-extended-insert']);if(!$maria)$cmd=array_merge($cmd,['--column-statistics=0','--no-tablespaces']);}
        $cmd[]=$target['db'];backup_run($cmd,$input,$output);
    }finally{@unlink($opts);}
}
function backup_create(PDO $pdo,bool $managed=false): string {
    $tmp=backup_temp();$path=backup_new_path('backup',$managed);
    try{
        backup_db_command($pdo,true,null,$tmp);
        if(!is_file($tmp)||filesize($tmp)<50||!rename($tmp,$path))throw new RuntimeException('El volcado SQL está vacío o no se pudo guardar.');
        return $path;
    }finally{if(is_file($tmp))@unlink($tmp);}
}
function backup_restore(PDO $pdo,string $path): string {
    if(!backup_local_name(basename($path))||!is_file($path))throw new RuntimeException('Copia no válida.');
    $safety=backup_create($pdo);
    try{backup_db_command($pdo,false,$path,null);}
    catch(Throwable $e){throw new RuntimeException('La restauración falló y puede haber aplicado cambios parciales. Conserva la copia previa '.basename($safety).'.',0,$e);}
    return basename($safety);
}
function backup_cloud_config(): array {
    $file=__DIR__.'/../config/backup-cloud.local.php';
    $c=is_file($file)?require $file:backup_read_json('.cloud-connection.json');
    if(!$c)throw new RuntimeException('El almacenamiento remoto todavía no está preparado. Consulta Conectar nube.');
    if(!is_array($c)||!is_string($c['config']??null)||!is_file($c['config']))throw new RuntimeException('El administrador debe revisar la configuración privada de la nube.');
    if(empty($c['rclone']))$c['rclone']=backup_find_binary(['rclone']);
    if(!is_string($c['rclone'])||!is_file($c['rclone'])||(PHP_OS_FAMILY!=='Windows'&&!is_executable($c['rclone'])))throw new RuntimeException('No se encuentra el cliente de almacenamiento remoto.');
    $conf=realpath($c['config']);if($conf===false)throw new RuntimeException('Configuración remota no válida.');
    backup_require_private_path($conf);
    if(!preg_match('/^[A-Za-z0-9_-]{1,60}$/D',(string)($c['remote']??''))||!preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D',(string)($c['folder']??'')))throw new RuntimeException('Nombre de remoto o carpeta no válido.');
    $c['config']=$conf;$c['rclone']=realpath($c['rclone']);return $c;
}
function backup_rclone(array $c,array $args): string {
    $base=[$c['rclone'],'--config',$c['config'],'--ask-password=false','--contimeout','15s','--timeout','60s','--retries','2','--low-level-retries','2'];
    return backup_run(array_merge($base,$args));
}
function backup_cloud_checked(): array {
    $c=backup_cloud_config();
    // Exigir crypt. Nunca se muestra ni se registra el contenido de la configuración.
    $redacted=backup_rclone($c,['config','redacted',$c['remote']]);
    if(!preg_match('/^\s*type\s*=\s*crypt\s*$/mi',$redacted)||preg_match('/^\s*no_data_encryption\s*=\s*true\s*$/mi',$redacted))throw new RuntimeException('El almacenamiento debe cifrar los datos. No se subirán SQL sin cifrar.');
    return $c;
}
function backup_cloud_path(array $c,string $name=''): string {
    if($name!==''&&!backup_remote_name($name))throw new RuntimeException('Nombre de copia remota no válido.');
    return $c['remote'].':'.$c['folder'].($name!==''?'/'.$name:'');
}
function backup_cloud_list(array $c): array {
    $raw=backup_rclone($c,['lsjson',backup_cloud_path($c),'--files-only','--no-mimetype']);
    $items=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($items))throw new RuntimeException('No se pudo listar la nube.');
    $rows=[];foreach($items as $r){$name=$r['Name']??'';if(is_string($name)&&backup_remote_name($name)&&($r['Path']??'')===$name&&!($r['IsDir']??true)){if(isset($rows[$name]))throw new RuntimeException('La nube contiene nombres duplicados. Revisa la carpeta antes de aplicar retención.');$rows[$name]=$r;}}
    krsort($rows,SORT_STRING);return $rows;
}
function backup_cloud_test(array $c): void {
    backup_rclone($c,['mkdir',backup_cloud_path($c)]);backup_cloud_list($c);
}
function backup_gzip(string $from,string $to): void {
    $in=fopen($from,'rb');$out=gzopen($to,'wb6');
    if(!$in||!$out){if($in)fclose($in);if($out)gzclose($out);throw new RuntimeException('No se pudo comprimir la copia.');}
    try{while(!feof($in)){$b=fread($in,65536);if($b===false||gzwrite($out,$b)!==strlen($b))throw new RuntimeException('Error al comprimir.');}}
    finally{fclose($in);gzclose($out);}
}
function backup_verify_remote(array $c,string $name,string $temp): void {
    backup_rclone($c,['copyto',backup_cloud_path($c,$name),$temp,'--ignore-times']);
    preg_match('/\.([a-f0-9]{64})\.gz$/D',$name,$m);
    $hash=hash_file('sha256',$temp);
    if(!$hash||!hash_equals($m[1],$hash))throw new RuntimeException('La copia descargada no coincide con su SHA-256.');
}
function backup_cloud_upload(array $c,string $path): string {
    $gz=backup_temp();$verify=backup_temp();
    try{
        backup_gzip($path,$gz);$hash=hash_file('sha256',$gz);if(!$hash)throw new RuntimeException('No se pudo calcular SHA-256.');
        $name='appalquileres_'.basename($path).'.'.$hash.'.gz';
        backup_rclone($c,['copyto',$gz,backup_cloud_path($c,$name),'--immutable']);
        backup_verify_remote($c,$name,$verify);
        // Comprobar también que el gzip representa exactamente el SQL original.
        $ctx=hash_init('sha256');$in=gzopen($verify,'rb');if(!$in)throw new RuntimeException('Gzip no válido.');
        try{while(!gzeof($in)){$b=gzread($in,65536);if($b===false||($b===''&&!gzeof($in)))throw new RuntimeException('Error al verificar el gzip.');hash_update($ctx,$b);}}finally{gzclose($in);}
        if(!hash_equals(hash_file('sha256',$path),hash_final($ctx)))throw new RuntimeException('La copia comprimida no coincide con el SQL original.');
        if(backup_managed_name(basename($path)))backup_write_json(basename($path).'.receipt.json',['remote'=>$name,'scope'=>backup_scope($c),'sha256'=>hash_file('sha256',$path)]);
        return $name;
    }finally{@unlink($gz);@unlink($verify);}
}
function backup_scope(array $c): string {return hash('sha256',$c['config'].'|'.$c['remote'].'|'.$c['folder']);}
function backup_cloud_fetch(array $c,string $name): string {
    $gz=backup_temp();$tmp=backup_temp();$dest=backup_new_path('uploaded');
    try{
        backup_verify_remote($c,$name,$gz);
        $in=gzopen($gz,'rb');$out=fopen($tmp,'wb');
        if(!$in||!$out){if($in)gzclose($in);if($out)fclose($out);throw new RuntimeException('No se pudo descomprimir la copia.');}
        try{while(!gzeof($in)){$b=gzread($in,65536);if($b===false||($b===''&&!gzeof($in))||fwrite($out,$b)!==strlen($b))throw new RuntimeException('Error al descomprimir.');}}
        finally{gzclose($in);fclose($out);}
        clearstatcache(true,$tmp);if(filesize($tmp)<50||!rename($tmp,$dest))throw new RuntimeException('El SQL recuperado no se pudo guardar.');
        return basename($dest);
    }finally{@unlink($gz);if(is_file($tmp))@unlink($tmp);}
}
function backup_cloud_prune(array $c,array $s,string $newRemote): void {
    if(!$s['prune'])return;
    $rows=backup_cloud_list($c);
    if(!isset($rows[$newRemote]))throw new RuntimeException('No se pudo confirmar la copia nueva en el listado; no se aplica retención.');
    // Ordenar por fecha del nombre, no por el proveedor. Preservar copias subidas manualmente.
    $managed=array_filter(array_keys($rows),fn($n)=>preg_match('/^appalquileres_backup_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}-\d{8}\.sql\./D',$n));
    rsort($managed,SORT_STRING);
    $keep=max(1,(int)$s['keep_remote']);$remove=array_slice($managed,$keep);
    if($remove){
        // No borrar generaciones anteriores si alguna de las que se conservarían no es recuperable.
        $verify=backup_temp();
        try{foreach(array_slice($managed,0,$keep) as $name){if($name!==$newRemote)backup_verify_remote($c,$name,$verify);}}
        finally{@unlink($verify);}
    }
    foreach($remove as $name){if($name===$newRemote)continue;backup_rclone($c,['deletefile',backup_cloud_path($c,$name)]);unset($rows[$name]);}
    // Borrar local SOLO si sigue existiendo una copia verificada en esta nube.
    $files=glob(backup_dir().'/backup_*.sql')?:[];rsort($files,SORT_STRING);
    $eligible=[];
    foreach($files as $f){
        $n=basename($f);if(!backup_managed_name($n)||!is_file($f.'.receipt.json'))continue;
        $r=backup_read_json($n.'.receipt.json');
        if(($r['scope']??'')!==backup_scope($c)||!isset($rows[$r['remote']??''])||($r['sha256']??'')!==hash_file('sha256',$f))continue;
        $eligible[]=$f;
    }
    $localRemove=array_slice($eligible,max(1,(int)$s['keep_local']));
    // Antes de eliminar SQL local, comprobar que su copia remota sigue siendo recuperable.
    $verify=backup_temp();
    try{
        foreach($localRemove as $f){
            if(basename($f)===substr($newRemote,14,-68))continue;
            $r=backup_read_json(basename($f).'.receipt.json');
            backup_verify_remote($c,$r['remote'],$verify);
            if(!unlink($f))throw new RuntimeException('No se pudo eliminar una copia local antigua.');
            @unlink($f.'.receipt.json');
        }
    }finally{@unlink($verify);}
}
function backup_job(PDO $pdo,bool $scheduled=false): string {
    $s=backup_settings();
    if($scheduled){
        $hours=(int)$s['hours'];if(!in_array($hours,[4,8,12,24,168],true))return 'Automatización desactivada.';
        $last=(int)(backup_state()['last_success']??0);
        if($last&&time()-$last<$hours*3600)return 'Todavía no corresponde generar una copia.';
    }
    $message='No se ha podido generar la copia local.';
    try{
        $path=backup_create($pdo,$scheduled);$message='Copia local creada: '.basename($path);
        if($s['enabled']){
            $c=backup_cloud_checked();$remote=backup_cloud_upload($c,$path);$message.=' · nube verificada';
            if($scheduled)backup_cloud_prune($c,$s,$remote);
        }
        backup_event('OK',$message,['last_success'=>time(),'last_backup_status'=>'OK']);return $message;
    }catch(Throwable $e){backup_event('ERROR',$message.' · '.$e->getMessage(),['last_backup_status'=>'ERROR']);throw new RuntimeException($message.' '.$e->getMessage(),0,$e);}
}
