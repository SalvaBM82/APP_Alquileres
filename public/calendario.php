<?php
require __DIR__.'/../app/bootstrap.php';require_login();require_once __DIR__.'/../app/calendar.php';require_once __DIR__.'/../app/google_calendar.php';
$ready=management_ready($pdo);$manage=management_can_edit();$error='';$month=economy_month_param($_GET['mes']??null,date('Y-m'));$first=new DateTimeImmutable($month.'-01');$from=$first->format('Y-m-d');$to=$first->modify('last day of this month')->format('Y-m-d');$today=date('Y-m-d');
require_once __DIR__.'/../app/tabs.php';
$tabs=[];foreach(['calendario'=>'Calendario','avisos'=>'Avisos pendientes','agenda'=>'Agenda del mes','recordatorios'=>'Recordatorios','google'=>'Google Calendar'] as $key=>$label)$tabs[$key]=[$label,'calendario.php?'.http_build_query(['mes'=>$month,'tab'=>$key])];
$tab=app_tab($tabs,'calendario');
$showCompleted=($_GET['realizados']??'')==='1';
$returnUrl='calendario.php?'.http_build_query(['mes'=>$month,'tab'=>$tab]+($showCompleted?['realizados'=>1]:[]));
$scheduleReady=$ready&&calendar_schedule_ready($pdo);
if($ready&&$_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='prepare_schedule'){
 verify_csrf();try{calendar_prepare_schedule($pdo);$_SESSION['gc_sync_pending']=true;management_redirect('calendario.php?mes='.$month.'&tab='.$tab,'Calendario actualizado. Horarios disponibles.');}
 catch(Throwable $e){$error=$e instanceof PDOException?'No se pudo actualizar la base de datos.':$e->getMessage();}
}
if($ready&&$scheduleReady&&$_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')!=='prepare_schedule'){
 verify_csrf();try{if(!$manage)throw new RuntimeException('Sin permiso.');$pdo->beginTransaction();$action=$_POST['action']??'';$id=(int)($_POST['id']??0);$old=$id?management_row($pdo,'recordatorios',$id,true):null;
 if($action==='save'){
  $title=management_text($_POST['titulo']??'',160,'título',true);$notes=management_text($_POST['notas']??'',10000,'notas');
  [$date,$end,$startUtc,$endUtc,$place]=calendar_schedule_form($_POST,$old);
  $fields=[$title,$date,$notes,$end,$startUtc,$endUtc,$place];
  if($id)$pdo->prepare('UPDATE recordatorios SET titulo=?,fecha=?,notas=?,fecha_fin=?,inicio_utc=?,fin_utc=?,ubicacion_evento=? WHERE id=?')->execute(array_merge($fields,[$id]));
  else{$pdo->prepare('INSERT INTO recordatorios(titulo,fecha,notas,fecha_fin,inicio_utc,fin_utc,ubicacion_evento,usuario_id) VALUES(?,?,?,?,?,?,?,?)')->execute(array_merge($fields,[management_actor()]));$id=(int)$pdo->lastInsertId();}
  }elseif($action==='toggle'&&$old)$pdo->prepare('UPDATE recordatorios SET realizado=? WHERE id=?')->execute([$old['realizado']?0:1,$id]);
 elseif($action==='delete'&&$old){
  // Keep the Google link until the remote deletion has succeeded.
  $pdo->prepare('DELETE FROM recordatorios WHERE id=?')->execute([$id]);
 }
 else throw new RuntimeException('Acción no válida.');
 management_audit($pdo,'recordatorios',$id,$action,$old,$action==='delete'?null:management_row($pdo,'recordatorios',$id));$pdo->commit();$_SESSION['gc_sync_pending']=true;management_redirect($returnUrl,$action==='delete'?'Recordatorio eliminado.':'Recordatorio actualizado.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof PDOException?'No se pudo guardar.':$e->getMessage();}
}
if(!$ready){if(isset($_GET['gc_revision'])){http_response_code(503);exit;}management_head('Calendario y avisos','calendario','Vencimientos, contratos, mantenimiento y recordatorios.');management_message($error);if(!$ready){management_migration_notice();management_end();exit;}}
$events=calendar_events($pdo,$from,$to);$late=calendar_events($pdo,$today,$today,0,0,true);$late=array_values(array_filter($late,fn($r)=>$r['late']&&$r['date']<$today));$byDay=[];foreach($events as $r){
 $day=max($from,$r['date']);$last=min($to,$r['date_end']??$r['date']);
 while($day<=$last){$copy=$r;if($day!==($r['date_start']??$r['date']))$copy['clock']='';$byDay[(int)substr($day,8,2)][]=$copy;$day=(new DateTimeImmutable($day))->modify('+1 day')->format('Y-m-d');}
}
$reminders=$pdo->query('SELECT * FROM recordatorios ORDER BY realizado,fecha,id')->fetchAll();
$visibleReminders=$showCompleted?$reminders:array_values(array_filter($reminders,static fn($r)=>!(int)$r['realizado']));
$completedCount=count($reminders)-count(array_filter($reminders,static fn($r)=>!(int)$r['realizado']));
 // Compare only the data used by the current view, independent of fetch ordering.
 $revisionRows=$tab==='recordatorios'?$reminders:array_merge($tab==='avisos'?$late:$events,$reminders);
 $revisionParts=array_map(static fn($r)=>hash('sha256',serialize($r)),$revisionRows);sort($revisionParts,SORT_STRING);
 $revision=hash('sha256',serialize([$month,$tab,$today,$revisionParts]));
 if(isset($_GET['gc_revision'])&&$_SERVER['REQUEST_METHOD']==='GET'){
  header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
  echo json_encode(['revision'=>$revision]);exit;
 }
 management_head('Calendario y avisos','calendario','Vencimientos, contratos, mantenimiento y recordatorios.');management_message($error);

?>
<?php render_app_tabs($tabs,$tab,'Calendario y avisos');?>
<?php if(!$scheduleReady):?><section class="panel"><h2>Actualizar calendario</h2><p>Prepara los campos de horarios y ubicación. Los recordatorios anteriores se conservan; Google podrá recuperar sus horarios en la siguiente sincronización.</p><?php if((current_user()['rol']??'')==='ADMIN'):?><form method="post" class="actions"><?php management_csrf();?><button class="btn primary" name="action" value="prepare_schedule">Actualizar calendario</button></form><?php else:?><p class="muted">Un administrador debe realizar la actualización.</p><?php endif;?></section><?php endif;?>
<?php if($tab!=='google'):?><span hidden data-gc-calendar-revision="<?=e($revision)?>" data-gc-refresh-url="<?=e('calendario.php?'.http_build_query(['mes'=>$month,'tab'=>$tab,'gc_revision'=>1]+($showCompleted?['realizados'=>1]:[])))?>"></span><?php endif;?>
<?php if($tab!=='google'):?><section class="panel"><div class="page-head"><h2>Periodo de consulta</h2><div class="actions"><a class="btn outline" href="calendario.php?mes=<?=$first->modify('-1 month')->format('Y-m')?>&amp;tab=<?=e($tab)?>">←</a><form method="get" class="actions"><input type="hidden" name="tab" value="<?=e($tab)?>"><input type="month" name="mes" value="<?=e($month)?>" required><button class="btn outline">Consultar</button></form><a class="btn outline" href="calendario.php?mes=<?=$first->modify('+1 month')->format('Y-m')?>&amp;tab=<?=e($tab)?>">→</a><?php if($manage&&$scheduleReady):?><button type="button" class="btn primary" data-calendar-new>Recordatorio</button><?php endif;?></div></div></section><?php endif;?><?php if($tab==='calendario'):?><section class="panel"><h2>Vencimientos y citas</h2>
<?php if($manage&&$scheduleReady):?><p class="muted">Doble clic en un día para crear una cita. Pulsa sobre una cita para editarla. También puedes pulsar el número del día para añadir una.</p><?php endif;?>
<style>
.calendar-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px}
.calendar-cell{min-height:84px;border:1px solid var(--line);border-radius:6px;padding:7px;overflow-wrap:anywhere;min-width:0}
.calendar-cell.today{border:2px solid var(--blue)}
.calendar-cell[data-calendar-date]{cursor:pointer}
.calendar-cell[data-calendar-date]:hover{border-color:var(--blue)}
.calendar-grid .calendar-day-button{display:inline-block;width:auto;min-width:0;min-height:0;padding:2px 6px;margin:-2px -6px 1px;border:0;border-radius:4px;background:transparent;color:inherit;font:inherit;font-weight:700;line-height:1.4;cursor:pointer}
.calendar-grid .calendar-day-button:hover{background:var(--line)}
.calendar-cell .calendar-entry{display:block;width:100%;min-width:0;min-height:0;text-align:left;font:inherit;font-size:12px;line-height:1.4;background:var(--line);color:var(--ink);border:0;padding:4px;margin-top:3px;border-radius:4px;overflow-wrap:anywhere;white-space:normal;cursor:pointer}
.calendar-cell .calendar-entry:hover{outline:1px solid var(--blue)}
.calendar-cell .calendar-entry.late{color:var(--red)}
button.mobile-agenda-entry{width:100%;text-align:left;color:inherit;font:inherit;cursor:pointer}
@media(max-width:700px){.calendar-cell{min-height:44px;padding:3px}.calendar-cell .calendar-entry{font-size:0}.calendar-cell .calendar-entry:before{content:'•';font-size:14px}}
</style>
<div class="calendar-grid">
<?php foreach(['Lun','Mar','Mié','Jue','Vie','Sáb','Dom'] as $day):?><strong><?=e($day)?></strong><?php endforeach;
for($i=1;$i<(int)$first->format('N');$i++):?><div></div><?php endfor;
for($day=1;$day<=(int)$first->format('t');$day++):$date=$month.'-'.str_pad((string)$day,2,'0',STR_PAD_LEFT);?>
<div class="calendar-cell <?=$date===$today?'today':''?>" <?php if($manage&&$scheduleReady):?>data-calendar-date="<?=e($date)?>"<?php endif;?>>
 <?php if($manage&&$scheduleReady):?><button type="button" class="calendar-day-button" data-calendar-new="<?=e($date)?>" aria-label="<?=e('Añadir recordatorio el '.$date)?>" title="Añadir recordatorio"><?=$day?></button><?php else:?><strong><?=$day?></strong><?php endif;?>
 <?php foreach($byDay[$day]??[] as $r):$label=(!empty($r['clock'])?$r['clock'].' ':'').$r['label'];?>
 <?php if($manage&&$scheduleReady&&!empty($r['reminder_id'])):?>
 <button type="button" class="calendar-entry <?=$r['late']?'late':''?>" data-mgmt-open="reminder-<?=(int)$r['reminder_id']?>" title="<?=e($r['detail'])?>" aria-label="<?=e('Editar '.$label)?>"><?=e($label)?></button>
 <?php else:?><a class="calendar-entry <?=$r['late']?'late':''?>" href="<?=e($r['url'])?>" title="<?=e($r['detail'])?>"><?=e($label)?></a><?php endif;?>
 <?php endforeach;?>
</div><?php endfor;?></div>
<div class="mobile-calendar-agenda"><h3>Agenda del mes</h3>
<?php foreach($events as $r):$editable=$manage&&$scheduleReady&&!empty($r['reminder_id']);?>
<?php if($editable):?><button type="button" class="mobile-agenda-entry <?=$r['late']?'late':''?>" data-mgmt-open="reminder-<?=(int)$r['reminder_id']?>"><?php else:?><a class="mobile-agenda-entry <?=$r['late']?'late':''?>" href="<?=e($r['url'])?>"><?php endif;?>
<small><?=e($r['date'].(!empty($r['clock'])?' · '.$r['clock']:''))?></small><strong><?=e($r['label'])?></strong><small><?=e($r['detail'])?></small>
<?php if($editable):?></button><?php else:?></a><?php endif;endforeach;if(!$events):?><p class="muted">No hay acontecimientos en este mes.</p><?php endif;?></div><p class="muted mgmt-note">Los vencimientos económicos se calculan solo para cargos clasificados y vinculados a un contrato. Las aplicaciones actuales reducen el saldo; revisa ingresos sin asignar antes de considerar un impago confirmado. Los vencimientos de días 29–31 se ajustan al último día del mes.</p></section>
<?php elseif($tab==='avisos'||$tab==='agenda'):$title=$tab==='avisos'?'Avisos anteriores pendientes':'Agenda del mes';$rows=$tab==='avisos'?$late:$events;?><section class="panel"><h2><?=e($title)?></h2><div class="table-wrap"><table><thead><tr><th>Fecha</th><th>Aviso</th><th>Detalle</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td class="<?=$r['late']?'red':''?>"><?=e($r['date'])?></td><td><?php if($manage&&$scheduleReady&&!empty($r['reminder_id'])):?><button type="button" class="btn outline" data-mgmt-open="reminder-<?=(int)$r['reminder_id']?>"><?=e($r['label'])?></button><?php else:?><a href="<?=e($r['url'])?>"><?=e($r['label'])?></a><?php endif;?></td><td><?=e($r['detail'])?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="3">No hay avisos.</td></tr><?php endif;?></tbody></table></div></section>
<?php elseif($tab==='google'):require __DIR__.'/../app/google_calendar_view.php';?>
<?php elseif($tab==='recordatorios'):?><section class="panel" id="recordatorios"><div class="page-head"><h2>Recordatorios manuales</h2><a class="btn outline" href="<?=e('calendario.php?'.http_build_query(['mes'=>$month,'tab'=>'recordatorios']+(!$showCompleted?['realizados'=>1]:[])))?>"><?=$showCompleted?'Ocultar realizados':'Mostrar realizados ('.$completedCount.')'?></a></div><p class="muted">Úsalos también para devoluciones de fianza u otras fechas acordadas que no tienen un vencimiento automático.</p><div class="table-wrap"><table><thead><tr><th>Fecha</th><th>Recordatorio</th><th>Estado</th><th>Acciones</th></tr></thead><tbody><?php foreach($visibleReminders as $r):?><tr><td><?=e(calendar_reminder_when($r))?></td><td><?=e($r['titulo'])?><br><small><?=e(implode(' · ',array_filter([$r['ubicacion_evento']??'',$r['notas']??''])))?></small></td><td><?=$r['realizado']?'Realizado':'Pendiente'?></td><td><?php if($manage&&$scheduleReady):?><button class="btn outline" type="button" data-mgmt-open="reminder-<?=$r['id']?>">Editar</button><form method="post" class="actions"><?php management_csrf();?><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn outline" name="action" value="toggle"><?=$r['realizado']?'Reabrir':'Completar'?></button></form><form method="post" class="actions" onsubmit="return confirm('¿Eliminar este recordatorio? Si está vinculado, también se eliminará de Google Calendar.')"><?php management_csrf();?><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn outline" name="action" value="delete" title="Eliminar recordatorio">Eliminar</button></form><?php endif;?></td></tr><?php endforeach;if(!$visibleReminders):?><tr><td colspan="4">No hay recordatorios <?=$showCompleted?'':'pendientes'?>.</td></tr><?php endif;?></tbody></table></div></section>
<?php endif;?>
<?php if($manage&&$scheduleReady):foreach(array_merge([['id'=>0,'fecha'=>$month===date('Y-m')?$today:$from]],$reminders) as $r):
 $allDay=empty($r['inicio_utc']);$startLocal=$allDay?null:calendar_local_instant($r['inicio_utc']);$endLocal=$allDay?null:calendar_local_instant($r['fin_utc']);
?>
<dialog class="mgmt" id="reminder-<?=$r['id']?>"><h2><?=$r['id']?'Editar recordatorio':'Nuevo recordatorio'?></h2>
<form method="post" class="form-grid" data-calendar-schedule>
<?php management_csrf();?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=$r['id']?>">
<div class="full"><label>Título</label><input name="titulo" maxlength="160" required value="<?=e($r['titulo']??'')?>"></div>
<div class="full"><label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="todo_dia" value="1" <?=$allDay?'checked':''?>><span>Todo el día</span></label></div>
<div><label>Fecha de inicio</label><input type="date" name="fecha" required value="<?=e($r['fecha'])?>"></div>
<div><label>Fecha de finalización</label><input type="date" name="fecha_fin" required value="<?=e($endLocal?$endLocal->format('Y-m-d'):($r['fecha_fin']??$r['fecha']))?>"></div>
<div data-time-field <?=$allDay?'hidden':''?>><label>Hora de inicio</label><input type="time" step="1" name="hora_inicio" value="<?=e($startLocal?$startLocal->format('H:i:s'):'09:00')?>" <?=$allDay?'disabled':'required'?>></div>
<div data-time-field <?=$allDay?'hidden':''?>><label>Hora de finalización</label><input type="time" step="1" name="hora_fin" value="<?=e($endLocal?$endLocal->format('H:i:s'):'10:00')?>" <?=$allDay?'disabled':'required'?>></div>
<div class="full"><label>Ubicación (opcional)</label><input name="ubicacion_evento" maxlength="500" value="<?=e($r['ubicacion_evento']??'')?>"></div>
<div class="full"><label>Notas</label><textarea name="notas"><?=e($r['notas']??'')?></textarea></div>
<div class="full"><small class="muted">Zona horaria: <?=e(date_default_timezone_get())?></small></div>
<div class="full actions"><button class="btn primary">Guardar</button><button type="button" class="btn outline" data-mgmt-close>Cancelar</button></div></form><?php if($r['id']):?><form method="post" class="actions" onsubmit="return confirm('¿Eliminar este recordatorio? Si está vinculado, también se eliminará de Google Calendar.')"><?php management_csrf();?><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn outline" name="action" value="delete">Eliminar recordatorio</button></form><?php endif;?></dialog>
<?php endforeach;?>
<script>
document.querySelectorAll('[data-calendar-schedule]').forEach(form=>{
 const all=form.elements.todo_dia,start=form.elements.fecha,end=form.elements.fecha_fin;
 const update=()=>{form.querySelectorAll('[data-time-field]').forEach(box=>{box.hidden=all.checked;const input=box.querySelector('input');input.disabled=all.checked;input.required=!all.checked;});};
 all.addEventListener('change',update);start.addEventListener('change',()=>{if(end.value<start.value)end.value=start.value;end.min=start.value;});end.min=start.value;update();
});

const newReminder=document.getElementById('reminder-0');
if(newReminder){
 const form=newReminder.querySelector('form');
 function openNewReminder(date){
  if(newReminder.open||document.querySelector('dialog[open]'))return;
  form.reset();
  const start=form.elements.fecha,end=form.elements.fecha_fin;
  const selected=date||start.defaultValue;
  start.value=selected;end.value=selected;
  start.dispatchEvent(new Event('change'));
  form.elements.todo_dia.dispatchEvent(new Event('change'));
  newReminder.showModal();
 }
 document.querySelectorAll('[data-calendar-new]').forEach(button=>button.addEventListener('click',()=>openNewReminder(button.dataset.calendarNew)));
 document.querySelectorAll('[data-calendar-date]').forEach(cell=>cell.addEventListener('dblclick',event=>{
  if(event.target.closest('button,a,input,select,textarea,[data-mgmt-open]'))return;
  openNewReminder(cell.dataset.calendarDate);
 }));
}
</script>
<?php endif;management_end();?>
