<?php
// The same editor is used by month, agenda and completed history.
$weekdays=['lun','mar','mié','jue','vie','sáb','dom'];
$monthNames=['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
$typeLabels=['COBRO'=>'Cobro','CONTRATO'=>'Contrato','MANTENIMIENTO'=>'Mantenimiento','RECORDATORIO'=>'Evento'];
$renderAgenda=static function(array $rows)use($weekdays,$monthNames,$typeLabels,$reminderMap,$manage,$scheduleReady,$today):void{
 usort($rows,static fn($a,$b)=>strcmp($a['date'],$b['date'])?:strcmp($a['clock']??'',$b['clock']??'')?:strcmp($a['label'],$b['label']));
 $groups=[];foreach($rows as $r)$groups[$r['date']][]=$r;
 foreach($groups as $date=>$items):$day=new DateTimeImmutable($date);?>
 <div class="agenda-day">
  <div class="agenda-date <?=$date===$today?'agenda-today':''?>"><strong><?=$day->format('j')?></strong><small><?=e($monthNames[(int)$day->format('n')-1].', '.$weekdays[(int)$day->format('N')-1])?> <span><?=$day->format('Y')?></span></small><?php if($date===$today):?><small>Hoy</small><?php endif;?></div>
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
.agenda-day{display:grid;grid-template-columns:125px minmax(0,1fr);border-top:1px solid var(--line);padding:10px 0;gap:8px}
.agenda-date{display:flex;align-items:baseline;gap:7px;flex-wrap:wrap;align-content:start;padding:7px 4px}
.agenda-date strong{font-size:21px;font-weight:650;line-height:1}.agenda-date small{text-transform:uppercase;font-size:10px;opacity:.8}.agenda-date small span{display:block}
.agenda-today strong{color:var(--blue)}
.agenda-items{min-width:0}
.agenda-items .agenda-item{display:grid;grid-template-columns:10px minmax(115px,155px) minmax(0,1fr) auto;align-items:center;gap:12px;text-align:left;padding:8px 10px;width:100%;min-width:0;min-height:0;border:0;border-radius:6px;background:transparent;color:var(--ink);font:inherit;text-decoration:none;cursor:pointer;white-space:normal;line-height:1.45}
.agenda-items .agenda-item:hover,.agenda-items .agenda-item:focus-visible{background:var(--line)}
.agenda-dot{width:9px;height:9px;border-radius:50%;background:#4285f4}.agenda-cobro .agenda-dot{background:#20a36f}.agenda-contrato .agenda-dot{background:#9665d6}.agenda-mantenimiento .agenda-dot{background:#d79636}.agenda-late .agenda-dot{background:#dc5555}.agenda-done .agenda-dot{background:#87929f}
.agenda-time,.agenda-kind{font-size:12px}.agenda-kind{opacity:.8}.agenda-late .agenda-kind{color:var(--red);font-weight:600}.agenda-main{display:flex;flex-wrap:wrap;align-items:baseline;column-gap:8px;min-width:0;overflow-wrap:anywhere}.agenda-main strong{font-weight:600}.agenda-main small{opacity:.75}.agenda-done .agenda-main strong{text-decoration:line-through;opacity:.75}
@media(max-width:700px){.agenda-day{grid-template-columns:1fr;gap:0}.agenda-date{padding:5px 0}.agenda-date small span{display:inline}.agenda-items .agenda-item{grid-template-columns:9px minmax(0,1fr) auto;gap:4px 8px;padding:8px 4px}.agenda-time{grid-column:2}.agenda-main{grid-column:2;grid-row:2}.agenda-kind{grid-column:3;grid-row:1/3}.agenda-dot{grid-row:1/3}}
</style>
<section class="panel" id="recordatorios"><div class="page-head"><div><h2>Agenda</h2><p class="muted">Citas y obligaciones organizadas por día y hora.</p></div></div>
<nav class="agenda-filters" aria-label="Filtrar agenda">
<?php foreach($filters as $key=>$label):?><a class="btn outline <?=$filter===$key?'active':''?>" href="<?=e('calendario.php?'.http_build_query(['mes'=>$month,'tab'=>'agenda','filtro'=>$key]))?>" <?=$filter===$key?'aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?>
</nav>
<?php if($agendaOverdue):?><h3 class="agenda-section-title">Pendientes vencidos <small class="muted">(<?=count($agendaOverdue)?>)</small></h3><?php $renderAgenda($agendaOverdue);endif;?>
<?php if($filter==='todos'):?><h3 class="agenda-section-title">Agenda del periodo</h3><?php elseif($filter==='eventos'):?><h3 class="agenda-section-title">Eventos pendientes · todos los periodos</h3><?php elseif($filter==='historial'):?><h3 class="agenda-section-title">Historial de eventos realizados</h3><?php endif;?>
<?php if($agendaRows):$renderAgenda($agendaRows);elseif($filter!=='vencidos'):?><p class="muted">No hay eventos en esta vista.</p><?php endif;?>
<?php if($filter==='vencidos'&&!$agendaOverdue):?><p class="muted">No hay avisos vencidos pendientes.</p><?php endif;?>
</section>
