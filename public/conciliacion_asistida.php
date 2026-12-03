<?php
require __DIR__.'/../app/bootstrap.php';require_login();
// Mantener compatibles los enlaces antiguos sin duplicar la interfaz.
$tenant=max(0,(int)($_GET['inquilino']??0));
header('Location: cobros.php?'.http_build_query(['inquilino'=>$tenant,'tab'=>'conciliar','modo'=>'asistida']),true,303);
exit;
