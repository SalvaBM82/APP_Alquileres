<?php
declare(strict_types=1);
require_once __DIR__.'/management.php';
require_once __DIR__.'/calendar_schedule.php';
function calendar_due(string $period,int $day,string $start,?string $exit): ?string {
 if(economy_month_param($period,'')==='')return null;
 $first=new DateTimeImmutable($period.'-01');$last=$first->modify('last day of this month')->format('Y-m-d');
 if($start>$last||($exit&&$exit<$first->format('Y-m-d')))return null;
 $date=$period.'-'.str_pad((string)min(max(1,$day),(int)$first->format('t')),2,'0',STR_PAD_LEFT);
 $date=max($date,$start);
 // El último mes no se presume exigible antes del vencimiento pactado.
 return $date;
}
function calendar_events(PDO $pdo,string $from,string $to,int $tenant=0,int $location=0,bool $overdue=false): array {
 if(!management_ready($pdo))return [];
 $events=[];$today=date('Y-m-d');
 $add=static function(string $date,string $type,string $label,string $detail,string $url,bool $late=false)use(&$events,$from,$to,$overdue,$today):void{
  if(($date>=$from&&$date<=$to)||($overdue&&$late&&$date<$today))$events[]=['date'=>$date,'type'=>$type,'label'=>$label,'detail'=>$detail,'url'=>$url,'late'=>$late];
 };
 if(contract_economy_ready($pdo)&&economy_ready($pdo)){
  $q=$pdo->prepare("SELECT c.id,c.inquilino_id,c.concepto,c.importe,c.aplicado,c.historico,c.periodo,k.id contrato_id,k.fecha_inicio,k.fecha_salida,k.dia_vencimiento,t.nombre,u.nombre unidad,u.ubicacion_id FROM (".economy_charge_sql().") c JOIN contrato_cargos cc ON cc.cargo_id=c.id JOIN contratos k ON k.id=cc.contrato_id JOIN inquilinos t ON t.id=c.inquilino_id JOIN unidades u ON u.id=k.unidad_id WHERE c.naturaleza='COBRAR' AND c.importe>c.aplicado+c.historico AND (?=0 OR c.inquilino_id=?) AND (?=0 OR u.ubicacion_id=?)");
  $q->execute([$tenant,$tenant,$location,$location]);$groups=[];
  foreach($q->fetchAll() as $c){
   $date=calendar_due($c['periodo'],(int)$c['dia_vencimiento'],$c['fecha_inicio'],$c['fecha_salida']);if(!$date)continue;
   $key=$c['contrato_id'].':'.$date;
   if(!isset($groups[$key]))$groups[$key]=['date'=>$date,'name'=>$c['nombre'],'unit'=>$c['unidad'],'id'=>(int)$c['contrato_id'],'amount'=>0,'count'=>0];
   $groups[$key]['amount']+=economy_charge_pending($c);$groups[$key]['count']++;
  }
  foreach($groups as $g)$add($g['date'],'COBRO',$g['date']<$today?'Saldo vencido por revisar':'Vencimiento de cobro',$g['name'].' · '.$g['unit'].' · '.economy_euro($g['amount']).' · '.$g['count'].' cargos','contrato_movimientos.php?id='.$g['id'],$g['date']<$today);
 }
 if(contracts_ready($pdo)){
  $q=$pdo->prepare(contracts_query().' WHERE (?=0 OR c.inquilino_id=?) AND (?=0 OR u.ubicacion_id=?)');$q->execute([$tenant,$tenant,$location,$location]);
  foreach($q->fetchAll() as $c){
   $label=$c['inquilino'].' · '.$c['unidad'];$url='contrato_movimientos.php?id='.$c['id'];
   $add($c['fecha_inicio'],'CONTRATO','Inicio de contrato',$label,$url);
   if($c['fecha_fin_prevista']&&!$c['fecha_salida'])$add($c['fecha_fin_prevista'],'CONTRATO','Fin previsto de contrato',$label.' · confirmar renovación o salida',$url,$c['fecha_fin_prevista']<$today);
   if($c['fecha_salida'])$add($c['fecha_salida'],'CONTRATO','Salida registrada',$label,$url);
  }
 }
 if(!$tenant){
  $q=$pdo->prepare("SELECT i.id,i.unidad_id,i.titulo,i.fecha_objetivo,i.prioridad,u.ubicacion_id,u.nombre FROM incidencias i JOIN unidades u ON u.id=i.unidad_id WHERE i.estado<>'RESUELTA' AND i.fecha_objetivo IS NOT NULL AND (?=0 OR u.ubicacion_id=?)");$q->execute([$location,$location]);
  foreach($q->fetchAll() as $r)$add($r['fecha_objetivo'],'MANTENIMIENTO','Incidencia · '.$r['titulo'],$r['nombre'].' · '.$r['prioridad'],'incidencias.php?unidad_id='.(int)$r['unidad_id'],$r['fecha_objetivo']<$today);
 }
 if(!$tenant&&!$location)foreach($pdo->query('SELECT * FROM recordatorios WHERE realizado=0 ORDER BY fecha,id')->fetchAll() as $r){
  $start=$r['fecha'];$end=$r['fecha_fin']??$start;$late=$end<$today;
  if($end<$from||$start>$to){if(!$overdue||!$late)continue;}
  $clock=!empty($r['inicio_utc'])?calendar_local_instant($r['inicio_utc'])->format('H:i'):'';
  $detail=calendar_reminder_when($r).(!empty($r['ubicacion_evento'])?' · '.$r['ubicacion_evento']:'').(!empty($r['notas'])?' · '.$r['notas']:'');
  $events[]=['date'=>$start<$from&&!($overdue&&$late)?$from:$start,'date_start'=>$start,'date_end'=>$end,'clock'=>$clock,'type'=>'RECORDATORIO','reminder_id'=>(int)$r['id'],'label'=>$r['titulo'],'detail'=>$detail,'url'=>'calendario.php?mes='.substr($start,0,7).'&tab=agenda&filtro=eventos#recordatorios','late'=>$late];
 }
 usort($events,static fn($a,$b)=>strcmp($a['date'],$b['date'])?:strcmp($a['clock']??'',$b['clock']??'')?:strcmp($a['type'],$b['type'])?:strcmp($a['label'],$b['label']));return $events;
}
