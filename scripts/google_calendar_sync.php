<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../app/bootstrap.php';require_once __DIR__.'/../app/google_calendar.php';
if(!gc_ready($pdo)||!gc_runtime_ready()){fwrite(STDERR,"Google Calendar no configurado.\n");exit(1);}
$ids=$pdo->query("SELECT g.usuario_id FROM google_calendar_connections g JOIN usuarios u ON u.id=g.usuario_id WHERE g.enabled=1 AND u.activo=1 AND u.rol IN ('ADMIN','GESTOR')")->fetchAll(PDO::FETCH_COLUMN);
$failed=false;
foreach($ids as $uid){try{$pdo->exec('SET @app_actor = '.(int)$uid);gc_sync($pdo,(int)$uid,55);echo "Usuario ".(int)$uid.": OK\n";}catch(Throwable $e){$failed=true;fwrite(STDERR,"Usuario ".(int)$uid.": error de sincronización\n");}}
exit($failed?1:0);
