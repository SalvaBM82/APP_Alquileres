<?php
declare(strict_types=1);
require_once __DIR__.'/icons.php';
require_once __DIR__.'/branding.php';require_once __DIR__.'/photos.php';require_once __DIR__.'/preferences.php';
/** Cabecera única. Los filtros superiores pertenecen al resumen/listados
 * generales; los módulos conservan sus propios filtros.
 */
function render_topbar(string $page='dashboard'): void {
    global $pdo;
    $allowed=['dashboard','inquilinos','cargos','ingresos','fianzas'];
    if(!in_array($page,$allowed,true))$page='dashboard';
    $user=current_user();
    $themeReady=preferences_ready($pdo);
    $theme=preferences_theme($pdo,(int)$user['id']);
    $location=(int)($_SESSION['filtro_ubicacion']??0);
    $tenant=(int)($_SESSION['filtro_inquilino']??0);
    $locations=$pdo->query("SELECT id,nombre FROM ubicaciones ORDER BY estado='ACTIVA' DESC,nombre")->fetchAll();
    $tenants=$pdo->query('SELECT id,nombre FROM inquilinos ORDER BY nombre')->fetchAll();
    $isIndex=basename((string)($_SERVER['SCRIPT_NAME']??''))==='index.php';
    $period=$isIndex&&$page==='dashboard'&&isset($_GET['mes'])&&is_string($_GET['mes'])&&preg_match('/^(19\d{2}|20\d{2}|2100)-(0[1-9]|1[0-2])$/D',$_GET['mes'])?$_GET['mes']:'';
    ?>
    <script>
    (()=>{
    const settings=<?=json_encode(['theme'=>$theme,'server'=>$themeReady,'user'=>(int)$user['id'],'csrf'=>csrf_token()],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
    const valid=v=>['light','dark','auto'].includes(v);
    const key='alquileres.theme.'+new URL('./',window.location.href).pathname+'.'+settings.user;
    let preference=settings.theme;
    if(!settings.server){try{const v=localStorage.getItem(key);if(valid(v))preference=v;}catch(e){}}
    const system=window.matchMedia('(prefers-color-scheme: dark)');
    const apply=()=>{document.documentElement.dataset.appTheme=preference==='auto'?(system.matches?'dark':'light'):preference;};
    apply();if(system.addEventListener)system.addEventListener('change',apply);else if(system.addListener)system.addListener(apply);
    document.addEventListener('DOMContentLoaded',()=>{
        const selects=Array.from(document.querySelectorAll('[data-theme-select]'));
        const status=document.getElementById('app-theme-status');
        const profileStatus=document.getElementById('profile-theme-status');
        const sync=()=>selects.forEach(s=>s.value=preference);
        const notify=(message,error=false)=>{
            if(status){status.textContent=message;status.classList.toggle('theme-save-error',error);}
            if(profileStatus)profileStatus.textContent=message;
        };
        sync();
        if(!settings.server)notify('La apariencia se guarda solo en este navegador hasta instalar la migración de preferencias.');
        let saving=false;
        const change=async event=>{
            if(saving||!valid(event.target.value)){sync();return;}
            const previous=preference;preference=event.target.value;apply();sync();
            if(!settings.server){
                try{localStorage.setItem(key,preference);notify('Apariencia guardada en este navegador.');}
                catch(e){preference=previous;apply();sync();notify('No se pudo guardar la apariencia en este navegador.',true);}
                return;
            }
            saving=true;selects.forEach(s=>s.disabled=true);notify('Guardando apariencia…');
            try{
                const response=await fetch('preferencias.php',{method:'POST',credentials:'same-origin',cache:'no-store',keepalive:true,body:new URLSearchParams({csrf:settings.csrf,tema:preference})});
                if(!response.ok||response.redirected)throw new Error('save');
                const result=await response.json();
                if(result.ok!==true||result.theme!==preference)throw new Error('save');
                notify('Apariencia guardada en tu cuenta.');
            }catch(e){preference=previous;apply();sync();notify('No se pudo guardar la apariencia. Recarga la página e inténtalo de nuevo.',true);}
            finally{saving=false;selects.forEach(s=>s.disabled=false);}
        };
        selects.forEach(s=>s.addEventListener('change',change));
    });
    })();
    </script>
    <header class="topbar app-topbar">
        <button type="button" class="app-mobile-menu-button app-icon-button" data-mobile-menu aria-label="Abrir menú" aria-expanded="false" aria-controls="mobile-nav-links"><svg class="app-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
        <a class="brand app-topbar-brand" href="index.php?page=dashboard" aria-label="Resumen general">
            <?php app_render_logo((string)app_setting('logo_url','assets/logo.svg'),(string)app_setting('nombre_app','APP Alquileres'));?>
        </a>
        <div class="userbox app-topbar-tools">
            <form method="get" action="index.php" id="app-global-filters" class="app-topbar-filters" aria-label="Filtros del resumen y listados generales">
                <input type="hidden" name="page" value="<?=e($page)?>">
                <?php if($period!==''):?><input type="hidden" name="mes" value="<?=e($period)?>"><?php endif;?>
                <span class="app-topbar-filter-caption"><?=$isIndex&&$page!=='dashboard'?'Filtrar listado':'Filtrar resumen'?></span>
                <div class="app-topbar-field">
                    <label for="global_location">Ubicación</label>
                    <select id="global_location" name="filtro_ubicacion">
                        <option value="0">Todas las ubicaciones</option>
                        <?php foreach($locations as $l):?><option value="<?=(int)$l['id']?>" <?=$location===(int)$l['id']?'selected':''?>><?=e($l['nombre'])?></option><?php endforeach;?>
                    </select>
                </div>
                <div class="app-topbar-field">
                    <label for="global_tenant">Inquilino</label>
                    <select id="global_tenant" name="filtro_inquilino">
                        <option value="0">Todos los inquilinos</option>
                        <?php foreach($tenants as $t):?><option value="<?=(int)$t['id']?>" <?=$tenant===(int)$t['id']?'selected':''?>><?=e($t['nombre'])?></option><?php endforeach;?>
                    </select>
                </div>
                <button class="btn primary app-mobile-filter-submit" type="submit">Aplicar filtros</button><noscript><button class="btn outline">Filtrar</button></noscript>
            </form>
            <div class="app-topbar-account">
                <button class="app-icon-button app-mobile-filter-toggle" type="button" aria-label="Filtros generales" title="Filtros generales" aria-expanded="false" aria-controls="app-global-filters"><?=app_icon('search')?></button>
                <a class="app-icon-button" href="calendario.php?tab=avisos" title="Calendario y avisos" aria-label="Calendario y avisos"><?=app_icon('bell')?></a>
                <select id="app-theme" data-theme-select class="app-theme-select" aria-label="Apariencia" title="Apariencia de la aplicación"><option value="light">Claro</option><option value="dark">Oscuro</option><option value="auto">Automático</option></select>
                <a class="app-profile" href="perfil.php" title="Mi perfil · <?=e($user['nombre']??'')?>" aria-label="Mi perfil" <?=basename((string)($_SERVER['SCRIPT_NAME']??''))==='perfil.php'?'aria-current="page"':''?>>
                    <?php photo_avatar($pdo,'usuarios',(int)$user['id'],(string)$user['nombre'],'avatar-header');?>
                    <span class="app-topbar-user"><strong><?=e($user['nombre']??'')?></strong><small><?=e($user['rol']??'')?> · Mi perfil</small></span>
                </a>
                <a class="btn outline app-topbar-logout" href="logout.php" title="Cerrar sesión" aria-label="Cerrar sesión"><?=app_icon('logout')?><span>Cerrar sesión</span></a>
            </div>
        </div>
    </header>
    <span id="app-theme-status" class="theme-save-status" role="status" aria-live="polite"></span>
    <script>
    (()=>{const location=document.getElementById('global_location'),tenant=document.getElementById('global_tenant');
    const mobile=window.matchMedia('(max-width:650px)'),header=document.querySelector('.app-topbar'),toggle=header.querySelector('.app-mobile-filter-toggle');
    header.classList.add('mobile-filters-ready');
    toggle.addEventListener('click',()=>{const open=header.classList.toggle('mobile-filters-open');toggle.setAttribute('aria-expanded',String(open));});
    header.addEventListener('keydown',e=>{if(e.key==='Escape'&&header.classList.contains('mobile-filters-open')){header.classList.remove('mobile-filters-open');toggle.setAttribute('aria-expanded','false');toggle.focus();}});
    location.addEventListener('change',()=>{tenant.value='0';if(!mobile.matches)location.form.submit();});
    tenant.addEventListener('change',()=>{if(!mobile.matches)tenant.form.submit();});})();
    // Añadir iconos únicamente a etiquetas conocidas; nunca modifica nombres, valores o acciones de formulario.
    document.addEventListener('DOMContentLoaded',()=>{
        const icons=<?=json_encode(array_map('app_icon',array_combine(['plus','download','edit','search','close','save','trash','eye','check'],['plus','download','edit','search','close','save','trash','eye','check'])),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
        const labels={'Editar':'edit','Descargar':'download','Exportar Excel':'download','PDF':'download','Guardar':'save','Guardar documento':'save','Guardar configuración':'save','Consultar':'search','Filtrar':'search','Cerrar':'close','Cancelar':'close','Eliminar':'trash','Ver cambios':'eye','Ver detalle':'eye','Aplicar':'check','Crear copia ahora':'plus','Nuevo usuario':'plus'};
        for(const button of document.querySelectorAll('.content a.btn,.content button.btn')){
            if(button.querySelector('svg,img,.app-icon')||button.closest('.app-tabs'))continue;
            const label=button.textContent.trim();
            const key=Object.prototype.hasOwnProperty.call(labels,label)?labels[label]:(/^[+＋]\s/.test(label)?'plus':null);
            if(key)button.insertAdjacentHTML('afterbegin',icons[key]);
        }
        // Confirmaciones puntuales, no avisos persistentes ni errores de validación.
        const statuses=Array.from(document.querySelectorAll('.content .notice[role="status"]:not(.error)')).filter(el=>!el.closest('dialog,.modal-backdrop'));
        if(statuses.length){
            const stack=document.createElement('div');stack.className='app-toast-stack';document.body.append(stack);
            for(const status of statuses){
                const close=document.createElement('button');close.type='button';close.className='app-toast-close';close.setAttribute('aria-label','Cerrar aviso');close.innerHTML=icons.close;
                close.addEventListener('click',()=>{status.remove();if(!stack.children.length)stack.remove();});
                status.classList.add('app-toast');status.prepend(close);stack.append(status);
            }
        }
    });
    </script>
    <?php
}
