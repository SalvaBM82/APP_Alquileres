<?php
// Copiar a backup-cloud.local.php; no incluir credenciales en Git.
// Configurar un remoto crypt dedicado y proteger su archivo de configuración.
return [
    'rclone' => '/usr/bin/rclone', // Windows: C:/rclone/rclone.exe
    'config' => '/var/lib/app-alquileres/private/rclone.conf',
    'remote' => 'alquileres_crypt',
    'folder' => 'APP_Alquileres/backups',
    // 'provider' => 'Google Drive',
];
