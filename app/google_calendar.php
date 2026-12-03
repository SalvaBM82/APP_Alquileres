<?php
declare(strict_types=1);
require_once __DIR__.'/calendar.php';

function gc_config(): array {
 $path=__DIR__.'/../config/google-calendar.local.php';
 return is_file($path)?require $path:[];
}
function gc_ready(PDO $pdo): bool {
 return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('google_calendar_connections','google_calendar_links')")->fetchColumn()===2;
}
function gc_configured(): bool {
 $c=gc_config();return !empty($c['client_id'])&&!empty($c['client_secret'])&&!empty($c['redirect_uri'])&&strlen((string)($c['encryption_key']??''))>=32&&function_exists('curl_init')&&function_exists('openssl_encrypt')&&function_exists('mb_substr');
}
function gc_secret(string $value,bool $decrypt=false): string {
 $key=hash('sha256',gc_config()['encryption_key'],true);
 if($decrypt){$raw=base64_decode($value,true);if($raw===false||strlen($raw)<28)throw new RuntimeException('Credencial inválida.');$out=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));}
 else{$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($value,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag);$out=$cipher===false?false:base64_encode($iv.$tag.$cipher);}
 if($out===false)throw new RuntimeException('No se pudo procesar la credencial.');return $out;
}
// Trust only the local administrator's CA configuration or PHP's bundled CA store.
function gc_ca_candidates(): array {
 $dirs=[dirname((string)ini_get('extension_dir')),PHP_BINDIR,dirname((string)php_ini_loaded_file())];
 $paths=[__DIR__.'/../config/cacert.pem',(string)ini_get('openssl.cafile')];
 foreach($dirs as $dir){if($dir===''||$dir==='.')continue;foreach(['/extras/ssl/cacert.pem','/extras/ssl/curl-ca-bundle.crt','/cacert.pem','/curl-ca-bundle.crt'] as $suffix)$paths[]=$dir.$suffix;}
 $out=[];foreach($paths as $path){if($path!==''&&is_file($path)&&is_readable($path)){$real=realpath($path);if($real!==false)$out[]=$real;}}
 return array_values(array_unique($out));
}
function gc_transport_message(int $errno,string $stage): string {
 $hint=match($errno){
  5,6=>'No se puede resolver el servidor DNS de Google.',
  7=>'No se puede establecer una conexión HTTPS con Google. Revisa el firewall o proxy.',
  28=>'Tiempo de conexión agotado. Revisa Internet, firewall o proxy.',
  35=>'Falló la negociación TLS. Revisa OpenSSL, fecha y hora del equipo.',
  60,77=>'Certificado CA no disponible o no válido. Descarga cacert.pem desde https://curl.se/docs/caextract.html y guárdalo en config/cacert.pem o configura curl.cainfo en PHP.',
  default=>'Revisa la conexión HTTPS, el proxy y la configuración de cURL.'
 };
 return 'Google Calendar · '.$stage.' · cURL '.$errno.': '.$hint;
}
function gc_request(string $url,string $method='GET',?array $body=null,string $token='',bool $form=false): array {
 $h=curl_init($url);$headers=['Accept: application/json'];
 if($token!=='')$headers[]='Authorization: Bearer '.$token;
 if($body!==null){$headers[]='Content-Type: '.($form?'application/x-www-form-urlencoded':'application/json');curl_setopt($h,CURLOPT_POSTFIELDS,$form?http_build_query($body):json_encode($body,JSON_THROW_ON_ERROR));}
 curl_setopt_array($h,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
 $stage=parse_url($url,PHP_URL_HOST)==='oauth2.googleapis.com'?'Autorización':'Calendario';
 try{
  $raw=curl_exec($h);$errno=curl_errno($h);
  // Only retry certificate failures: no HTTP request could have been delivered.
  if($raw===false&&in_array($errno,[60,77],true)){
   if(PHP_OS_FAMILY==='Windows'&&defined('CURLSSLOPT_NATIVE_CA')){
    if(curl_setopt($h,CURLOPT_SSL_OPTIONS,constant('CURLSSLOPT_NATIVE_CA'))){$raw=curl_exec($h);$errno=curl_errno($h);}
   }
   foreach(gc_ca_candidates() as $ca){
    if($raw!==false||!in_array($errno,[60,77],true))break;
    if(curl_setopt($h,CURLOPT_CAINFO,$ca)){$raw=curl_exec($h);$errno=curl_errno($h);}
   }
  }
  $status=(int)curl_getinfo($h,CURLINFO_HTTP_CODE);
  if($raw===false||$status===0)throw new RuntimeException(gc_transport_message($errno,$stage));
  if($status<200||$status>=300)throw new RuntimeException('Google Calendar · '.$stage.' · HTTP '.$status.'.',$status);
  return $raw===''?[]:json_decode($raw,true,512,JSON_THROW_ON_ERROR);
 }finally{curl_close($h);}
}
function gc_token(array $args): array {
 $c=gc_config();return gc_request('https://oauth2.googleapis.com/token','POST',$args+['client_id'=>$c['client_id'],'client_secret'=>$c['client_secret']],'',true);
}
function gc_connection(PDO $pdo,int $uid): ?array {
 $q=$pdo->prepare('SELECT * FROM google_calendar_connections WHERE usuario_id=?');$q->execute([$uid]);return $q->fetch()?:null;
}
function gc_api(string $token,string $path,string $method='GET',?array $body=null): array {
 return gc_request('https://www.googleapis.com/calendar/v3/'.$path,$method,$body,$token);
}

function gc_runtime_ready(): bool {
 $c=gc_config();return strlen((string)($c['encryption_key']??''))>=32&&function_exists('curl_init')&&function_exists('openssl_encrypt')&&function_exists('mb_substr');
}
function gc_b64url(string $s): string {return rtrim(strtr(base64_encode($s),'+/','-_'),'=');}
function gc_service_validate(array $j): array {
 if(($j['type']??'')!=='service_account'||!is_string($j['client_email']??null)||!preg_match('/^[A-Za-z0-9._-]+@[A-Za-z0-9.-]+\.gserviceaccount\.com$/D',$j['client_email'])||!is_string($j['private_key']??null)||strlen($j['private_key'])>16384)throw new RuntimeException('El JSON debe ser una clave de cuenta de servicio de Google.');
 $key=openssl_pkey_get_private($j['private_key']);$details=$key?openssl_pkey_get_details($key):false;
 if(!$details||$details['type']!==OPENSSL_KEYTYPE_RSA||$details['bits']<2048)throw new RuntimeException('La clave privada RSA del JSON no es válida.');
 return ['type'=>'service_account','client_email'=>$j['client_email'],'private_key'=>$j['private_key']];
}
function gc_service_access(array $j): string {
 $j=gc_service_validate($j);$now=time();$uri='https://oauth2.googleapis.com/token';
 $header=gc_b64url(json_encode(['alg'=>'RS256','typ'=>'JWT'],JSON_THROW_ON_ERROR));
 $claims=gc_b64url(json_encode(['iss'=>$j['client_email'],'scope'=>'https://www.googleapis.com/auth/calendar.events','aud'=>$uri,'iat'=>$now,'exp'=>$now+3600],JSON_THROW_ON_ERROR));
 $unsigned=$header.'.'.$claims;
 if(!openssl_sign($unsigned,$sig,$j['private_key'],OPENSSL_ALGO_SHA256))throw new RuntimeException('No se pudo firmar la autorización.');
 $t=gc_request($uri,'POST',['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$unsigned.'.'.gc_b64url($sig)],'',true);
 if(empty($t['access_token']))throw new RuntimeException('Google no entregó un token de acceso.');
 return $t['access_token'];
}
function gc_is_service(array $c): bool {return str_starts_with((string)$c['refresh_secret'],'service:');}
function gc_access(array $c): string {
 if(gc_is_service($c))return gc_service_access(json_decode(gc_secret(substr($c['refresh_secret'],8),true),true,512,JSON_THROW_ON_ERROR));
 return gc_token(['grant_type'=>'refresh_token','refresh_token'=>gc_secret($c['refresh_secret'],true)])['access_token']??'';
}

function gc_hash(array $v): string {return hash('sha256',json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
function gc_local(array $r): array {return [(string)$r['titulo'],(string)$r['fecha'],(string)($r['notas']??''),(int)$r['realizado']];}
function gc_remote(array $r): array {
 $start=$r['start']['date']??$r['start']['dateTime']??'';
 $date=isset($r['start']['dateTime'])?(new DateTimeImmutable($start))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d'):substr($start,0,10);
 return [(string)($r['summary']??'Sin título'),$date,(string)($r['description']??''),0];
}
function gc_payload(array $v,string $key): array {
 return ['summary'=>$v[0],'description'=>$v[2],'start'=>['date'=>$v[1]],'end'=>['date'=>(new DateTimeImmutable($v[1]))->modify('+1 day')->format('Y-m-d')],'extendedProperties'=>['private'=>['appAlquileres'=>$key]]];
}
function gc_save_link(PDO $pdo,int $uid,int $id,string $event,array $local,array $remote): void {
 $pdo->prepare('INSERT INTO google_calendar_links(usuario_id,reminder_id,event_id,local_hash,remote_hash) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE event_id=VALUES(event_id),local_hash=VALUES(local_hash),remote_hash=VALUES(remote_hash)')->execute([$uid,$id,$event,gc_hash($local),gc_hash($remote)]);
}
function gc_live(?array $r): bool {return $r!==null&&($r['status']??'')!=='cancelled';}
function gc_remove(string $token,string $base,string $id): void {
 try{gc_api($token,$base.'/'.rawurlencode($id),'DELETE');}catch(RuntimeException $e){if(!in_array($e->getCode(),[404,410],true))throw $e;}
}
function gc_lock(PDO $pdo,int $uid): void {
 $q=$pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute(['app_alquileres_gc_'.$uid]);if(!(int)$q->fetchColumn())throw new RuntimeException('Ya hay una sincronización en curso.');
}
function gc_unlock(PDO $pdo,int $uid): void {
 $q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute(['app_alquileres_gc_'.$uid]);
}
function gc_sync(PDO $pdo,int $uid,int $minimumInterval=0): bool {
 gc_lock($pdo,$uid);
 try{
 $c=gc_connection($pdo,$uid);if(!$c||!$c['enabled'])throw new RuntimeException('Conecta Google Calendar primero.');
 if($minimumInterval>0){$q=$pdo->prepare('SELECT TIMESTAMPDIFF(SECOND,last_sync,NOW()) FROM google_calendar_connections WHERE usuario_id=?');$q->execute([$uid]);$age=$q->fetchColumn();if($age!==null&&$age!==false&&(int)$age>=0&&(int)$age<$minimumInterval)return false;}
 if(!management_ready($pdo)||!contracts_ready($pdo)||!contract_economy_ready($pdo)||!economy_ready($pdo))throw new RuntimeException('Faltan migraciones de gestión.');
 $token=gc_access($c);if(!$token)throw new RuntimeException('Vuelve a autorizar Google.');
 $base='calendars/'.rawurlencode($c['calendar_id']).'/events';$remote=[];$page='';
 do{$params=['maxResults'=>2500,'showDeleted'=>'true'];if($page!=='')$params['pageToken']=$page;$data=gc_api($token,$base.'?'.http_build_query($params));if(!in_array($data['accessRole']??'',['writer','owner'],true))throw new RuntimeException('El calendario no permite modificar todos los eventos.');foreach($data['items']??[] as $r)$remote[$r['id']]=$r;$page=$data['nextPageToken']??'';}while($page!=='');
 $q=$pdo->prepare('SELECT * FROM recordatorios WHERE usuario_id=?');$q->execute([$uid]);$locals=[];foreach($q->fetchAll() as $r)$locals[$r['id']]=$r;
 $q=$pdo->prepare('SELECT * FROM google_calendar_links WHERE usuario_id=?');$q->execute([$uid]);$links=[];foreach($q->fetchAll() as $r)$links[$r['reminder_id']]=$r;
 $seen=[];
 foreach($locals as $id=>$row){
  $v=gc_local($row);$link=$links[$id]??null;$rid=$link['event_id']??null;$r=$rid!==null?($remote[$rid]??null):null;
  if(!$link){foreach($remote as $candidate){if(($candidate['extendedProperties']['private']['appAlquileres']??'')==='reminder:'.$id&&gc_live($candidate)){$r=$candidate;$rid=$r['id'];break;}}}
  if($rid!==null)$seen[$rid]=true;
  if($v[3]){
   if(gc_live($r))gc_remove($token,$base,$rid);
   $pdo->prepare('DELETE FROM google_calendar_links WHERE usuario_id=? AND reminder_id=?')->execute([$uid,$id]);continue;
  }
  if($link&&!gc_live($r)&&gc_hash($v)===$link['local_hash']){
   $q=$pdo->prepare("UPDATE recordatorios SET realizado=1 WHERE id=? AND usuario_id=? AND titulo=? AND fecha=? AND COALESCE(notas,'')=? AND realizado=0");$q->execute([$id,$uid,$v[0],$v[1],$v[2]]);
   if($q->rowCount())$pdo->prepare('DELETE FROM google_calendar_links WHERE usuario_id=? AND reminder_id=?')->execute([$uid,$id]);continue;
  }
  if(!gc_live($r)){$r=gc_api($token,$base,'POST',gc_payload($v,'reminder:'.$id));$rid=$r['id'];}
  elseif($link&&gc_hash($v)===$link['local_hash']&&gc_hash(gc_remote($r))!==$link['remote_hash']){
   $new=gc_remote($r);if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$new[1]))continue;
   $new[0]=mb_substr($new[0],0,160);$new[2]=mb_substr($new[2],0,10000);
   $q=$pdo->prepare("UPDATE recordatorios SET titulo=?,fecha=?,notas=? WHERE id=? AND usuario_id=? AND titulo=? AND fecha=? AND COALESCE(notas,'')=? AND realizado=0");$q->execute([$new[0],$new[1],$new[2],$id,$uid,$v[0],$v[1],$v[2]]);
   if(!$q->rowCount()&&$new!==$v)continue;$v=$new;
  }elseif(!$link||gc_hash($v)!==$link['local_hash']){
   $payload=gc_payload($v,'reminder:'.$id);if(gc_remote($r)[1]===$v[1])unset($payload['start'],$payload['end']);
   $r=gc_api($token,$base.'/'.rawurlencode($rid),'PATCH',$payload);
  }
  $seen[$rid]=true;gc_save_link($pdo,$uid,(int)$id,$rid,$v,gc_remote($r));
 }
 foreach($links as $id=>$link){$rid=$link['event_id'];$seen[$rid]=true;if(!isset($locals[$id])&&gc_live($remote[$rid]??null))gc_remove($token,$base,$rid);}
 // Google events become date-only reminders; recurring series are deliberately excluded.
 foreach($remote as $rid=>$r){
  if(isset($seen[$rid])||!gc_live($r)||isset($r['recurrence'])||isset($r['recurringEventId'])||!empty($r['attendees'])||!empty($r['locked'])||($r['eventType']??'default')!=='default'||isset($r['extendedProperties']['private']['appAlquileres']))continue;
  $v=gc_remote($r);if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v[1]))continue;$v[0]=mb_substr($v[0],0,160);$v[2]=mb_substr($v[2],0,10000);
  $pdo->beginTransaction();try{$pdo->prepare('INSERT INTO recordatorios(titulo,fecha,notas,usuario_id) VALUES(?,?,?,?)')->execute([$v[0],$v[1],$v[2],$uid]);gc_save_link($pdo,$uid,(int)$pdo->lastInsertId(),$rid,$v,gc_remote($r));$pdo->commit();}catch(Throwable $e){$pdo->rollBack();throw $e;}
 }
 // Generated notices remain authoritative in the rental application; no personal/financial detail exported.
 $from=date('Y-m-d',strtotime('-1 year'));$to=date('Y-m-d',strtotime('+2 years'));$desired=[];
 foreach(calendar_events($pdo,$from,$to) as $r){if($r['type']==='RECORDATORIO')continue;$key='auto:'.gc_hash([$r['type'],$r['date'],$r['url'],$r['label'],$r['detail']]);$desired[$key]=[$r['type']==='MANTENIMIENTO'?'Mantenimiento pendiente':$r['label'],$r['date'],'Consulta el detalle en APP Alquileres.',0];}
 foreach($remote as $rid=>$r){$key=$r['extendedProperties']['private']['appAlquileres']??'';if(!str_starts_with($key,'auto:')||!gc_live($r))continue;
  if(!isset($desired[$key])){gc_remove($token,$base,$rid);continue;}
  $v=$desired[$key];if(gc_remote($r)!==$v||!isset($r['start']['date']))gc_api($token,$base.'/'.rawurlencode($rid),'PATCH',gc_payload($v,$key));unset($desired[$key]);
 }
 foreach($desired as $key=>$v)gc_api($token,$base,'POST',gc_payload($v,$key));
 $pdo->prepare('UPDATE google_calendar_connections SET last_sync=NOW(),last_error=NULL WHERE usuario_id=?')->execute([$uid]);
 return true;
 }catch(Throwable $e){$pdo->prepare('UPDATE google_calendar_connections SET last_error=? WHERE usuario_id=?')->execute([$e instanceof PDOException?'Error de base de datos.':'No se pudo sincronizar. Revisa la autorización y la conexión.', $uid]);throw $e;}
 finally{gc_unlock($pdo,$uid);}
}
