<?php
declare(strict_types=1);
require_once __DIR__.'/google_calendar.php';

function gc_admin(): bool {return (current_user()['rol']??'')==='ADMIN';}
function gc_missing_extensions(): array {
 $missing=[];foreach(['curl','openssl','mbstring'] as $ext)if(!extension_loaded($ext))$missing[]=$ext;
 return $missing;
}
function gc_secure_setup_request(): bool {
 $host=parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST);
 return (in_array($host,['localhost','127.0.0.1','[::1]'],true)&&in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true))||(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');
}
function gc_suggest_redirect(): string {
 $host=$_SERVER['HTTP_HOST']??'localhost';
 if(!preg_match('/^(?:[a-zA-Z0-9.-]+|\[::1\])(?::[0-9]+)?$/D',$host))$host='localhost';
 $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
 $path=rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/APP_Alquileres/public/calendario.php')),'/');
 return $scheme.'://'.$host.$path.'/google_calendar.php';
}
function gc_validate_redirect(string $uri): bool {
 $p=parse_url($uri);if(!$p||!filter_var($uri,FILTER_VALIDATE_URL)||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment']))return false;
 if(!str_ends_with($p['path']??'','/google_calendar.php')||str_contains(rawurldecode($p['path']),'..'))return false;
 $host=$p['host']??'';$loopback=in_array($host,['localhost','127.0.0.1','[::1]'],true);
 return $loopback?in_array($p['scheme']??'',['http','https'],true):(($p['scheme']??'')==='https'&&!filter_var($host,FILTER_VALIDATE_IP)&&str_contains($host,'.'));
}
function gc_prepare_schema(PDO $pdo): void {
 if(!gc_admin())throw new RuntimeException('Solo un administrador puede preparar Google Calendar.');
 $sql=file_get_contents(__DIR__.'/../migrations/20261203_google_calendar.sql');
 if($sql===false)throw new RuntimeException('No se encuentra la migración de Google Calendar.');
 foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$pdo->exec($statement);
 if(!gc_ready($pdo))throw new RuntimeException('No se pudieron preparar las tablas de Google Calendar.');
}
function gc_store_config(PDO $pdo,array $input): void {
 if(!gc_admin()||!gc_secure_setup_request())throw new RuntimeException('Configura las credenciales desde localhost o mediante HTTPS con una cuenta ADMIN.');
 $id=trim(is_string($input['client_id']??null)?$input['client_id']:'');
 $secret=trim(is_string($input['client_secret']??null)?$input['client_secret']:'');
 $uri=trim(is_string($input['redirect_uri']??null)?$input['redirect_uri']:'');
 if(strlen($id)>255||!preg_match('/^[A-Za-z0-9._-]+\.apps\.googleusercontent\.com$/D',$id))throw new RuntimeException('El ID de cliente OAuth no es válido.');
 if(strlen($secret)>255||!preg_match('/^[A-Za-z0-9_-]+$/D',$secret))throw new RuntimeException('Introduce el secreto del cliente OAuth.');
 if(strlen($uri)>1024||!gc_validate_redirect($uri))throw new RuntimeException('La URI de retorno debe terminar en google_calendar.php y usar localhost o HTTPS.');
 $q=$pdo->query("SELECT GET_LOCK('app_alquileres_gc_setup',5)");if(!(int)$q->fetchColumn())throw new RuntimeException('Ya hay una configuración en curso.');
 try{
  gc_prepare_schema($pdo);
  $old=gc_config();$count=(int)$pdo->query('SELECT COUNT(*) FROM google_calendar_connections')->fetchColumn();
  if($count&&(($old['client_id']??'')!==$id||strlen((string)($old['encryption_key']??''))<32))throw new RuntimeException('No se puede cambiar el ID OAuth ni la clave de cifrado mientras existan conexiones.');
  // Never regenerate an existing encryption key: refresh tokens depend on it.
  $key=strlen((string)($old['encryption_key']??''))>=32?$old['encryption_key']:bin2hex(random_bytes(32));
  $dir=__DIR__.'/../config';$path=$dir.'/google-calendar.local.php';
  $value=['client_id'=>$id,'client_secret'=>$secret,'redirect_uri'=>$uri,'encryption_key'=>$key];
  $tmp=$dir.'/google-calendar-tmp-'.bin2hex(random_bytes(16)).'.php';
  $fp=@fopen($tmp,'xb');if(!$fp)throw new RuntimeException('PHP no puede escribir en config/. Revisa los permisos de WampServer.');
  try{
   @chmod($tmp,0600);$data="<?php\nreturn ".var_export($value,true).";\n";
   if(fwrite($fp,$data)!==strlen($data)||!fflush($fp))throw new RuntimeException('No se pudo guardar la configuración.');
   fclose($fp);$fp=null;
   if(!@rename($tmp,$path))throw new RuntimeException('No se pudo sustituir la configuración. Revisa los permisos de config/.');
   if(function_exists('opcache_invalidate'))@opcache_invalidate($path,true);
  }finally{if(is_resource($fp))fclose($fp);if(is_file($tmp))@unlink($tmp);}
 }finally{$pdo->query("SELECT RELEASE_LOCK('app_alquileres_gc_setup')");}
}

function gc_init_key(PDO $pdo): void {
 $old=gc_config();
 if(strlen((string)($old['encryption_key']??''))>=32)return;
 if((int)$pdo->query("SELECT COUNT(*) FROM google_calendar_connections WHERE refresh_secret<>''")->fetchColumn())throw new RuntimeException('Falta la clave de cifrado anterior. Restáurala antes de conectar.');
 $old['encryption_key']=bin2hex(random_bytes(32));
 $dir=__DIR__.'/../config';$path=$dir.'/google-calendar.local.php';
 $tmp=$dir.'/google-calendar-tmp-'.bin2hex(random_bytes(16)).'.php';
 $fp=@fopen($tmp,'xb');if(!$fp)throw new RuntimeException('PHP no puede escribir en config/.');
 try{
  @chmod($tmp,0600);$data="<?php\nreturn ".var_export($old,true).";\n";
  if(fwrite($fp,$data)!==strlen($data)||!fflush($fp))throw new RuntimeException('No se pudo guardar la clave de cifrado.');
  fclose($fp);$fp=null;if(!@rename($tmp,$path))throw new RuntimeException('No se pudo guardar la configuración privada.');
  if(function_exists('opcache_invalidate'))@opcache_invalidate($path,true);
 }finally{if(is_resource($fp))fclose($fp);if(is_file($tmp))@unlink($tmp);}
}
function gc_connect_service(PDO $pdo,int $uid,array $input,array $file): string {
 if(!gc_admin()||!gc_secure_setup_request())throw new RuntimeException('Configura el calendario con una cuenta ADMIN desde localhost o HTTPS.');
 if(gc_missing_extensions())throw new RuntimeException('Faltan extensiones PHP.');
 $id=trim(is_string($input['calendar_id']??null)?$input['calendar_id']:'');
 if(strlen($id)>255||!preg_match('/^[A-Za-z0-9._%+!-]+@[A-Za-z0-9.-]+$/D',$id))throw new RuntimeException('Introduce el ID completo del calendario de Google.');
 if(($input['confirm_calendar']??'')!=='1')throw new RuntimeException('Confirma que quieres sincronizar los eventos de ese calendario.');
 if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||filesize($file['tmp_name'])>32768)throw new RuntimeException('Selecciona el archivo JSON de la cuenta de servicio (máx. 32 KB).');
 $raw=file_get_contents($file['tmp_name']);if($raw===false)throw new RuntimeException('No se pudo leer el archivo JSON.');
 try{$j=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new RuntimeException('El archivo JSON no es válido.');}
 if(!is_array($j))throw new RuntimeException('El archivo JSON no es válido.');
 $j=gc_service_validate($j);
 $q=$pdo->query("SELECT GET_LOCK('app_alquileres_gc_setup',5)");if(!(int)$q->fetchColumn())throw new RuntimeException('Ya hay una configuración en curso.');
 try{
  gc_prepare_schema($pdo);gc_lock($pdo,$uid);
  try{
   $old=gc_connection($pdo,$uid);
   if($old&&$old['calendar_id']!==$id)throw new RuntimeException('Ya existe un calendario asociado. Para cambiarlo se requiere conservar o separar sus vínculos; no se ha modificado nada.');
   $q=$pdo->prepare('SELECT COUNT(*) FROM google_calendar_connections WHERE calendar_id=? AND usuario_id<>?');$q->execute([$id,$uid]);if((int)$q->fetchColumn())throw new RuntimeException('Este calendario ya está asociado a otro usuario.');
   $token=gc_service_access($j);
   try{$probe=gc_api($token,'calendars/'.rawurlencode($id).'/events?maxResults=1');}catch(RuntimeException $e){if(in_array($e->getCode(),[403,404],true))throw new RuntimeException('No se puede acceder al calendario. Comprueba el ID y comparte el calendario con '.$j['client_email'].' con permiso para hacer cambios en eventos.');throw $e;}
   if(!in_array($probe['accessRole']??'',['writer','owner'],true))throw new RuntimeException('El calendario debe compartirse con permiso Hacer cambios en eventos.');
   gc_init_key($pdo);
   $secret='service:'.gc_secret(json_encode($j,JSON_THROW_ON_ERROR));
   $pdo->prepare('INSERT INTO google_calendar_connections(usuario_id,calendar_id,refresh_secret,enabled) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE refresh_secret=VALUES(refresh_secret),enabled=1,last_error=NULL')->execute([$uid,$id,$secret]);
   return (string)($probe['summary']??$id);
  }finally{gc_unlock($pdo,$uid);}
 }finally{$pdo->query("SELECT RELEASE_LOCK('app_alquileres_gc_setup')");}
}
