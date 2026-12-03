<?php
// The same editor is used by month, agenda and completed history.
$weekdays=['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
$monthNames=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$typeLabels=['COBRO'=>'Cobro','CONTRATO'=>'Contrato','MANTENIMIENTO'=>'Mantenimiento','RECORDATORIO'=>'Evento'];
$renderAgenda=static function(array $rows)use($weekdays,$monthNames,$typeLabels,$reminderMap,$manage,$scheduleReady,$today):void{
 usort($rows,static fn($a,$b)=>strcmp($a['date'],$b['date'])?:strcmp($a['clock']??'',$b['clock']??'')?:strcmp($a['label'],$b['label']));
 $groups=[];foreach($rows as $r)$groups[$r['date']][]=$r;
 foreach($groups as $date=>$items):$day=new DateTimeImmutable($date);?>
 <div class="agenda-day">
  <div class="agenda-date <?=$date===$today?'agenda-today':''?>">
   <time class="agenda-date-label" datetime="<?=e($date)?>"><strong class="agenda-day-number"><?=$day->format('j')?></strong><span class="agenda-date-text"><span class="agenda-weekday"><?=e($weekdays[(int)$day->format('N')-1])?></span><span class="agenda-month-year"><?=e($monthNames[(int)$day->format('n')-1].' '.$day->format('Y'))?></span></span></time>
   <?php if($date===$today):?><span class="agenda-today-label">Hoy</span><?php endif;?>
  </div>
  <div class="agenda-items">
  <?php foreach($items as $r):
   $rem=$reminderMap[$r['reminder_id']??0]??null;$editable=$rem&&$manage&&$scheduleReady;
   $done=$rem&&!empty($rem['realizado']);$when='Todo el día';$extra='';
   if($rem){
    if(!empty($rem['inicio_utc'])&&!empty($rem['fin_utc'])){
     $s=calendar_local_instant($rem['inicio_utc']);$end=calendar_local_instant($rem['fin_utc']);
     $when=$s->format('H:i').' – '.$end->format('H:i');
     if($s->format('Y-m-d')!==$end->format('Y-m-d'))$when=$s->format('d/m H:i').' – '.$end->format('d/m H:i');
    }elseif(($rem['fecha_fin']??$rem['fecha'])!==$rem['fecha'])$when='Hasta '.(new DateTimeImmutable($rem['fecha_fin']))->format('d/m/Y');
    $extra=implode(' · ',array_filter([$rem['ubicacion_evento']??'',$rem['notas']??'']));
   }else $extra=$r['detail'];
   $class='agenda-item agenda-'.strtolower($r['type']).($done?' agenda-done':'').($r['late']&&!$done?' agenda-late':'');
  ?>
   <?php if($editable):?><button type="button" class="<?=e($class)?>" data-mgmt-open="reminder-<?=(int)$rem['id']?>"><?php else:?><a class="<?=e($class)?>" href="<?=e($r['url'])?>"><?php endif;?>
    <span class="agenda-dot" aria-hidden="true"></span><span class="agenda-time"><?=e($when)?></span>
    <span class="agenda-main"><strong><?=e($r['label'])?></strong><?php if($extra!==''):?><small><?=e($extra)?></small><?php endif;?></span>
    <span class="agenda-kind"><?=e($done?'Realizado':($r['late']?'Vencido':($typeLabels[$r['type']]??'Evento')))?></span>
   <?php if($editable):?></button><?php else:?></a><?php endif;?>
  <?php endforeach;?>
  </div>
 </div>
 <?php endforeach;
};
?>
<style>
.agenda-filters{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0 18px}
.agenda-filters .active{background:var(--blue);color:#fff;border-color:var(--blue)}
.agenda-section-title{display:flex;align-items:center;gap:8px;margin:18px 0 6px}
.agenda-section-title small{font-weight:400}
.agenda-day{display:grid;grid-template-columns:190px minmax(0,1fr);border-top:1px solid var(--line);padding:14px 0;gap:14px}
.agenda-date{display:flex;align-items:flex-start;flex-direction:column;gap:6px;padding:5px 8px 5px 2px;min-width:0}
.agenda-date-label{display:grid;grid-template-columns:48px minmax(0,1fr);align-items:center;gap:10px;width:100%}
.agenda-day-number{font-size:34px;font-weight:700;line-height:1.1;text-align:center;font-variant-numeric:tabular-nums;letter-spacing:-.04em}
.agenda-date-text{display:flex;flex-direction:column;gap:2px;min-width:0}
.agenda-weekday{font-size:14px;font-weight:650;line-height:1.35;color:var(--ink)}
.agenda-month-year{font-size:12px;color:var(--muted);line-height:1.4;overflow-wrap:normal}
.agenda-today .agenda-day-number{background:var(--blue);color:#fff;border-radius:12px;padding:5px 0}
.agenda-today-label{margin-left:58px;color:var(--accent);font-size:12px;font-weight:650}
.agenda-items{min-width:0;padding:0 0 0 12px;border-left:1px solid var(--line)}
.agenda-items .agenda-item{display:grid;grid-template-columns:10px 145px minmax(0,1fr) auto;align-items:center;gap:12px;text-align:left;padding:11px 12px;width:100%;min-width:0;min-height:44px;border:0;border-radius:8px;background:transparent;color:var(--ink);font:inherit;text-decoration:none;cursor:pointer;white-space:normal;line-height:1.45}
.agenda-items .agenda-item:hover,.agenda-items .agenda-item:focus-visible{background:var(--surface-soft)}
.agenda-dot{width:9px;height:9px;border-radius:50%;background:#4285f4}.agenda-cobro .agenda-dot{background:#20a36f}.agenda-contrato .agenda-dot{background:#9665d6}.agenda-mantenimiento .agenda-dot{background:#d79636}.agenda-late .agenda-dot{background:#dc5555}.agenda-done .agenda-dot{background:#87929f}
.agenda-time{font-size:13px;font-variant-numeric:tabular-nums;color:var(--muted);line-height:1.45}
.agenda-kind{font-size:11px;font-weight:600;background:var(--surface-soft);border:1px solid var(--line);border-radius:6px;padding:3px 8px;color:var(--muted);white-space:nowrap;justify-self:end}
.agenda-late .agenda-kind{color:var(--red);font-weight:650}
.agenda-main{display:flex;flex-direction:column;align-items:flex-start;gap:3px;min-width:0;overflow-wrap:anywhere}
.agenda-main strong{font-size:14px;font-weight:650}.agenda-main small{color:var(--muted);font-size:12px}.agenda-done .agenda-main strong{text-decoration:line-through;color:var(--muted)}
.agenda-empty{display:flex;align-items:center;justify-content:center;flex-direction:column;gap:8px;text-align:center;padding:30px 16px;border:1px dashed var(--line);border-radius:10px;margin:12px 0;color:var(--muted)}
.agenda-empty svg{width:34px;height:34px;stroke:var(--muted);fill:none;stroke-width:1.5;stroke-linecap:round;stroke-linejoin:round}.agenda-empty strong{color:var(--ink);font-size:14px}.agenda-empty p{margin:0;font-size:13px}
@media(max-width:1000px){.agenda-day{grid-template-columns:160px minmax(0,1fr);gap:10px}.agenda-items .agenda-item{grid-template-columns:9px 110px minmax(0,1fr) auto;gap:8px}}
@media(max-width:700px){.agenda-day{grid-template-columns:1fr;gap:8px;padding:12px 0}.agenda-date{flex-direction:row;align-items:center;padding:0;gap:10px}.agenda-date-label{width:auto;grid-template-columns:42px auto;gap:8px}.agenda-day-number{font-size:28px}.agenda-today-label{margin:0}.agenda-items{padding:0;border-left:0}.agenda-items .agenda-item{grid-template-columns:9px minmax(0,1fr) auto;gap:4px 9px;padding:8px 4px}.agenda-time{grid-column:2;grid-row:1}.agenda-main{grid-column:2;grid-row:2}.agenda-kind{grid-column:3;grid-row:1/3;max-width:110px;white-space:normal;text-align:center}.agenda-dot{grid-row:1/3}}
</style>
<section class="panel" id="recordatorios"><div class="page-head"><div><h2>Agenda</h2><p class="muted">Citas y obligaciones organizadas por día y hora.</p></div></div>
<nav class="agenda-filters" aria-label="Filtrar agenda">
<?php foreach($filters as $key=>$label):?><a class="btn outline <?=$filter===$key?'active':''?>" href="<?=e('calendario.php?'.http_build_query(['mes'=>$month,'tab'=>'agenda','filtro'=>$key]))?>" <?=$filter===$key?'aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?>
</nav>
<?php if($agendaOverdue):?><h3 class="agenda-section-title">Pendientes vencidos <small class="muted">(<?=count($agendaOverdue)?>)</small></h3><?php $renderAgenda($agendaOverdue);endif;?>
<?php if($filter==='todos'):?><h3 class="agenda-section-title">Agenda del periodo</h3><?php elseif($filter==='eventos'):?><h3 class="agenda-section-title">Eventos pendientes · todos los periodos</h3><?php elseif($filter==='historial'):?><h3 class="agenda-section-title">Historial de eventos realizados</h3><?php endif;?>
<?php if($agendaRows):$renderAgenda($agendaRows);elseif(($filter==='vencidos'&&!$agendaOverdue)||$filter!=='vencidos'):?>
<div class="agenda-empty" role="status">
 <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18m-12 5 2 2 4-4"/></svg>
 <strong><?=e($filter==='vencidos'?'No hay avisos vencidos pendientes.':($filter==='historial'?'No hay eventos realizados.':'No hay eventos en esta vista.'))?></strong>
 <p><?=e($filter==='historial'?'Los eventos completados aparecerán aquí.':($filter==='vencidos'?'No tienes avisos atrasados.':($filter==='eventos'?'Los eventos pendientes aparecerán aquí.':'No hay citas ni vencimientos para mostrar en esta sección.')))?></p>
 <?php if($manage&&$scheduleReady&&in_array($filter,['todos','eventos'],true)):?><button type="button" class="btn outline" data-calendar-new>Nuevo evento</button><?php endif;?>
</div>
<?php endif;?>
</section>
