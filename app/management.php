<?php
declare(strict_types=1);
require_once __DIR__.'/contract_economy.php';
function management_ready(PDO $pdo): bool {
 static $ready=null;
 if($ready===null)$ready=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('propietarios','propietarios_ubicaciones','propietarios_contratos','incidencias','documentos','recibos','recordatorios','auditoria','fianzas_devoluciones_anuladas')")->fetchColumn()===9;
 return $ready;
}
function management_actor(): int {return (int)(current_user()['id']??0);}
function management_can_edit(): bool {return in_array(current_user()['rol']??'',['ADMIN','GESTOR'],true);}
function management_row(PDO $pdo,string $table,int $id,bool $lock=false): array {
 if(!in_array($table,['propietarios','ubicaciones','unidades','contratos','inquilinos','incidencias','ingresos','fianzas','fianzas_devoluciones','recibos','recordatorios'],true))throw new LogicException('Entidad no válida.');
 $q=$pdo->prepare("SELECT * FROM $table WHERE id=?".($lock?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();if(!$r)throw new RuntimeException('Registro no encontrado.');return $r;
}
function management_text($v,int $max,string $label,bool $required=false): string {
 $v=contracts_text($v,$max,$label);if($required&&$v==='')throw new RuntimeException('Indica '.$label.'.');return $v;
}
function management_audit(PDO $pdo,string $entity,$id,string $action,?array $before,?array $after): void {
 if(!management_ready($pdo))return;
 $encode=static fn($r)=>$r===null?null:json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
 $pdo->prepare('INSERT INTO auditoria(usuario_id,entidad,entidad_id,accion,antes,despues) VALUES(?,?,?,?,?,?)')->execute([management_actor()?:null,$entity,(string)$id,$action,$encode($before),$encode($after)]);
}
function management_head(string $title,string $active,string $description=''): void {
 ?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($title)?> · APP Alquileres</title><link rel="stylesheet" href="assets/app.css"><style>:root{--blue:<?=e(app_setting('color_principal','#2859a6'))?>}dialog.mgmt{width:min(720px,94vw);max-height:90vh;overflow:auto;border:1px solid var(--line);border-radius:12px;padding:24px;color:var(--ink)}dialog.mgmt::backdrop{background:#10203080}.mgmt .actions{margin-top:12px}.content label.mgmt-check-label,.mgmt label.mgmt-check-label{display:flex;align-items:center;gap:8px;line-height:1.45;margin:0;padding:4px 0;cursor:pointer}.content input[type=checkbox].mgmt-check{appearance:auto;width:16px!important;height:16px;min-height:0!important;min-width:16px;padding:0!important;margin:0!important;flex:0 0 16px;accent-color:var(--blue)}.mgmt-check-label span{min-width:0}.mgmt pre{white-space:pre-wrap;overflow-wrap:anywhere}.mgmt-note{margin-top:10px}</style></head><body><header class="topbar"><a class="brand" href="index.php"><img src="<?=e(app_setting('logo_url','assets/logo.svg'))?>" alt="APP Alquileres" style="width:220px;max-width:45vw"></a><a class="btn outline" href="index.php">Resumen general</a></header><div class="layout"><?php require_once __DIR__.'/sidebar.php';render_sidebar($active);?><main class="content"><div class="page-head"><div><h1><?=e($title)?></h1><p class="muted"><?=e($description)?></p></div></div><?php
}
function management_end(): void {?>
<script>document.querySelectorAll('[data-mgmt-open]').forEach(x=>x.addEventListener('click',()=>document.getElementById(x.dataset.mgmtOpen).showModal()));document.querySelectorAll('[data-mgmt-close]').forEach(x=>x.addEventListener('click',()=>x.closest('dialog').close()));</script></main></div></body></html><?php
}
function management_migration_notice(): void {echo '<div class="notice">Importa migrations/20261203_gestion_ampliada.sql después de las migraciones anteriores para habilitar esta sección.</div>';}
function management_message(string $error=''): void {
 if($error!=='')echo '<div class="notice error" role="alert">'.e($error).'</div>';
 if(isset($_SESSION['management_flash'])){echo '<div class="notice" role="status">'.e($_SESSION['management_flash']).'</div>';unset($_SESSION['management_flash']);}
}
function management_redirect(string $url,string $message): never {$_SESSION['management_flash']=$message;header('Location: '.$url);exit;}
function management_csrf(): void {echo '<input type="hidden" name="csrf" value="'.e(csrf_token()).'">';}
