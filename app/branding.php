<?php
declare(strict_types=1);
/** El valor histórico logo.svg representa la marca incluida, no una subida personalizada. */
function app_render_logo(string $url,string $alt): void {
    if($url===''||in_array($url,['assets/logo.svg','assets/logo-light.png','assets/logo-dark.png'],true)){
        ?><img class="app-logo-light" src="assets/logo-light.png" alt="<?=e($alt)?>" width="300" height="64"><img class="app-logo-dark" src="assets/logo-dark.png" alt="<?=e($alt)?>" width="300" height="61"><?php
    }else{
        ?><img class="app-logo-custom" src="<?=e($url)?>" alt="<?=e($alt)?>" width="300" height="64"><?php
    }
}
