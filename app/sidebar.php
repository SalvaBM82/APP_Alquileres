<?php
declare(strict_types=1);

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
        <a class="<?=e($class)?>" href="<?=e($href)?>" <?=$key === $active ? 'aria-current="page"' : ''?>><span class="nav-icon" aria-hidden="true"><?=e($icon)?></span><span><?=e($label)?></span></a>
        <?php
    };
    ?>
    <nav class="sidebar" aria-label="Menú principal">
        <button class="mobile-menu-toggle" type="button" aria-expanded="false" aria-controls="mobile-nav-links"><span class="toggle-label">Menú principal</span><span class="toggle-icon" aria-hidden="true">☰</span></button>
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
    <script>
    (() => {
        const nav = document.querySelector('.sidebar');
        const button = nav.querySelector('.mobile-menu-toggle');
        const links = nav.querySelector('.mobile-nav-links');
        const setOpen = open => {
            nav.classList.toggle('mobile-menu-open',open);
            button.setAttribute('aria-expanded',String(open));
            button.querySelector('.toggle-label').textContent = open ? 'Cerrar menú' : 'Menú principal';
            button.querySelector('.toggle-icon').textContent = open ? '✕' : '☰';
        };
        button.addEventListener('click',()=>setOpen(!nav.classList.contains('mobile-menu-open')));
        links.addEventListener('click',event=>{if(event.target.closest('a') && window.matchMedia('(max-width:650px)').matches)setOpen(false);});
        nav.addEventListener('keydown',event=>{if(event.key==='Escape' && nav.classList.contains('mobile-menu-open')){setOpen(false);button.focus();}});
    })();
    </script>
    <?php
}
