<?php
declare(strict_types=1);
require __DIR__.'/../app/google_calendar.php';
date_default_timezone_set('Europe/Madrid');
function eq($a,$b): void {if($a!==$b)throw new RuntimeException(var_export([$a,$b],true));}
$old=['titulo'=>'Visita','fecha'=>'2026-12-03','notas'=>'','realizado'=>0];
$v=gc_local($old);eq($v,['Visita','2026-12-03','',0,'2026-12-03',null,null,'']);
eq(gc_payload($v,'reminder:1')['end'],['date'=>'2026-12-04']);
$r=['summary'=>'Visita','location'=>'Piso','start'=>['dateTime'=>'2026-12-03T22:00:00+01:00'],'end'=>['dateTime'=>'2026-12-04T00:00:00+01:00']];
$rv=gc_remote($r);eq($rv,['Visita','2026-12-03','',0,'2026-12-03','2026-12-03 21:00:00','2026-12-03 23:00:00','Piso']);
eq(gc_payload($rv,'reminder:1')['end']['dateTime'],'2026-12-04T00:00:00+01:00');
eq(gc_remote(['summary'=>'Visita','start'=>['date'=>'2026-12-03'],'end'=>['date'=>'2026-12-06']])[4],'2026-12-05');
eq(gc_local_matches($v,['local_hash'=>gc_hash(array_slice($v,0,4))]),true);
eq(gc_local_matches($rv,['local_hash'=>gc_state_hash($rv)]),true);
echo "OK\n";
