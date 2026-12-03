<?php
declare(strict_types=1);
// fecha/fecha_fin are inclusive calendar days; timed instants are stored in UTC.
function calendar_schedule_columns(PDO $pdo): array {
 $q=$pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='recordatorios'");
 return $q->fetchAll(PDO::FETCH_COLUMN);
}
function calendar_schedule_ready(PDO $pdo): bool {
 return !array_diff(['fecha_fin','inicio_utc','fin_utc','ubicacion_evento'],calendar_schedule_columns($pdo));
}
function calendar_prepare_schedule(PDO $pdo): void {
 if(!management_can_edit()||(current_user()['rol']??'')!=='ADMIN')throw new RuntimeException('Solo un administrador puede actualizar el calendario.');
 $lock=$pdo->query("SELECT GET_LOCK('app_alquileres_calendar_schema',5)");if(!(int)$lock->fetchColumn())throw new RuntimeException('Hay otra actualización en curso.');
 try{
  $columns=calendar_schedule_columns($pdo);
  foreach(['fecha_fin'=>'DATE NULL','inicio_utc'=>'DATETIME NULL','fin_utc'=>'DATETIME NULL','ubicacion_evento'=>'VARCHAR(500) NULL'] as $name=>$type){
   if(!in_array($name,$columns,true))$pdo->exec('ALTER TABLE recordatorios ADD COLUMN '.$name.' '.$type);
  }
 }finally{$pdo->query("SELECT RELEASE_LOCK('app_alquileres_calendar_schema')");}
}
function calendar_zone(): DateTimeZone {return new DateTimeZone(date_default_timezone_get());}
function calendar_utc_zone(): DateTimeZone {return new DateTimeZone('UTC');}
function calendar_local_instant(string $utc): DateTimeImmutable {return (new DateTimeImmutable($utc,calendar_utc_zone()))->setTimezone(calendar_zone());}
function calendar_parse_local(string $date,$time,?string $previous=null): DateTimeImmutable {
 if(!is_string($time)||!preg_match('/^\d{2}:\d{2}(?::\d{2})?$/D',$time))throw new RuntimeException('Indica una hora válida.');
 if(strlen($time)===5)$time.=':00';
 $value=$date.' '.$time;
 if($previous!==null&&calendar_local_instant($previous)->format('Y-m-d H:i:s')===$value)return calendar_local_instant($previous);
 $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,calendar_zone());
 if(!$d||$d->format('Y-m-d H:i:s')!==$value)throw new RuntimeException('La hora no es válida en la zona horaria del calendario.');
 return $d;
}
function calendar_schedule_form(array $input,?array $old=null): array {
 $start=contracts_date($input['fecha']??null,true);$end=contracts_date($input['fecha_fin']??$start,true);
 $place=management_text($input['ubicacion_evento']??'',500,'ubicación');
 if($end<$start)throw new RuntimeException('La fecha de fin no puede ser anterior a la de inicio.');
 if(($input['todo_dia']??'')==='1')return [$start,$end,null,null,$place];
 $a=calendar_parse_local($start,$input['hora_inicio']??null,$old['inicio_utc']??null);
 $b=calendar_parse_local($end,$input['hora_fin']??null,$old['fin_utc']??null);
 if($b<=$a)throw new RuntimeException('La hora de fin debe ser posterior a la de inicio.');
 $last=$b->modify('-1 second')->format('Y-m-d');
 return [$start,$last,$a->setTimezone(calendar_utc_zone())->format('Y-m-d H:i:s'),$b->setTimezone(calendar_utc_zone())->format('Y-m-d H:i:s'),$place];
}
function calendar_reminder_schedule(array $r): array {
 return [(string)($r['fecha_fin']??$r['fecha']),$r['inicio_utc']??null,$r['fin_utc']??null,(string)($r['ubicacion_evento']??'')];
}
function calendar_reminder_when(array $r): string {
 if(!empty($r['inicio_utc'])&&!empty($r['fin_utc'])){
  $a=calendar_local_instant($r['inicio_utc']);$b=calendar_local_instant($r['fin_utc']);
  return $a->format('d/m/Y H:i').' – '.($a->format('Y-m-d')===$b->format('Y-m-d')?$b->format('H:i'):$b->format('d/m/Y H:i'));
 }
 $end=$r['fecha_fin']??$r['fecha'];return (new DateTimeImmutable($r['fecha']))->format('d/m/Y').($end!==$r['fecha']?' – '.(new DateTimeImmutable($end))->format('d/m/Y'):'').' · Todo el día';
}
