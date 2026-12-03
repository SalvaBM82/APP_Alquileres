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
function gc_local(array $r): array {
 return array_merge([(string)$r['titulo'],(string)$r['fecha'],(string)($r['notas']??''),(int)$r['realizado']],calendar_reminder_schedule($r));
}
function gc_state_hash(array $v): string {return 'v2'.substr(gc_hash($v),2);}
function gc_remote(array $r): array {
 $s=$r['start']??[];$e=$r['end']??[];
 $loc=(string)($r['location']??'');$title=(string)($r['summary']??'Sin título');$notes=(string)($r['description']??'');
 if(isset($s['dateTime'],$e['dateTime'])){
  $a=new DateTimeImmutable($s['dateTime']);$b=new DateTimeImmutable($e['dateTime']);if($b<=$a)throw new RuntimeException('Horario de Google no válido.');
  $local=$a->setTimezone(calendar_zone());$end=$b->setTimezone(calendar_zone())->modify('-1 second')->format('Y-m-d');
  return [$title,$local->format('Y-m-d'),$notes,0,$end,$a->setTimezone(calendar_utc_zone())->format('Y-m-d H:i:s'),$b->setTimezone(calendar_utc_zone())->format('Y-m-d H:i:s'),$loc];
 }
 $start=contracts_date($s['date']??null,true);$exclusive=contracts_date($e['date']??null,true);
 if($exclusive<=$start)throw new RuntimeException('Fecha de fin de Google no válida.');
 return [$title,$start,$notes,0,(new DateTimeImmutable($exclusive))->modify('-1 day')->format('Y-m-d'),null,null,$loc];
}
function gc_normalize(array $v): array {
 return array_pad($v,8,null);
}
function gc_payload(array $v,string $key): array {
 $v=gc_normalize($v);
 $p=['summary'=>$v[0],'description'=>$v[2],'location'=>$v[7]??'','extendedProperties'=>['private'=>['appAlquileres'=>$key]]];
 if($v[5]!==null&&$v[6]!==null){
  $p['start']=['dateTime'=>calendar_local_instant($v[5])->format(DATE_RFC3339),'timeZone'=>calendar_zone()->getName()];
  $p['end']=['dateTime'=>calendar_local_instant($v[6])->format(DATE_RFC3339),'timeZone'=>calendar_zone()->getName()];
 }else{
  $p['start']=['date'=>$v[1]];$p['end']=['date'=>(new DateTimeImmutable($v[4]??$v[1]))->modify('+1 day')->format('Y-m-d')];
 }
 return $p;
}
function gc_clip(array $v): array {
 $v[0]=mb_substr($v[0],0,160);$v[2]=mb_substr($v[2],0,10000);$v[7]=mb_substr($v[7],0,500);return $v;
}
function gc_save_link(PDO $pdo,int $uid,int $id,string $event,array $local,array $remote): void {
 $pdo->prepare('INSERT INTO google_calendar_links(usuario_id,reminder_id,event_id,local_hash,remote_hash) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE event_id=VALUES(event_id),local_hash=VALUES(local_hash),remote_hash=VALUES(remote_hash)')->execute([$uid,$id,$event,gc_state_hash($local),gc_state_hash($remote)]);
}
function gc_local_matches(array $v,array $link): bool {
 return str_starts_with($link['local_hash'],'v2')?gc_state_hash($v)===$link['local_hash']:(gc_hash(array_slice($v,0,4))===$link['local_hash']&&$v[4]===$v[1]&&$v[5]===null&&$v[6]===null&&$v[7]==='');
}
function gc_update_local(PDO $pdo,int $uid,int $id,array $before,array $after): bool {
 $pdo->beginTransaction();
 try{
  $q=$pdo->prepare('SELECT * FROM recordatorios WHERE id=? AND usuario_id=? FOR UPDATE');$q->execute([$id,$uid]);$r=$q->fetch();
  if(!$r||gc_local($r)!==$before){$pdo->rollBack();return false;}
  $pdo->prepare('UPDATE recordatorios SET titulo=?,fecha=?,notas=?,realizado=?,fecha_fin=?,inicio_utc=?,fin_utc=?,ubicacion_evento=? WHERE id=? AND usuario_id=?')->execute(array_merge($after,[$id,$uid]));
  $pdo->commit();return true;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
// A remote deletion is not a completion. Verify the local snapshot and remove
// the record and its link atomically, retaining its audit history.
function gc_delete_local(PDO $pdo,int $uid,int $id,array $before): bool {
 $pdo->beginTransaction();
 try{
  $q=$pdo->prepare('SELECT * FROM recordatorios WHERE id=? AND usuario_id=? FOR UPDATE');$q->execute([$id,$uid]);$r=$q->fetch();
  if(!$r||gc_local($r)!==$before){$pdo->rollBack();return false;}
  management_audit($pdo,'recordatorios',$id,'delete_google',$r,null);
  $pdo->prepare('DELETE FROM recordatorios WHERE id=? AND usuario_id=?')->execute([$id,$uid]);
  $pdo->prepare('DELETE FROM google_calendar_links WHERE usuario_id=? AND reminder_id=?')->execute([$uid,$id]);
  $pdo->commit();return true;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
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
 if(!calendar_schedule_ready($pdo))throw new RuntimeException('Actualiza los horarios desde Calendario y avisos antes de sincronizar.');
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
  if(gc_live($r)&&(isset($r['recurrence'])||isset($r['recurringEventId'])||!empty($r['attendees'])||!empty($r['locked'])||($r['eventType']??'default')!=='default'))continue;
  if($v[3]){
   if(gc_live($r))gc_remove($token,$base,$rid);
   $pdo->prepare('DELETE FROM google_calendar_links WHERE usuario_id=? AND reminder_id=?')->execute([$uid,$id]);continue;
  }
  if($link&&!gc_live($r)&&gc_local_matches($v,$link)){
   // If the event was missing from the list, confirm it directly before deleting locally.
   if($r===null){
    try{$r=gc_api($token,$base.'/'.rawurlencode($rid));}
    catch(RuntimeException $e){if(!in_array($e->getCode(),[404,410],true))throw $e;}
   }
   if(!gc_live($r)){gc_delete_local($pdo,$uid,(int)$id,$v);continue;}
   if(isset($r['recurrence'])||isset($r['recurringEventId'])||!empty($r['attendees'])||!empty($r['locked'])||($r['eventType']??'default')!=='default')continue;
  }
  if(!gc_live($r)){$r=gc_api($token,$base,'POST',gc_payload($v,'reminder:'.$id));$rid=$r['id'];}
  else{
   // Old links contain only a date hash; hydrate Google timing before creating v2 hashes.
   if(isset($r['recurrence'])||isset($r['recurringEventId'])||!empty($r['attendees'])||!empty($r['locked'])||($r['eventType']??'default')!=='default')continue;
   $rv=gc_remote($r);$legacy=$link&&!str_starts_with($link['local_hash'],'v2');
   if($link&&gc_local_matches($v,$link)&&($legacy||gc_state_hash($rv)!==$link['remote_hash'])){
    $new=gc_clip($rv);
    if($new!==$v&&!gc_update_local($pdo,$uid,(int)$id,$v,$new))continue;$v=$new;
   }elseif(!$link||!gc_local_matches($v,$link)){
    // If an old date-only record was edited locally, do not erase previously imported Google hours.
    if($legacy&&$v[4]===$v[1]&&$v[5]===null&&$v[7]===''&&$rv[1]===$v[1]){
     $merged=array_merge(array_slice($v,0,4),array_slice(gc_clip($rv),4));
     if($merged!==$v&&!gc_update_local($pdo,$uid,(int)$id,$v,$merged))continue;$v=$merged;
    }
    $payload=gc_payload($v,'reminder:'.$id);
    if(array_slice($rv,4,3)===array_slice($v,4,3)&&$rv[1]===$v[1])unset($payload['start'],$payload['end']);
    else if(($rv[5]===null)!==($v[5]===null)){
     $opposite=$v[5]===null?'dateTime':'date';$payload['start'][$opposite]=null;$payload['end'][$opposite]=null;
     if($v[5]===null){$payload['start']['timeZone']=null;$payload['end']['timeZone']=null;}
    }
    $r=gc_api($token,$base.'/'.rawurlencode($rid),'PATCH',$payload);
   }
  }
  $seen[$rid]=true;gc_save_link($pdo,$uid,(int)$id,$rid,$v,gc_remote($r));
 }
 foreach($links as $id=>$link){
  $rid=$link['event_id'];$seen[$rid]=true;if(isset($locals[$id]))continue;
  $r=$remote[$rid]??null;
  if($r===null){
   try{$r=gc_api($token,$base.'/'.rawurlencode($rid));}
   catch(RuntimeException $e){if(!in_array($e->getCode(),[404,410],true))throw $e;}
  }
  if(gc_live($r)){
   if(isset($r['recurrence'])||isset($r['recurringEventId'])||!empty($r['attendees'])||!empty($r['locked'])||($r['eventType']??'default')!=='default')continue;
   gc_remove($token,$base,$rid);
  }
  $pdo->prepare('DELETE FROM google_calendar_links WHERE usuario_id=? AND reminder_id=?')->execute([$uid,$id]);
 }
 // Import simple Google events with full timing; recurring series are excluded.
 foreach($remote as $rid=>$r){
  if(isset($seen[$rid])||!gc_live($r)||isset($r['recurrence'])||isset($r['recurringEventId'])||!empty($r['attendees'])||!empty($r['locked'])||($r['eventType']??'default')!=='default'||isset($r['extendedProperties']['private']['appAlquileres']))continue;
  $v=gc_clip(gc_remote($r));
  $pdo->beginTransaction();try{$pdo->prepare('INSERT INTO recordatorios(titulo,fecha,notas,realizado,fecha_fin,inicio_utc,fin_utc,ubicacion_evento,usuario_id) VALUES(?,?,?,?,?,?,?,?,?)')->execute(array_merge($v,[$uid]));gc_save_link($pdo,$uid,(int)$pdo->lastInsertId(),$rid,$v,gc_remote($r));$pdo->commit();}catch(Throwable $e){$pdo->rollBack();throw $e;}
 }
 // Generated notices remain authoritative in the rental application; no personal/financial detail exported.
 $from=date('Y-m-d',strtotime('-1 year'));$to=date('Y-m-d',strtotime('+2 years'));$desired=[];
 foreach(calendar_events($pdo,$from,$to) as $r){if($r['type']==='RECORDATORIO')continue;$key='auto:'.gc_hash([$r['type'],$r['date'],$r['url'],$r['label'],$r['detail']]);$desired[$key]=[$r['type']==='MANTENIMIENTO'?'Mantenimiento pendiente':$r['label'],$r['date'],'Consulta el detalle en APP Alquileres.',0];}
 foreach($remote as $rid=>$r){$key=$r['extendedProperties']['private']['appAlquileres']??'';if(!str_starts_with($key,'auto:')||!gc_live($r))continue;
  if(!isset($desired[$key])){gc_remove($token,$base,$rid);continue;}
  $v=$desired[$key];if(gc_remote($r)!==array_merge($v,[$v[1],null,null,''])||!isset($r['start']['date'])){$payload=gc_payload($v,$key);if(isset($r['start']['dateTime'])){foreach(['start','end'] as $side){$payload[$side]['dateTime']=null;$payload[$side]['timeZone']=null;}}gc_api($token,$base.'/'.rawurlencode($rid),'PATCH',$payload);}unset($desired[$key]);
 }
 foreach($desired as $key=>$v)gc_api($token,$base,'POST',gc_payload($v,$key));
 $pdo->prepare('UPDATE google_calendar_connections SET last_sync=NOW(),last_error=NULL WHERE usuario_id=?')->execute([$uid]);
 return true;
 }catch(Throwable $e){$pdo->prepare('UPDATE google_calendar_connections SET last_error=? WHERE usuario_id=?')->execute([$e instanceof PDOException?'Error de base de datos.':'No se pudo sincronizar. Revisa la autorización y la conexión.', $uid]);throw $e;}
 finally{gc_unlock($pdo,$uid);}
}
