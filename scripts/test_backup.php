<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/../app/backup_service.php';
function check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'OK: '.$label.PHP_EOL;}
check(backup_local_name('backup_2026-12-03_13-00-00.sql'),'Copia antigua');
check(backup_local_name('backup_2026-12-03_13-00-00-12345678.sql'),'Copia programada');
check(backup_local_name('backup_2026-12-03_13-00-00-123456789.sql'),'Copia manual');
check(backup_managed_name('backup_2026-12-03_13-00-00-12345678.sql'),'Retención programada');
check(!backup_managed_name('backup_2026-12-03_13-00-00-123456789.sql'),'Protección de copia manual');
check(!backup_local_name('../backup_2026-12-03_13-00-00.sql'),'Rechazo de rutas');
$hash=str_repeat('a',64);
check(backup_remote_name('appalquileres_backup_2026-12-03_13-00-00-123456789.sql.'.$hash.'.gz'),'Nombre remoto válido');
check(!backup_remote_name('appalquileres_backup_2026-12-03_13-00-00.sql.bad.gz'),'Rechazo de hash inválido');
$from=backup_temp();$to=backup_temp();
try{
    $sql=str_repeat("INSERT INTO prueba VALUES (1,'á');\n",10000);
    file_put_contents($from,$sql);backup_gzip($from,$to);
    check(gzdecode(file_get_contents($to))===$sql,'Compresión sin pérdidas');
}finally{@unlink($from);@unlink($to);}
echo "Pruebas básicas sin base de datos ni nube completadas.\n";
