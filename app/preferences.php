<?php
declare(strict_types=1);
function preferences_theme_valid($theme): bool {
    return is_string($theme)&&in_array($theme,['light','dark','auto'],true);
}
function preferences_ready(PDO $pdo): bool {
    static $ready=null;
    if($ready===null)$ready=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios_preferencias'")->fetchColumn()===1;
    return $ready;
}
function preferences_theme(PDO $pdo,int $id): string {
    if(!preferences_ready($pdo))return 'light';
    $q=$pdo->prepare('SELECT tema FROM usuarios_preferencias WHERE usuario_id=?');$q->execute([$id]);
    $theme=$q->fetchColumn();
    return preferences_theme_valid($theme)?$theme:'light';
}
function preferences_save_theme(PDO $pdo,int $id,string $theme): void {
    if($id<=0||!preferences_theme_valid($theme))throw new InvalidArgumentException('Apariencia no válida.');
    if(!preferences_ready($pdo))throw new RuntimeException('Instala la migración de preferencias.');
    $q=$pdo->prepare('INSERT INTO usuarios_preferencias(usuario_id,tema) SELECT id,? FROM usuarios WHERE id=? AND activo=1 ON DUPLICATE KEY UPDATE tema=VALUES(tema)');
    $q->execute([$theme,$id]);
}
