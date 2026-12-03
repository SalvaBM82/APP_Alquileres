<?php
declare(strict_types=1);
/** Navegación por páginas, compatible con formularios POST y enlaces directos. */
function app_tab(array $tabs,string $default): string {
    $value=$_GET['tab']??$default;
    return is_string($value)&&isset($tabs[$value])?$value:$default;
}
function render_app_tabs(array $tabs,string $active,string $label): void {
    ?><nav class="app-tabs" aria-label="<?=e($label)?>"><?php foreach($tabs as $key=>$item):?><a class="<?=$key===$active?'active':''?>" href="<?=e($item[1])?>" <?=$key===$active?'aria-current="page"':''?>><?=e($item[0])?></a><?php endforeach;?></nav><?php
}
function render_config_tabs(string $active): void {
    render_app_tabs([
        'identidad'=>['Identidad','configuracion.php?apartado=identidad'],
        'categorias'=>['Categorías de cargos','categorias.php'],
        'usuarios'=>['Usuarios','index.php?page=usuarios'],
        'copias'=>['Copias de seguridad','backup.php'],
        'auditoria'=>['Historial de cambios','auditoria.php'],
        'regularizacion'=>['Regularización histórica','regularizacion.php'],
    ],$active,'Configuración');
}
