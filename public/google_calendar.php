<?php
require __DIR__.'/../app/bootstrap.php';require_login();require_once __DIR__.'/../app/google_calendar_setup.php';require_once __DIR__.'/../app/google_calendar_interval.php';
if(!management_can_edit()){http_response_code(403);exit('Sin permiso.');}
$uid=management_actor();
// Automatic synchronization is authenticated, CSRF protected and rate limited.
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='auto_sync'){
 verify_csrf();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
 $pending=!empty($_SESSION['gc_sync_pending']);
 $seconds=gc_interval_seconds($pdo,$uid);
 $minimum=($_POST['interval']??'')==='calendar'?$seconds:max(60,$seconds);
 $last=(int)($_SESSION['gc_auto_attempt']??0);
 if(!$pending&&time()-$last<$minimum){echo json_encode(['ok'=>true,'status'=>'throttled','interval'=>$seconds]);exit;}
 $_SESSION['gc_auto_attempt']=time();unset($_SESSION['gc_sync_pending']);session_write_close();
 try{
  if(!gc_ready($pdo)||!gc_runtime_ready()||!($c=gc_connection($pdo,$uid))||!$c['enabled']){echo json_encode(['ok'=>true,'status'=>'disabled','interval'=>$seconds]);exit;}
  $ran=gc_sync($pdo,$uid,$pending?0:$minimum);
  $c=gc_connection($pdo,$uid);
  echo json_encode(['ok'=>true,'status'=>$ran?'synced':'recent','last_sync'=>$c['last_sync']??null,'last_error'=>$c['last_error']??null,'interval'=>$seconds],JSON_UNESCAPED_UNICODE);
 }catch(Throwable $e){http_response_code(503);echo json_encode(['ok'=>false,'status'=>'retry','message'=>$e instanceof PDOException?'No se pudo sincronizar.':$e->getMessage()],JSON_UNESCAPED_UNICODE);}
 exit;
}
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  if(($_POST['action']??'')==='save_interval'){
   if(!gc_ready($pdo)||!gc_connection($pdo,$uid))throw new RuntimeException('Vincula primero tu calendario.');
   gc_interval_save($pdo,$uid,$_POST['sync_interval']??null);
   management_redirect('calendario.php?tab=google','Intervalo de sincronización guardado.');
  }
  if(($_POST['action']??'')==='service_connect'){
   $name=gc_connect_service($pdo,$uid,$_POST,$_FILES['service_json']??[]);
   $_SESSION['gc_sync_pending']=true;management_redirect('calendario.php?tab=google','Calendario «'.$name.'» conectado. La sincronización comienza automáticamente.');
  }
  if(($_POST['action']??'')==='prepare'){gc_prepare_schema($pdo);management_redirect('calendario.php?tab=google','Base de datos preparada.');}
  if(($_POST['action']??'')==='configure'){gc_store_config($pdo,$_POST);management_redirect('calendario.php?tab=google','Configuración guardada. Ya puedes conectar tu cuenta si las extensiones PHP están activas.');}
 }
 if(!gc_ready($pdo)||!gc_runtime_ready())throw new RuntimeException('Google Calendar todavía no está configurado.');
 $cfg=gc_config();
 if(isset($_GET['code'])||isset($_GET['error'])){
  if(!gc_configured())throw new RuntimeException('OAuth no está configurado.');
  $state=$_SESSION['gc_state']??null;unset($_SESSION['gc_state']);
  if(!is_array($state)||$state['uid']!==$uid||$state['expires']<time()||!is_string($_GET['state']??null)||!hash_equals($state['state'],$_GET['state']))throw new RuntimeException('Autorización caducada.');
  if(isset($_GET['error'])||!is_string($_GET['code']??null))throw new RuntimeException('Autorización cancelada.');
  gc_lock($pdo,$uid);try{
  $t=gc_token(['grant_type'=>'authorization_code','code'=>$_GET['code'],'redirect_uri'=>$cfg['redirect_uri'],'code_verifier'=>$state['verifier']]);
  if(empty($t['refresh_token'])||empty($t['access_token']))throw new RuntimeException('Google no entregó acceso permanente.');
  $old=gc_connection($pdo,$uid);
  if($old){gc_api($t['access_token'],'calendars/'.rawurlencode($old['calendar_id']));$pdo->prepare('UPDATE google_calendar_connections SET refresh_secret=?,enabled=1,last_error=NULL WHERE usuario_id=?')->execute([gc_secret($t['refresh_token']),$uid]);}
  else{$cal=gc_api($t['access_token'],'calendars','POST',['summary'=>'APP Alquileres','timeZone'=>date_default_timezone_get()]);
  $pdo->prepare('INSERT INTO google_calendar_connections(usuario_id,calendar_id,refresh_secret) VALUES(?,?,?)')->execute([$uid,$cal['id'],gc_secret($t['refresh_token'])]);}
  }finally{gc_unlock($pdo,$uid);}
  $_SESSION['gc_sync_pending']=true;management_redirect('calendario.php?tab=google','Google Calendar conectado. La sincronización comienza automáticamente.');
 }
 if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: calendario.php?tab=google');exit;}
 verify_csrf();$action=$_POST['action']??'';
 if($action==='connect'){
  if(!gc_configured())throw new RuntimeException('OAuth no está configurado.');
  $state=bin2hex(random_bytes(32));$verifier=bin2hex(random_bytes(48));$_SESSION['gc_state']=['uid'=>$uid,'state'=>$state,'verifier'=>$verifier,'expires'=>time()+600];
  $params=['client_id'=>$cfg['client_id'],'redirect_uri'=>$cfg['redirect_uri'],'response_type'=>'code','scope'=>'https://www.googleapis.com/auth/calendar.app.created','access_type'=>'offline','prompt'=>'consent','state'=>$state,'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),'code_challenge_method'=>'S256'];
  header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params));exit;
 }
 if($action==='sync'){gc_sync($pdo,$uid);management_redirect('calendario.php?tab=google','Sincronización completada.');}
 if($action==='disconnect'){
  gc_lock($pdo,$uid);try{$pdo->prepare("UPDATE google_calendar_connections SET enabled=0,refresh_secret='' WHERE usuario_id=?")->execute([$uid]);}finally{gc_unlock($pdo,$uid);}
  management_redirect('calendario.php?tab=google','Sincronización desactivada. Se conservan los eventos y sus vínculos.');
 }
 throw new RuntimeException('Acción no válida.');
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();management_redirect('calendario.php?tab=google',$e instanceof PDOException?'No se pudo guardar la sincronización.':$e->getMessage());}
