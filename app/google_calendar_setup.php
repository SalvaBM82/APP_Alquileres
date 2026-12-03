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
 return in_array($host,['localhost','127.0.0.1','[::1]'],true)||(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');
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
