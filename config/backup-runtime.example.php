<?php
// Copiar a backup-runtime.local.php en el servidor (no versionar).
// Linux: directorio privado, accesible solo por la cuenta de ejecución de APP.
return [
    'directory' => '/var/lib/app-alquileres/backups',
    'web_roots' => ['/var/www'],
    // Opcionales: si se omiten, se detectan en el sistema.
    // 'mariadb_dump' => '/usr/bin/mariadb-dump',
    // 'mariadb_client' => '/usr/bin/mariadb',
    // 'mysql_dump' => '/usr/bin/mysqldump',
    // 'mysql_client' => '/usr/bin/mysql',
];
