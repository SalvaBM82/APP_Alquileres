<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
// La excepción a lectura es exclusiva de esta página y de la cuenta autenticada.
require_authenticated();
require_once __DIR__.'/../app/management.php';
require_once __DIR__.'/../app/tabs.php';
require_once __DIR__.'/../app/icons.php';require_once __DIR__.'/../app/photos.php';
$id=(int)current_user()['id'];
$tabs=['datos'=>['Datos personales','perfil.php?tab=datos'],'seguridad'=>['Seguridad','perfil.php?tab=seguridad']];
$tab=app_tab($tabs,'datos');
$phoneReady=(bool)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='telefono'")->fetchColumn();
$error='';
$readProfile=static function(bool $lock=false)use($pdo,$id,$phoneReady):array{
    $q=$pdo->prepare('SELECT id,nombre,email,rol,activo,creado_en,password_hash,'.($phoneReady?'telefono':"NULL AS telefono").' FROM usuarios WHERE id=? AND activo=1'.($lock?' FOR UPDATE':''));
    $q->execute([$id]);$row=$q->fetch();
    if(!$row)throw new RuntimeException('La cuenta ya no está disponible.');
    return $row;
};
$field=static function(string $name):string{
    $value=$_POST[$name]??'';
    if(!is_string($value))throw new RuntimeException('Formulario no válido.');
    return $value;
};
$length=static fn(string $v):int=>function_exists('mb_strlen')?mb_strlen($v,'UTF-8'):strlen($v);
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        $action=$field('action');
        if(!in_array($action,['save_profile','change_password'],true))throw new RuntimeException('Operación no válida.');
        $tab=$action==='change_password'?'seguridad':'datos';
        $photo=$action==='save_profile'?photo_input($pdo,'usuarios'):null;
        $pdo->beginTransaction();$old=$readProfile(true);
        if($action==='save_profile'){
            $name=trim($field('nombre'));$email=trim($field('email'));$phone=trim($field('telefono'));
            if($name===''||$length($name)>120||preg_match('/[\x00-\x1f\x7f]/u',$name))throw new RuntimeException('Indica un nombre válido de hasta 120 caracteres.');
            if(strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Introduce un correo electrónico válido.');
            if($phoneReady)$phone=contact_phone_save($phone,$old['telefono']);
            if($email!==$old['email']&&!password_verify($field('password_actual'),$old['password_hash']))throw new RuntimeException('Para cambiar el correo debes introducir tu contraseña actual.');
            $q=$pdo->prepare('SELECT id FROM usuarios WHERE email=? AND id<>?');$q->execute([$email,$id]);
            if($q->fetchColumn())throw new RuntimeException('Ese correo ya está registrado en otra cuenta.');
            $args=[$name,$email];if($phoneReady)$args[]=$phone!==''?$phone:null;$args[]=$id;
            $pdo->prepare('UPDATE usuarios SET nombre=?,email=?'.($phoneReady?',telefono=?':'').' WHERE id=? AND activo=1')->execute($args);
            $changed=[];if($name!==$old['nombre'])$changed[]='nombre';if($email!==$old['email'])$changed[]='correo';if($phoneReady&&$phone!==(string)$old['telefono'])$changed[]='telefono';
            photo_save($pdo,'usuarios',$id,$photo);if($photo!==null)$changed[]='fotografia';
            if($changed)management_audit($pdo,'usuarios_perfil',$id,'UPDATE',null,['campos_modificados'=>$changed]);
            $message='Datos personales guardados.';
        }else{
            $current=$field('password_actual');$password=$field('password_nueva');$confirmation=$field('password_confirmacion');
            if(!password_verify($current,$old['password_hash']))throw new RuntimeException('La contraseña actual no es correcta.');
            if($length($password)<12||strlen($password)>72||str_contains($password,"\0"))throw new RuntimeException('Usa una contraseña de al menos 12 caracteres y un máximo de 72 bytes.');
            if($password!==$confirmation)throw new RuntimeException('Las contraseñas nuevas no coinciden.');
            if(password_verify($password,$old['password_hash']))throw new RuntimeException('Elige una contraseña distinta de la actual.');
            $hash=password_hash($password,PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE usuarios SET password_hash=? WHERE id=? AND activo=1')->execute([$hash,$id]);
            management_audit($pdo,'usuarios_perfil',$id,'UPDATE',null,['password_modificada'=>true]);
            $message='Contraseña actualizada correctamente.';
        }
        $pdo->commit();
        // Renueva la sesión actual; no incluye hashes ni datos secretos.
        session_regenerate_id(true);unset($_SESSION['csrf']);
        require_authenticated();
        $_SESSION['profile_flash']=$message;
        header('Location: perfil.php?tab='.$tab,true,303);exit;
    }catch(Throwable $ex){
        if($pdo->inTransaction())$pdo->rollBack();
        $error=$ex instanceof PDOException?($ex->getCode()==='23000'?'Ese correo ya está registrado en otra cuenta.':'No se pudieron guardar los cambios. Inténtalo de nuevo.'):$ex->getMessage();
    }
}
$profile=$readProfile();unset($profile['password_hash']);
management_head('Mi perfil','perfil','Administra tus datos personales y la seguridad de tu cuenta.');
?>
<?php if($error!==''):?><div class="notice error" role="alert"><?=e($error)?></div><?php endif;?>
<?php if(isset($_SESSION['profile_flash'])):?><div class="notice" role="status"><?=e($_SESSION['profile_flash'])?></div><?php unset($_SESSION['profile_flash']);endif;?>
<section class="panel app-profile-summary">
    <?php photo_avatar($pdo,'usuarios',$id,$profile['nombre'],'avatar-large');?>
    <div><h2><?=e($profile['nombre'])?></h2><p><?=e($profile['email'])?></p><p class="profile-role">Rol: <?=e(['ADMIN'=>'Administrador','GESTOR'=>'Gestor','LECTURA'=>'Solo lectura'][$profile['rol']]??$profile['rol'])?> · Cuenta activa</p></div>
