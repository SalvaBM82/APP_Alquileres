<?php
declare(strict_types=1);
require_once __DIR__.'/icons.php';

/**
 * Menú compartido por todas las vistas autenticadas.
 * Las pantallas secundarias indican su sección principal al llamar a render_sidebar().
 */
function render_sidebar(string $active): void {
    $groups = [
        '' => [
            ['dashboard','index.php?page=dashboard','🏠','Resumen general'],
        ],
        'ALQUILERES' => [
            ['ubicaciones','ubicaciones.php','🏢','Ubicaciones e inmuebles'],
            ['inquilinos','index.php?page=inquilinos','👥','Inquilinos'],
            ['contratos','contratos.php','📄','Contratos'],
            ['propietarios','propietarios.php','👤','Propietarios'],
            ['documentos','documentos.php','📁','Documentos'],
            ['incidencias','incidencias.php','🔧','Incidencias'],
        ],
        'ECONOMÍA' => [
            ['cobros','cobros.php','💳','Control de cobros'],
            ['recurrentes','recurrentes.php','🔁','Cargos recurrentes'],
            ['cargos','index.php?page=cargos','📋','Cargos'],
            ['gastos','gastos_inmueble.php','🧾','Gastos de inmuebles'],
            ['ingresos','index.php?page=ingresos','💶','Ingresos'],
            ['importar_banco','importar_banco.php','🏦','Importar banco'],
            ['fianzas','index.php?page=fianzas','🔐','Fianzas'],
            ['devoluciones','devoluciones.php','↩️','Devoluciones de fianzas'],
            ['recibos','recibos.php','🧾','Recibos'],
        ],
        'HERRAMIENTAS' => [
            ['rentabilidad','rentabilidad.php','📈','Rentabilidad'],
            ['estadisticas','estadisticas.php','📊','Estadísticas'],
            ['calendario','calendario.php','📅','Calendario y avisos'],
        ],
    ];
    $bottom = [];
    if ((current_user()['rol'] ?? '') === 'ADMIN') {
        $bottom[] = ['auditoria','auditoria.php','🕘','Historial de cambios'];
        $bottom[] = ['configuracion','configuracion.php','🛠️','Configuración'];
    }
    $bottom[] = ['ayuda','ayuda.php','❔','Ayuda y manual'];
    $renderLink = static function(array $item) use ($active): void {
        [$key,$href,$icon,$label] = $item;
        $class = 'nav-item'.($key === $active ? ' active' : '').($key === 'ayuda' ? ' nav-help' : '');
        ?>
        <a class="<?=e($class)?>" href="<?=e($href)?>" title="<?=e($label)?>" <?=$key === $active ? 'aria-current="page"' : ''?>><span class="nav-icon"><?=app_icon($key)?></span><span class="nav-label"><?=e($label)?></span></a>
        <?php
    };
    ?>
    <nav class="sidebar" aria-label="Menú principal">
        <button class="mobile-menu-toggle" type="button" aria-expanded="false" aria-controls="mobile-nav-links"><span class="toggle-label">Menú principal</span><span class="toggle-icon" aria-hidden="true">☰</span></button>
        <button class="desktop-menu-toggle" type="button" aria-controls="mobile-nav-links" aria-expanded="true" title="Plegar menú"><?=app_icon('collapse')?><span>Plegar menú</span></button>
        <div class="mobile-nav-links" id="mobile-nav-links">
            <div class="nav-heading">MENÚ PRINCIPAL</div>
            <?php foreach ($groups as $heading=>$items): ?>
                <?php if ($heading !== ''): ?><div class="nav-divider"><span><?=e($heading)?></span></div><?php endif; ?>
                <?php foreach ($items as $item) $renderLink($item); ?>
            <?php endforeach; ?>
            <div class="nav-spacer"></div>
            <?php foreach ($bottom as $item) $renderLink($item); ?>
        </div>
    </nav>
    <button type="button" class="mobile-nav-shade" aria-label="Cerrar menú" hidden tabindex="-1"></button>
    <nav class="mobile-quick-nav" aria-label="Accesos rápidos">
        <?php foreach([['dashboard','index.php?page=dashboard','Inicio'],['cobros','cobros.php','Cobros'],['inquilinos','index.php?page=inquilinos','Inquilinos'],['calendario','calendario.php?tab=agenda','Agenda']] as [$key,$href,$label]):?>
            <a href="<?=e($href)?>" class="<?=$key===$active?'active':''?>" <?=$key===$active?'aria-current="page"':''?>><?=app_icon($key)?><span><?=e($label)?></span></a>
        <?php endforeach;?>
        <button type="button" data-mobile-menu aria-expanded="false" aria-controls="mobile-nav-links"><?=app_icon('dashboard')?><span>Más</span></button>
    </nav>
    <script>
    (() => {
        const nav = document.querySelector('.sidebar');
        const button = nav.querySelector('.mobile-menu-toggle');
        const links = nav.querySelector('.mobile-nav-links');
        const shade=document.querySelector('.mobile-nav-shade');
        const triggers=Array.from(document.querySelectorAll('[data-mobile-menu]'));
        const mobile=window.matchMedia('(max-width:650px)');
        let previousFocus=null;
        const setOpen = (open,restore=true) => {
            open=open&&mobile.matches;
            const wasOpen=nav.classList.contains('mobile-menu-open');
            if(open&&!wasOpen)previousFocus=document.activeElement;
            nav.classList.toggle('mobile-menu-open',open);
            document.documentElement.classList.toggle('mobile-nav-open',open);
            shade.hidden=!open;
            [button,...triggers].forEach(t=>t.setAttribute('aria-expanded',String(open)));
            button.querySelector('.toggle-label').textContent = open ? 'Cerrar menú' : 'Menú principal';
            button.querySelector('.toggle-icon').textContent = open ? '✕' : '☰';
            if(open&&!wasOpen){
                button.focus({preventScroll:true});
                const active=links.querySelector('[aria-current="page"]');
                if(active)links.scrollTop=Math.max(0,active.offsetTop-links.offsetTop-links.clientHeight/2);
            }else if(!open&&wasOpen&&restore&&previousFocus&&mobile.matches)previousFocus.focus({preventScroll:true});
        };
        document.documentElement.classList.add('app-mobile-nav-ready');
        button.addEventListener('click',()=>setOpen(!nav.classList.contains('mobile-menu-open')));
        triggers.forEach(t=>t.addEventListener('click',()=>setOpen(!nav.classList.contains('mobile-menu-open'))));
        shade.addEventListener('click',()=>setOpen(false));
        if(mobile.addEventListener)mobile.addEventListener('change',()=>setOpen(false,false));
        document.addEventListener('keydown',event=>{
            if(!nav.classList.contains('mobile-menu-open'))return;
            if(event.key==='Escape'){event.preventDefault();setOpen(false);return;}
            if(event.key==='Tab'){
                const focusable=[button,...links.querySelectorAll('a[href]')];
                const index=focusable.indexOf(document.activeElement);
                if(index<0||(event.shiftKey&&index===0)||(!event.shiftKey&&index===focusable.length-1)){
                    event.preventDefault();focusable[event.shiftKey?focusable.length-1:0].focus();
                }
            }
        });
        const desktop=nav.querySelector('.desktop-menu-toggle');
        const desktopViewport=window.matchMedia('(min-width:651px)');
        const compactViewport=window.matchMedia('(min-width:1000px)');
        const scrollKey=()=> 'alquileres.nav.scroll.'+(compactViewport.matches&&document.documentElement.classList.contains('app-nav-collapsed')?'compact':'full');
        const saveScroll=()=>{
            if(!desktopViewport.matches)return;
            try{sessionStorage.setItem(scrollKey(),String(nav.scrollTop));}catch(e){}
        };
        // Mover solamente el contenedor lateral, nunca el documento principal.
        const revealActive=()=>{
            if(!desktopViewport.matches)return;
            const active=links.querySelector('[aria-current="page"]');
            if(!active)return;
            const area=nav.getBoundingClientRect(),item=active.getBoundingClientRect();
            const top=area.top+nav.clientTop+4,bottom=area.top+nav.clientTop+nav.clientHeight-4;
            if(item.top<top)nav.scrollTop+=item.top-top;
            else if(item.bottom>bottom)nav.scrollTop+=item.bottom-bottom;
        };
        const restoreScroll=()=>{
            if(!desktopViewport.matches)return;
            let position=null;
            try{position=sessionStorage.getItem(scrollKey());}catch(e){}
            if(position!==null&&Number.isFinite(Number(position)))nav.scrollTop=Math.max(0,Number(position));
            revealActive();
        };
        // La cabecera puede ocupar dos filas en pantallas intermedias.
        const header=document.querySelector('.app-topbar');
        const measureHeader=()=>{
            if(header)document.documentElement.style.setProperty('--app-nav-header-height',Math.ceil(header.getBoundingClientRect().height)+'px');
        };
        const setCollapsed=collapsed=>{
            document.documentElement.classList.toggle('app-nav-collapsed',collapsed);
            desktop.setAttribute('aria-expanded',String(!collapsed));
            desktop.title=collapsed?'Expandir menú':'Plegar menú';
            desktop.setAttribute('aria-label',desktop.title);
            desktop.querySelector('span').textContent=desktop.title;
            try{localStorage.setItem('alquileres.nav',collapsed?'compact':'full');}catch(e){}
        };
        let collapsed=false;try{collapsed=localStorage.getItem('alquileres.nav')==='compact';}catch(e){}
        setCollapsed(collapsed);
        measureHeader();
        restoreScroll();
        nav.addEventListener('scroll',saveScroll,{passive:true});
        window.addEventListener('pagehide',saveScroll);
        window.addEventListener('pageshow',event=>{if(event.persisted){measureHeader();restoreScroll();}});
        window.addEventListener('resize',()=>{measureHeader();revealActive();saveScroll();});
        if(header&&typeof ResizeObserver!=='undefined')new ResizeObserver(measureHeader).observe(header);
        desktop.addEventListener('click',()=>{
            saveScroll();
            setCollapsed(!document.documentElement.classList.contains('app-nav-collapsed'));
            nav.scrollTop=0;
            restoreScroll();
            saveScroll();
        });
        links.addEventListener('click',event=>{
            if(!event.target.closest('a'))return;
            saveScroll();
            if(!desktopViewport.matches)setOpen(false,false);
        });
        window.addEventListener('pageshow',()=>{if(mobile.matches)setOpen(false,false);});
    })();
    </script>
    <?php
}
