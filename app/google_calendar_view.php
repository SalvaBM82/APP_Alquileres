<?php
require_once __DIR__.'/google_calendar_setup.php';
$schema=gc_ready($pdo);$configured=gc_configured();$missing=gc_missing_extensions();$gc=$schema?gc_connection($pdo,management_actor()):null;
$cfg=gc_config();$redirect=$cfg['redirect_uri']??gc_suggest_redirect();
?>
<style>
.gc-layout{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:16px}
.gc-box{padding:18px;border:1px solid var(--line);border-radius:10px;min-width:0}
.gc-box h3{margin:0 0 12px}.gc-box p{overflow-wrap:anywhere}
.gc-status{display:flex;align-items:center;gap:8px;font-weight:600}.gc-dot{width:9px;height:9px;border-radius:50%;background:#c78c34;flex:none}.gc-dot.ok{background:#399b67}
.gc-check{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--line)}
.gc-check:last-child{border:0}.gc-box ol{padding-left:22px;line-height:1.75}.gc-box input{width:100%;min-width:0}.gc-box .form-grid{grid-template-columns:minmax(0,1fr)}
</style>
<section class="panel">
 <div class="page-head"><div><h2>Google Calendar</h2><p class="muted">Sincroniza los recordatorios entre la aplicación y un calendario exclusivo de Google.</p></div><div class="gc-status"><span class="gc-dot <?=$gc&&$gc['enabled']&&$configured?'ok':''?>"></span><?=$gc&&$gc['enabled']&&$configured?'Conectado':($schema&&$configured?'Sin conectar':'Configuración pendiente')?></div></div>
 <div class="gc-layout">
  <div class="gc-box"><h3>Estado de la integración</h3>
   <div class="gc-check"><span>Base de datos</span><strong><?=$schema?'Preparada':'Pendiente'?></strong></div>
   <div class="gc-check"><span>Extensiones PHP</span><strong><?=!$missing?'Disponibles':e(implode(', ',$missing)).' pendientes'?></strong></div>
   <div class="gc-check"><span>Credenciales de Google</span><strong><?=!empty($cfg['client_id'])&&!empty($cfg['client_secret'])?'Guardadas':'Pendientes'?></strong></div>
   <div class="gc-check"><span>Cuenta de Google</span><strong><?=$gc&&$gc['enabled']?'Autorizada':'Sin conectar'?></strong></div>
   <div class="gc-check"><span>Última sincronización</span><strong><?=e($gc['last_sync']??'Nunca')?></strong></div>
   <?php if(!empty($gc['last_error'])):?><p class="red"><?=e($gc['last_error'])?></p><?php endif;?>
   <?php if($missing):?><p class="muted">Activa las extensiones indicadas en el menú PHP de WampServer y reinicia sus servicios.</p><?php endif;?>
   <?php if(!$schema&&gc_admin()):?><form method="post" action="google_calendar.php" class="actions"><?php management_csrf();?><button class="btn outline" name="action" value="prepare">Preparar base de datos</button></form><?php endif;?>
  </div>
  <div class="gc-box"><h3>Conexión y sincronización</h3>
   <p>Se creará un calendario llamado <strong>APP Alquileres</strong> en tu cuenta de Google. No se importarán tus calendarios personales.</p>
   <p class="muted">Los recordatorios propios y los eventos simples de Google se sincronizan en ambos sentidos. Los vencimientos automáticos se exportan sin detalles financieros y no pueden modificar contratos ni cobros desde Google. Los recordatorios solo guardan la fecha, sin horas ni recurrencias.</p>
   <?php if(!$manage):?><p class="muted">Solo ADMIN y GESTOR pueden conectar Google.</p>
   <?php elseif($schema&&$configured):?><form method="post" action="google_calendar.php" class="actions"><?php management_csrf();?>
    <?php if($gc&&$gc['enabled']):?><button class="btn primary" name="action" value="sync">Sincronizar ahora</button><button class="btn outline" name="action" value="disconnect">Desconectar</button><button class="btn outline" name="action" value="connect">Renovar autorización</button>
    <?php else:?><button class="btn primary" name="action" value="connect">Conectar Google Calendar</button><?php endif;?>
   </form><?php else:?><p class="muted">Completa la configuración inicial para habilitar la conexión.</p><?php endif;?>
   <p><a href="https://calendar.google.com/" target="_blank" rel="noopener noreferrer">Abrir Google Calendar ↗</a></p>
  </div>
 </div>
