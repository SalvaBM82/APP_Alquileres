<?php
declare(strict_types=1);
/** Las fotos se guardan aparte de las fichas para no cargar binarios ni auditarlos. */
function photo_table(string $kind): string {
    $tables=['inquilinos'=>'fotos_inquilinos','propietarios'=>'fotos_propietarios','usuarios'=>'fotos_usuarios'];
    if(!isset($tables[$kind]))throw new InvalidArgumentException('Tipo de fotografía no válido.');
    return $tables[$kind];
}
function photo_ready(PDO $pdo,string $kind): bool {
    static $ready=[];
    $table=photo_table($kind);
    if(!array_key_exists($table,$ready)){
        $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $q->execute([$table]);$ready[$table]=(bool)$q->fetchColumn();
    }
    return $ready[$table];
}
function photo_present(PDO $pdo,string $kind,int $id): bool {
    static $ids=[];
    if($id<=0||!photo_ready($pdo,$kind))return false;
    $table=photo_table($kind);
    if(!isset($ids[$table])){
        $ids[$table]=array_fill_keys($pdo->query("SELECT persona_id FROM $table")->fetchAll(PDO::FETCH_COLUMN),true);
    }
    return isset($ids[$table][$id]);
}
/** Validar y recodificar en JPEG: sin EXIF ni contenido activo; máximo 320 px. */
function photo_encode(string $bytes): string {
    if(strlen($bytes)>5*1024*1024||$bytes==='')throw new RuntimeException('La foto debe ocupar como máximo 5 MB.');
    if(!function_exists('imagecreatefromstring')||!function_exists('imagejpeg'))throw new RuntimeException('Activa la extensión GD de PHP para subir fotografías.');
    $info=@getimagesizefromstring($bytes);
    if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true))throw new RuntimeException('Selecciona una imagen JPG, PNG o WebP válida.');
    [$w,$h]=$info;
    if($w<1||$h<1||$w>6000||$h>6000||$w*$h>12000000)throw new RuntimeException('La foto supera los 12 megapíxeles o las dimensiones permitidas.');
    $src=@imagecreatefromstring($bytes);
    if(!$src)throw new RuntimeException('No se pudo leer la imagen.');
    $side=min($w,$h);$size=min(320,$side);
    $dst=imagecreatetruecolor($size,$size);
    if(!$dst){imagedestroy($src);throw new RuntimeException('No se pudo preparar la fotografía.');}
    try{
        imagefill($dst,0,0,imagecolorallocate($dst,240,244,249));
        if(!imagecopyresampled($dst,$src,0,0,(int)(($w-$side)/2),(int)(($h-$side)/2),$size,$size,$side,$side))throw new RuntimeException('No se pudo reducir la fotografía.');
        ob_start();try{$ok=imagejpeg($dst,null,88);$data=ob_get_contents();}finally{ob_end_clean();}
        if(!$ok||!is_string($data)||$data===''||strlen($data)>262144)throw new RuntimeException('No se pudo guardar la fotografía optimizada.');
        return $data;
    }finally{imagedestroy($dst);imagedestroy($src);}
}
/** null = sin cambios; cadena vacía = retirar; JPEG = sustituir. */
function photo_input(PDO $pdo,string $kind): ?string {
    $file=$_FILES['foto']??null;$remove=($_POST['quitar_foto']??'')==='1';
    if($file!==null&&(!is_array($file)||!is_int($file['error']??null)))throw new RuntimeException('Archivo no válido.');
    $err=$file['error']??UPLOAD_ERR_NO_FILE;
    if($err===UPLOAD_ERR_NO_FILE&&!$remove)return null;
    if(!photo_ready($pdo,$kind))throw new RuntimeException('Importa migrations/20261203_fotografias.sql para gestionar fotos.');
    if($err===UPLOAD_ERR_NO_FILE)return '';
    if($remove)throw new RuntimeException('Selecciona una fotografía nueva o marca Quitar foto, no ambas opciones.');
    if($err!==UPLOAD_ERR_OK)throw new RuntimeException('No se pudo subir la foto. Comprueba el tamaño máximo de subida de PHP.');
    $tmp=$file['tmp_name']??null;
    if(!is_string($tmp)||!is_uploaded_file($tmp)||filesize($tmp)>5*1024*1024)throw new RuntimeException('La fotografía no es válida o supera 5 MB.');
    $bytes=file_get_contents($tmp);
    if($bytes===false)throw new RuntimeException('No se pudo leer la fotografía.');
    return photo_encode($bytes);
}
/** Llamar desde la misma transacción de guardado de la ficha. */
function photo_save(PDO $pdo,string $kind,int $id,?string $data): void {
    if($data===null)return;
    if(!$pdo->inTransaction()||$id<=0)throw new RuntimeException('La fotografía necesita una ficha válida.');
    $table=photo_table($kind);
    if($data===''){$pdo->prepare("DELETE FROM $table WHERE persona_id=?")->execute([$id]);return;}
    $q=$pdo->prepare("INSERT INTO $table(persona_id,imagen) VALUES(?,?) ON DUPLICATE KEY UPDATE imagen=VALUES(imagen)");
    $q->bindValue(1,$id,PDO::PARAM_INT);$q->bindValue(2,$data,PDO::PARAM_LOB);$q->execute();
}
function photo_avatar(PDO $pdo,string $kind,int $id,string $name,string $size=''): void {
    $words=preg_split('/\s+/u',trim($name),-1,PREG_SPLIT_NO_EMPTY)?:[];
    $initials='';
    foreach(array_slice($words,0,2) as $word){if(preg_match('/^./u',$word,$m))$initials.=function_exists('mb_strtoupper')?mb_strtoupper($m[0],'UTF-8'):strtoupper($m[0]);}
    ?><span class="app-avatar person-avatar <?=e($size)?>" aria-hidden="true"><?php if(photo_present($pdo,$kind,$id)):?><img src="<?=e('foto.php?'.http_build_query(['tipo'=>$kind,'id'=>$id]))?>" alt="" decoding="async" loading="<?=$size==='avatar-header'?'eager':'lazy'?>"><?php else:?><?=e($initials?:'?')?><?php endif;?></span><?php
}
function photo_fields(PDO $pdo,string $kind,int $id,string $name): void {
    $ready=photo_ready($pdo,$kind);$present=$ready&&photo_present($pdo,$kind,$id);
    ?><div class="full photo-editor" data-photo-editor>
      <?php photo_avatar($pdo,$kind,$id,$name,'avatar-large');?>
      <div class="photo-editor-fields"><label>Fotografía (opcional)<input type="file" name="foto" accept="image/jpeg,image/png,image/webp" <?=$ready?'':'disabled'?>></label>
      <small class="muted"><?=$ready?'JPG, PNG o WebP · hasta 5 MB y 12 megapíxeles. Se recorta al centro y se reduce a un máximo de 320 × 320 px.':'Importa migrations/20261203_fotografias.sql para habilitar las fotografías.'?></small>
      <?php if($present):?><label class="mgmt-check-label"><input type="checkbox" name="quitar_foto" value="1"> <span>Quitar foto actual</span></label><?php endif;?>
      </div>
    </div><?php
}
