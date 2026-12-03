<?php
require __DIR__.'/../app/bootstrap.php';require_login();
// Mantener compatibles los enlaces antiguos sin duplicar la interfaz.
$tenant=max(0,(int)($_GET['inquilino']??0));
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $_SESSION['economy_flash']='La pantalla de conciliación se ha actualizado. Revisa y confirma la propuesta de nuevo; no se ha aplicado el formulario anterior.';
}
header('Location: cobros.php?'.http_build_query(['inquilino'=>$tenant,'tab'=>'conciliar','modo'=>'asistida']),true,303);
exit;