</section>
<?php render_app_tabs($tabs,$tab,'Mi perfil');?>
<?php if($tab==='datos'):?>
<section class="panel">
    <h2>Datos personales</h2><p class="muted">El correo se utiliza para acceder a la aplicación. Tu rol solo puede cambiarlo un administrador.</p>
    <?php if(!$phoneReady):?><div class="notice warning">Para guardar el teléfono, importa migrations/20261203_perfil.sql. Puedes cambiar el nombre, correo y contraseña sin esa migración.</div><?php endif;?>
    <form method="post" enctype="multipart/form-data" action="perfil.php?tab=datos" class="form-grid profile-form">
        <?php management_csrf();?><input type="hidden" name="action" value="save_profile">
        <?php photo_fields($pdo,'usuarios',$id,$profile['nombre']);?>
        <div><label for="profile-name">Nombre</label><input id="profile-name" name="nombre" autocomplete="name" maxlength="120" required value="<?=e($profile['nombre'])?>"></div>
        <div><label for="profile-email">Correo electrónico</label><input id="profile-email" name="email" type="email" autocomplete="email" maxlength="190" required value="<?=e($profile['email'])?>"></div>
        <div><label for="profile-phone">Teléfono (opcional)</label><input id="profile-phone" name="telefono" type="tel" autocomplete="tel" maxlength="40" placeholder="600 123 456" value="<?=e(contact_phone_display($profile['telefono']))?>" <?=$phoneReady?'':'disabled'?>></div>
        <div><label for="profile-current">Contraseña actual</label><input id="profile-current" type="password" name="password_actual" autocomplete="current-password"><small>Solo necesaria si cambias el correo electrónico.</small></div>
        <div class="full actions"><button class="btn primary">Guardar datos</button><a class="btn outline" href="perfil.php?tab=datos">Cancelar</a></div>
    </form>
</section>
<section class="panel">
    <h2>Apariencia</h2>
    <p class="muted">Elige cómo quieres ver la aplicación. La preferencia se guarda automáticamente y se comparte entre tus dispositivos cuando la migración está instalada.</p>
    <div class="profile-theme-field"><label for="profile-theme">Tema</label><select id="profile-theme" data-theme-select><option value="light">Claro</option><option value="dark">Oscuro</option><option value="auto">Automático (según el dispositivo)</option></select></div>
    <p class="muted" id="profile-theme-status" role="status" aria-live="polite"></p>
</section>
<?php else:?>
<section class="panel">
    <h2>Cambiar contraseña</h2><p class="muted">Utiliza una contraseña única. El cambio no altera tus permisos.</p>
    <form method="post" action="perfil.php?tab=seguridad" class="profile-security">
        <?php management_csrf();?><input type="hidden" name="action" value="change_password">
        <div class="profile-field"><label for="security-current">Contraseña actual</label><input id="security-current" name="password_actual" type="password" autocomplete="current-password" required></div>
        <div class="profile-field"><label for="security-new">Nueva contraseña</label><input id="security-new" name="password_nueva" type="password" autocomplete="new-password" minlength="12" maxlength="72" required><small class="muted">Mínimo 12 caracteres, máximo 72 bytes.</small></div>
        <div class="profile-field"><label for="security-confirm">Confirmar nueva contraseña</label><input id="security-confirm" name="password_confirmacion" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></div>
        <div class="actions"><button class="btn primary">Cambiar contraseña</button><a class="btn outline" href="perfil.php?tab=seguridad">Cancelar</a></div>
    </form>
</section>
<?php endif;management_end();?>
