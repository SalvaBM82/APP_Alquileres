<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../app/preferences.php';
foreach(['light','dark','auto'] as $v)if(!preferences_theme_valid($v))throw new RuntimeException('Tema válido rechazado.');
foreach(['Dark','',null,[],1,'dark;','system'] as $v)if(preferences_theme_valid($v))throw new RuntimeException('Tema inválido aceptado.');
echo "10 comprobaciones de validación superadas.\n";
