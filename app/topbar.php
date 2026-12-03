<?php
declare(strict_types=1);
/** Cabecera única. Los filtros superiores pertenecen al resumen/listados
 * generales; los módulos conservan sus propios filtros.
 */
function render_topbar(string $page='dashboard'): void {
    global $pdo;
    $allowed=['dashboard','inquilinos','cargos','ingresos','fianzas'];
    if(!in_array($page,$allowed,true))$page='dashboard';
    $user=current_user();
    $location=(int)($_SESSION['filtro_ubicacion']??0);
    $tenant=(int)($_SESSION['filtro_inquilino']??0);
    $locations=$pdo->query("SELECT id,nombre FROM ubicaciones ORDER BY estado='ACTIVA' DESC,nombre")->fetchAll();
    $tenants=$pdo->query('SELECT id,nombre FROM inquilinos ORDER BY nombre')->fetchAll();
    $isIndex=basename((string)($_SERVER['SCRIPT_NAME']??''))==='index.php';
    $period=$isIndex&&$page==='dashboard'&&isset($_GET['mes'])&&is_string($_GET['mes'])&&preg_match('/^(19\d{2}|20\d{2}|2100)-(0[1-9]|1[0-2])$/D',$_GET['mes'])?$_GET['mes']:'';
    ?>
    <header class="topbar app-topbar">
        <a class="brand app-topbar-brand" href="index.php?page=dashboard" aria-label="Resumen general">
            <img src="<?=e(app_setting('logo_url','assets/logo.svg'))?>" alt="<?=e(app_setting('nombre_app','APP Alquileres'))?>" width="230" height="52">
        </a>
        <div class="userbox app-topbar-tools">
            <form method="get" action="index.php" class="app-topbar-filters" aria-label="Filtros del resumen y listados generales">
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
                <noscript><button class="btn outline">Filtrar</button></noscript>
            </form>
            <span class="app-topbar-user" title="<?=e(($user['nombre']??'').' · '.($user['rol']??''))?>"><?=e($user['nombre']??'')?> · <?=e($user['rol']??'')?></span>
            <a class="btn outline app-topbar-logout" href="logout.php">Cerrar sesión</a>
        </div>
    </header>
    <script>
    (()=>{const location=document.getElementById('global_location'),tenant=document.getElementById('global_tenant');
    location.addEventListener('change',()=>{tenant.value='0';location.form.submit();});
    tenant.addEventListener('change',()=>tenant.form.submit());})();
    </script>
    <?php
}