</section>
<?php if(gc_admin()):?>
<section class="panel"><div class="page-head"><div><h2>Configuración inicial</h2><p class="muted">Se realiza una sola vez para toda la aplicación. Cada usuario autoriza su propia cuenta.</p></div></div>
 <div class="gc-layout">
  <div class="gc-box"><h3>1. Crear las credenciales en Google</h3>
   <ol><li>Abre <a href="https://console.cloud.google.com/" target="_blank" rel="noopener noreferrer">Google Cloud Console</a> y crea o selecciona un proyecto.</li><li>Habilita <a href="https://console.cloud.google.com/apis/library/calendar-json.googleapis.com" target="_blank" rel="noopener noreferrer">Google Calendar API</a>.</li><li>Configura Google Auth Platform (público externo y tu cuenta como usuario de prueba si corresponde).</li><li>En <a href="https://console.cloud.google.com/auth/clients" target="_blank" rel="noopener noreferrer">Clientes OAuth</a>, crea un cliente de tipo Aplicación web.</li><li>Copia la URI de retorno de la derecha en «URIs de redireccionamiento autorizados» y guarda.</li><li>Introduce aquí el ID y el secreto que te proporciona Google.</li></ol>
   <p class="muted">Google exige coincidencia exacta de la URI. En WampServer utiliza localhost desde el mismo ordenador; para acceso remoto necesitas HTTPS con un dominio válido.</p>
  </div>
  <div class="gc-box"><h3>2. Guardar credenciales</h3>
   <?php if(!gc_secure_setup_request()):?><p class="notice">Por seguridad, abre esta sección desde localhost o mediante HTTPS para guardar el secreto.</p><?php else:?>
   <form method="post" action="google_calendar.php" class="form-grid" autocomplete="off"><?php management_csrf();?>
    <div><label for="gc-redirect">URI de retorno autorizada</label><div class="actions"><input id="gc-redirect" name="redirect_uri" value="<?=e($redirect)?>" required maxlength="1024"><button type="button" class="btn outline" id="gc-copy">Copiar URI</button></div></div>
    <div><label for="gc-id">ID de cliente OAuth</label><input id="gc-id" name="client_id" required maxlength="255" value="<?=e($cfg['client_id']??'')?>" placeholder="…apps.googleusercontent.com" autocomplete="off"></div>
    <div><label for="gc-secret">Secreto del cliente</label><input id="gc-secret" name="client_secret" type="password" maxlength="255" required autocomplete="new-password" placeholder="<?=!empty($cfg['client_secret'])?'Introduce el secreto para modificar':'Secreto proporcionado por Google'?>"></div>
    <div class="actions"><button class="btn primary" name="action" value="configure">Guardar configuración</button></div>
   </form><p class="muted">El secreto no se muestra después de guardarlo. Se genera una clave de cifrado automáticamente y las credenciales permanecen en la configuración privada del servidor, fuera de Git.</p>
   <script>document.getElementById('gc-copy').addEventListener('click',async function(){const input=document.getElementById('gc-redirect');input.select();try{await navigator.clipboard.writeText(input.value);this.textContent='Copiada';}catch(e){this.textContent='Pulsa Ctrl+C';}});</script>
   <?php endif;?>
  </div>
 </div>
</section>
<section class="panel"><h2>Sincronización automática</h2><p class="muted">Puedes sincronizar manualmente desde esta pantalla. Para mantener los cambios al día aunque no abras la aplicación, programa el script <code>scripts/google_calendar_sync.php</code> con PHP CLI cada cinco minutos en el Programador de tareas de Windows.</p></section>
<?php elseif(!$configured||!$schema):?><section class="panel"><p>Un administrador debe completar la configuración inicial antes de conectar tu cuenta.</p></section><?php endif;?>
