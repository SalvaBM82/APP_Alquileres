<?php
require_once __DIR__.'/google_calendar_setup.php';require_once __DIR__.'/google_calendar_interval.php';
$syncSeconds=gc_interval_seconds($pdo,management_actor());
$schema=gc_ready($pdo);$missing=gc_missing_extensions();$gc=$schema?gc_connection($pdo,management_actor()):null;
$active=$gc&&$gc['enabled']&&gc_runtime_ready();
?>
<style>
.gc-layout{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:16px}
.gc-box{padding:18px;border:1px solid var(--line);border-radius:10px;min-width:0}
.gc-box h3{margin:0 0 12px}.gc-box p{overflow-wrap:anywhere}
.gc-status{display:flex;align-items:center;gap:8px;font-weight:600}.gc-dot{width:9px;height:9px;border-radius:50%;background:#c78c34;flex:none}.gc-dot.ok{background:#399b67}
.gc-check{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--line);overflow-wrap:anywhere}.gc-check>span{flex:0 0 auto;max-width:45%}.gc-check>strong{min-width:0;text-align:right;overflow-wrap:anywhere}
.gc-interval-form{flex-wrap:wrap}.gc-interval-form label{margin:0}.gc-interval-controls{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.gc-interval-controls select{width:auto;min-width:110px}.gc-box ol{padding-left:22px;line-height:1.75}.gc-box input:not([type=checkbox]){width:100%;min-width:0}.gc-box .form-grid{grid-template-columns:minmax(0,1fr)}
</style>
<section class="panel">
 <div class="page-head"><div><h2>Google Calendar</h2><p class="muted">Sincronización bidireccional con un calendario existente.</p></div><div class="gc-status"><span class="gc-dot <?=$active?'ok':''?>"></span><?=$active?'Conectado':'Sin conectar'?></div></div>
 <div class="gc-layout">
  <div class="gc-box"><h3>Estado de la integración</h3>
   <div class="gc-check"><span>Base de datos</span><strong><?=$schema?'Preparada':'Se prepara al conectar'?></strong></div>
   <div class="gc-check"><span>Extensiones PHP</span><strong><?=!$missing?'Disponibles':e(implode(', ',$missing)).' pendientes'?></strong></div>
   <div class="gc-check"><span>Calendario</span><strong><?=e($gc['calendar_id']??'Sin vincular')?></strong></div>
   <div class="gc-check"><span>Última sincronización</span><strong data-gc-last-sync><?=e($gc['last_sync']??'Nunca')?></strong></div>
   <?php if($active&&calendar_schedule_ready($pdo)):?><div class="gc-check"><span>Sincronización automática</span><strong data-gc-auto-status>Activa</strong></div>
   <?php if($manage):?><form method="post" action="google_calendar.php" class="gc-check gc-interval-form"><?php management_csrf();?><label for="gc-sync-interval">Comprobar cambios cada</label><div class="gc-interval-controls"><select id="gc-sync-interval" name="sync_interval" aria-label="Intervalo de sincronización"><?php foreach(gc_interval_options() as $seconds=>$label):?><option value="<?=$seconds?>" <?=$seconds===$syncSeconds?'selected':''?>><?=e($label)?></option><?php endforeach;?></select><button type="submit" class="btn outline" name="action" value="save_interval">Guardar</button></div></form>
   <p class="muted">Los cambios que guardes en la APP se envían sin esperar al intervalo. Fuera del calendario se comprueba como mínimo cada minuto.</p><?php else:?><div class="gc-check"><span>Intervalo</span><strong><?=e(gc_interval_options()[$syncSeconds])?></strong></div><?php endif;endif;?>
   <p class="red" data-gc-auto-error <?=empty($gc['last_error'])?'hidden':''?>><?=e($gc['last_error']??'')?></p>
   <?php if($missing):?><p class="muted">Activa las extensiones indicadas en el menú PHP de WampServer y reinicia sus servicios.</p><?php endif;?>
   <?php if($active&&$manage):?><form method="post" action="google_calendar.php" class="actions"><?php management_csrf();?><button class="btn primary" name="action" value="sync">Sincronizar ahora</button><button class="btn outline" name="action" value="disconnect">Desconectar</button><?php if(!gc_is_service($gc)&&gc_configured()):?><button class="btn outline" name="action" value="connect">Renovar OAuth</button><?php endif;?></form><?php endif;?>
   <p><a href="https://calendar.google.com/" target="_blank" rel="noopener noreferrer">Abrir Google Calendar ↗</a></p>
  </div>
  <div class="gc-box"><h3><?=$active?'Renovar credenciales':'Vincular calendario'?></h3>
   <?php if(gc_admin()&&gc_secure_setup_request()):?>
   <form method="post" action="google_calendar.php" enctype="multipart/form-data" class="form-grid" autocomplete="off"><?php management_csrf();?>
    <div><label for="gc-id">ID del calendario</label><input id="gc-id" name="calendar_id" required maxlength="255" value="<?=e($gc['calendar_id']??'')?>" placeholder="…@group.calendar.google.com"></div>
    <div><label for="gc-json">Archivo JSON de la cuenta de servicio</label><input id="gc-json" type="file" name="service_json" accept=".json,application/json" required></div>
    <div><label class="mgmt-check-label"><input class="mgmt-check" type="checkbox" name="confirm_calendar" value="1" required><span>Confirmo que quiero importar los eventos simples de este calendario como recordatorios y sincronizar sus cambios y eliminaciones.</span></label></div>
    <div class="actions"><button class="btn primary" name="action" value="service_connect"><?=$active?'Renovar conexión':'Conectar calendario'?></button></div>
   </form><p class="muted">Se verifica el permiso de escritura antes de vincular. La clave se cifra y no se conserva el archivo subido. No necesitas ID de cliente OAuth ni URI de retorno.</p>
   <?php elseif(gc_admin()):?><p>Abre esta sección desde localhost o HTTPS para cargar las credenciales de forma segura.</p><?php else:?><p>Un administrador debe vincular el calendario.</p><?php endif;?>
  </div>
 </div>
</section>
<section class="panel"><h2>Cómo obtener los datos</h2><div class="gc-layout">
 <div class="gc-box"><h3>1. Cuenta de servicio</h3><ol><li>En <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer">Google Cloud → Credenciales</a>, habilita Calendar API y crea una cuenta de servicio.</li><li>En Claves, crea una clave JSON y descárgala.</li><li>Comparte el calendario de Google con el correo de la cuenta de servicio y selecciona <strong>Hacer cambios en eventos</strong>.</li></ol></div>
 <div class="gc-box"><h3>2. ID y sincronización</h3><ol><li>En Google Calendar, abre Configuración del calendario → Integrar el calendario.</li><li>Copia el ID completo y selecciona el JSON en el formulario.</li><li>Conecta y la sincronización comienza automáticamente.</li></ol><p class="muted">Usa un calendario dedicado a los alquileres. Los recordatorios propios y eventos simples se sincronizan en ambos sentidos, con fechas, horas y ubicación. Las series recurrentes y eventos con invitados no se importan. Los avisos automáticos de cobros y contratos se protegen. Mientras la aplicación web esté abierta con tu sesión iniciada, se comprueban cambios según el intervalo configurado mientras el calendario está visible y con un intervalo mínimo de un minuto en otras secciones. El calendario y los recordatorios se actualizan automáticamente cuando hay cambios, sin pulsar ningún botón.</p></div>
</div></section>

<?php if($active):?><section class="panel"><h2>Sincronización desde la web</h2><p>La sincronización se ejecuta al guardar recordatorios y se comprueba según el intervalo configurado mientras el calendario está visible, con un mínimo de un minuto en otras secciones y al volver a la pestaña si corresponde. La vista del calendario se actualiza si detecta cambios, respetando el mes consultado y los formularios abiertos.</p><p class="muted">No es necesario instalar tareas de Windows. Si cierras todas las pestañas de la aplicación o caduca la sesión, la sincronización se reanudará al volver a abrirla. El navegador puede limitar las comprobaciones en pestañas en segundo plano.</p></section><?php endif;?>
