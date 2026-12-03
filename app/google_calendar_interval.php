<?php
declare(strict_types=1);
// Store the preference per authenticated user in the existing settings table.
function gc_interval_options(): array {
 return [15=>'15 segundos',30=>'30 segundos',60=>'1 minuto',120=>'2 minutos',300=>'5 minutos',600=>'10 minutos',900=>'15 minutos'];
}
function gc_interval_seconds(PDO $pdo,int $uid): int {
 $q=$pdo->prepare('SELECT valor FROM configuracion_app WHERE clave=?');$q->execute(['google_calendar_interval_'.$uid]);
 $value=(int)$q->fetchColumn();
 return isset(gc_interval_options()[$value])?$value:15;
}
function gc_interval_save(PDO $pdo,int $uid,$value): void {
 if($uid<=0||!is_string($value)||!ctype_digit($value)||!isset(gc_interval_options()[(int)$value]))throw new RuntimeException('Intervalo de sincronización no válido.');
 $q=$pdo->prepare('INSERT INTO configuracion_app(clave,valor) VALUES(?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)');
 $q->execute(['google_calendar_interval_'.$uid,(string)(int)$value]);
}
